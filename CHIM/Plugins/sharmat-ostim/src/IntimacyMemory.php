<?php

/**
 * Save-timeline lived intimate history and post-scene afterglow memory.
 *
 * Stored in saveStore() under "intimacy_memory". Cleared ONLY on playthrough.started —
 * NEVER on save.loaded — so NPCs remember their shared history, favorite acts, recent
 * refusals, and post-scene afterglow across save reloads.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class IntimacyMemory
{
    public const STORE_KEY = 'intimacy_memory';

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordSceneStarted(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $sceneId = trim((string) ($payload['scene_id'] ?? ''));
        $sceneName = trim((string) ($payload['scene_name'] ?? ''));
        $tags = trim((string) ($payload['act_summary'] ?? ($payload['tags'] ?? '')));

        $all = $this->readAll($context);
        foreach (self::extractActors($event, $payload) as [$cid, $name]) {
            $key = strtolower($name);
            $rec = $all[$key] ?? self::blank($cid, $name);
            if ($cid > 0) {
                $rec['character_id'] = $cid;
            }
            $rec['name'] = $name;
            $rec['scene_count'] = (int) ($rec['scene_count'] ?? 0) + 1;
            if ((int) ($rec['first_scene_at'] ?? 0) === 0) {
                $rec['first_scene_at'] = $now;
            }
            $rec['last_scene_at'] = $now;
            $rec['last_scene_id'] = $sceneId;
            $rec['last_scene_name'] = $sceneName !== '' ? $sceneName : $sceneId;
            $rec['last_scene_tags'] = $tags;
            $rec['act_counts'] = self::incrementTags($rec['act_counts'] ?? [], $tags);
            $all[$key] = $rec;
        }
        $this->writeAll($context, $all);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordSceneChanged(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $sceneId = trim((string) ($payload['scene_id'] ?? ''));
        $sceneName = trim((string) ($payload['scene_name'] ?? ''));
        $tags = trim((string) ($payload['tags'] ?? ($payload['act_summary'] ?? '')));

        $all = $this->readAll($context);
        foreach (self::extractActors($event, $payload) as [$cid, $name]) {
            $key = strtolower($name);
            $rec = $all[$key] ?? self::blank($cid, $name);
            if ($cid > 0) {
                $rec['character_id'] = $cid;
            }
            $rec['name'] = $name;
            $rec['last_scene_at'] = $now;
            if ($sceneId !== '') {
                $rec['last_scene_id'] = $sceneId;
            }
            if ($sceneName !== '') {
                $rec['last_scene_name'] = $sceneName;
            }
            if ($tags !== '') {
                $rec['last_scene_tags'] = $tags;
                $rec['act_counts'] = self::incrementTags($rec['act_counts'] ?? [], $tags);
            }
            $all[$key] = $rec;
        }
        $this->writeAll($context, $all);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordOrgasm(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $present = is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [];
        $all = $this->readAll($context);

        foreach ($present as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $role = strtolower((string) ($entry['role'] ?? ''));
            if ($role !== '' && $role !== 'actor') {
                continue;
            }
            $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            if ($name === '') {
                continue;
            }
            $cid = is_int($entry['character_id'] ?? null) ? $entry['character_id'] : 0;
            $key = strtolower($name);
            $rec = $all[$key] ?? self::blank($cid, $name);
            if ($cid > 0) {
                $rec['character_id'] = $cid;
            }
            $rec['name'] = $name;
            $rec['climax_count'] = (int) ($rec['climax_count'] ?? 0) + 1;
            $rec['last_climax_at'] = $now;
            $all[$key] = $rec;
        }
        $this->writeAll($context, $all);
    }

    /**
     * Records an optional OCum Ascended fluid/finish event on affected actor memories.
     *
     * @param array<string, mixed> $event
     */
    public function recordOCum(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $area = trim((string) ($payload['area'] ?? ''));
        $orgName = trim((string) ($payload['orgasmer_name'] ?? ''));
        $actors = self::extractActors($event, $payload);
        if ($actors === [] && $orgName !== '') {
            $actors = [[0, $orgName]];
        }
        $all = $this->readAll($context);
        foreach ($actors as [$cid, $name]) {
            $key = strtolower($name);
            $rec = $all[$key] ?? self::blank($cid, $name);
            if ($cid > 0) {
                $rec['character_id'] = $cid;
            }
            $rec['name'] = $name;
            $rec['last_ocum_at'] = $now;
            $rec['last_ocum_area'] = $area;
            $rec['last_ocum_actor'] = $orgName;
            $all[$key] = $rec;
        }
        $this->writeAll($context, $all);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordSceneEnded(PluginContext $context, array $event, string $summary = '', int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $sceneId = trim((string) ($payload['scene_id'] ?? ''));
        $sceneName = trim((string) ($payload['scene_name'] ?? ''));

        $all = $this->readAll($context);
        foreach (self::extractActors($event, $payload) as [$cid, $name]) {
            $key = strtolower($name);
            $rec = $all[$key] ?? self::blank($cid, $name);
            if ($cid > 0) {
                $rec['character_id'] = $cid;
            }
            $rec['name'] = $name;
            $rec['last_scene_ended_at'] = $now;
            if ($sceneId !== '') {
                $rec['last_scene_id'] = $sceneId;
            }
            if ($sceneName !== '') {
                $rec['last_scene_name'] = $sceneName;
            }
            if ($summary !== '') {
                $rec['last_scene_summary'] = strlen($summary) <= 280 ? $summary : mb_strcut($summary, 0, 280, 'UTF-8');
            }
            $all[$key] = $rec;
        }
        $this->writeAll($context, $all);
    }

    public function recordRefusal(PluginContext $context, int $characterId, string $name, string $reason, int $nowUnix = 0): void
    {
        $name = trim($name);
        if ($name === '' && $characterId <= 0) {
            return;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $key = $name !== '' ? strtolower($name) : 'id_' . $characterId;
        $all = $this->readAll($context);
        $rec = $all[$key] ?? self::blank($characterId, $name !== '' ? $name : $key);
        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $rec['last_refusal_at'] = $now;
        $rec['last_refusal_reason'] = strlen(trim($reason)) <= 160 ? trim($reason) : mb_strcut(trim($reason), 0, 160, 'UTF-8');
        $all[$key] = $rec;
        $this->writeAll($context, $all);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForActor(PluginContext $context, ?int $characterId, ?string $name): ?array
    {
        $all = $this->readAll($context);
        $needle = $name !== null ? strtolower(trim($name)) : '';
        if ($needle !== '' && isset($all[$needle]) && is_array($all[$needle])) {
            return $all[$needle];
        }
        if ($characterId !== null && $characterId > 0) {
            foreach ($all as $rec) {
                if (is_array($rec) && (int) ($rec['character_id'] ?? 0) === $characterId) {
                    return $rec;
                }
            }
        }
        return null;
    }

    public static function isInAfterglow(?array $record, int $windowSeconds, int $nowUnix = 0): bool
    {
        if ($record === null || $windowSeconds <= 0) {
            return false;
        }
        $ended = (int) ($record['last_scene_ended_at'] ?? 0);
        if ($ended <= 0) {
            return false;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        return ($now - $ended) >= 0 && ($now - $ended) <= $windowSeconds;
    }

    /**
     * @return list<string> Top 3 recurring act/tag tokens from shared history.
     */
    public static function favoriteActs(?array $record): array
    {
        if ($record === null || !is_array($record['act_counts'] ?? null)) {
            return [];
        }
        $counts = $record['act_counts'];
        arsort($counts);
        return array_slice(array_map('strval', array_keys($counts)), 0, 3);
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memory = [];
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, []);
            } else {
                $context->saveStore()->set(self::STORE_KEY, []);
            }
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(int $characterId, string $name): array
    {
        return [
            'character_id' => $characterId,
            'name' => $name,
            'scene_count' => 0,
            'first_scene_at' => 0,
            'last_scene_at' => 0,
            'last_scene_ended_at' => 0,
            'last_scene_id' => '',
            'last_scene_name' => '',
            'last_scene_summary' => '',
            'last_scene_tags' => '',
            'climax_count' => 0,
            'last_climax_at' => 0,
            'last_ocum_at' => 0,
            'last_ocum_area' => '',
            'last_ocum_actor' => '',
            'act_counts' => [],
            'last_refusal_at' => 0,
            'last_refusal_reason' => '',
        ];
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     * @return list<array{0: int, 1: string}>
     */
    private static function extractActors(array $event, array $payload): array
    {
        $out = [];
        $seen = [];
        $present = is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [];
        foreach ($present as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            if ($name === '') {
                continue;
            }
            $cid = is_int($entry['character_id'] ?? null) ? $entry['character_id'] : 0;
            $key = strtolower($name);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = [$cid, $name];
            }
        }
        foreach (SceneStateTracker::parseCsvOrArray($payload['participants'] ?? null) as $name) {
            $key = strtolower($name);
            if ($name !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = [0, $name];
            }
        }
        return $out;
    }

    /**
     * @param mixed $existing
     * @return array<string, int>
     */
    private static function incrementTags(mixed $existing, string $csv): array
    {
        $counts = is_array($existing) ? $existing : [];
        if (trim($csv) === '') {
            return $counts;
        }
        foreach (explode(',', $csv) as $part) {
            $tag = strtolower(trim($part));
            if ($tag === '' || strlen($tag) > 32) {
                continue;
            }
            $counts[$tag] = (int) ($counts[$tag] ?? 0) + 1;
        }
        if (count($counts) > 25) {
            arsort($counts);
            $counts = array_slice($counts, 0, 25, true);
        }
        return $counts;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readAll(PluginContext $context): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->saveGet($context, self::STORE_KEY, [])
                : $context->saveStore()->get(self::STORE_KEY, []);
            return is_array($raw) ? $raw : [];
        } catch (Throwable) {
            return $this->memory;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $data
     */
    private function writeAll(PluginContext $context, array $data): void
    {
        $this->memory = $data;
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, $data);
            } else {
                $context->saveStore()->set(self::STORE_KEY, $data);
            }
        } catch (Throwable) {
            // No active save yet.
        }
    }
}
