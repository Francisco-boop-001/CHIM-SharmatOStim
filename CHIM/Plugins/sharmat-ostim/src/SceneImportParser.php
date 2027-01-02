<?php

/**
 * Parses uploaded OStim scene sources into normalized scene catalog records:
 *   1. sharmat-ostim-scenes-v1 bundle: {"format":"sharmat-ostim-scenes-v1","scenes":[...]}
 *   2. Generic scenes list: {"scenes":[...]}
 *   3. Raw OStim Standalone scene JSON (filename stem provides scene_id when omitted)
 *   4. Key-value prose map (scene_defaults.json format): {"SceneId": "{actor0} ..."}
 *   5. CSV: scene_id,description[,name,modpack,furniture]
 *   6. ZIP archives containing any mix of .json and .csv files
 */
declare(strict_types=1);

namespace SharmatOStim;

use RuntimeException;
use ZipArchive;

final class SceneImportParser
{
    public const BUNDLE_FORMAT = 'sharmat-ostim-scenes-v1';

    private const MAX_SINGLE_ENTRY_BYTES = 16777216;

    /**
     * @return list<array<string, mixed>>
     */
    public static function parseJsonPayload(string $rawJson, string $filenameHint = ''): array
    {
        $trimmed = ltrim($rawJson, "\xEF\xBB\xBF \t\r\n");
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid JSON payload.');
        }

        // Case 1 & 2: {"format": "sharmat-ostim-scenes-v1", "scenes": [...]} or {"scenes": [...]}
        if (isset($decoded['scenes']) && is_array($decoded['scenes'])) {
            $out = [];
            foreach ($decoded['scenes'] as $item) {
                if (is_array($item)) {
                    $norm = self::normalizeBundleItem($item);
                    if ($norm !== null) {
                        $out[] = $norm;
                    }
                }
            }
            return $out;
        }

        // Case 3: Top-level JSON list of scene objects
        if (array_is_list($decoded)) {
            $out = [];
            foreach ($decoded as $item) {
                if (is_array($item)) {
                    $norm = self::normalizeBundleItem($item);
                    if ($norm !== null) {
                        $out[] = $norm;
                    }
                }
            }
            return $out;
        }

        // Case 4: Raw OStim Standalone scene JSON object
        if (self::looksLikeRawOStimScene($decoded)) {
            $sceneId = trim((string) ($decoded['scene_id'] ?? ($decoded['id'] ?? '')));
            if ($sceneId === '' && $filenameHint !== '') {
                $sceneId = pathinfo($filenameHint, PATHINFO_FILENAME);
            }
            if ($sceneId === '') {
                $sceneId = trim((string) ($decoded['name'] ?? ''));
            }
            if ($sceneId === '') {
                return [];
            }
            return [SceneDescriptionSynthesizer::normalizeOStimJson($sceneId, $decoded)];
        }

        // Case 5: Key-value prose map {"SceneId": "{actor0} ..."} (scene_defaults.json format)
        $allStrings = $decoded !== [];
        foreach ($decoded as $k => $v) {
            if (!is_string($k) || !is_string($v)) {
                $allStrings = false;
                break;
            }
        }
        if ($allStrings) {
            $out = [];
            foreach ($decoded as $sceneId => $desc) {
                $id = trim((string) $sceneId);
                $text = trim((string) $desc);
                if ($id === '' || $text === '') {
                    continue;
                }
                $out[] = [
                    'scene_id' => self::cleanText($id, 160),
                    'name' => '',
                    'modpack' => '',
                    'furniture' => '',
                    'actor_count' => self::inferActorCountFromProse($text),
                    'actions' => [],
                    'tags' => [],
                    'actors' => [],
                    'description' => self::cleanText($text, 2000),
                    'source' => 'imported_map',
                ];
            }
            return $out;
        }

