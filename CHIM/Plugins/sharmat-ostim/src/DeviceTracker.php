<?php

/**
 * Save-persistent Devious Devices Integration (DDI) worn-device tracker.
 *
 * Stores normalized device lists per actor in saveStore() via RequestCache,
 * drives chastity action gates, gag/restraint/blindfold prompt cues, and
 * respects protected-minor hard blocks.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class DeviceTracker
{
    public const STORE_KEY = 'ddi_devices';

    public const ALL_DEVICES = [
        'belt', 'bra', 'gag', 'collar', 'armbinder', 'yoke', 'elbowtie',
        'straitjacket', 'blindfold', 'hobbleskirt', 'armcuffs', 'legcuffs',
        'ankleshackles', 'plugvaginal', 'pluganal', 'clamps', 'corset',
        'hood', 'harness', 'gloves', 'suit',
    ];

    /** @var array<string, list<string>> Actions blocked by a chastity belt or bra. */
    private const BELT_BLOCKED_ACTIONS = ['StartSex', 'StartAnalSex', 'StartThreesome', 'StartSelfMasturbation'];
    private const BRA_BLOCKED_ACTIONS = ['StartTitfuck'];

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Parses a CSV or list of DDI device tokens down to known canonical names.
     *
     * @return list<string>
     */
    public static function parseDevicesCsv(mixed $raw): array
    {
        $items = [];
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw)) {
            $items = explode(',', $raw);
        }
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }
            $slug = strtolower(trim($item));
            if ($slug === '' || !in_array($slug, self::ALL_DEVICES, true) || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $out[] = $slug;
        }
        sort($out);
        return $out;
    }

    /**
     * Records the full current worn-device list for an NPC (empty list clears the actor).
     *
     * @return list<string>
     */
    public function record(PluginContext $context, int $characterId, string $actorName, mixed $devicesRaw, int $nowUnix = 0): array
    {
        $name = trim($actorName);
        if (($characterId <= 0 && $name === '') || SentimentGate::isProtectedMinorName($name)) {
            return [];
        }
        $devices = self::parseDevicesCsv($devicesRaw);
        $all = $this->readAll($context);
        $key = self::actorKey($characterId, $name);

        if ($devices === []) {
            unset($all[$key]);
        } else {
            $all[$key] = [
                'character_id' => $characterId,
                'name' => $name,
                'devices' => $devices,
                'updated_at' => $nowUnix > 0 ? $nowUnix : time(),
            ];
        }
        $this->writeAll($context, $all);
        return $devices;
    }

    /**
     * Returns the worn-device list for an NPC (empty array if none).
     *
     * @return list<string>
     */
    public function getDevices(PluginContext $context, ?int $characterId, ?string $actorName): array
    {
        $all = $this->readAll($context);
        if ($all === []) {
            return [];
        }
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
        if (!is_array($rec) || !is_array($rec['devices'] ?? null)) {
            return [];
        }
        return array_values($rec['devices']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allActors(PluginContext $context): array
    {
        return $this->readAll($context);
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memory = [];
        $this->writeAll($context, []);
    }

    /** @param list<string> $devices */
    public static function hasChastityBelt(array $devices): bool
    {
        return in_array('belt', $devices, true);
    }

    /** @param list<string> $devices */
    public static function hasChastityBra(array $devices): bool
    {
        return in_array('bra', $devices, true);
    }

    /** @param list<string> $devices */
    public static function isGagged(array $devices): bool
    {
        return in_array('gag', $devices, true);
    }

    /** @param list<string> $devices */
    public static function hasArmRestraints(array $devices): bool
    {
        return array_intersect($devices, ['armbinder', 'yoke', 'elbowtie', 'straitjacket']) !== [];
    }

    /** @param list<string> $devices */
    public static function isBlindfolded(array $devices): bool
    {
        return in_array('blindfold', $devices, true) || in_array('hood', $devices, true);
    }

    /** @param list<string> $devices */
    public static function hasPlugs(array $devices): bool
    {
        return in_array('plugvaginal', $devices, true) || in_array('pluganal', $devices, true);
    }

    /**
     * Returns true when a chastity belt or bra physically blocks the given action.
     *
     * @param list<string> $devices
     */
    public static function blocksAction(array $devices, string $wireName): bool
    {
        if (self::hasChastityBelt($devices) && in_array($wireName, self::BELT_BLOCKED_ACTIONS, true)) {
            return true;
        }
        if (self::hasChastityBra($devices) && in_array($wireName, self::BRA_BLOCKED_ACTIONS, true)) {
            return true;
        }
        return false;
    }

    /**
     * Builds concise prompt lines from worn devices using PromptRegistry templates.
     *
     * @param list<string> $devices
     * @return list<string>
     */
    public static function promptLines(array $devices, PluginContext $context, PromptRegistry $prompts): array
    {
        if ($devices === []) {
            return [];
        }
        $lines = [];
        $chastity = [];
        if (self::hasChastityBelt($devices)) {
            $chastity[] = 'chastity belt';
        }
        if (self::hasChastityBra($devices)) {
            $chastity[] = 'chastity bra';
        }
        if ($chastity !== []) {
            $lines[] = $prompts->render($context, 'ddi_chastity_worn', ['items' => implode(' and ', $chastity)]);
        }
        if (self::isGagged($devices)) {
            $lines[] = $prompts->get($context, 'ddi_gag_worn');
        }
        $restraints = array_values(array_intersect($devices, ['armbinder', 'yoke', 'elbowtie', 'straitjacket', 'hobbleskirt', 'armcuffs', 'legcuffs', 'ankleshackles']));
        if ($restraints !== []) {
            $lines[] = $prompts->render($context, 'ddi_restraints_worn', ['items' => implode(', ', $restraints)]);
        }
        if (self::isBlindfolded($devices)) {
            $lines[] = $prompts->get($context, 'ddi_blindfold_worn');
        }
        $plugs = [];
        if (in_array('plugvaginal', $devices, true)) {
            $plugs[] = 'vaginal plug';
        }
        if (in_array('pluganal', $devices, true)) {
            $plugs[] = 'anal plug';
        }
        if (in_array('clamps', $devices, true)) {
            $plugs[] = 'clamps';
        }
        if ($plugs !== []) {
            $lines[] = $prompts->render($context, 'ddi_plugs_worn', ['items' => implode(', ', $plugs)]);
        }
        if (in_array('collar', $devices, true)) {
            $lines[] = $prompts->get($context, 'ddi_collar_worn');
        }
        return $lines;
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
