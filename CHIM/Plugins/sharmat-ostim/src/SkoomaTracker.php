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

    /**
     * Records the newest observed game clock timestamp.
     * Rewinds cleanly when loading an earlier save with a smaller gamets.
     */
    public function recordClock(PluginContext $context, int $gamets): void
    {
        if ($gamets <= 0) {
            return;
        }
        $prev = (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
        if ($gamets !== $prev) {
            $context->saveStore()->set(self::GAMETS_KEY, $gamets);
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

        return [
            'actor_key' => (string) ($record['actor_key'] ?? ''),
            'character_id' => (int) ($record['character_id'] ?? 0),
            'name' => (string) ($record['name'] ?? ''),
            'is_player' => (bool) ($record['is_player'] ?? false),
            'stage' => $stage,
            'stage_label' => $stageLabel,
            'hours_left' => round(max(0.0, $hoursLeft), 1),
            'doses_72h' => $dosesCount,
            'addicted' => $addicted,
            'substance' => $substance,
            'substance_label' => $substanceLabel,
            'sap_haze' => $sapHaze,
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

        $effectiveGamets = $gamets > 0 ? $gamets : (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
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

        $actors[$key] = $existing;
        $context->saveStore()->set(self::STORE_KEY, $actors);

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
        $gamets = (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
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

        $actors[$key] = $existing;
        $context->saveStore()->set(self::STORE_KEY, $actors);

        return self::resolveState($existing, $gamets, $cfg, $nowU);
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
            $context->saveStore()->set(self::STORE_KEY, $actors);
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
        $effectiveGamets = $gamets > 0 ? $gamets : (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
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
        $effectiveGamets = $gamets > 0 ? $gamets : (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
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
        $effectiveGamets = $gamets > 0 ? $gamets : (int) ($context->saveStore()->get(self::GAMETS_KEY) ?? 0);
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

    public function clearAll(PluginContext $context): void
    {
        $context->saveStore()->set(self::STORE_KEY, []);
        $context->saveStore()->set(self::GAMETS_KEY, 0);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadAllRaw(PluginContext $context): array
    {
        $raw = $context->saveStore()->get(self::STORE_KEY);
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
