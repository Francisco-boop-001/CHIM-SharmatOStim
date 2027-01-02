<?php

/**
 * Save-persistent Skooma & substance state tracker for sharmat-ostim v0.5.0.
 *
 * Tracks NPC and player highs (Stage 1 Euphoric, Stage 2 Wired, Stage 3 Withdrawal,
 * Sleeping Tree Sap haze), rolling 72-hour dose history, addiction treadmill, and
 * detox timers in saveStore(). Persists across save.loaded and clears only on
 * playthrough.started (or actor death/resurrection).
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;

final class SkoomaTracker
{
    public const STORE_KEY = 'skooma_actors';
    public const GAMETS_KEY = 'skooma_last_gamets';
    public const GAMETS_PER_HOUR = 416667;
    public const ADDICTION_WINDOW_HOURS = 72;
    private const DEDUPE_GAMETS_WINDOW = 20;
    private const DEDUPE_UNIX_WINDOW = 10;

    private int $lastRecordedGamets = -1;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Records the newest observed game clock timestamp.
     * In hot synchronous hooks ($persist = false), updates in-memory only so
     * dialogue.context.sections performs ZERO synchronous DB writes.
     */
    public function recordClock(PluginContext $context, int $gamets, bool $persist = false): void
    {
        if ($gamets <= 0 || $gamets === $this->lastRecordedGamets) {
            return;
        }
        $this->lastRecordedGamets = $gamets;
        if (!$persist) {
            return;
        }
        $actors = $this->readActors($context);
        if ($actors === []) {
            return;
        }
        $prev = (int) ($this->saveGet($context, self::GAMETS_KEY) ?? 0);
        if ($gamets !== $prev) {
            $this->saveSet($context, self::GAMETS_KEY, $gamets);
        }
    }

    private function latestGamets(PluginContext $context, int $gamets): int
    {
        if ($gamets > 0) {
            return $gamets;
        }
        $saved = (int) ($this->saveGet($context, self::GAMETS_KEY) ?? 0);
        return max($this->lastRecordedGamets > 0 ? $this->lastRecordedGamets : 0, $saved);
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

    /**
     * Reads timing and addiction threshold settings from plugin context with safe defaults.
     *
     * @return array{l1_hours: int, l2_hours: int, l3_hours: int, addiction_doses: int}
     */
    public static function readConfig(PluginContext $context): array
    {
        return [
            'l1_hours' => max(1, min(48, (int) $context->setting('skooma_l1_wearoff_hours'))),
            'l2_hours' => max(1, min(24, (int) $context->setting('skooma_l2_decay_hours'))),
            'l3_hours' => max(2, min(168, (int) $context->setting('skooma_l3_detox_hours'))),
            'addiction_doses' => max(2, min(10, (int) $context->setting('skooma_addiction_doses'))),
        ];
    }

    /**
     * Pure time-progression evaluator for one stored actor record.
     *
     * @param array<string, mixed> $record
     * @param array{l1_hours: int, l2_hours: int, l3_hours: int, addiction_doses: int} $cfg
     * @return array<string, mixed>
     */
    public static function resolveState(array $record, int $nowGamets, array $cfg, int $nowUnix = 0): array
    {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $stage = max(0, min(3, (int) ($record['stage'] ?? 0)));
        $addicted = (bool) ($record['addicted'] ?? false);
        $sapHaze = (bool) ($record['sap_haze'] ?? false);
        $startGamets = (int) ($record['stage_started_gamets'] ?? 0);
        $startUnix = (int) ($record['stage_started_unix'] ?? 0);
        $substance = (string) ($record['substance'] ?? 'skooma');
        $substanceLabel = (string) ($record['substance_label'] ?? 'Skooma');

        $elapsedHours = 0.0;
        if ($nowGamets > 0 && $startGamets > 0) {
            // Save rollback: if nowGamets < startGamets, treat elapsed as 0.0 instead of jumping ahead.
            $elapsedHours = $nowGamets >= $startGamets
                ? ($nowGamets - $startGamets) / self::GAMETS_PER_HOUR
                : 0.0;
        } elseif ($startUnix > 0 && $nowU > $startUnix) {
            $elapsedHours = ($nowU - $startUnix) / 3600.0;
        }

        $l1 = max(1, (int) $cfg['l1_hours']);
        $l2 = max(1, (int) $cfg['l2_hours']);
        $l3 = max(2, (int) $cfg['l3_hours']);

        $hoursLeft = 0.0;
        if ($stage === 1) {
            if ($elapsedHours < $l1) {
                $hoursLeft = $l1 - $elapsedHours;
            } elseif ($addicted) {
                $afterL1 = $elapsedHours - $l1;
                if ($afterL1 < $l3) {
                    $stage = 3;
                    $sapHaze = false;
                    $hoursLeft = $l3 - $afterL1;
                } else {
                    $stage = 0;
                    $addicted = false;
                    $sapHaze = false;
                }
            } else {
                $stage = 0;
                $sapHaze = false;
            }
        } elseif ($stage === 2) {
            if ($elapsedHours < $l2) {
                $hoursLeft = $l2 - $elapsedHours;
            } elseif ($addicted) {
                $afterL2 = $elapsedHours - $l2;
                if ($afterL2 < $l3) {
                    $stage = 3;
                    $sapHaze = false;
                    $hoursLeft = $l3 - $afterL2;
                } else {
                    $stage = 0;
                    $addicted = false;
                    $sapHaze = false;
                }
            } else {
                $afterL2 = $elapsedHours - $l2;
                if ($afterL2 < $l1) {
                    $stage = 1;
                    $hoursLeft = $l1 - $afterL2;
                } else {
                    $stage = 0;
                    $sapHaze = false;
                }
            }
        } elseif ($stage === 3) {
            if ($elapsedHours < $l3) {
                $hoursLeft = $l3 - $elapsedHours;
                $sapHaze = false;
            } else {
                $stage = 0;
                $addicted = false;
                $sapHaze = false;
            }
        }

        // Count doses within the rolling 72h window
        $doses = self::pruneDoseHistory(
            is_array($record['dose_history_gamets'] ?? null) ? $record['dose_history_gamets'] : [],
            $nowGamets,
        );
        $dosesCount = count($doses);
        if ($dosesCount === 0 && is_array($record['dose_history_unix'] ?? null)) {
            $cutoff = $nowU - (self::ADDICTION_WINDOW_HOURS * 3600);
            $dosesCount = count(array_filter(
                $record['dose_history_unix'],
                static fn (mixed $ts): bool => is_numeric($ts) && (int) $ts >= $cutoff,
            ));
        }

        $stageLabel = match ($stage) {
            1 => $sapHaze ? 'haze' : 'euphoric',
            2 => 'wired',
            3 => 'withdrawal',
            default => 'sober',
        };

        $bargain = is_array($record['bargain'] ?? null) ? $record['bargain'] : [];
        $bStatus = (string) ($bargain['status'] ?? 'none');
        $bItem = (string) ($bargain['item_label'] ?? 'skooma');
        $bGamets = (int) ($bargain['at_gamets'] ?? 0);
        $bUnix = (int) ($bargain['at_unix'] ?? 0);
        $bTurns = (int) ($bargain['turns_unpaid'] ?? 0);
        $bStiffCount = (int) ($bargain['stiffed_count'] ?? 0);

        $bElapsedHours = 0.0;
        if ($nowGamets > 0 && $bGamets > 0) {
            $bElapsedHours = $nowGamets >= $bGamets ? ($nowGamets - $bGamets) / self::GAMETS_PER_HOUR : 0.0;
        } elseif ($bUnix > 0 && $nowU > $bUnix) {
            $bElapsedHours = ($nowU - $bUnix) / 3600.0;
        }
        $bElapsedSecs = ($bUnix > 0 && $nowU > $bUnix) ? ($nowU - $bUnix) : 0;

        if ($bStatus === 'owed' && ($bElapsedHours >= 2.0 || $bElapsedSecs >= 600 || $bTurns >= 2)) {
            $bStatus = 'stiffed';
            $bStiffCount = max(1, $bStiffCount);
        } elseif ($bStatus === 'stiffed' && ($bElapsedHours >= 24.0 || $bElapsedSecs >= 14400)) {
            $bStatus = 'none';
        } elseif ($bStatus === 'paid_upfront' && $bElapsedHours >= 6.0) {
            $bStatus = 'none';
        } elseif ($bStatus === 'settled' && $bElapsedHours >= 2.0) {
            $bStatus = 'none';
        }

        $sapCollapsed = (bool) ($record['sap_collapsed'] ?? false);
        $sapCollapseGamets = (int) ($record['sap_collapse_gamets'] ?? 0);
        $sapCollapseUnix = (int) ($record['sap_collapsed_at'] ?? 0);
        $sapCollapseHours = max(1, (int) ($cfg['sap_collapse_hours'] ?? 2));
        if ($sapCollapsed) {
            $sapElapsed = 0.0;
            if ($nowGamets > 0 && $sapCollapseGamets > 0) {
                $sapElapsed = $nowGamets >= $sapCollapseGamets ? ($nowGamets - $sapCollapseGamets) / self::GAMETS_PER_HOUR : 0.0;
            } elseif ($sapCollapseUnix > 0 && $nowU > $sapCollapseUnix) {
                $sapElapsed = ($nowU - $sapCollapseUnix) / 3600.0;
            }
            if ($sapElapsed >= $sapCollapseHours) {
                $sapCollapsed = false;
            }
        }

        return [
            'actor_key' => (string) ($record['actor_key'] ?? ''),
            'character_id' => (int) ($record['character_id'] ?? 0),
            'name' => (string) ($record['name'] ?? ''),
            'is_player' => (bool) ($record['is_player'] ?? false),
            'stage' => $stage,
            'stage_label' => $sapCollapsed ? 'sap_collapsed' : $stageLabel,
            'hours_left' => round(max(0.0, $hoursLeft), 1),
            'doses_72h' => $dosesCount,
            'addicted' => $addicted,
            'substance' => $substance,
            'substance_label' => $substanceLabel,
            'sap_haze' => $sapHaze,
            'sap_collapsed' => $sapCollapsed,
            'sap_doses' => (int) ($record['sap_doses'] ?? 0),
            'bargain_status' => $bStatus,
            'bargain_item' => $bItem,
            'stiffed_count' => $bStiffCount,
            'bargain_blocked' => $bStatus === 'stiffed',
            'had_speed_boost' => (bool) ($record['had_speed_boost'] ?? false),
        ];
    }

    /**
     * Records a substance dose with automatic deduplication across game.event.received,
     * game.event.recorded, and core.action.completed.
     *
     * @param array{kind: string, label: string, potency: int, sap_haze: bool, mild: bool} $classified
     * @return array<string, mixed>
     */
    public function recordDose(
        PluginContext $context,
        int $characterId,
        string $name,
        bool $isPlayer,
        array $classified,
        int $gamets = 0,
        int $nowUnix = 0,
    ): array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, $isPlayer);

        $existing = is_array($actors[$key] ?? null) ? $actors[$key] : [
            'actor_key' => $key,
            'character_id' => $isPlayer ? 0 : max(0, $characterId),
            'name' => $isPlayer ? ($name !== '' ? $name : 'Player') : trim($name),
            'is_player' => $isPlayer,
            'stage' => 0,
            'addicted' => false,
            'sap_haze' => false,
            'substance' => $classified['kind'],
            'substance_label' => $classified['label'],
            'stage_started_gamets' => 0,
            'stage_started_unix' => 0,
            'last_dose_gamets' => 0,
            'last_dose_unix' => 0,
            'last_dose_kind' => '',
            'dose_history_gamets' => [],
            'dose_history_unix' => [],
        ];

        $effectiveGamets = $this->latestGamets($context, $gamets);
        if ($gamets > 0) {
            $this->recordClock($context, $gamets);
        }

        // Deduplicate identical dose events reported across multiple CHIM 4 hooks
        $lastGamets = (int) ($existing['last_dose_gamets'] ?? 0);
        $lastUnix = (int) ($existing['last_dose_unix'] ?? 0);
        $lastKind = (string) ($existing['last_dose_kind'] ?? '');
        $isDupe = false;
        if ($lastKind === $classified['kind']) {
            if ($effectiveGamets > 0 && $lastGamets > 0 && abs($effectiveGamets - $lastGamets) <= self::DEDUPE_GAMETS_WINDOW) {
                $isDupe = true;
            } elseif ($effectiveGamets === 0 && $lastUnix > 0 && abs($nowU - $lastUnix) <= self::DEDUPE_UNIX_WINDOW) {
                $isDupe = true;
            }
        }
        if ($isDupe) {
            return self::resolveState($existing, $effectiveGamets, $cfg, $nowU);
        }

        // Resolve current stage before applying the new dose
        $current = self::resolveState($existing, $effectiveGamets, $cfg, $nowU);
        $curStage = (int) $current['stage'];
        $addicted = (bool) $current['addicted'];

        $mild = (bool) ($classified['mild'] ?? false);
        $potency = max(1, (int) ($classified['potency'] ?? 1));
        $isSap = (bool) ($classified['sap_haze'] ?? false);

        if ($potency >= 2) {
            $newStage = 2;
        } elseif ($mild) {
            $newStage = match ($curStage) {
                2 => 2,
                default => 1, // 0->1, 1->1 (refresh), 3->1 (takes edge off withdrawal)
            };
        } else {
            $newStage = match ($curStage) {
                0 => 1,
                1 => 2,
                2 => 2,
                3 => 2, // Addiction treadmill back to peak
                default => 1,
            };
        }

        $doseHistGamets = self::pruneDoseHistory(
            is_array($existing['dose_history_gamets'] ?? null) ? $existing['dose_history_gamets'] : [],
            $effectiveGamets,
        );
        if ($effectiveGamets > 0) {
            $doseHistGamets[] = $effectiveGamets;
        }

        $unixCutoff = $nowU - (self::ADDICTION_WINDOW_HOURS * 3600);
        $doseHistUnix = array_values(array_filter(
            array_map('intval', is_array($existing['dose_history_unix'] ?? null) ? $existing['dose_history_unix'] : []),
            static fn (int $ts): bool => $ts >= $unixCutoff,
        ));
        $doseHistUnix[] = $nowU;

        $recentCount = $effectiveGamets > 0 ? count($doseHistGamets) : count($doseHistUnix);
        if ($recentCount >= $cfg['addiction_doses']) {
            $addicted = true;
        }

        $existing['actor_key'] = $key;
        if (!$isPlayer && $characterId > 0) {
            $existing['character_id'] = $characterId;
        }
        if ($name !== '') {
            $existing['name'] = trim($name);
        }
        $existing['is_player'] = $isPlayer;
        $existing['stage'] = $newStage;
        $existing['addicted'] = $addicted;
        $existing['sap_haze'] = $isSap;
        $existing['substance'] = $classified['kind'];
        $existing['substance_label'] = $classified['label'];
        $existing['stage_started_gamets'] = $effectiveGamets;
        $existing['stage_started_unix'] = $nowU;
        $existing['last_dose_gamets'] = $effectiveGamets;
        $existing['last_dose_unix'] = $nowU;
        $existing['last_dose_kind'] = $classified['kind'];
        $existing['dose_history_gamets'] = array_slice($doseHistGamets, -20);
        $existing['dose_history_unix'] = array_slice($doseHistUnix, -20);
        $existing['had_speed_boost'] = $newStage === 2 ? true : (bool) ($existing['had_speed_boost'] ?? false);
        if ($isSap) {
            $existing['sap_doses'] = (int) ($existing['sap_doses'] ?? 0) + 1;
        } else {
            $existing['sap_doses'] = 0;
        }

        $curBargain = is_array($existing['bargain'] ?? null) ? $existing['bargain'] : [];
        if (in_array((string) ($curBargain['status'] ?? ''), ['owed', 'in_scene_owed', 'paid_upfront'], true)) {
            $curBargain['status'] = 'settled';
            $curBargain['item_label'] = $classified['label'];
            $curBargain['at_gamets'] = $effectiveGamets;
            $curBargain['at_unix'] = $nowU;
            $curBargain['turns_unpaid'] = 0;
            $existing['bargain'] = $curBargain;
        }

        $actors[$key] = $existing;
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($existing, $effectiveGamets, $cfg, $nowU);
    }

    /**
     * Manual stage setter for the Web UI test / override buttons (L1, L2, L3, Sap, Sober).
     *
     * @return array<string, mixed>
     */
    public function setManualStage(
        PluginContext $context,
        int $characterId,
        string $name,
        bool $isPlayer,
        int $stage,
        string $substance = 'skooma',
        int $nowUnix = 0,
    ): array {
        $stage = max(0, min(3, $stage));
        if ($stage === 0) {
            $this->soberActor($context, $characterId, $name, $isPlayer);
            return [
                'actor_key' => $isPlayer ? 'player' : ($characterId > 0 ? 'cid:' . $characterId : 'name:' . strtolower(trim($name))),
                'character_id' => $isPlayer ? 0 : $characterId,
                'name' => $isPlayer ? ($name !== '' ? $name : 'Player') : trim($name),
                'is_player' => $isPlayer,
                'stage' => 0,
                'stage_label' => 'sober',
                'hours_left' => 0.0,
                'doses_72h' => 0,
                'addicted' => false,
                'substance' => 'skooma',
                'substance_label' => 'Skooma',
                'sap_haze' => false,
            ];
        }

        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $gamets = $this->latestGamets($context, 0);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, $isPlayer);

        $isSap = $substance === 'sleeping_tree_sap';
        $label = match ($substance) {
            'sleeping_tree_sap' => 'Sleeping Tree Sap',
            'redwater_skooma' => 'Redwater Skooma',
            'moon_sugar' => 'Moon Sugar',
            default => 'Skooma',
        };

        $existing = is_array($actors[$key] ?? null) ? $actors[$key] : [];
        $existing['actor_key'] = $key;
        $existing['character_id'] = $isPlayer ? 0 : max(0, $characterId);
        $existing['name'] = $isPlayer ? ($name !== '' ? $name : 'Player') : (trim($name) !== '' ? trim($name) : (string) ($existing['name'] ?? 'NPC #' . $characterId));
        $existing['is_player'] = $isPlayer;
        $existing['stage'] = $stage;
        $existing['addicted'] = $stage === 3 ? true : (bool) ($existing['addicted'] ?? false);
        $existing['sap_haze'] = $isSap && $stage === 1;
        $existing['substance'] = $substance;
        $existing['substance_label'] = $label;
        $existing['stage_started_gamets'] = $gamets;
        $existing['stage_started_unix'] = $nowU;
        $existing['last_dose_gamets'] = (int) ($existing['last_dose_gamets'] ?? 0);
        $existing['last_dose_unix'] = (int) ($existing['last_dose_unix'] ?? 0);
        $existing['last_dose_kind'] = (string) ($existing['last_dose_kind'] ?? '');
        $existing['dose_history_gamets'] = is_array($existing['dose_history_gamets'] ?? null) ? $existing['dose_history_gamets'] : [];
        $existing['dose_history_unix'] = is_array($existing['dose_history_unix'] ?? null) ? $existing['dose_history_unix'] : [];
        $existing['had_speed_boost'] = $stage === 2 ? true : (bool) ($existing['had_speed_boost'] ?? false);

        $actors[$key] = $existing;
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($existing, $gamets, $cfg, $nowU);
    }

    /**
     * Marks an actor as collapsed in a Sleeping Tree Sap stupor.
     *
     * @return array<string, mixed>
     */
    public function triggerSapCollapse(
        PluginContext $context,
        int $characterId,
        string $name,
        bool $isPlayer = false,
        int $gamets = 0,
        int $nowUnix = 0,
    ): array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, $isPlayer);
        $rec = is_array($actors[$key] ?? null) ? $actors[$key] : [
            'actor_key' => $key,
            'character_id' => $isPlayer ? 0 : max(0, $characterId),
            'name' => $isPlayer ? 'Player' : trim($name),
            'is_player' => $isPlayer,
            'stage' => 1,
            'addicted' => false,
            'substance' => 'sleeping_tree_sap',
            'substance_label' => 'Sleeping Tree Sap',
            'stage_started_gamets' => $effectiveGamets,
            'stage_started_unix' => $nowU,
        ];
        $rec['stage'] = max(1, (int) ($rec['stage'] ?? 1));
        $rec['sap_haze'] = true;
        $rec['substance'] = 'sleeping_tree_sap';
        $rec['substance_label'] = 'Sleeping Tree Sap';
        $rec['sap_collapsed'] = true;
        $rec['sap_collapsed_at'] = $nowU;
        $rec['sap_collapse_gamets'] = $effectiveGamets;
        $actors[$key] = $rec;
        $this->saveSet($context, self::STORE_KEY, $actors);
        return self::resolveState($rec, $effectiveGamets, $cfg, $nowU);
    }

    /**
     * Rouses an actor from a Sleeping Tree Sap collapse.
     *
     * @return array<string, mixed>|null
     */
    public function rouseSapActor(
        PluginContext $context,
        int $characterId,
        string $name,
        bool $isPlayer = false,
        int $nowUnix = 0,
    ): ?array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $gamets = $this->latestGamets($context, 0);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, $isPlayer);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            return null;
        }
        $actors[$key]['sap_collapsed'] = false;
        $actors[$key]['sap_collapsed_at'] = 0;
        $actors[$key]['sap_collapse_gamets'] = 0;
        $actors[$key]['sap_roused_at'] = $nowU;
        $this->saveSet($context, self::STORE_KEY, $actors);
        return self::resolveState($actors[$key], $gamets, $cfg, $nowU);
    }

    /**
     * Clears one actor's substance state (manual sober-up, death, or resurrection).
     */
    public function soberActor(PluginContext $context, int $characterId, string $name = '', bool $isPlayer = false): bool
    {
        $actors = $this->loadAllRaw($context);
        $removed = false;

        if ($isPlayer) {
            if (isset($actors['player'])) {
                unset($actors['player']);
                $removed = true;
            }
        } else {
            if ($characterId > 0 && isset($actors['cid:' . $characterId])) {
                unset($actors['cid:' . $characterId]);
                $removed = true;
            }
            $lower = strtolower(trim($name));
            if ($lower !== '' && isset($actors['name:' . $lower])) {
                unset($actors['name:' . $lower]);
                $removed = true;
            }
        }

        if ($removed) {
            $this->saveSet($context, self::STORE_KEY, $actors);
        }
        return $removed;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getActorState(
        PluginContext $context,
        int $characterId,
        string $name = '',
        int $gamets = 0,
        int $nowUnix = 0,
    ): ?array {
        $actors = $this->loadAllRaw($context);
        $record = null;
        if ($characterId > 0 && is_array($actors['cid:' . $characterId] ?? null)) {
            $record = $actors['cid:' . $characterId];
        } else {
            $lower = strtolower(trim($name));
            if ($lower !== '' && is_array($actors['name:' . $lower] ?? null)) {
                $record = $actors['name:' . $lower];
            }
        }
        if ($record === null) {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        return self::resolveState($record, $effectiveGamets, self::readConfig($context), $nowUnix);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPlayerState(PluginContext $context, int $gamets = 0, int $nowUnix = 0): ?array
    {
        $actors = $this->loadAllRaw($context);
        if (!is_array($actors['player'] ?? null)) {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        return self::resolveState($actors['player'], $effectiveGamets, self::readConfig($context), $nowUnix);
    }

    /**
     * Returns all tracked actors with resolved live stage, hours remaining, and dose counts.
     *
     * @return list<array<string, mixed>>
     */
    public function allActors(PluginContext $context, int $gamets = 0, int $nowUnix = 0): array
    {
        $actors = $this->loadAllRaw($context);
        if ($actors === []) {
            return [];
        }
        $cfg = self::readConfig($context);
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $out = [];
        foreach ($actors as $record) {
            if (!is_array($record)) {
                continue;
            }
            $out[] = self::resolveState($record, $effectiveGamets, $cfg, $nowUnix);
        }
        usort($out, static function (array $a, array $b): int {
            if ((bool) $a['is_player'] !== (bool) $b['is_player']) {
                return (bool) $a['is_player'] ? -1 : 1;
            }
            if ((int) $b['stage'] !== (int) $a['stage']) {
                return (int) $b['stage'] <=> (int) $a['stage'];
            }
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });
        return $out;
    }

    /**
     * Computes CHIM 4 native ffmpeg TTS voice parameters for the active Skooma stage.
     *
     * @param array<string, mixed>|null $state
     * @return array{tempo: float, pitch?: float, wobble?: float}|null
     */
    public function ttsVoiceParamsForState(?array $state, PluginContext $context): ?array
    {
        if (!$context->setting('skooma_enabled') || !$context->setting('skooma_tts_fx_enabled')) {
            return null;
        }
        if ($state === null) {
            return null;
        }
        $stage = (int) ($state['stage'] ?? 0);
        if ($stage <= 0) {
            return null;
        }
        $sapHaze = (bool) ($state['sap_haze'] ?? false);
        if ($sapHaze && $stage === 1) {
            return [
                'tempo' => 0.90,
                'pitch' => -0.4,
                'wobble' => 0.25,
            ];
        }

        return match ($stage) {
            1 => [
                'tempo' => self::clampTempo((float) $context->setting('skooma_tts_tempo_1')),
                'pitch' => 0.4,
            ],
            2 => [
                'tempo' => self::clampTempo((float) $context->setting('skooma_tts_tempo_2')),
                'pitch' => 0.8,
                'wobble' => 0.12,
            ],
            3 => [
                'tempo' => self::clampTempo((float) $context->setting('skooma_tts_tempo_3')),
                'pitch' => -0.5,
                'wobble' => 0.28,
            ],
            default => null,
        };
    }

    /**
     * Records a Skooma / Redwater / Moon Sugar handover to an NPC (paid_upfront or settled).
     *
     * @return array<string, mixed>|null
     */
    public function recordBottleReceived(
        PluginContext $context,
        int $characterId,
        string $name,
        string $itemLabel,
        int $gamets = 0,
        int $nowUnix = 0,
    ): ?array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $resolved = self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
        $curBargain = (string) $resolved['bargain_status'];

        if ((int) $resolved['stage'] < 3 && !in_array($curBargain, ['owed', 'in_scene_owed', 'stiffed'], true)) {
            return null;
        }

        $newStatus = in_array($curBargain, ['owed', 'in_scene_owed', 'stiffed'], true) ? 'settled' : 'paid_upfront';
        $prevStiff = (int) ($resolved['stiffed_count'] ?? 0);
        $actors[$key]['bargain'] = [
            'status' => $newStatus,
            'item_label' => $itemLabel !== '' ? $itemLabel : 'skooma',
            'at_gamets' => $effectiveGamets,
            'at_unix' => $nowU,
            'turns_unpaid' => 0,
            'stiffed_count' => $prevStiff,
        ];
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
    }

    /**
     * Transitions an L3 bargaining NPC into in_scene_owed (or settled if already paid_upfront).
     *
     * @return array<string, mixed>|null
     */
    public function recordBargainSceneStarted(
        PluginContext $context,
        int $characterId,
        string $name,
        int $gamets = 0,
        int $nowUnix = 0,
    ): ?array {
        if (!(bool) $context->setting('skooma_addiction_bargain')) {
            return null;
        }
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $resolved = self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
        if ((int) $resolved['stage'] < 3) {
            return null;
        }
        $curBargain = (string) $resolved['bargain_status'];
        if ($curBargain === 'stiffed') {
            return null;
        }

        $newStatus = $curBargain === 'paid_upfront' ? 'settled' : 'in_scene_owed';
        $actors[$key]['bargain'] = [
            'status' => $newStatus,
            'item_label' => (string) ($resolved['bargain_item'] ?: 'skooma'),
            'at_gamets' => $effectiveGamets,
            'at_unix' => $nowU,
            'turns_unpaid' => 0,
            'stiffed_count' => (int) ($resolved['stiffed_count'] ?? 0),
        ];
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
    }

    /**
     * When a scene ends while in_scene_owed, transitions to owed so the NPC demands payment now.
     *
     * @return array<string, mixed>|null
     */
    public function recordBargainSceneEnded(
        PluginContext $context,
        int $characterId,
        string $name,
        int $gamets = 0,
        int $nowUnix = 0,
    ): ?array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            return null;
        }
        $cur = is_array($actors[$key]['bargain'] ?? null) ? $actors[$key]['bargain'] : [];
        if (($cur['status'] ?? '') !== 'in_scene_owed') {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $actors[$key]['bargain'] = [
            'status' => 'owed',
            'item_label' => (string) ($cur['item_label'] ?? 'skooma'),
            'at_gamets' => $effectiveGamets,
            'at_unix' => $nowU,
            'turns_unpaid' => 0,
            'stiffed_count' => (int) ($cur['stiffed_count'] ?? 0),
        ];
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
    }

    /**
     * Counts an unpaid dialogue turn after an owed scene; flips to stiffed at 2 turns.
     *
     * @return array<string, mixed>|null
     */
    public function recordBargainTurnTick(
        PluginContext $context,
        int $characterId,
        string $name,
        int $gamets = 0,
        int $nowUnix = 0,
    ): ?array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            return null;
        }
        $cur = is_array($actors[$key]['bargain'] ?? null) ? $actors[$key]['bargain'] : [];
        if (($cur['status'] ?? '') !== 'owed') {
            return null;
        }
        $effectiveGamets = $this->latestGamets($context, $gamets);
        $turns = ((int) ($cur['turns_unpaid'] ?? 0)) + 1;
        $justStiffed = false;
        if ($turns >= 2) {
            $cur['status'] = 'stiffed';
            $cur['stiffed_count'] = ((int) ($cur['stiffed_count'] ?? 0)) + 1;
            $cur['at_gamets'] = $effectiveGamets;
            $cur['at_unix'] = $nowU;
            $justStiffed = true;
        }
        $cur['turns_unpaid'] = $turns;
        $actors[$key]['bargain'] = $cur;
        $this->saveSet($context, self::STORE_KEY, $actors);

        $state = self::resolveState($actors[$key], $effectiveGamets, $cfg, $nowU);
        $state['just_stiffed'] = $justStiffed;
        return $state;
    }

    /**
     * Manual helper for Web UI testing of the stiffed betrayal state.
     *
     * @return array<string, mixed>
     */
    public function markStiffedManual(
        PluginContext $context,
        int $characterId,
        string $name,
        int $nowUnix = 0,
    ): array {
        $nowU = $nowUnix > 0 ? $nowUnix : time();
        $cfg = self::readConfig($context);
        $gamets = $this->latestGamets($context, 0);
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (!isset($actors[$key]) || !is_array($actors[$key])) {
            $this->setManualStage($context, $characterId, $name, false, 3, 'skooma', $nowU);
            $actors = $this->loadAllRaw($context);
        }
        $prev = is_array($actors[$key]['bargain'] ?? null) ? $actors[$key]['bargain'] : [];
        $actors[$key]['bargain'] = [
            'status' => 'stiffed',
            'item_label' => 'skooma',
            'at_gamets' => $gamets,
            'at_unix' => $nowU,
            'turns_unpaid' => 2,
            'stiffed_count' => ((int) ($prev['stiffed_count'] ?? 0)) + 1,
        ];
        $this->saveSet($context, self::STORE_KEY, $actors);

        return self::resolveState($actors[$key], $gamets, $cfg, $nowU);
    }

    public function markSpeedBoostCleared(PluginContext $context, int $characterId, string $name = ''): void
    {
        $actors = $this->loadAllRaw($context);
        $key = $this->resolveAndMigrateKey($actors, $characterId, $name, false);
        if (isset($actors[$key]) && is_array($actors[$key]) && !empty($actors[$key]['had_speed_boost'])) {
            $actors[$key]['had_speed_boost'] = false;
            $this->saveSet($context, self::STORE_KEY, $actors);
        }
    }

    public function canTriggerBark(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($characterId <= 0 || $cooldownSeconds <= 0) {
            return $characterId > 0;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $actors = $this->loadAllRaw($context);
        $last = (int) ($actors['cid:' . $characterId]['last_bark_unix'] ?? 0);
        return $last === 0 || ($now - $last) >= $cooldownSeconds;
    }

    public function markBark(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        if ($characterId <= 0) {
            return;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $actors = $this->loadAllRaw($context);
        if (isset($actors['cid:' . $characterId]) && is_array($actors['cid:' . $characterId])) {
            $actors['cid:' . $characterId]['last_bark_unix'] = $now;
            $this->saveSet($context, self::STORE_KEY, $actors);
        }
    }

    public function canTriggerIdle(PluginContext $context, int $characterId, int $cooldownSeconds = 25, int $nowUnix = 0): bool
    {
        if ($characterId <= 0) {
            return false;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $actors = $this->loadAllRaw($context);
        $last = (int) ($actors['cid:' . $characterId]['last_idle_unix'] ?? 0);
        return $last === 0 || ($now - $last) >= $cooldownSeconds;
    }

    public function markIdle(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        if ($characterId <= 0) {
            return;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $actors = $this->loadAllRaw($context);
        if (isset($actors['cid:' . $characterId]) && is_array($actors['cid:' . $characterId])) {
            $actors['cid:' . $characterId]['last_idle_unix'] = $now;
            $this->saveSet($context, self::STORE_KEY, $actors);
        }
    }

    public static function pickStageIdle(int $stage, bool $sapHaze = false, bool $postDose = false, int $seed = 0): string
    {
        if ($postDose) {
            return $sapHaze ? 'IdleWarmHands' : 'IdleCivilWarCheer';
        }
        if ($stage === 1 && $sapHaze) {
            return 'IdleWarmHands';
        }
        $pool = match ($stage) {
            1 => ['IdleLaugh', 'IdleApplaud2', 'IdleGetAttention'],
            2 => ['IdleCiceroDance1', 'IdleCiceroDance2', 'IdleCiceroDance3', 'IdleCiceroAgitated'],
            3 => ['IdleWipeBrow', 'IdleSleepNod', 'IdleWarmHands'],
            default => [],
        };
        if ($pool === []) {
            return '';
        }
        $idx = abs($seed > 0 ? $seed : time()) % count($pool);
        return $pool[$idx];
    }

    public static function speedDeltaForStage(int $stage, PluginContext $context): float
    {
        if ($stage !== 2) {
            return 0.0;
        }
        try {
            return (float) max(0, min(35, (int) $context->setting('skooma_speed_boost')));
        } catch (\Throwable) {
            return 0.0;
        }
    }

    public function clearAll(PluginContext $context): void
    {
        $this->saveSet($context, self::STORE_KEY, []);
        $this->saveSet($context, self::GAMETS_KEY, 0);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadAllRaw(PluginContext $context): array
    {
        $raw = $this->saveGet($context, self::STORE_KEY);
        return is_array($raw) ? $raw : [];
    }

    /**
     * Resolves canonical actor key and migrates name-keyed records into cid-keyed records.
     *
     * @param array<string, array<string, mixed>> $actors
     */
    private function resolveAndMigrateKey(array &$actors, int $characterId, string $name, bool $isPlayer): string
    {
        if ($isPlayer) {
            return 'player';
        }
        $lower = strtolower(trim($name));
        if ($characterId > 0) {
            $cidKey = 'cid:' . $characterId;
            if (!isset($actors[$cidKey]) && $lower !== '' && isset($actors['name:' . $lower])) {
                $actors[$cidKey] = $actors['name:' . $lower];
                $actors[$cidKey]['actor_key'] = $cidKey;
                $actors[$cidKey]['character_id'] = $characterId;
                unset($actors['name:' . $lower]);
            }
            return $cidKey;
        }
        return 'name:' . ($lower !== '' ? $lower : 'unknown');
    }

    /**
     * @param list<mixed> $history
     * @return list<int>
     */
    private static function pruneDoseHistory(array $history, int $nowGamets): array
    {
        if ($nowGamets <= 0) {
            return [];
        }
        $windowGamets = self::ADDICTION_WINDOW_HOURS * self::GAMETS_PER_HOUR;
        $minGamets = max(0, $nowGamets - $windowGamets);
        $out = [];
        foreach ($history as $ts) {
            if (!is_numeric($ts)) {
                continue;
            }
            $val = (int) $ts;
            if ($val >= $minGamets && $val <= $nowGamets) {
                $out[] = $val;
            }
        }
        return $out;
    }

    private static function clampTempo(float $tempo): float
    {
        if (!is_finite($tempo)) {
            return 1.0;
        }
        return round(max(0.5, min(2.0, $tempo)), 2);
    }
}
