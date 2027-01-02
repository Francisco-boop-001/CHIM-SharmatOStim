<?php

/**
 * Optional read-only reader for Fertility Mode Reloaded NG's FMRNG_Lineage.json (v3).
 *
 * Silently inert when FMRNG_Lineage.json is absent. Supports explicit Windows or POSIX
 * paths via the fertility_lineage_path setting, plus a cached probe of common MO2 overwrite
 * and Skyrim Data locations under /mnt/*.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class FertilityLineageReader
{
    private const PROBE_PATTERNS = [
        '/mnt/*/SkyrimVRmods/overwrite/SKSE/Plugins/FMRNG_Lineage.json',
        '/mnt/*/*/overwrite/SKSE/Plugins/FMRNG_Lineage.json',
        '/mnt/*/Users/*/AppData/Local/ModOrganizer/*/overwrite/SKSE/Plugins/FMRNG_Lineage.json',
        '/mnt/*/Program Files (x86)/Steam/steamapps/common/*/Data/SKSE/Plugins/FMRNG_Lineage.json',
    ];

    public const PROBE_CACHE_KEY = 'fertility_lineage_probe_cache';
    private const PROBE_TTL_SECONDS = 600;

    private ?string $cachedPath = null;
    private string $cachedConfig = '';
    private int $cachedAt = 0;

    /** @var array<string, array{mtime: int, data: array<string, mixed>|null}> */
    private array $jsonCache = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @return array{found: bool, path: ?string, royal_mode: bool, child_count: int}
     */
    public function status(PluginContext $context): array
    {
        $path = $this->resolvePath($context);
        if ($path === null) {
            return [
                'found' => false,
                'path' => null,
                'royal_mode' => false,
                'child_count' => 0,
            ];
        }

        $data = $this->readJson($path);
        if ($data === null) {
            return [
                'found' => false,
                'path' => $path,
                'royal_mode' => false,
                'child_count' => 0,
            ];
        }

        $children = is_array($data['children'] ?? null) ? $data['children'] : [];
        return [
            'found' => true,
            'path' => $path,
            'royal_mode' => (bool) ($data['royalMode'] ?? false),
            'child_count' => count($children),
        ];
    }

    /**
     * Returns concise lineage prompt lines for an NPC who is either a parent or a grown child.
     *
     * @return list<string>
     */
    public function describeForNpc(
        PluginContext $context,
        string $npcName,
        string $playerName,
        FertilityPromptStore $prompts
    ): array {
        $needle = strtolower(trim($npcName));
        if ($needle === '') {
            return [];
        }

        $path = $this->resolvePath($context, forceProbe: false, persist: false);
        if ($path === null) {
            return [];
        }
        $data = $this->readJson($path);
        if ($data === null) {
            return [];
        }

        $children = is_array($data['children'] ?? null) ? $data['children'] : [];
        if ($children === []) {
            return [];
        }

        $templates = $prompts->getAll($context);
        $ownChildren = [];
        $grownChildLine = null;

        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            $cName = trim((string) ($child['name'] ?? ''));
            if ($cName === '') {
                continue;
            }
            $mName = trim((string) ($child['mother']['name'] ?? ''));
            $fName = trim((string) ($child['father']['name'] ?? ''));
            $title = trim((string) ($child['title'] ?? ''));
            $isHeir = (bool) ($child['heir'] ?? false);
            $status = (int) ($child['trainingStatus'] ?? 0);

            $label = $cName;
            if ($title !== '') {
                $label .= " ({$title})";
            } elseif ($isHeir) {
                $label .= ' (heir)';
            }
            if ($status === 2) {
                $label .= ', grown';
            } elseif ($status === 1) {
                $label .= ', in training';
            }

            if ($mName !== '' && strtolower($mName) === $needle) {
                $ownChildren[] = $label;
            } elseif ($fName !== '' && strtolower($fName) === $needle) {
                $ownChildren[] = $label;
            }

            if (strtolower($cName) === $needle && $status === 2) {
                $grownChildLine = FertilityPromptStore::render($templates['family_grown_child'], [
                    'npc' => $npcName,
                    'player' => $playerName,
                    'mother' => $mName !== '' ? $mName : 'unknown',
                    'father' => $fName !== '' ? $fName : 'unknown',
                ]);
            }
        }

        $lines = [];
        if ($ownChildren !== []) {
            $lines[] = FertilityPromptStore::render($templates['family_parent'], [
                'npc' => $npcName,
                'player' => $playerName,
                'children' => implode(', ', array_slice($ownChildren, 0, 8)),
            ]);
        }
        if ($grownChildLine !== null) {
            $lines[] = $grownChildLine;
        }
        return $lines;
    }

    /**
     * Finds a child entry eligible for the non-sexual AgreeToGoTraining send-off action
     * (trainingStatus === 0 awaiting assignment, or 3 adopted/living at home).
     *
     * @return array<string, mixed>|null
     */
    public function findTrainableChild(PluginContext $context, string $npcName): ?array
    {
        $needle = strtolower(trim($npcName));
        if ($needle === '') {
            return null;
        }
        $path = $this->resolvePath($context, forceProbe: false, persist: false);
        if ($path === null) {
            return null;
        }
        $data = $this->readJson($path);
        if ($data === null) {
            return null;
        }
        $children = is_array($data['children'] ?? null) ? $data['children'] : [];
        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            $cName = trim((string) ($child['name'] ?? ''));
            $status = (int) ($child['trainingStatus'] ?? -1);
            if ($cName !== '' && strtolower($cName) === $needle && in_array($status, [0, 3], true)) {
                return $child;
            }
        }
        return null;
    }

    public function resolvePath(PluginContext $context, bool $forceProbe = false, bool $persist = true): ?string
    {
        $configured = '';
        try {
            $raw = $context->setting('fertility_lineage_path');
            $configured = is_string($raw) ? trim($raw) : '';
        } catch (Throwable) {
            $configured = '';
        }

        if ($configured !== '') {
            $normalized = self::windowsToPosix($configured);
            return (is_file($normalized) && is_readable($normalized)) ? $normalized : null;
        }

        $now = time();
        if (!$forceProbe && $this->cachedConfig === '' && $this->cachedAt > 0 && ($now - $this->cachedAt) < self::PROBE_TTL_SECONDS) {
            return ($this->cachedPath !== null && is_file($this->cachedPath)) ? $this->cachedPath : null;
        }

        if (!$forceProbe) {
            try {
                $persisted = $this->cache !== null
                    ? $this->cache->globalGet($context, self::PROBE_CACHE_KEY, null)
                    : $context->globalStore()->get(self::PROBE_CACHE_KEY, null);
                if (is_array($persisted)) {
                    $checkedAt = (int) ($persisted['checked_at'] ?? 0);
                    if ($checkedAt > 0 && ($now - $checkedAt) < self::PROBE_TTL_SECONDS) {
                        $cachedPath = is_string($persisted['path'] ?? null) && $persisted['path'] !== '' ? $persisted['path'] : null;
                        $this->cachedConfig = '';
                        $this->cachedAt = $checkedAt;
                        $this->cachedPath = $cachedPath;
                        return ($cachedPath !== null && is_file($cachedPath)) ? $cachedPath : null;
                    }
                }
            } catch (Throwable) {
                // Fall through to probe.
            }
        }

        $this->cachedConfig = '';
        $this->cachedAt = $now;
        $this->cachedPath = null;

        $found = null;
        foreach (self::PROBE_PATTERNS as $pattern) {
            $hits = glob($pattern) ?: [];
            foreach ($hits as $hit) {
                if (is_file($hit) && is_readable($hit)) {
                    $found = $hit;
                    break 2;
                }
            }
        }

        $this->cachedPath = $found;
        if ($persist) {
            try {
                if ($this->cache !== null) {
                    $this->cache->globalSet($context, self::PROBE_CACHE_KEY, ['path' => $found, 'checked_at' => $now]);
                } else {
                    $context->globalStore()->set(self::PROBE_CACHE_KEY, ['path' => $found, 'checked_at' => $now]);
                }
            } catch (Throwable) {
                // Ignore when globalStore is unavailable.
            }
        }

        return $found;
    }

    public static function windowsToPosix(string $path): string
    {
        if (preg_match('/^([A-Za-z]):[\\\\\/]/', $path, $m) === 1) {
            return '/mnt/' . strtolower($m[1]) . '/' . str_replace('\\', '/', substr($path, 3));
        }
        return $path;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        $mtime = @filemtime($path);
        $mtimeInt = is_int($mtime) ? $mtime : 0;
        if (isset($this->jsonCache[$path]) && $this->jsonCache[$path]['mtime'] === $mtimeInt) {
            return $this->jsonCache[$path]['data'];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            $this->jsonCache[$path] = ['mtime' => $mtimeInt, 'data' => null];
            return null;
        }
        $decoded = json_decode(ltrim($raw, "\xEF\xBB\xBF"), true);
        $data = is_array($decoded) ? $decoded : null;
        $this->jsonCache[$path] = ['mtime' => $mtimeInt, 'data' => $data];
        return $data;
    }
}
