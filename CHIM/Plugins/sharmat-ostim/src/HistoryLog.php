<?php

/**
 * Searchable save-persistent intimacy & scene history log for sharmat-ostim (v1.0.0).
 *
 * Stored in saveStore() under "history_log" as a bounded ring buffer (max 500 newest
 * entries). Survives save reloads; clears only on playthrough.started or manual clear.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class HistoryLog
{
    public const STORE_KEY = 'history_log';
    public const MAX_ENTRIES = 500;

    /** @var list<array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Appends one structured event entry to the ring buffer (newest first on read).
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function record(PluginContext $context, array $entry, int $nowUnix = 0): array
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $actors = [];
        if (is_array($entry['actors'] ?? null)) {
            foreach ($entry['actors'] as $a) {
                $t = trim((string) $a);
                if ($t !== '') {
                    $actors[] = mb_strcut($t, 0, 80, 'UTF-8');
                }
            }
        }
        $clean = [
            'at' => $now,
            'gamets' => (int) ($entry['gamets'] ?? 0),
            'kind' => mb_strcut(strtolower(trim((string) ($entry['kind'] ?? 'event'))), 0, 40, 'UTF-8'),
            'scene_id' => mb_strcut(trim((string) ($entry['scene_id'] ?? '')), 0, 120, 'UTF-8'),
            'scene_name' => mb_strcut(trim((string) ($entry['scene_name'] ?? '')), 0, 120, 'UTF-8'),
            'actors' => array_slice(array_values(array_unique($actors)), 0, 6),
            'summary' => mb_strcut(trim((string) ($entry['summary'] ?? '')), 0, 320, 'UTF-8'),
            'thread_id' => isset($entry['thread_id']) ? (int) $entry['thread_id'] : -1,
            'npc_only' => !empty($entry['npc_only']),
            'excitement_avg' => isset($entry['excitement_avg']) ? max(0, min(100, (int) $entry['excitement_avg'])) : 0,
        ];

        $all = $this->readAll($context);
        array_unshift($all, $clean);
        if (count($all) > self::MAX_ENTRIES) {
            $all = array_slice($all, 0, self::MAX_ENTRIES);
        }
        $this->writeAll($context, $all);
        return $clean;
    }

    /**
     * Filters and paginates history entries.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int, per_page: int}
     */
    public function search(
        PluginContext $context,
        string $q = '',
        string $kind = '',
        string $actor = '',
        int $page = 1,
        int $perPage = 40,
    ): array {
        $qLow = strtolower(trim($q));
        $kLow = strtolower(trim($kind));
        $aLow = strtolower(trim($actor));
        $per = max(1, min(100, $perPage));
        $pg = max(1, $page);

        $filtered = [];
        foreach ($this->readAll($context) as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ($kLow !== '' && strtolower((string) ($row['kind'] ?? '')) !== $kLow) {
                continue;
            }
            $actors = is_array($row['actors'] ?? null) ? array_map('strval', $row['actors']) : [];
            if ($aLow !== '') {
                $matched = false;
                foreach ($actors as $nm) {
                    if (str_contains(strtolower($nm), $aLow)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }
            }
            if ($qLow !== '') {
                $hay = strtolower(
                    (string) ($row['kind'] ?? '') . ' ' .
                    (string) ($row['scene_id'] ?? '') . ' ' .
                    (string) ($row['scene_name'] ?? '') . ' ' .
                    (string) ($row['summary'] ?? '') . ' ' .
                    implode(' ', $actors)
                );
                if (!str_contains($hay, $qLow)) {
                    continue;
                }
            }
            $filtered[] = $row;
        }

        $total = count($filtered);
        $pages = max(1, (int) ceil($total / $per));
        if ($pg > $pages) {
            $pg = $pages;
        }
        $offset = ($pg - 1) * $per;
        return [
            'items' => array_slice($filtered, $offset, $per),
            'total' => $total,
            'page' => $pg,
            'pages' => $pages,
            'per_page' => $per,
        ];
    }

    /**
     * @return array{total: int, by_kind: array<string, int>, actors: list<string>}
     */
    public function stats(PluginContext $context): array
    {
        $byKind = [];
        $actorSet = [];
        $all = $this->readAll($context);
        foreach ($all as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = (string) ($row['kind'] ?? 'event');
            $byKind[$k] = (int) ($byKind[$k] ?? 0) + 1;
            foreach (is_array($row['actors'] ?? null) ? $row['actors'] : [] as $a) {
                $t = trim((string) $a);
                if ($t !== '') {
                    $actorSet[strtolower($t)] = $t;
                }
            }
        }
        $actors = array_values($actorSet);
        sort($actors, SORT_NATURAL | SORT_FLAG_CASE);
        return [
            'total' => count($all),
            'by_kind' => $byKind,
            'actors' => array_slice($actors, 0, 100),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function exportAll(PluginContext $context): array
    {
        return $this->readAll($context);
    }

    public function clearAll(PluginContext $context): void
    {
        $this->writeAll($context, []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readAll(PluginContext $context): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->saveGet($context, self::STORE_KEY)
                : $context->saveStore()->get(self::STORE_KEY);
            if (is_array($raw)) {
                $this->memory = array_values($raw);
                return $this->memory;
            }
        } catch (Throwable) {
            // In-memory fallback.
        }
        return $this->memory;
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function writeAll(PluginContext $context, array $entries): void
    {
        $this->memory = array_values($entries);
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, $this->memory);
            } else {
                $context->saveStore()->set(self::STORE_KEY, $this->memory);
            }
        } catch (Throwable) {
            // Ignore when no active save is loaded.
        }
    }
}
