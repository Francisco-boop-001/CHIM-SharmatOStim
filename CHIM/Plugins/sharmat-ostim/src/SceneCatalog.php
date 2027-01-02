<?php

/**
 * Per-plugin PostgreSQL catalog for OStim scene metadata and descriptions.
 *
 * All reads on hot prompt paths catch Throwable and degrade gracefully so a missing
 * database or migration never breaks dialogue or counts as a plugin failure.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class SceneCatalog
{
    public const TABLE = 'scenes';

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Case-insensitive lookup of one scene record.
     *
     * @return array<string, mixed>|null
     */
    public function lookup(PluginContext $context, string $sceneId): ?array
    {
        $needle = strtolower(trim($sceneId));
        if ($needle === '') {
            return null;
        }

        $loader = function () use ($context, $needle): ?array {
            try {
                $db = $context->database();
                $table = $db->table(self::TABLE);
                $row = $db->fetchOne(
                    "SELECT scene_id, scene_id_lower, name, modpack, furniture, actor_count, "
                    . "actions_json, tags_json, actors_json, description, source, updated_at "
                    . "FROM {$table} WHERE scene_id_lower = :scene_id_lower LIMIT 1",
                    ['scene_id_lower' => $needle],
                );
                return $row !== null ? self::hydrateRow($row) : null;
            } catch (Throwable) {
                return null;
            }
        };

        return $this->cache !== null
            ? $this->cache->sceneLookup($context, $needle, $loader)
            : $loader();
    }

    public function invalidateCache(PluginContext $context, ?string $sceneId = null): void
    {
        if ($this->cache !== null) {
            $this->cache->invalidateScene($context, $sceneId !== null ? strtolower(trim($sceneId)) : null);
        }
    }

    /**
     * Counts scenes awaiting LLM description enrichment (imported_ostim source).
     */
    public function pendingDescriptionCount(PluginContext $context): int
    {
        try {
            $db = $context->database();
            $table = $db->table(self::TABLE);
            $row = $db->fetchOne(
                "SELECT COUNT(*) AS cnt FROM {$table} WHERE source = :source",
                ['source' => 'imported_ostim'],
            );
            return (int) ($row['cnt'] ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Fetches up to $limit imported_ostim scenes awaiting AI description generation.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchPendingDescriptions(PluginContext $context, int $limit = 10): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $db = $context->database();
            $table = $db->table(self::TABLE);
            $rows = $db->fetchAll(
                "SELECT scene_id, scene_id_lower, name, modpack, furniture, actor_count, "
                . "actions_json, tags_json, actors_json, description, source, updated_at "
                . "FROM {$table} WHERE source = :source ORDER BY scene_id_lower ASC LIMIT :limit OFFSET :offset",
                ['source' => 'imported_ostim', 'limit' => $limit, 'offset' => 0],
            );
            $out = [];
            foreach ($rows as $row) {
                $out[] = self::hydrateRow($row);
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resolves a prompt-ready description for the active scene, substituting {actor0}..{actor4}.
     *
     * @param list<string> $orderedActorNames
     * @return array{summary: string, matched: bool, name: string, modpack: string, furniture: string}
     */
    public function describeForPrompt(
        PluginContext $context,
        string $sceneId,
        array $orderedActorNames,
        string $fallbackLabel = '',
        string $fallbackTags = ''
    ): array {
        $record = $this->lookup($context, $sceneId);
        if ($record !== null) {
            $template = trim((string) ($record['description'] ?? ''));
            if ($template === '') {
                $template = SceneDescriptionSynthesizer::synthesize($record);
            }
            $summary = SceneDescriptionSynthesizer::renderPlaceholders($template, $orderedActorNames);
            return [
                'summary' => $summary,
                'matched' => $summary !== '',
                'name' => trim((string) ($record['name'] ?? '')) !== '' ? trim((string) $record['name']) : $fallbackLabel,
                'modpack' => trim((string) ($record['modpack'] ?? '')),
                'furniture' => trim((string) ($record['furniture'] ?? '')),
            ];
        }

        return [
            'summary' => '',
            'matched' => false,
            'name' => $fallbackLabel,
            'modpack' => '',
            'furniture' => '',
        ];
    }

    /**
     * Batch-upserts scene records inside a single transaction while protecting custom edits
     * and preserving richer imported prose descriptions.
     *
     * @param list<array<string, mixed>> $records
     * @return array{inserted: int, updated: int, skipped: int}
     */
    public function upsertBatch(PluginContext $context, array $records, bool $overwriteCustom = false): array
    {
        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        $db = $context->database();
        $table = $db->table(self::TABLE);

        $db->transactional(static function () use ($db, $table, $records, $overwriteCustom, &$inserted, &$updated, &$skipped): void {
            // Normalize batch first and bulk pre-fetch existing rows in one query when supported.
            $normalized = [];
            $lowers = [];
            foreach ($records as $raw) {
                if (!is_array($raw)) {
                    $skipped++;
                    continue;
                }
                $norm = SceneImportParser::normalizeBundleItem($raw);
                if ($norm === null || $norm['scene_id'] === '') {
                    $skipped++;
                    continue;
                }
                $lower = strtolower($norm['scene_id']);
                $normalized[] = [$lower, $norm];
                $lowers[$lower] = true;
            }

            $existingMap = [];
            if ($lowers !== []) {
                $keys = array_keys($lowers);
                $placeholders = [];
                $params = [];
                foreach ($keys as $idx => $k) {
                    $ph = ':k' . $idx;
                    $placeholders[] = $ph;
                    $params['k' . $idx] = $k;
                }
                try {
                    $prefetched = $db->fetchAll(
                        "SELECT scene_id, scene_id_lower, name, modpack, furniture, actor_count, actions_json, tags_json, actors_json, description, source "
                        . "FROM {$table} WHERE scene_id_lower IN (" . implode(', ', $placeholders) . ')',
                        $params,
                    );
                    foreach ($prefetched as $prow) {
                        if (is_array($prow) && isset($prow['scene_id_lower'])) {
                            $existingMap[strtolower((string) $prow['scene_id_lower'])] = $prow;
                        }
                    }
                } catch (Throwable) {
                    $existingMap = [];
                }
            }

            foreach ($normalized as [$lower, $norm]) {
                $existing = $existingMap[$lower] ?? $db->fetchOne(
                    "SELECT scene_id, name, modpack, furniture, actor_count, actions_json, tags_json, actors_json, description, source "
                    . "FROM {$table} WHERE scene_id_lower = :scene_id_lower LIMIT 1",
                    ['scene_id_lower' => $lower],
                );

                if ($existing === null) {
                    $params = self::rowParams($norm, $lower);
                    $db->execute(
                        "INSERT INTO {$table} (scene_id, scene_id_lower, name, modpack, furniture, actor_count, actions_json, tags_json, actors_json, description, source, updated_at) "
                        . "VALUES (:scene_id, :scene_id_lower, :name, :modpack, :furniture, :actor_count, CAST(:actions_json AS jsonb), CAST(:tags_json AS jsonb), CAST(:actors_json AS jsonb), :description, :source, NOW())",
                        $params,
                    );
                    $existingMap[$lower] = $params;
                    $inserted++;
                    continue;
                }

                $existingSource = (string) ($existing['source'] ?? '');

                // Never overwrite user-edited custom scenes unless explicitly requested.
                if ($existingSource === 'custom' && !$overwriteCustom) {
                    $skipped++;
                    continue;
                }

                $merged = self::mergeExistingAndIncoming(self::hydrateRow($existing), $norm, $overwriteCustom);
                $params = self::rowParams($merged, $lower);
                $db->execute(
                    "UPDATE {$table} SET "
                    . "name = :name, modpack = :modpack, furniture = :furniture, actor_count = :actor_count, "
                    . "actions_json = CAST(:actions_json AS jsonb), tags_json = CAST(:tags_json AS jsonb), actors_json = CAST(:actors_json AS jsonb), "
                    . "description = :description, source = :source, updated_at = NOW() "
                    . "WHERE scene_id_lower = :scene_id_lower",
                    $params,
                );
                $existingMap[$lower] = $params;
                $updated++;
            }
        });

        $this->invalidateCache($context);

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * Creates or updates a single scene record (defaults to source='custom').
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function upsertOne(PluginContext $context, array $record): array
    {
        $record['source'] = isset($record['source']) && is_string($record['source']) && trim($record['source']) !== ''
            ? trim($record['source'])
            : 'custom';
        $norm = SceneImportParser::normalizeBundleItem($record);
        if ($norm === null || $norm['scene_id'] === '') {
            throw new \InvalidArgumentException('A valid scene_id is required.');
        }

        $lower = strtolower($norm['scene_id']);
        $db = $context->database();
        $table = $db->table(self::TABLE);

        $existing = $db->fetchOne(
            "SELECT scene_id FROM {$table} WHERE scene_id_lower = :scene_id_lower LIMIT 1",
            ['scene_id_lower' => $lower],
        );

        if ($existing === null) {
            $db->execute(
                "INSERT INTO {$table} (scene_id, scene_id_lower, name, modpack, furniture, actor_count, actions_json, tags_json, actors_json, description, source, updated_at) "
                . "VALUES (:scene_id, :scene_id_lower, :name, :modpack, :furniture, :actor_count, CAST(:actions_json AS jsonb), CAST(:tags_json AS jsonb), CAST(:actors_json AS jsonb), :description, :source, NOW())",
                self::rowParams($norm, $lower),
            );
        } else {
            $db->execute(
                "UPDATE {$table} SET "
                . "name = :name, modpack = :modpack, furniture = :furniture, actor_count = :actor_count, "
                . "actions_json = CAST(:actions_json AS jsonb), tags_json = CAST(:tags_json AS jsonb), actors_json = CAST(:actors_json AS jsonb), "
                . "description = :description, source = :source, updated_at = NOW() "
                . "WHERE scene_id_lower = :scene_id_lower",
                self::rowParams($norm, $lower),
            );
        }

        $this->invalidateCache($context, $lower);

        return $norm;
    }

    public function deleteOne(PluginContext $context, string $sceneId): bool
    {
        $lower = strtolower(trim($sceneId));
        if ($lower === '') {
            return false;
        }
        $db = $context->database();
        $table = $db->table(self::TABLE);
        $changed = $db->execute(
            "DELETE FROM {$table} WHERE scene_id_lower = :scene_id_lower",
            ['scene_id_lower' => $lower],
        );
        if ($changed > 0) {
            $this->invalidateCache($context, $lower);
        }
        return $changed > 0;
    }

    /**
     * Searches and paginates scenes in the database.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, pages: int}
     */
    public function search(
        PluginContext $context,
        string $query = '',
        string $modpack = '',
        string $source = '',
        int $page = 1,
        int $perPage = 50
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];

        $q = trim($query);
        if ($q !== '') {
            $where[] = '(scene_id_lower LIKE :q OR LOWER(name) LIKE :q OR LOWER(description) LIKE :q)';
            $params['q'] = '%' . strtolower($q) . '%';
        }
        $mp = trim($modpack);
        if ($mp !== '') {
            $where[] = 'modpack = :modpack';
            $params['modpack'] = $mp;
        }
        $src = trim($source);
        if ($src !== '') {
            $where[] = 'source = :source';
            $params['source'] = $src;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $db = $context->database();
        $table = $db->table(self::TABLE);

        $countRow = $db->fetchOne("SELECT COUNT(*) AS cnt FROM {$table} {$whereSql}", $params);
        $total = (int) ($countRow['cnt'] ?? 0);

        $listParams = $params + ['limit' => $perPage, 'offset' => $offset];
        $rows = $db->fetchAll(
            "SELECT scene_id, scene_id_lower, name, modpack, furniture, actor_count, "
            . "actions_json, tags_json, actors_json, description, source, updated_at "
            . "FROM {$table} {$whereSql} ORDER BY scene_id_lower ASC LIMIT :limit OFFSET :offset",
            $listParams,
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = self::hydrateRow($row);
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Returns aggregate counts by source and distinct modpack names.
     *
     * @return array{total: int, by_source: array<string, int>, modpacks: list<string>}
     */
    public function stats(PluginContext $context): array
    {
        $db = $context->database();
        $table = $db->table(self::TABLE);

        $sourceRows = $db->fetchAll("SELECT source, COUNT(*) AS cnt FROM {$table} GROUP BY source ORDER BY source ASC");
        $bySource = [];
        $total = 0;
        foreach ($sourceRows as $row) {
            $src = (string) ($row['source'] ?? 'unknown');
            $cnt = (int) ($row['cnt'] ?? 0);
            $bySource[$src] = $cnt;
            $total += $cnt;
        }

        $packRows = $db->fetchAll("SELECT DISTINCT modpack FROM {$table} WHERE modpack <> '' ORDER BY modpack ASC");
        $modpacks = [];
        foreach ($packRows as $row) {
            $mp = trim((string) ($row['modpack'] ?? ''));
            if ($mp !== '') {
                $modpacks[] = $mp;
            }
        }

        return [
            'total' => $total,
            'by_source' => $bySource,
            'modpacks' => $modpacks,
        ];
    }

    /**
     * Exports every scene as a sharmat-ostim-scenes-v1 backup bundle.
     *
     * @return array{format: string, exported_at: string, count: int, scenes: list<array<string, mixed>>}
     */
    public function exportAll(PluginContext $context): array
    {
        $db = $context->database();
        $table = $db->table(self::TABLE);

        $rows = $db->fetchAll(
            "SELECT scene_id, scene_id_lower, name, modpack, furniture, actor_count, "
            . "actions_json, tags_json, actors_json, description, source, updated_at "
            . "FROM {$table} ORDER BY scene_id_lower ASC"
        );

        $scenes = [];
        foreach ($rows as $row) {
            $h = self::hydrateRow($row);
            $scenes[] = [
                'scene_id' => $h['scene_id'],
                'name' => $h['name'],
                'modpack' => $h['modpack'],
                'furniture' => $h['furniture'],
                'actor_count' => $h['actor_count'],
                'actions' => $h['actions'],
                'tags' => $h['tags'],
                'actors' => $h['actors'],
                'description' => $h['description'],
                'source' => $h['source'],
            ];
        }

        return [
            'format' => SceneImportParser::BUNDLE_FORMAT,
            'exported_at' => gmdate('c'),
            'count' => count($scenes),
            'scenes' => $scenes,
        ];
    }

    /**
     * Merges an incoming record onto an existing row respecting prose precedence.
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    private static function mergeExistingAndIncoming(array $existing, array $incoming, bool $overwriteCustom): array
    {
        if ($overwriteCustom) {
            return [
                'scene_id' => $existing['scene_id'],
                'name' => $incoming['name'] !== '' ? $incoming['name'] : $existing['name'],
                'modpack' => $incoming['modpack'] !== '' ? $incoming['modpack'] : $existing['modpack'],
                'furniture' => $incoming['furniture'] !== '' ? $incoming['furniture'] : $existing['furniture'],
                'actor_count' => (int) ($incoming['actor_count'] > 0 ? $incoming['actor_count'] : $existing['actor_count']),
                'actions' => $incoming['actions'] !== [] ? $incoming['actions'] : $existing['actions'],
                'tags' => $incoming['tags'] !== [] ? $incoming['tags'] : $existing['tags'],
                'actors' => $incoming['actors'] !== [] ? $incoming['actors'] : $existing['actors'],
                'description' => $incoming['description'] !== '' ? $incoming['description'] : $existing['description'],
                'source' => $incoming['source'],
            ];
        }

        $exSrc = (string) ($existing['source'] ?? '');
        $inSrc = (string) ($incoming['source'] ?? '');
        $existingDesc = trim((string) ($existing['description'] ?? ''));
        $incomingDesc = trim((string) ($incoming['description'] ?? ''));

        $keepExistingDesc = false;
        if ($inSrc === 'imported_ostim' && in_array($exSrc, ['imported_map', 'merged', 'imported_csv'], true) && $existingDesc !== '') {
            $keepExistingDesc = true;
        }

        $finalSource = $inSrc;
        if ($keepExistingDesc) {
            $finalSource = $exSrc;
        } elseif ($inSrc === 'imported_map' && $exSrc === 'imported_ostim') {
            $finalSource = 'imported_map';
        }

        return [
            'scene_id' => $existing['scene_id'],
            'name' => $incoming['name'] !== '' ? $incoming['name'] : $existing['name'],
            'modpack' => $incoming['modpack'] !== '' ? $incoming['modpack'] : $existing['modpack'],
            'furniture' => $incoming['furniture'] !== '' ? $incoming['furniture'] : $existing['furniture'],
            'actor_count' => (int) ($incoming['actor_count'] > 0 ? $incoming['actor_count'] : $existing['actor_count']),
            'actions' => $incoming['actions'] !== [] ? $incoming['actions'] : $existing['actions'],
            'tags' => $incoming['tags'] !== [] ? $incoming['tags'] : $existing['tags'],
            'actors' => $incoming['actors'] !== [] ? $incoming['actors'] : $existing['actors'],
            'description' => $keepExistingDesc ? $existingDesc : ($incomingDesc !== '' ? $incomingDesc : $existingDesc),
            'source' => $finalSource,
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private static function rowParams(array $record, string $lower): array
    {
        return [
            'scene_id' => (string) ($record['scene_id'] ?? ''),
            'scene_id_lower' => $lower,
            'name' => (string) ($record['name'] ?? ''),
            'modpack' => (string) ($record['modpack'] ?? ''),
            'furniture' => (string) ($record['furniture'] ?? ''),
            'actor_count' => (int) ($record['actor_count'] ?? 0),
            'actions_json' => json_encode(array_values(is_array($record['actions'] ?? null) ? $record['actions'] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]',
            'tags_json' => json_encode(array_values(is_array($record['tags'] ?? null) ? $record['tags'] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]',
            'actors_json' => json_encode(array_values(is_array($record['actors'] ?? null) ? $record['actors'] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]',
            'description' => (string) ($record['description'] ?? ''),
            'source' => (string) ($record['source'] ?? 'custom'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function hydrateRow(array $row): array
    {
        return [
            'scene_id' => (string) ($row['scene_id'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'modpack' => (string) ($row['modpack'] ?? ''),
            'furniture' => (string) ($row['furniture'] ?? ''),
            'actor_count' => (int) ($row['actor_count'] ?? 0),
            'actions' => self::decodeJsonList($row['actions_json'] ?? '[]'),
            'tags' => self::decodeJsonList($row['tags_json'] ?? '[]'),
            'actors' => self::decodeJsonList($row['actors_json'] ?? '[]'),
            'description' => (string) ($row['description'] ?? ''),
            'source' => (string) ($row['source'] ?? 'custom'),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function decodeJsonList(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }
}
