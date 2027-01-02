<?php

/**
 * Tracks active OStim Standalone scenes and orgasm-turn cooldowns in saveStore().
 *
 * Matching works by both CHIM character_id and lowercased actor display name so scene
 * state stays consistent even when raw game.event.received payloads omit character_id.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class SceneStateTracker
{
    public const ACTIVE_SCENES_KEY = 'active_scenes';
    public const ORGASM_TIMESTAMPS_KEY = 'orgasm_turn_timestamps';
    public const SCENE_TURN_TIMESTAMPS_KEY = 'scene_turn_timestamps';
    public const MID_BEAT_TIMESTAMPS_KEY = 'mid_beat_turn_timestamps';
    public const SCENE_END_TIMESTAMPS_KEY = 'scene_end_timestamps';

    /** @var array<string, int> */
    private array $memoryMidBeatTimes = [];

    /** @var array<string, int> */
    private array $memorySceneEndTimes = [];

    /** @var array<string, array<string, mixed>> Fallback in-memory mirror when no save is loaded in tests. */
    private array $memoryScenes = [];

    /** @var array<string, int> Fallback in-memory orgasm timestamps when no save is loaded in tests. */
    private array $memoryOrgasmTimes = [];

    /** @var array<string, int> Fallback in-memory scene-change turn timestamps when no save is loaded in tests. */
    private array $memorySceneTurnTimes = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Records or refreshes an active OStim thread when scene_started arrives.
     *
     * @param array<string, mixed> $event Raw game event decoded from JSON.
     */
    public function recordSceneStarted(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $threadKey = (string) (int) ($payload['thread_id'] ?? 0);
        [$ids, $names, $orderedNames] = self::extractParticipants($event, $payload);

        $scenes = $this->readScenes($context);
        $scenes[$threadKey] = [
            'thread_id' => (int) ($payload['thread_id'] ?? 0),
            'actor_ids' => $ids,
            'actor_names' => $names,
            'ordered_actor_names' => $orderedNames,
            'scene_id' => self::cleanString($payload['scene_id'] ?? '', 128),
            'scene_name' => self::cleanString($payload['scene_name'] ?? '', 128),
            'tags' => self::cleanString($payload['act_summary'] ?? ($payload['tags'] ?? ''), 200),
            'mouth_busy_names' => self::extractLowerList($payload['mouth_busy_names'] ?? []),
            'hotkey_started' => !empty($payload['hotkey_started']),
            'npc_only' => !empty($payload['npc_only']),
            'excitement_avg' => isset($payload['excitement_avg']) ? max(0, min(100, (int) $payload['excitement_avg'])) : 0,
            'last_pulse_at' => 0,
            'updated_at' => $nowUnix > 0 ? $nowUnix : time(),
        ];
        $this->writeScenes($context, $scenes);
        $this->clearSceneEndedAt($context, (int) ($payload['thread_id'] ?? 0));
    }

    /**
     * Updates an active OStim thread when scene_changed arrives.
     *
     * @param array<string, mixed> $event Raw game event decoded from JSON.
     */
    public function recordSceneChanged(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $threadKey = (string) (int) ($payload['thread_id'] ?? 0);
        [$ids, $names, $orderedNames] = self::extractParticipants($event, $payload);

        $scenes = $this->readScenes($context);
        $existing = $scenes[$threadKey] ?? [
            'thread_id' => (int) ($payload['thread_id'] ?? 0),
            'actor_ids' => [],
            'actor_names' => [],
            'ordered_actor_names' => [],
            'scene_id' => '',
            'scene_name' => '',
            'tags' => '',
            'mouth_busy_names' => [],
            'updated_at' => 0,
        ];

        if ($ids !== []) {
            $existing['actor_ids'] = $ids;
        }
        if ($names !== []) {
            $existing['actor_names'] = $names;
        }
        if ($orderedNames !== []) {
            $existing['ordered_actor_names'] = $orderedNames;
        }
        if (isset($payload['scene_id']) && is_string($payload['scene_id'])) {
            $existing['scene_id'] = self::cleanString($payload['scene_id'], 128);
        }
        if (isset($payload['scene_name']) && is_string($payload['scene_name'])) {
            $existing['scene_name'] = self::cleanString($payload['scene_name'], 128);
        }
        if (isset($payload['tags']) && is_string($payload['tags'])) {
            $existing['tags'] = self::cleanString($payload['tags'], 200);
        }
        if (array_key_exists('mouth_busy_names', $payload)) {
            $existing['mouth_busy_names'] = self::extractLowerList($payload['mouth_busy_names']);
        }
        if (array_key_exists('npc_only', $payload)) {
            $existing['npc_only'] = !empty($payload['npc_only']);
        }
        if (isset($payload['excitement_avg']) && is_numeric($payload['excitement_avg'])) {
            $existing['excitement_avg'] = max(0, min(100, (int) $payload['excitement_avg']));
        }
        $existing['updated_at'] = $nowUnix > 0 ? $nowUnix : time();

        $scenes[$threadKey] = $existing;
        $this->writeScenes($context, $scenes);
    }

    /**
     * Removes an OStim thread when scene_ended arrives.
     *
     * @param array<string, mixed> $event Raw game event decoded from JSON.
     */
    public function recordSceneEnded(PluginContext $context, array $event): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $threadKey = (string) (int) ($payload['thread_id'] ?? 0);

        $scenes = $this->readScenes($context);
        unset($scenes[$threadKey]);
        $this->writeScenes($context, $scenes);
    }

    /**
     * Clears all tracked active scenes and orgasm/scene-turn cooldowns (save.loaded / playthrough.started).
     */
    public function clearAll(PluginContext $context): void
    {
        $this->memoryScenes = [];
        $this->memoryOrgasmTimes = [];
        $this->memorySceneTurnTimes = [];
        $this->memoryMidBeatTimes = [];
        $this->memorySceneEndTimes = [];
        try {
            $this->saveSet($context, self::ACTIVE_SCENES_KEY, []);
            $this->saveSet($context, self::ORGASM_TIMESTAMPS_KEY, []);
            $this->saveSet($context, self::SCENE_TURN_TIMESTAMPS_KEY, []);
            $this->saveSet($context, self::MID_BEAT_TIMESTAMPS_KEY, []);
            $this->saveSet($context, self::SCENE_END_TIMESTAMPS_KEY, []);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * Updates an active scene's live excitement telemetry from scene_pulse.
     *
     * @param array<string, mixed> $event
     */
    public function recordScenePulse(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $threadKey = (string) (int) ($payload['thread_id'] ?? 0);
        $scenes = $this->readScenes($context);
        if (!isset($scenes[$threadKey]) || !is_array($scenes[$threadKey])) {
            return;
        }
        if (isset($payload['excitement_avg']) && is_numeric($payload['excitement_avg'])) {
            $scenes[$threadKey]['excitement_avg'] = max(0, min(100, (int) $payload['excitement_avg']));
        }
        if (array_key_exists('npc_only', $payload)) {
            $scenes[$threadKey]['npc_only'] = !empty($payload['npc_only']);
        }
        if (array_key_exists('mouth_busy_names', $payload)) {
            $scenes[$threadKey]['mouth_busy_names'] = self::extractLowerList($payload['mouth_busy_names']);
        }
        $scenes[$threadKey]['last_pulse_at'] = $nowUnix > 0 ? $nowUnix : time();
        $this->writeScenes($context, $scenes);
    }

    public function markConsented(PluginContext $context, int $threadId): void
    {
        $threadKey = (string) $threadId;
        $scenes = $this->readScenes($context);
        if (isset($scenes[$threadKey]) && is_array($scenes[$threadKey])) {
            $scenes[$threadKey]['hotkey_started'] = false;
            $this->writeScenes($context, $scenes);
        }
    }

    public function canTriggerMidSceneBeat(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($cooldownSeconds <= 0) {
            return true;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->memoryMidBeatTimes;
        try {
            $stored = $this->saveGet($context, self::MID_BEAT_TIMESTAMPS_KEY);
            if (is_array($stored)) {
                $times = $stored;
            }
        } catch (Throwable) {
            // fallback
        }
        $last = (int) ($times[(string) $characterId] ?? 0);
        return ($now - $last) >= $cooldownSeconds;
    }

    public function markMidSceneBeat(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->memoryMidBeatTimes;
        try {
            $stored = $this->saveGet($context, self::MID_BEAT_TIMESTAMPS_KEY);
            if (is_array($stored)) {
                $times = $stored;
            }
        } catch (Throwable) {
            // fallback
        }
        $times[(string) $characterId] = $now;
        $this->memoryMidBeatTimes = $times;
        try {
            $this->saveSet($context, self::MID_BEAT_TIMESTAMPS_KEY, $times);
        } catch (Throwable) {
            // ignore
        }
    }

    /**
     * Attaches the latest OCum event to the matching active thread (defaults to thread 0).
     *
     * @param array<string, mixed> $event
     */
    public function recordOCum(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $threadKey = (string) (int) ($payload['thread_id'] ?? 0);
        $scenes = $this->readScenes($context);
        if (!isset($scenes[$threadKey]) || !is_array($scenes[$threadKey])) {
            return;
        }
        $scenes[$threadKey]['last_ocum'] = [
            'kind' => self::cleanString($payload['kind'] ?? 'applied', 24),
            'area' => self::cleanString($payload['area'] ?? '', 48),
            'orgasmer_name' => self::cleanString($payload['orgasmer_name'] ?? '', 80),
            'target_name' => self::cleanString($payload['target_name'] ?? '', 80),
            'amount_ml' => isset($payload['amount_ml']) && is_numeric($payload['amount_ml']) ? (float) $payload['amount_ml'] : 0.0,
            'at' => $nowUnix > 0 ? $nowUnix : time(),
        ];
        $this->writeScenes($context, $scenes);
    }

    /**
     * Returns true when a proactive scene_changed reaction turn is off cooldown for the given thread/actor.
     */
    public function canTriggerSceneTurn(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($cooldownSeconds <= 0) {
            return true;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readSceneTurnTimes($context);
        $last = $times[(string) $characterId] ?? 0;
        return ($now - $last) >= $cooldownSeconds;
    }

    public function markSceneTurn(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readSceneTurnTimes($context);
        $times[(string) $characterId] = $now;
        $this->writeSceneTurnTimes($context, $times);
    }

    /**
     * Returns the active scene record containing the given actor, or null when not in a scene.
     *
     * @return array<string, mixed>|null
     */
    public function findSceneForActor(PluginContext $context, ?int $characterId, ?string $actorName): ?array
    {
        $scenes = $this->readScenes($context);
        $needleName = $actorName !== null ? strtolower(trim($actorName)) : '';

        foreach ($scenes as $scene) {
            if (!is_array($scene)) {
                continue;
            }
            if ($characterId !== null && $characterId > 0) {
                $ids = is_array($scene['actor_ids'] ?? null) ? $scene['actor_ids'] : [];
                if (in_array($characterId, $ids, true)) {
                    return $scene;
                }
            }
            if ($needleName !== '') {
                $names = is_array($scene['actor_names'] ?? null) ? $scene['actor_names'] : [];
                if (in_array($needleName, $names, true)) {
                    return $scene;
                }
            }
        }

        return null;
    }

    /**
     * Convenience check for whether an actor is currently in any tracked OStim scene.
     */
    public function isActorInScene(PluginContext $context, ?int $characterId, ?string $actorName): bool
    {
        return $this->findSceneForActor($context, $characterId, $actorName) !== null;
    }

    /**
     * Returns true when an orgasm dialogue turn is off cooldown for the given actor.
     */
    public function canTriggerOrgasmTurn(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($cooldownSeconds <= 0) {
            return true;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readOrgasmTimes($context);
        $last = $times[(string) $characterId] ?? 0;
        return ($now - $last) >= $cooldownSeconds;
    }

    /**
     * Records that an orgasm dialogue turn was just accepted for the given actor.
     */
    public function markOrgasmTurn(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readOrgasmTimes($context);
        $times[(string) $characterId] = $now;
        $this->writeOrgasmTimes($context, $times);
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     * @return array{0: list<int>, 1: list<string>, 2: list<string>}
     */
    private static function extractParticipants(array $event, array $payload): array
    {
        $ids = [];
        $names = [];
        $orderedFromPayload = [];
        $orderedFromPresent = [];

        $present = is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [];
        foreach ($present as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (is_int($entry['character_id'] ?? null) && $entry['character_id'] > 0) {
                $id = $entry['character_id'];
                if (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            if (is_string($entry['name'] ?? null)) {
                $trimmed = trim($entry['name']);
                $lower = strtolower($trimmed);
                if ($lower !== '') {
                    if (!in_array($lower, $names, true)) {
                        $names[] = $lower;
                    }
                    $orderedFromPresent[] = $trimmed;
                }
            }
        }

        if (is_array($payload['participants'] ?? null)) {
            foreach ($payload['participants'] as $p) {
                if (is_string($p)) {
                    $trimmed = trim($p);
                    $lower = strtolower($trimmed);
                    if ($lower !== '') {
                        if (!in_array($lower, $names, true)) {
                            $names[] = $lower;
                        }
                        $orderedFromPayload[] = $trimmed;
                    }
                }
            }
        } elseif (is_string($payload['participants'] ?? null) && trim($payload['participants']) !== '') {
            foreach (explode(',', $payload['participants']) as $part) {
                $trimmed = trim($part);
                $lower = strtolower($trimmed);
                if ($lower !== '') {
                    if (!in_array($lower, $names, true)) {
                        $names[] = $lower;
                    }
                    $orderedFromPayload[] = $trimmed;
                }
            }
        }

        // Preserve OStim's exact slot ordering from payload['participants'] when present.
        $orderedNames = $orderedFromPayload !== [] ? $orderedFromPayload : $orderedFromPresent;

        return [$ids, $names, $orderedNames];
    }

    /**
     * Returns true when a duplicate scene_ended event for this thread arrived inside the dedup window.
     */
    public function shouldSkipDuplicateSceneEnd(PluginContext $context, int $threadId, int $nowUnix = 0, int $windowSec = 5): bool
    {
        if ($windowSec <= 0) {
            return false;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readSceneEndTimes($context);
        $last = (int) ($times[(string) $threadId] ?? 0);
        return $last > 0 && ($now - $last) >= 0 && ($now - $last) < $windowSec;
    }

    public function markSceneEndedAt(PluginContext $context, int $threadId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readSceneEndTimes($context);
        $times[(string) $threadId] = $now;
        $this->writeSceneEndTimes($context, $times);
    }

    private function clearSceneEndedAt(PluginContext $context, int $threadId): void
    {
        $times = $this->readSceneEndTimes($context);
        $key = (string) $threadId;
        if (!array_key_exists($key, $times)) {
            return;
        }
        unset($times[$key]);
        $this->writeSceneEndTimes($context, $times);
    }

    /**
     * Parses a CSV string or list of strings into trimmed, non-empty, unique display names.
     *
     * @return list<string>
     */
    public static function parseCsvOrArray(mixed $raw): array
    {
        $out = [];
        $seen = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_string($item)) {
                    $trimmed = trim($item);
                    $lower = strtolower($trimmed);
                    if ($trimmed !== '' && !isset($seen[$lower])) {
                        $seen[$lower] = true;
                        $out[] = $trimmed;
                    }
                }
            }
        } elseif (is_string($raw) && trim($raw) !== '') {
            foreach (explode(',', $raw) as $part) {
                $trimmed = trim($part);
                $lower = strtolower($trimmed);
                if ($trimmed !== '' && !isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $out[] = $trimmed;
                }
            }
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    public static function extractLowerList(mixed $raw): array
    {
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_string($item)) {
                    $lower = strtolower(trim($item));
                    if ($lower !== '' && !in_array($lower, $out, true)) {
                        $out[] = $lower;
                    }
                }
            }
        } elseif (is_string($raw) && trim($raw) !== '') {
            foreach (explode(',', $raw) as $part) {
                $lower = strtolower(trim($part));
                if ($lower !== '' && !in_array($lower, $out, true)) {
                    $out[] = $lower;
                }
            }
        }
        return $out;
    }

    private static function cleanString(mixed $value, int $maxBytes): string
    {
        if (!is_string($value)) {
            return '';
        }
        $trimmed = trim($value);
        return strlen($trimmed) <= $maxBytes ? $trimmed : mb_strcut($trimmed, 0, $maxBytes, 'UTF-8');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readScenes(PluginContext $context): array
    {
        try {
            $value = $this->saveGet($context, self::ACTIVE_SCENES_KEY, []);
            return is_array($value) ? $value : [];
        } catch (Throwable) {
            return $this->memoryScenes;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $scenes
     */
    private function writeScenes(PluginContext $context, array $scenes): void
    {
        $this->memoryScenes = $scenes;
        try {
            $this->saveSet($context, self::ACTIVE_SCENES_KEY, $scenes);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, int>
     */
    private function readOrgasmTimes(PluginContext $context): array
    {
        try {
            $value = $this->saveGet($context, self::ORGASM_TIMESTAMPS_KEY, []);
            if (!is_array($value)) {
                return [];
            }
            $out = [];
            foreach ($value as $k => $v) {
                if (is_numeric($v)) {
                    $out[(string) $k] = (int) $v;
                }
            }
            return $out;
        } catch (Throwable) {
            return $this->memoryOrgasmTimes;
        }
    }

    /**
     * @param array<string, int> $times
     */
    private function writeOrgasmTimes(PluginContext $context, array $times): void
    {
        $this->memoryOrgasmTimes = $times;
        try {
            $this->saveSet($context, self::ORGASM_TIMESTAMPS_KEY, $times);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, int>
     */
    private function readSceneTurnTimes(PluginContext $context): array
    {
        try {
            $value = $this->saveGet($context, self::SCENE_TURN_TIMESTAMPS_KEY, []);
            if (!is_array($value)) {
                return [];
            }
            $out = [];
            foreach ($value as $k => $v) {
                if (is_numeric($v)) {
                    $out[(string) $k] = (int) $v;
                }
            }
            return $out;
        } catch (Throwable) {
            return $this->memorySceneTurnTimes;
        }
    }

    /**
     * @param array<string, int> $times
     */
    private function writeSceneTurnTimes(PluginContext $context, array $times): void
    {
        $this->memorySceneTurnTimes = $times;
        try {
            $this->saveSet($context, self::SCENE_TURN_TIMESTAMPS_KEY, $times);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, int>
     */
    private function readSceneEndTimes(PluginContext $context): array
    {
        try {
            $value = $this->saveGet($context, self::SCENE_END_TIMESTAMPS_KEY, []);
            if (!is_array($value)) {
                return [];
            }
            $out = [];
            foreach ($value as $k => $v) {
                if (is_numeric($v)) {
                    $out[(string) $k] = (int) $v;
                }
            }
            return $out;
        } catch (Throwable) {
            return $this->memorySceneEndTimes;
        }
    }

    /**
     * @param array<string, int> $times
     */
    private function writeSceneEndTimes(PluginContext $context, array $times): void
    {
        $this->memorySceneEndTimes = $times;
        try {
            $this->saveSet($context, self::SCENE_END_TIMESTAMPS_KEY, $times);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    private function saveGet(PluginContext $context, string $key, mixed $default = null): mixed
    {
        return $this->cache !== null
            ? $this->cache->saveGet($context, $key, $default)
            : $context->saveStore()->get($key, $default);
    }

    private function saveSet(PluginContext $context, string $key, mixed $value): void
    {
        if ($this->cache !== null) {
            $this->cache->saveSet($context, $key, $value);
        } else {
            $context->saveStore()->set($key, $value);
        }
    }
}
