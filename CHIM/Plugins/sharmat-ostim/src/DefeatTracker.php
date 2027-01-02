<?php

/**
 * Save-persistent Acheron defeat state tracker.
 *
 * Stores recent unique hostile NPC defeats in saveStore() via RequestCache,
 * enforcing protected-minor checks and optional auto-bind integration.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class DefeatTracker
{
    public const STORE_KEY = 'acheron_defeats';
    public const DEFAULT_TTL_SECONDS = 3600;

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Records an Acheron defeat for a unique hostile NPC.
     *
     * @return array<string, mixed>|null
     */
    public function record(PluginContext $context, int $characterId, string $actorName, bool $autoBound = false, int $nowUnix = 0): ?array
    {
        $name = trim($actorName);
        if (($characterId <= 0 && $name === '') || SentimentGate::isProtectedMinorName($name)) {
            return null;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $entry = [
            'character_id' => $characterId,
            'name' => $name,
            'auto_bound' => $autoBound,
            'at' => $now,
        ];
        $all = $this->readAll($context);
        $all[self::actorKey($characterId, $name)] = $entry;
        $this->writeAll($context, $all);
        return $entry;
    }

    /**
     * Returns active defeat state within TTL, or null.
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
        $ttl = max(60, min(86400, $ttlSeconds));
        $key = self::actorKey($characterId ?? 0, (string) ($actorName ?? ''));
        $rec = $all[$key] ?? null;
        if (!is_array($rec) && $characterId !== null && $characterId > 0) {
            foreach ($all as $cand) {
                if (is_array($cand) && (int) ($cand['character_id'] ?? 0) === $characterId) {
                    $rec = $cand;
                    break;
                }
            }
        }
        if (!is_array($rec)) {
            return null;
        }
        $at = (int) ($rec['at'] ?? 0);
        if ($at <= 0 || ($now - $at) > $ttl) {
            return null;
        }
        return $rec;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allActive(PluginContext $context, int $ttlSeconds = self::DEFAULT_TTL_SECONDS, int $nowUnix = 0): array
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $ttl = max(60, min(86400, $ttlSeconds));
        $out = [];
        foreach ($this->readAll($context) as $k => $rec) {
            if (!is_array($rec)) {
                continue;
            }
            $at = (int) ($rec['at'] ?? 0);
            if ($at > 0 && ($now - $at) <= $ttl) {
                $out[(string) $k] = $rec;
            }
        }
        return $out;
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memory = [];
        $this->writeAll($context, []);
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
            // Fallback.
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
}
