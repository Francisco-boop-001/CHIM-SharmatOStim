<?php

/**
 * Save-persistent session warm-up arousal curve & undressed state tracker (v0.8.0).
 *
 * Tracks per-NPC rolling arousal (0..100) that rises during warm conversation, flirting,
 * affection, massage, undressing, nudity exposure, and active scenes, decays gently over
 * in-game hours (using SkoomaTracker::GAMETS_PER_HOUR with save-rollback protection),
 * drops on refusal, and cools down after climax.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class ArousalTracker
{
    public const STORE_KEY = 'arousal_state';
    public const DEFAULT_DECAY_PER_HOUR = 15.0;
    public const DIALOGUE_GAIN_COOLDOWN_SEC = 45;
    public const NAKED_GAIN_COOLDOWN_SEC = 120;

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Reads the current (decayed) arousal and undressed state for one actor.
     *
     * @return array{character_id: int, name: string, arousal: int, raw_arousal: int, is_undressed: bool, last_gamets: int, last_gain_at: int, last_dialogue_gain_at: int, last_naked_gain_at: int, updated_at: int}
     */
    public function getState(
        PluginContext $context,
        ?int $characterId,
        ?string $name,
        int $gamets = 0,
        float $decayPerHour = self::DEFAULT_DECAY_PER_HOUR,
    ): array {
        $all = $this->readAll($context);
        $key = self::findKey($all, $characterId, $name);
        $rec = ($key !== null && is_array($all[$key] ?? null))
            ? $all[$key]
            : self::blank($characterId ?? 0, trim((string) ($name ?? '')));

        $raw = max(0, min(100, (int) ($rec['arousal'] ?? 0)));
        $lastGamets = (int) ($rec['last_gamets'] ?? 0);
        $effective = self::applyDecay($raw, $lastGamets, $gamets, max(0.0, $decayPerHour));

        return [
            'character_id' => (int) ($rec['character_id'] ?? ($characterId ?? 0)),
            'name' => (string) ($rec['name'] ?? trim((string) ($name ?? ''))),
            'arousal' => $effective,
            'raw_arousal' => $raw,
            'is_undressed' => (bool) ($rec['is_undressed'] ?? false),
            'last_gamets' => $lastGamets,
            'last_gain_at' => (int) ($rec['last_gain_at'] ?? 0),
            'last_dialogue_gain_at' => (int) ($rec['last_dialogue_gain_at'] ?? 0),
            'last_naked_gain_at' => (int) ($rec['last_naked_gain_at'] ?? 0),
            'updated_at' => (int) ($rec['updated_at'] ?? 0),
        ];
    }

    /**
     * Adds (or subtracts) arousal after decaying from the last recorded game clock.
     * Supports optional real-time cooldown gating for rateLimited keys ("dialogue", "naked").
     *
     * @return array<string, mixed>
     */
    public function addGain(
        PluginContext $context,
        int $characterId,
        string $name,
        int $delta,
        int $gamets = 0,
        int $nowUnix = 0,
        float $decayPerHour = self::DEFAULT_DECAY_PER_HOUR,
        string $rateLimitKey = '',
        int $cooldownSec = 0,
    ): array {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return self::blank(0, '');
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }

        if ($rateLimitKey !== '' && $cooldownSec > 0) {
            $tsField = 'last_' . $rateLimitKey . '_gain_at';
            $lastTs = (int) ($rec[$tsField] ?? 0);
            if ($lastTs > 0 && ($now - $lastTs) >= 0 && ($now - $lastTs) < $cooldownSec) {
                return $rec;
            }
            $rec[$tsField] = $now;
        }

        $raw = max(0, min(100, (int) ($rec['arousal'] ?? 0)));
        $decayed = self::applyDecay($raw, (int) ($rec['last_gamets'] ?? 0), $gamets, max(0.0, $decayPerHour));
        $next = max(0, min(100, $decayed + $delta));

        $rec['arousal'] = $next;
        if ($delta > 0) {
            $rec['last_gain_at'] = $now;
        }
        if ($gamets > 0) {
            $rec['last_gamets'] = $gamets;
        }
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
        return $rec;
    }

    /**
     * Explicitly sets an actor's arousal level (0..100).
     *
     * @return array<string, mixed>
     */
    public function setLevel(
        PluginContext $context,
        int $characterId,
        string $name,
        int $level,
        int $gamets = 0,
        int $nowUnix = 0,
    ): array {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return self::blank(0, '');
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $rec['arousal'] = max(0, min(100, $level));
        $rec['last_gain_at'] = $now;
        if ($gamets > 0) {
            $rec['last_gamets'] = $gamets;
        }
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
        return $rec;
    }

    /**
     * Sets an actor's arousal level directly (e.g. post-orgasm cool-down to 15)
     * or raises it to at least a floor when $floorOnly is true (e.g. scene start floor 60).
     */
    public function recordSceneReset(
        PluginContext $context,
        int $characterId,
        string $name,
        int $targetLevel,
        int $gamets = 0,
        int $nowUnix = 0,
        bool $floorOnly = false,
    ): void {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return;
        }
        $cur = $this->getState($context, $characterId, $name, $gamets);
        $clamped = max(0, min(100, $targetLevel));
        if ($floorOnly && $cur['arousal'] >= $clamped) {
            return;
        }
        $this->setLevel($context, $characterId, $name, $clamped, $gamets, $nowUnix);
    }

    public function setUndressed(
        PluginContext $context,
        int $characterId,
        string $name,
        bool $undressed,
        int $nowUnix = 0,
    ): void {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $rec['is_undressed'] = $undressed;
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
    }

    /**
     * Blends live OStim/OSLA excitement (0..100) into the actor's arousal state without
     * dropping below an already-warmer level during an active scene.
     *
     * @return array<string, mixed>
     */
    public function syncFromExcitement(
        PluginContext $context,
        int $characterId,
        string $name,
        int $excitement,
        int $gamets = 0,
        int $nowUnix = 0,
    ): array {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return self::blank(0, '');
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $clamped = max(0, min(100, $excitement));
        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $cur = max(0, min(100, (int) ($rec['arousal'] ?? 0)));
        $rec['last_excitement'] = $clamped;
        if ($clamped > $cur) {
            $rec['arousal'] = $clamped;
            $rec['last_gain_at'] = $now;
        }
        if ($gamets > 0) {
            $rec['last_gamets'] = $gamets;
        }
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
        return $rec;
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
     * Converts session arousal (0..100) into an additive bonus to effective Desire.
     */
    public static function arousalBonusForDesire(int $arousal, int $bonusPct = 50): int
    {
        $a = max(0, min(100, $arousal));
        $pct = max(0, min(100, $bonusPct));
        return (int) floor(($a * $pct) / 100);
    }

    /**
     * Short physical-state descriptor injected into prompts once warmed up.
     */
    public static function describeLevel(int $arousal, int $warm = 30, int $flushed = 55, int $eager = 80): string
    {
        if ($arousal >= $eager) {
            return 'deeply aroused and eager';
        }
        if ($arousal >= $flushed) {
            return 'flushed and visibly aroused';
        }
        if ($arousal >= $warm) {
            return 'warmed up and receptive';
        }
        return '';
    }

    public static function applyDecay(int $rawArousal, int $lastGamets, int $nowGamets, float $decayPerHour): int
    {
        if ($rawArousal <= 0 || $decayPerHour <= 0.0) {
            return max(0, min(100, $rawArousal));
        }
        // Save-rollback guard: if clocks are unavailable or moved backward, do not decay.
        if ($nowGamets <= 0 || $lastGamets <= 0 || $nowGamets < $lastGamets) {
            return $rawArousal;
        }
        $elapsedHours = ($nowGamets - $lastGamets) / SkoomaTracker::GAMETS_PER_HOUR;
        $lost = (int) floor($elapsedHours * $decayPerHour);
        return max(0, $rawArousal - $lost);
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(int $characterId, string $name): array
    {
        return [
            'character_id' => $characterId,
            'name' => $name,
            'arousal' => 0,
            'last_gain_at' => 0,
            'last_gamets' => 0,
            'last_dialogue_gain_at' => 0,
            'last_naked_gain_at' => 0,
            'is_undressed' => false,
            'updated_at' => 0,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private static function findKey(array $all, ?int $characterId, ?string $name): ?string
    {
        $needle = $name !== null ? strtolower(trim($name)) : '';
        if ($needle !== '' && isset($all[$needle])) {
            return $needle;
        }
        if ($characterId !== null && $characterId > 0) {
            foreach ($all as $k => $rec) {
                if (is_array($rec) && (int) ($rec['character_id'] ?? 0) === $characterId) {
                    return (string) $k;
                }
            }
            $idKey = 'id_' . $characterId;
            if (isset($all[$idKey])) {
                return $idKey;
            }
        }
        return null;
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private static function findOrCreateKey(array $all, int $characterId, string $name): string
    {
        $existing = self::findKey($all, $characterId, $name);
        if ($existing !== null) {
            $needle = strtolower(trim($name));
            if ($needle !== '' && str_starts_with($existing, 'id_') && $existing !== $needle) {
                $all[$needle] = $all[$existing];
            }
            return $existing;
        }
        $needle = strtolower(trim($name));
        return $needle !== '' ? $needle : 'id_' . $characterId;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readAll(PluginContext $context): array
    {
        try {
            $stored = $this->cache !== null
                ? $this->cache->saveGet($context, self::STORE_KEY)
                : $context->saveStore()->get(self::STORE_KEY);
            if (is_array($stored)) {
                $this->memory = $stored;
                return $stored;
            }
        } catch (Throwable) {
            // Use in-memory fallback when no save is loaded.
        }
        return $this->memory;
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private function writeAll(PluginContext $context, array $all): void
    {
        $this->memory = $all;
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, $all);
            } else {
                $context->saveStore()->set(self::STORE_KEY, $all);
            }
        } catch (Throwable) {
            // Ignore when no active save is loaded.
        }
    }
}
