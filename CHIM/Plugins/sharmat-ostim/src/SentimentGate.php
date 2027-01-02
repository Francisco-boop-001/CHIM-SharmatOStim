<?php

/**
 * Sentiment-based eligibility gate and protected-actor guard for sharmat-ostim actions.
 *
 * Uses CHIM 4's native 17-dimension Title Case Sentiment vectors (Love, Affection, Desire,
 * Trust, Distrust, Resentment, Fear, Hate, Contempt, Jealousy, ...).
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\SentimentManager\SentimentManager;
use Closure;
use Throwable;

final class SentimentGate
{
    public const CATEGORY_AFFECTION_LIGHT = 'affection_light';
    public const CATEGORY_AFFECTION_DEEP = 'affection_deep';
    public const CATEGORY_SEXUAL = 'sexual';
    public const CATEGORY_SEXUAL_ANAL = 'sexual_anal';
    public const CATEGORY_ALWAYS = 'always';
    public const CATEGORY_REFUSE = 'refuse';

    /** @var list<string> Lowercase names hard-blocked from intimate/undress actions. */
    private const PROTECTED_ACTOR_NAMES = [
        'runa fair-shield',
    ];

    /** @var Closure(string, int, int): (?array<string, mixed>) */
    private Closure $resolver;

    /** @var array<string, array<string, int>|null> Per-instance memo keyed by pt|cid|gamets */
    private array $vectorCache = [];

    /**
     * @param (callable(string, int, int): (?array<string, mixed>))|null $resolver Optional test double for SentimentManager::currentTowardPlayer.
     */
    public function __construct(?callable $resolver = null)
    {
        if ($resolver !== null) {
            $this->resolver = Closure::fromCallable($resolver);
        } else {
            $this->resolver = static function (string $playthroughId, int $characterId, int $gamets): ?array {
                try {
                    return SentimentManager::currentTowardPlayer($playthroughId, $characterId, $gamets);
                } catch (Throwable) {
                    return null;
                }
            };
        }
    }

    /**
     * Returns true when the actor name matches the hard-blocked minor exclusion list.
     */
    public static function isProtectedMinorName(?string $name): bool
    {
        if ($name === null) {
            return false;
        }
        $normalized = strtolower(trim($name));
        return $normalized !== '' && in_array($normalized, self::PROTECTED_ACTOR_NAMES, true);
    }

    /**
     * Reads the current sentiment vector toward the player for one NPC, or null when unavailable.
     *
     * @return array<string, int>|null
     */
    public function vectorFor(string $playthroughId, int $characterId, int $gamets): ?array
    {
        if ($playthroughId === '' || $characterId <= 0) {
            return null;
        }
        $cacheKey = $playthroughId . '|' . $characterId . '|' . $gamets;
        if (array_key_exists($cacheKey, $this->vectorCache)) {
            return $this->vectorCache[$cacheKey];
        }
        $snapshot = ($this->resolver)($playthroughId, $characterId, $gamets);
        if (!is_array($snapshot) || !is_array($snapshot['vector'] ?? null)) {
            if (count($this->vectorCache) > 64) {
                $this->vectorCache = [];
            }
            return $this->vectorCache[$cacheKey] = null;
        }
        $vector = [];
        foreach ($snapshot['vector'] as $key => $value) {
            if (is_string($key) && is_numeric($value)) {
                $vector[$key] = (int) $value;
            }
        }
        if (count($this->vectorCache) > 64) {
            $this->vectorCache = [];
        }
        return $this->vectorCache[$cacheKey] = $vector;
    }

    public function flushCache(): void
    {
        $this->vectorCache = [];
    }

    /**
     * Counts living human/adult bystanders near the player/NPC (excluding the player,
     * the answering NPC, creatures when ignored, dead actors, and far actors).
     *
     * @return array{count: int, names: list<string>}
     */
    public static function countWitnesses(
        ContextSectionsPayload $payload,
        PluginContext $context,
        ?int $npcCid,
        ?string $npcName,
        float $maxDistance = 750.0,
        bool $ignoreCreatures = true,
    ): array {
        $npcLower = strtolower(trim((string) ($npcName ?? '')));
        $names = [];
        $seen = [];

        $addName = static function (string $nm) use (&$names, &$seen, $npcLower): void {
            $trim = trim($nm);
            $low = strtolower($trim);
            if ($trim === '' || $low === 'player' || ($npcLower !== '' && $low === $npcLower) || isset($seen[$low])) {
                return;
            }
            $seen[$low] = true;
            $names[] = $trim;
        };

        $rawRows = $payload->sections['nearbyActors'] ?? null;
        if (is_array($rawRows)) {
            foreach ($rawRows as $row) {
                if (is_string($row)) {
                    $addName($row);
                    continue;
                }
                if (!is_array($row)) {
                    continue;
                }
                if (!empty($row['dead']) || ($ignoreCreatures && !empty($row['is_creature'])) || !empty($row['far']) || !empty($row['player'])) {
                    continue;
                }
                if (isset($row['distance']) && is_numeric($row['distance']) && (float) $row['distance'] > $maxDistance) {
                    continue;
                }
                $rcid = isset($row['character_id']) && is_numeric($row['character_id'])
                    ? (int) $row['character_id']
                    : (isset($row['characterId']) && is_numeric($row['characterId']) ? (int) $row['characterId'] : 0);
                if ($npcCid !== null && $npcCid > 0 && $rcid === $npcCid) {
                    continue;
                }
                $nm = (string) ($row['name'] ?? ($row['display_name'] ?? ''));
                $addName($nm);
            }
            return ['count' => count($names), 'names' => $names];
        }

        try {
            $worldNearby = $context->core()->world()->nearbyActors();
            if (is_array($worldNearby)) {
                foreach (is_array($worldNearby['actors'] ?? null) ? $worldNearby['actors'] : [] as $actor) {
                    if (!is_array($actor)) {
                        continue;
                    }
                    $rcid = (int) ($actor['characterId'] ?? 0);
                    if ($npcCid !== null && $npcCid > 0 && $rcid === $npcCid) {
                        continue;
                    }
                    $addName((string) ($actor['name'] ?? ''));
                }
                foreach (is_array($worldNearby['others'] ?? null) ? $worldNearby['others'] : [] as $other) {
                    if (!is_array($other) || !empty($other['dead']) || ($ignoreCreatures && !empty($other['is_creature'])) || !empty($other['far'])) {
                        continue;
                    }
                    if (isset($other['distance']) && is_numeric($other['distance']) && (float) $other['distance'] > $maxDistance) {
                        continue;
                    }
                    $addName((string) ($other['name'] ?? ''));
                }
            }
        } catch (Throwable) {
            // No world snapshot available offline.
        }

        return ['count' => count($names), 'names' => $names];
    }

    /**
     * Checks whether the NPC's privacy preference blocks an act given $witnessCount.
     *
     * @param array<string, mixed>|null $profile
     */
    public static function isPrivacyBlocked(?array $profile, int $witnessCount, int $opportunisticMax = 2): bool
    {
        if ($witnessCount <= 0) {
            return false;
        }
        $pref = strtolower(trim((string) ($profile['privacy_preference'] ?? 'discreet')));
        return match ($pref) {
            'exhibitionist' => false,
            'opportunistic' => $witnessCount > max(0, $opportunisticMax),
            default => true, // discreet
        };
    }

    /**
     * Full diagnostic evaluator returning allowed/blocked status, exact human-readable
     * reason, and effective thresholds after bold/skooma/arousal modifiers.
     *
     * @param array<string, mixed> $thresholds
     * @param array<string, int>|null $vector
     * @param array<string, mixed>|null $profile
     * @param array<string, bool|int> $tuning
     * @return array{
     *   allowed: bool,
     *   reason: string,
     *   effective: array{
     *     min_hug: int,
     *     min_kiss: int,
     *     min_sex: int,
     *     min_anal: int,
     *     effective_desire: int,
     *     arousal_bonus: int,
     *     max_negative: int
     *   }
     * }
     */
    public static function explain(
        string $category,
        ?string $actorName,
        ?array $vector,
        array $thresholds,
        ?array $profile = null,
        ?string $actionName = null,
        int $skoomaStage = 0,
        bool $bargainBlocked = false,
        int $arousal = 0,
        int $witnessCount = 0,
        bool $workerUnpaidBlock = false,
        array $tuning = [],
    ): array {
        $arousalEnabled = (bool) ($thresholds['enable_arousal_warmup'] ?? false);
        $arousalBonusPct = max(0, min(100, (int) ($tuning['arousal_desire_bonus_pct'] ?? 50)));
        $arousalBonus = $arousalEnabled ? ArousalTracker::arousalBonusForDesire($arousal, $arousalBonusPct) : 0;

        $boldMode = (bool) ($thresholds['bold_mode'] ?? false) || (bool) ($profile['is_bold'] ?? false);
        $boldDiscountPct = max(0, min(90, (int) ($tuning['bold_mode_discount_pct'] ?? 50)));
        $skoomaAffects = (bool) ($thresholds['skooma_affects_intimacy'] ?? false);
        $sk1Drop = max(0, min(50, (int) ($tuning['skooma_l1_threshold_drop'] ?? 10)));
        $sk2Drop = max(0, min(60, (int) ($tuning['skooma_l2_threshold_drop'] ?? 20)));
        $sk2AnalDrop = max(0, min(50, (int) ($tuning['skooma_l2_anal_drop'] ?? 10)));
        $oppMax = max(0, (int) ($tuning['opportunistic_max_witnesses'] ?? 2));
        $witnessBlocksUndress = array_key_exists('witness_blocks_undress', $tuning) ? (bool) $tuning['witness_blocks_undress'] : true;

        $baseHug = (int) ($thresholds['min_affection_hug'] ?? 15);
        $baseKiss = (int) ($thresholds['min_affection_kiss'] ?? 35);
        $baseSex = (int) ($thresholds['min_desire_sex'] ?? 45);
        $baseAnal = (int) ($thresholds['min_trust_anal'] ?? 55);

        $applyBold = static function (int $v) use ($boldMode, $boldDiscountPct): int {
            if (!$boldMode) {
                return $v;
            }
            return max(10, (int) floor(($v * (100 - $boldDiscountPct)) / 100));
        };

        $minHug = $applyBold($baseHug);
        $minKiss = $applyBold($baseKiss);
        $minSex = $applyBold($baseSex);
        $minAnal = $applyBold($baseAnal);

        if ($skoomaAffects) {
            if ($skoomaStage === 1) {
                $minHug = max(10, $minHug - $sk1Drop);
                $minKiss = max(10, $minKiss - $sk1Drop);
                $minSex = max(10, $minSex - $sk1Drop);
            } elseif ($skoomaStage === 2) {
                $minHug = max(10, $minHug - $sk2Drop);
                $minKiss = max(10, $minKiss - $sk2Drop);
                $minSex = max(10, $minSex - $sk2Drop);
                $minAnal = max(20, $minAnal - $sk2AnalDrop);
            }
        }

        $love = $vector !== null ? (int) ($vector['Love'] ?? 0) : 0;
        $affection = $vector !== null ? (int) ($vector['Affection'] ?? 0) : 0;
        $rawDesire = $vector !== null ? (int) ($vector['Desire'] ?? 0) : 0;
        $desire = min(100, $rawDesire + $arousalBonus);
        $trust = $vector !== null ? (int) ($vector['Trust'] ?? 0) : 0;
        $maxNegative = $vector !== null ? max(
            (int) ($vector['Distrust'] ?? 0),
            (int) ($vector['Resentment'] ?? 0),
            (int) ($vector['Fear'] ?? 0),
            (int) ($vector['Hate'] ?? 0),
            (int) ($vector['Contempt'] ?? 0),
        ) : 0;

        $eff = [
            'min_hug' => $minHug,
            'min_kiss' => $minKiss,
            'min_sex' => $minSex,
            'min_anal' => $minAnal,
            'effective_desire' => $desire,
            'arousal_bonus' => $arousalBonus,
            'max_negative' => $maxNegative,
        ];

        $ok = static fn (string $reason): array => ['allowed' => true, 'reason' => $reason, 'effective' => $eff];
        $no = static fn (string $reason): array => ['allowed' => false, 'reason' => $reason, 'effective' => $eff];

        // Per-action global enable/disable toggle.
        if ($actionName !== null && $actionName !== '') {
            $toggleKey = 'enable_action_' . $actionName;
            if (array_key_exists($toggleKey, $tuning) && !(bool) $tuning[$toggleKey]) {
                return $no('Action disabled in Gates & Rules.');
            }
        }

        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            if ($actionName === 'RemoveClothes' && $witnessBlocksUndress && (bool) ($thresholds['enforce_privacy_witnesses'] ?? false)) {
                if (self::isPrivacyBlocked($profile, $witnessCount, $oppMax)) {
                    return $no("Blocked by privacy ({$witnessCount} witness(es) nearby).");
                }
            }
            return $ok($category === self::CATEGORY_REFUSE ? 'Refusal action is always available.' : 'Always allowed in its context.');
        }

        // Non-bypassable safety invariant 1: protected minor.
        if (self::isProtectedMinorName($actorName)) {
            return $no('Hard-blocked protected minor actor.');
        }

        // Non-bypassable safety invariant 2: personal hard limit.
        if ($profile !== null && $actionName !== null && IntimacyProfileStore::hasHardLimit($profile, $actionName)) {
            return $no("Blocked by NPC personal hard limit ({$actionName}).");
        }

        // Non-bypassable safety invariant 3: asexual orientation on sexual acts.
        $isSexualCat = in_array($category, [self::CATEGORY_SEXUAL, self::CATEGORY_SEXUAL_ANAL], true);
        if ($profile !== null && strtolower((string) ($profile['orientation'] ?? '')) === 'asexual' && $isSexualCat) {
            return $no('Blocked by NPC orientation (asexual).');
        }

        // Witness privacy gate.
        $shouldCheckPrivacy = $actionName === 'RemoveClothes' ? $witnessBlocksUndress : $isSexualCat;
        if ((bool) ($thresholds['enforce_privacy_witnesses'] ?? false)
            && $shouldCheckPrivacy
            && self::isPrivacyBlocked($profile, $witnessCount, $oppMax)) {
            $pref = strtolower(trim((string) ($profile['privacy_preference'] ?? 'discreet')));
            return $no("Blocked by {$pref} privacy ({$witnessCount} witness(es) nearby).");
        }

        $isWorker = (bool) ($profile['is_worker'] ?? false);
        $skoomaBargain = !$bargainBlocked && (bool) ($thresholds['skooma_addiction_bargain'] ?? false) && $skoomaStage >= 3;

        // Paid worker gate (Skooma L3 bargain overrides only if enabled and not stiffed).
        if ((bool) ($thresholds['enforce_worker_payment'] ?? false) && $isWorker && $workerUnpaidBlock && $isSexualCat && !$skoomaBargain) {
            return $no('Blocked: paid worker fee is unpaid or unwaived.');
        }

        if (empty($thresholds['use_sentiments'])) {
            return $ok('Sentiment gating is disabled.');
        }

        $openMode = (bool) ($thresholds['open_mode'] ?? false);

        if ($vector === null) {
            if ($openMode) {
                return $ok('Allowed by Open Desire mode (no sentiment data).');
            }
            if ($isWorker) {
                return $ok('Allowed for adult worker (no sentiment data).');
            }
            if ($skoomaBargain && $category === self::CATEGORY_SEXUAL) {
                return $ok('Allowed by Skooma Stage 3 bargain (no sentiment data).');
            }
            if (!empty($thresholds['allow_when_no_sentiment'])) {
                return $ok('Allowed without sentiment data (setting enabled).');
            }
            if ($arousalEnabled && $arousal >= 60 && $category === self::CATEGORY_AFFECTION_LIGHT) {
                return $ok("Allowed by high session arousal ({$arousal}).");
            }
            return $no('No sentiment data available.');
        }

        // Non-bypassable safety invariant 4: negative sentiment ceiling.
        $maxNegBlock = (int) ($thresholds['max_negative_block'] ?? 60);
        if ($maxNegative >= $maxNegBlock) {
            return $no("Blocked by negative sentiment ceiling ({$maxNegative} >= {$maxNegBlock}).");
        }

        if ($openMode) {
            return $ok('Allowed by Open Desire mode.');
        }
        if ($isWorker) {
            return $ok('Allowed for adult worker (fee gate satisfied or disabled).');
        }
        if ($skoomaBargain && $category === self::CATEGORY_SEXUAL) {
            return $ok('Allowed by Skooma Stage 3 withdrawal bargain.');
        }

        return match ($category) {
            self::CATEGORY_AFFECTION_LIGHT => max($affection, $love) >= $minHug
                ? $ok('Meets light affection threshold (max Affection/Love ' . max($affection, $love) . " >= {$minHug}).")
                : $no('Needs Affection or Love >= ' . $minHug . ' (current max ' . max($affection, $love) . ').'),
            self::CATEGORY_AFFECTION_DEEP => max($affection, $love, $desire) >= $minKiss
                ? $ok('Meets deep affection threshold (max ' . max($affection, $love, $desire) . " >= {$minKiss}).")
                : $no('Needs Affection/Love/Desire >= ' . $minKiss . ' (current max ' . max($affection, $love, $desire) . ').'),
            self::CATEGORY_SEXUAL => (($desire >= $minSex) || ($love >= $minSex && $affection >= $minKiss))
                ? $ok($desire >= $minSex
                    ? "Meets Desire threshold ({$desire} >= {$minSex}" . ($arousalBonus > 0 ? ", +{$arousalBonus} arousal" : '') . ').'
                    : "Meets romantic threshold (Love {$love} >= {$minSex} & Affection {$affection} >= {$minKiss}).")
                : $no("Needs Desire >= {$minSex} (eff {$desire}) or Love >= {$minSex} & Affection >= {$minKiss}."),
            self::CATEGORY_SEXUAL_ANAL => ((($desire >= $minSex) || ($love >= $minSex && $affection >= $minKiss)) && $trust >= $minAnal)
                ? $ok("Meets sexual and anal Trust threshold (Trust {$trust} >= {$minAnal}).")
                : $no((($desire >= $minSex) || ($love >= $minSex && $affection >= $minKiss))
                    ? "Needs Trust >= {$minAnal} (current {$trust})."
                    : "Needs Desire >= {$minSex} (eff {$desire}) and Trust >= {$minAnal} (current {$trust})."),
            default => $no('Unknown sentiment category.'),
        };
    }

    /**
     * Evaluates whether an action of $category may be offered to the given NPC.
     *
     * @param array<string, mixed> $thresholds
     * @param array<string, int>|null $vector Pre-fetched sentiment vector, or null if absent.
     * @param array<string, mixed>|null $profile Optional NPC intimacy profile.
     * @param string|null $actionName Optional wire action name for hard-limit / toggle checks.
     * @param int $skoomaStage Active Skooma stage (0=sober, 1=euphoric, 2=wired, 3=withdrawal).
     * @param bool $bargainBlocked True when NPC was recently stiffed and refuses new bargains until paid upfront.
     * @param int $arousal Session warm-up arousal (0..100).
     * @param int $witnessCount Count of living adult bystanders nearby.
     * @param bool $workerUnpaidBlock True when worker NPC has an outstanding unpaid fee.
     * @param array<string, bool|int> $tuning Optional TuningStore overrides map.
     */
    public static function evaluate(
        string $category,
        ?string $actorName,
        ?array $vector,
        array $thresholds,
        ?array $profile = null,
        ?string $actionName = null,
        int $skoomaStage = 0,
        bool $bargainBlocked = false,
        int $arousal = 0,
        int $witnessCount = 0,
        bool $workerUnpaidBlock = false,
        array $tuning = [],
    ): bool {
        return self::explain(
            $category,
            $actorName,
            $vector,
            $thresholds,
            $profile,
            $actionName,
            $skoomaStage,
            $bargainBlocked,
            $arousal,
            $witnessCount,
            $workerUnpaidBlock,
            $tuning,
        )['allowed'];
    }

    /**
     * Convenience wrapper that resolves the NPC's sentiment vector and evaluates eligibility.
     *
     * @param array<string, mixed> $thresholds
     * @param array<string, mixed>|null $profile
     * @param array<string, bool|int> $tuning
     */
    public function allows(
        string $category,
        string $playthroughId,
        int $characterId,
        ?string $actorName,
        int $gamets,
        array $thresholds,
        ?array $profile = null,
        ?string $actionName = null,
        int $skoomaStage = 0,
        bool $bargainBlocked = false,
        int $arousal = 0,
        int $witnessCount = 0,
        bool $workerUnpaidBlock = false,
        array $tuning = [],
    ): bool {
        if ($actionName !== null && $actionName !== '' && array_key_exists('enable_action_' . $actionName, $tuning) && !(bool) $tuning['enable_action_' . $actionName]) {
            return false;
        }
        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            $witnessBlocksUndress = array_key_exists('witness_blocks_undress', $tuning) ? (bool) $tuning['witness_blocks_undress'] : true;
            $oppMax = max(0, (int) ($tuning['opportunistic_max_witnesses'] ?? 2));
            if ($actionName === 'RemoveClothes' && $witnessBlocksUndress && (bool) ($thresholds['enforce_privacy_witnesses'] ?? false)) {
                if (self::isPrivacyBlocked($profile, $witnessCount, $oppMax)) {
                    return false;
                }
            }
            return true;
        }
        if (self::isProtectedMinorName($actorName)) {
            return false;
        }
        if ($profile !== null && $actionName !== null && IntimacyProfileStore::hasHardLimit($profile, $actionName)) {
            return false;
        }
        if ($profile !== null && strtolower((string) ($profile['orientation'] ?? '')) === 'asexual'
            && in_array($category, [self::CATEGORY_SEXUAL, self::CATEGORY_SEXUAL_ANAL], true)) {
            return false;
        }
        $vector = $thresholds['use_sentiments']
            ? $this->vectorFor($playthroughId, $characterId, $gamets)
            : null;
        return self::evaluate(
            $category,
            $actorName,
            $vector,
            $thresholds,
            $profile,
            $actionName,
            $skoomaStage,
            $bargainBlocked,
            $arousal,
            $witnessCount,
            $workerUnpaidBlock,
            $tuning,
        );
    }
}
