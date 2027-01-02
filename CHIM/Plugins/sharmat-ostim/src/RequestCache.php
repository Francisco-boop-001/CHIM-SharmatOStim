<?php

/**
 * Per-context (per-HTTP-request) write-through cache eliminating redundant
 * Postgres reads across all 28+ action offers, filters, and prompt sections.
 *
 * Keyed by spl_object_id($context) so independent PluginContext instances in
 * unit tests or multi-request PHP workers never leak state across contexts.
 * Every set/delete updates the cache in place (write-through) so reads remain
 * strictly consistent within a turn or handler chain.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use stdClass;

final class RequestCache
{
    private const MISS_SENTINEL = '__SHARMAT_CACHE_MISS__';

    private int $mutationVersion = 0;

    /** @var array<int, array<string, mixed>> */
    private array $global = [];

    public function version(): int
    {
        return $this->mutationVersion;
    }

    /** @var array<int, array<string, bool>|null> */
    private array $globalKeySet = [];

    /** @var array<int, array<string, mixed>> */
    private array $save = [];

    /** @var array<int, array<string, bool>|null> */
    private array $saveKeySet = [];

    /** @var array<int, array<int, array<string, mixed>>> */
    private array $npcData = [];

    /** @var array<int, array<string, array<string, mixed>|null>> */
    private array $scenes = [];

    /** @var array<int, array<string, array<string, mixed>>> */
    private array $memoBuckets = [];

    /**
     * Reads a key from globalStore() with per-context memoization and
     * a 1-query key-existence index that eliminates round-trips for absent keys.
     */
    public function globalGet(PluginContext $context, string $key, mixed $default = null): mixed
    {
        $cid = spl_object_id($context);
        if (isset($this->global[$cid]) && array_key_exists($key, $this->global[$cid])) {
            $cached = $this->global[$cid][$key];
            return $cached === self::MISS_SENTINEL ? $default : $cached;
        }
        $keySet = $this->ensureGlobalKeySet($context, $cid);
        if ($keySet !== null && !isset($keySet[$key])) {
            $this->global[$cid][$key] = self::MISS_SENTINEL;
            return $default;
        }
        $val = $context->globalStore()->get($key, self::MISS_SENTINEL);
        $this->global[$cid][$key] = $val;
        return $val === self::MISS_SENTINEL ? $default : $val;
    }

    /**
     * Write-through set on globalStore().
     */
    public function globalSet(PluginContext $context, string $key, mixed $value): void
    {
        $context->globalStore()->set($key, $value);
        $cid = spl_object_id($context);
        $this->global[$cid][$key] = $value;
        if (isset($this->globalKeySet[$cid]) && is_array($this->globalKeySet[$cid])) {
            $this->globalKeySet[$cid][$key] = true;
        }
        // Also invalidate any derived memo entries that depend on global store keys.
        unset($this->memoBuckets[$cid]['derived_global']);
        $this->mutationVersion++;
    }

    /**
     * Write-through delete on globalStore().
     */
    public function globalDelete(PluginContext $context, string $key): bool
    {
        $res = $context->globalStore()->delete($key);
        $cid = spl_object_id($context);
        $this->global[$cid][$key] = self::MISS_SENTINEL;
        if (isset($this->globalKeySet[$cid]) && is_array($this->globalKeySet[$cid])) {
            unset($this->globalKeySet[$cid][$key]);
        }
        unset($this->memoBuckets[$cid]['derived_global']);
        $this->mutationVersion++;
        return $res;
    }

    /**
     * Reads a key from saveStore() with per-context memoization and
     * a 1-query key-existence index that eliminates round-trips for absent keys.
     */
    public function saveGet(PluginContext $context, string $key, mixed $default = null): mixed
    {
        $cid = spl_object_id($context);
        if (isset($this->save[$cid]) && array_key_exists($key, $this->save[$cid])) {
            $cached = $this->save[$cid][$key];
            return $cached === self::MISS_SENTINEL ? $default : $cached;
        }
        $keySet = $this->ensureSaveKeySet($context, $cid);
        if ($keySet !== null && !isset($keySet[$key])) {
            $this->save[$cid][$key] = self::MISS_SENTINEL;
            return $default;
        }
        $val = $context->saveStore()->get($key, self::MISS_SENTINEL);
        $this->save[$cid][$key] = $val;
        return $val === self::MISS_SENTINEL ? $default : $val;
    }

    /**
     * Write-through set on saveStore().
     */
    public function saveSet(PluginContext $context, string $key, mixed $value): void
    {
        $context->saveStore()->set($key, $value);
        $cid = spl_object_id($context);
        $this->save[$cid][$key] = $value;
        if (isset($this->saveKeySet[$cid]) && is_array($this->saveKeySet[$cid])) {
            $this->saveKeySet[$cid][$key] = true;
        }
        $this->mutationVersion++;
    }

    /**
     * Write-through delete on saveStore().
     */
    public function saveDelete(PluginContext $context, string $key): bool
    {
        $res = $context->saveStore()->delete($key);
        $cid = spl_object_id($context);
        $this->save[$cid][$key] = self::MISS_SENTINEL;
        if (isset($this->saveKeySet[$cid]) && is_array($this->saveKeySet[$cid])) {
            unset($this->saveKeySet[$cid][$key]);
        }
        $this->mutationVersion++;
        return $res;
    }

    /**
     * @return array<string, bool>|null
     */
    private function ensureGlobalKeySet(PluginContext $context, int $cid): ?array
    {
        if (array_key_exists($cid, $this->globalKeySet)) {
            return $this->globalKeySet[$cid];
        }
        try {
            $keys = $context->globalStore()->keys('');
            $this->globalKeySet[$cid] = array_fill_keys($keys, true);
        } catch (\Throwable) {
            $this->globalKeySet[$cid] = null;
        }
        return $this->globalKeySet[$cid];
    }

    /**
     * @return array<string, bool>|null
     */
    private function ensureSaveKeySet(PluginContext $context, int $cid): ?array
    {
        if (array_key_exists($cid, $this->saveKeySet)) {
            return $this->saveKeySet[$cid];
        }
        try {
            $keys = $context->saveStore()->keys('');
            $this->saveKeySet[$cid] = array_fill_keys($keys, true);
        } catch (\Throwable) {
            $this->saveKeySet[$cid] = null;
        }
        return $this->saveKeySet[$cid];
    }

    /**
     * Reads per-NPC plugin data with per-context memoization.
     *
     * @return array<string, mixed>
     */
    public function npcDataGet(PluginContext $context, int $characterId): array
    {
        $cid = spl_object_id($context);
        if (isset($this->npcData[$cid]) && array_key_exists($characterId, $this->npcData[$cid])) {
            return $this->npcData[$cid][$characterId];
        }
        $val = $context->npcData($characterId);
        $this->npcData[$cid][$characterId] = $val;
        return $val;
    }

    /**
     * Write-through update for per-NPC plugin data.
     *
     * @param array<string, mixed> $data
     */
    public function npcDataSet(PluginContext $context, int $characterId, array $data): bool
    {
        $ok = $context->setNpcData($characterId, $data);
        if ($ok) {
            $this->npcData[spl_object_id($context)][$characterId] = $data;
            $this->mutationVersion++;
        }
        return $ok;
    }

    /**
     * Memoizes SceneCatalog lookups per context (including negative misses).
     *
     * @param callable(): (?array<string, mixed>) $loader
     * @return array<string, mixed>|null
     */
    public function sceneLookup(PluginContext $context, string $sceneIdLower, callable $loader): ?array
    {
        $cid = spl_object_id($context);
        if (isset($this->scenes[$cid]) && array_key_exists($sceneIdLower, $this->scenes[$cid])) {
            return $this->scenes[$cid][$sceneIdLower];
        }
        $row = $loader();
        $this->scenes[$cid][$sceneIdLower] = $row;
        return $row;
    }

    /**
     * Invalidates cached scene rows for one scene or the whole context.
     */
    public function invalidateScene(PluginContext $context, ?string $sceneIdLower = null): void
    {
        $cid = spl_object_id($context);
        if ($sceneIdLower === null) {
            unset($this->scenes[$cid]);
        } else {
            unset($this->scenes[$cid][$sceneIdLower]);
        }
        $this->mutationVersion++;
    }

    /**
     * Generic per-context memo bucket (used for derived global maps, settings snapshots,
     * sentiment vectors, player summaries, nearby actors, etc.).
     *
     * @param callable(): mixed $loader
     */
    public function memo(PluginContext $context, string $bucket, string $key, callable $loader): mixed
    {
        $cid = spl_object_id($context);
        if (isset($this->memoBuckets[$cid][$bucket]) && array_key_exists($key, $this->memoBuckets[$cid][$bucket])) {
            return $this->memoBuckets[$cid][$bucket][$key];
        }
        $val = $loader();
        $this->memoBuckets[$cid][$bucket][$key] = $val;
        return $val;
    }

    /**
     * Invalidates one memo bucket (or one key within it).
     */
    public function invalidateMemo(PluginContext $context, string $bucket, ?string $key = null): void
    {
        $cid = spl_object_id($context);
        if ($key === null) {
            unset($this->memoBuckets[$cid][$bucket]);
        } else {
            unset($this->memoBuckets[$cid][$bucket][$key]);
        }
    }

    /**
     * Flushes save-scoped cache entries (called on save.loaded / playthrough.started).
     */
    public function flushSave(PluginContext $context): void
    {
        $cid = spl_object_id($context);
        unset($this->save[$cid], $this->saveKeySet[$cid], $this->npcData[$cid]);
        unset($this->memoBuckets[$cid]['sentiment'], $this->memoBuckets[$cid]['derived_save']);
        $this->mutationVersion++;
    }

    /**
     * Flushes global-scoped cache entries (called on plugin.settings.changed).
     */
    public function flushGlobal(PluginContext $context): void
    {
        $cid = spl_object_id($context);
        unset($this->global[$cid], $this->globalKeySet[$cid]);
        unset($this->memoBuckets[$cid]['derived_global'], $this->memoBuckets[$cid]['settings']);
        $this->mutationVersion++;
    }

    /**
     * Flushes every cached entry for one context or all contexts.
     */
    public function flushAll(?PluginContext $context = null): void
    {
        if ($context === null) {
            $this->global = [];
            $this->globalKeySet = [];
            $this->save = [];
            $this->saveKeySet = [];
            $this->npcData = [];
            $this->scenes = [];
            $this->memoBuckets = [];
            $this->mutationVersion++;
            return;
        }
        $cid = spl_object_id($context);
        unset($this->global[$cid], $this->globalKeySet[$cid], $this->save[$cid], $this->saveKeySet[$cid], $this->npcData[$cid], $this->scenes[$cid], $this->memoBuckets[$cid]);
        $this->mutationVersion++;
    }

    /**
     * Helper to avoid warnings if callers pass unused markers.
     */
    public static function marker(): stdClass
    {
        static $m = null;
        return $m ??= new stdClass();
    }
}