        return [];
    }

    /**
     * Parses CSV lines formatted as: scene_id,description[,name,modpack,furniture]
     *
     * @return list<array<string, mixed>>
     */
    public static function parseCsv(string $rawCsv): array
    {
        $clean = ltrim($rawCsv, "\xEF\xBB\xBF");
        if (trim($clean) === '') {
            return [];
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Could not open temporary CSV stream.');
        }
        fwrite($stream, $clean);
        rewind($stream);

        $out = [];
        $rowIndex = 0;
        $headerMap = null;

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rowIndex++;
            if ($row === [null] || count($row) < 2) {
                continue;
            }

            if ($rowIndex === 1) {
                $lowerFirst = strtolower(trim((string) ($row[0] ?? '')));
                if (in_array($lowerFirst, ['scene_id', 'sceneid', 'id', 'stage'], true)) {
                    $headerMap = [];
                    foreach ($row as $colIdx => $colName) {
                        $headerMap[strtolower(trim((string) $colName))] = $colIdx;
                    }
                    continue;
                }
            }

            if ($headerMap !== null) {
                $idCol = $headerMap['scene_id'] ?? $headerMap['sceneid'] ?? $headerMap['id'] ?? $headerMap['stage'] ?? 0;
                $descCol = $headerMap['description'] ?? $headerMap['desc'] ?? 1;
                $nameCol = $headerMap['name'] ?? null;
                $packCol = $headerMap['modpack'] ?? null;
                $furnCol = $headerMap['furniture'] ?? null;

                $sceneId = trim((string) ($row[$idCol] ?? ''));
                $desc = trim((string) ($row[$descCol] ?? ''));
                $name = $nameCol !== null ? trim((string) ($row[$nameCol] ?? '')) : '';
                $modpack = $packCol !== null ? trim((string) ($row[$packCol] ?? '')) : '';
                $furniture = $furnCol !== null ? trim((string) ($row[$furnCol] ?? '')) : '';
            } else {
                $sceneId = trim((string) ($row[0] ?? ''));
                $desc = trim((string) ($row[1] ?? ''));
                $name = trim((string) ($row[2] ?? ''));
                $modpack = trim((string) ($row[3] ?? ''));
                $furniture = trim((string) ($row[4] ?? ''));
            }

            if ($sceneId === '' || $desc === '') {
                continue;
            }

            $out[] = [
                'scene_id' => self::cleanText($sceneId, 160),
                'name' => self::cleanText($name, 160),
                'modpack' => self::cleanText($modpack, 120),
                'furniture' => self::cleanText($furniture, 64),
                'actor_count' => self::inferActorCountFromProse($desc),
                'actions' => [],
                'tags' => [],
                'actors' => [],
                'description' => self::cleanText($desc, 2000),
                'source' => 'imported_csv',
            ];
        }

        fclose($stream);
        return $out;
    }

    /**
     * Extracts and parses all .json and .csv scene files from a ZIP archive safely.
     *
     * @return list<array<string, mixed>>
     */
    public static function parseZipFile(string $zipPath, int $maxEntries = 10000, int $maxTotalBytes = 67108864): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is not available.');
        }

        $zip = new ZipArchive();
        $openStatus = $zip->open($zipPath);
        if ($openStatus !== true) {
            throw new RuntimeException('Could not open ZIP archive (code ' . $openStatus . ').');
        }

        $records = [];
        $totalRead = 0;

        try {
            $count = min($zip->numFiles, $maxEntries);
            for ($i = 0; $i < $count; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    continue;
                }
                $entryName = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                if ($entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }
                if (str_contains($entryName, '__MACOSX/') || str_starts_with(basename($entryName), '.')) {
                    continue;
                }

                $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                if ($ext !== 'json' && $ext !== 'csv') {
                    continue;
                }

                $size = (int) ($stat['size'] ?? 0);
                if ($size <= 0 || $size > self::MAX_SINGLE_ENTRY_BYTES) {
                    continue;
                }
                if ($totalRead + $size > $maxTotalBytes) {
                    throw new RuntimeException('Archive exceeds maximum uncompressed size limit.');
                }

                $contents = $zip->getFromIndex($i);
                if (!is_string($contents)) {
                    continue;
                }
                $totalRead += strlen($contents);

                if ($ext === 'json') {
                    $parsed = self::parseJsonPayload($contents, basename($entryName));
                } else {
                    $parsed = self::parseCsv($contents);
                }

                foreach ($parsed as $rec) {
                    $records[] = $rec;
                }
            }
        } finally {
            $zip->close();
        }

        return $records;
    }

    /**
     * Normalizes an item from a bundle/API array (accepts either normalized records or raw OStim JSON).
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public static function normalizeBundleItem(array $item): ?array
    {
        if (isset($item['scene_id']) && is_string($item['scene_id']) && trim($item['scene_id']) !== '') {
            $sceneId = self::cleanText($item['scene_id'], 160);
            $source = is_string($item['source'] ?? null) ? strtolower(trim($item['source'])) : 'imported_ostim';
            if (!in_array($source, ['custom', 'imported_map', 'imported_ostim', 'imported_csv', 'merged', 'llm_generated'], true)) {
                $source = 'imported_ostim';
            }

            $actions = is_array($item['actions'] ?? null) ? array_values($item['actions']) : (is_array($item['actions_json'] ?? null) ? array_values($item['actions_json']) : []);
            $tags = is_array($item['tags'] ?? null) ? array_values($item['tags']) : (is_array($item['tags_json'] ?? null) ? array_values($item['tags_json']) : []);
            $actors = is_array($item['actors'] ?? null) ? array_values($item['actors']) : (is_array($item['actors_json'] ?? null) ? array_values($item['actors_json']) : []);

            $record = [
                'scene_id' => $sceneId,
                'name' => self::cleanText((string) ($item['name'] ?? ''), 160),
                'modpack' => self::cleanText((string) ($item['modpack'] ?? ''), 120),
                'furniture' => strtolower((string) ($item['furniture'] ?? '')) === 'none' ? '' : self::cleanText((string) ($item['furniture'] ?? ''), 64),
                'actor_count' => isset($item['actor_count']) && is_numeric($item['actor_count']) ? max(0, min(10, (int) $item['actor_count'])) : count($actors),
                'actions' => array_slice($actions, 0, 16),
                'tags' => array_slice($tags, 0, 32),
                'actors' => array_slice($actors, 0, 10),
                'description' => self::cleanText((string) ($item['description'] ?? ''), 2000),
                'source' => $source,
            ];

            if ($record['description'] === '') {
                $record['description'] = SceneDescriptionSynthesizer::synthesize($record);
            }
            if ($record['actor_count'] === 0 && $record['description'] !== '') {
                $record['actor_count'] = self::inferActorCountFromProse($record['description']);
            }

            return $record;
        }

        if (self::looksLikeRawOStimScene($item)) {
            $id = trim((string) ($item['id'] ?? ($item['name'] ?? '')));
            if ($id !== '') {
                return SceneDescriptionSynthesizer::normalizeOStimJson($id, $item);
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private static function looksLikeRawOStimScene(array $decoded): bool
    {
        return isset($decoded['actors']) && is_array($decoded['actors'])
            || isset($decoded['speeds']) && is_array($decoded['speeds'])
            || isset($decoded['navigations']) && is_array($decoded['navigations']);
    }

    private static function inferActorCountFromProse(string $text): int
    {
        if (preg_match_all('/\{actor(\d+)\}/i', $text, $matches) > 0) {
            $maxIdx = max(array_map('intval', $matches[1]));
            return min(10, $maxIdx + 1);
        }
        return 0;
    }

    private static function cleanText(string $value, int $maxBytes): string
    {
        $trimmed = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        return strlen($trimmed) <= $maxBytes ? $trimmed : mb_strcut($trimmed, 0, $maxBytes, 'UTF-8');
    }
}
