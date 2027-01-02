<?php

/**
 * Save-persistent CBPC physics touch, sustained touch, grab, and spanking tracker.
 *
 * Designed for zero-overhead hot-path reads (via RequestCache) with strict
 * protected-minor blocking, spank motion gating, DDI chastity awareness, and
 * sentiment-based reaction classification.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class ContactTracker
{
    public const STORE_KEY = 'cbpc_contacts';
    public const TURN_TIMES_KEY = 'cbpc_turn_times';
    public const DEFAULT_TTL_SECONDS = 45;
    public const MAX_CONTACTS = 24;

    public const VALID_ZONES = [
        'breasts', 'butt', 'belly', 'penis', 'vaginal', 'anal',
        'head', 'shoulder', 'back', 'arm', 'hand', 'leg', 'body',
    ];

    public const SENSITIVE_ZONES = ['breasts', 'butt', 'penis', 'vaginal', 'anal'];

    public const VALID_ACTIONS = ['touch', 'sustained_touch', 'grab', 'spank', 'release'];

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    /** @var array<string, int> */
    private array $memoryTurns = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    public static function normalizeZone(string $raw): string
    {
        $z = strtolower(trim($raw));
        return match ($z) {
            'breast', 'breasts', 'chest', 'boob', 'boobs' => 'breasts',
            'butt', 'ass', 'rear', 'rearthigh' => 'butt',
            'belly', 'stomach', 'abdomen' => 'belly',
            'penis', 'groin', 'genitals', 'cock' => 'penis',
            'vaginal', 'vagina', 'pussy', 'vulva' => 'vaginal',
            'anal', 'anus' => 'anal',
            'head', 'face', 'hair', 'neck' => 'head',
            'shoulder', 'shoulders' => 'shoulder',
            'back', 'spine' => 'back',
            'arm', 'arms', 'wrist' => 'arm',
            'hand', 'hands' => 'hand',
            'leg', 'legs', 'thigh', 'thighs' => 'leg',
            default => 'body',
        };
    }

    public static function normalizeAction(string $raw): string
    {
        $a = strtolower(trim($raw));
        return in_array($a, self::VALID_ACTIONS, true) ? $a : 'touch';
    }

    /**
     * Validates whether a reported spank has enough motion/impact to count.
     * Accepts either a speed >= $minSpeed or a short sharp impact on butt/leg (duration <= 0.35s).
     */
    public static function validateSpankMotion(float $speed, float $duration, string $zone, float $minSpeed = 1.8): bool
    {
        if (!in_array($zone, ['butt', 'leg', 'back'], true)) {
            return false;
        }
        if ($speed > 0.0) {
            return $speed >= max(0.5, $minSpeed);
        }
        return $duration > 0.0 && $duration <= 0.35;
    }

    public static function isSensitiveZone(string $zone): bool
    {
        return in_array($zone, self::SENSITIVE_ZONES, true);
    }

    /**
     * Classifies the NPC's reaction tone from current sentiment and contact context.
     *
     * @param array<string, int>|null $vector
     */
    public static function classifyReaction(?array $vector, string $zone, string $action, string $blockedBy): string
    {
        if ($blockedBy !== '') {
            return 'blocked';
        }
        if ($action === 'spank') {
            $desire = (int) ($vector['Desire'] ?? 0);
            $trust = (int) ($vector['Trust'] ?? 0);
            $maxNeg = self::maxNegative($vector);
            if ($maxNeg >= 55) {
                return 'hostile';
            }
            if ($desire >= 55 && $trust >= 45) {
                return 'affectionate';
            }
            return 'startled';
        }

        $warmth = max(
            (int) ($vector['Love'] ?? 0),
            (int) ($vector['Affection'] ?? 0),
            (int) ($vector['Desire'] ?? 0),
        );
        $maxNeg = self::maxNegative($vector);
        if ($maxNeg >= 55) {
            return 'hostile';
        }
        if (self::isSensitiveZone($zone)) {
            if ($warmth >= 50) {
                return 'affectionate';
            }
            if ($warmth >= 25) {
                return 'flustered';
            }
            return 'startled';
        }
        return $warmth >= 30 ? 'affectionate' : 'startled';
    }

    /**
     * Records a validated CBPC contact event and returns the normalized entry (or null if ignored/rejected).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function record(
        PluginContext $context,
        int $characterId,
        string $actorName,
        array $payload,
        float $spankMinSpeed = 1.8,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
        int $nowUnix = 0,
    ): ?array {
        $name = trim($actorName);
        if ($characterId <= 0 && $name === '') {
            return null;
        }
        if (SentimentGate::isProtectedMinorName($name)) {
            return null;
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $zone = self::normalizeZone((string) ($payload['zone'] ?? 'body'));
        $action = self::normalizeAction((string) ($payload['action'] ?? 'touch'));
        $duration = max(0.0, (float) ($payload['duration'] ?? 0.0));
        $speed = max(0.0, (float) ($payload['speed'] ?? 0.0));
        $genital = !empty($payload['genital']);
        $blockedBy = trim((string) ($payload['blocked_by'] ?? ''));

        if ($action === 'spank' && !self::validateSpankMotion($speed, $duration, $zone, $spankMinSpeed)) {
            return null;
        }

        $all = $this->prune($this->readAll($context), $now, $ttlSeconds);
        $actorKey = self::actorKey($characterId, $name);

        if ($action === 'release') {
            unset($all[$actorKey]);
            $this->writeAll($context, $all);
            return null;
        }

        $entry = [
            'character_id' => $characterId,
            'name' => $name,
            'zone' => $zone,
            'action' => $action,
            'duration' => round($duration, 2),
            'speed' => round($speed, 2),
            'genital' => $genital,
            'sensitive' => self::isSensitiveZone($zone) || $genital,
            'blocked_by' => $blockedBy,
            'at' => $now,
        ];

        $all[$actorKey] = $entry;
        if (count($all) > self::MAX_CONTACTS) {
            uasort($all, static fn (array $a, array $b): int => (int) ($b['at'] ?? 0) <=> (int) ($a['at'] ?? 0));
            $all = array_slice($all, 0, self::MAX_CONTACTS, true);
        }
        $this->writeAll($context, $all);
        return $entry;
    }

    /**
     * Returns the newest unexpired contact for an NPC, or null.
     *
     * @return array<string, mixed>|null
     */
    public function findActive(
        PluginContext $context,
        ?int $characterId,
        ?string $actorName,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
        int $nowUnix = 0,
    ): ?array {
        $all = $this->readAll($context);
        if ($all === []) {
            return null;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $ttl = max(5, min(300, $ttlSeconds));
        $key = self::actorKey($characterId ?? 0, (string) ($actorName ?? ''));
        $entry = $all[$key] ?? null;
        if (!is_array($entry) && $characterId !== null && $characterId > 0) {
            foreach ($all as $candidate) {
                if (is_array($candidate) && (int) ($candidate['character_id'] ?? 0) === $characterId) {
                    $entry = $candidate;
                    break;
                }
            }
        }
        if (!is_array($entry)) {
            return null;
        }
        $at = (int) ($entry['at'] ?? 0);
        if ($at <= 0 || ($now - $at) > $ttl) {
            return null;
        }
        return $entry;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allActive(PluginContext $context, int $ttlSeconds = self::DEFAULT_TTL_SECONDS, int $nowUnix = 0): array
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        return $this->prune($this->readAll($context), $now, $ttlSeconds);
    }

    public function canTriggerReactionTurn(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($cooldownSeconds <= 0) {
            return true;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readTurnTimes($context);
        $last = (int) ($times[(string) $characterId] ?? 0);
        return ($now - $last) >= $cooldownSeconds;
    }

    public function markReactionTurn(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readTurnTimes($context);
        $times[(string) $characterId] = $now;
        $this->writeTurnTimes($context, $times);
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memory = [];
        $this->memoryTurns = [];
        $this->writeAll($context, []);
        $this->writeTurnTimes($context, []);
    }

    /**
     * @param array<string, array<string, mixed>> $all
     * @return array<string, array<string, mixed>>
     */
    private function prune(array $all, int $now, int $ttlSeconds): array
    {
        $ttl = max(5, min(300, $ttlSeconds));
        $out = [];
        foreach ($all as $k => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $at = (int) ($entry['at'] ?? 0);
            if ($at > 0 && ($now - $at) <= $ttl) {
                $out[(string) $k] = $entry;
            }
        }
        return $out;
    }

    /**
     * @param array<string, int>|null $vector
     */
    private static function maxNegative(?array $vector): int
    {
        if ($vector === null) {
            return 0;
        }
        return max(
            (int) ($vector['Distrust'] ?? 0),
            (int) ($vector['Resentment'] ?? 0),
            (int) ($vector['Fear'] ?? 0),
            (int) ($vector['Hate'] ?? 0),
            (int) ($vector['Contempt'] ?? 0),
        );
    }

    private static function actorKey(int $characterId, string $name): string
    {
        if ($characterId > 0) {
            return 'cid_' . $characterId;
        }
        return 'name_' . strtolower(trim($name));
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
            if (is_array($raw)) {
                $this->memory = $raw;
                return $raw;
            }
        } catch (Throwable) {
            // In-memory fallback.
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
            // Ignore outside active save.
        }
    }

    /**
     * @return array<string, int>
     */
    private function readTurnTimes(PluginContext $context): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->saveGet($context, self::TURN_TIMES_KEY, [])
                : $context->saveStore()->get(self::TURN_TIMES_KEY, []);
            if (is_array($raw)) {
                $this->memoryTurns = $raw;
                return $raw;
            }
        } catch (Throwable) {
            // Fallback.
        }
        return $this->memoryTurns;
    }

    /**
     * @param array<string, int> $times
     */
    private function writeTurnTimes(PluginContext $context, array $times): void
    {
        $this->memoryTurns = $times;
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::TURN_TIMES_KEY, $times);
            } else {
                $context->saveStore()->set(self::TURN_TIMES_KEY, $times);
            }
        } catch (Throwable) {
            // Ignore outside active save.
        }
    }
}
