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
        $snapshot = ($this->resolver)($playthroughId, $characterId, $gamets);
        if (!is_array($snapshot) || !is_array($snapshot['vector'] ?? null)) {
            return null;
        }
        $vector = [];
        foreach ($snapshot['vector'] as $key => $value) {
            if (is_string($key) && is_numeric($value)) {
                $vector[$key] = (int) $value;
            }
        }
        return $vector;
    }

    /**
     * Counts living human/adult bystanders near the player/NPC (excluding the player,
     * the answering NPC, creatures, dead actors, and far actors).
     *
     * @return array{count: int, names: list<string>}
     */
    public static function countWitnesses(
        ContextSectionsPayload $payload,
        PluginContext $context,
        ?int $npcCid,
        ?string $npcName,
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
                if (!empty($row['dead']) || !empty($row['is_creature']) || !empty($row['far']) || !empty($row['player'])) {
                    continue;
                }
                if (isset($row['distance']) && is_numeric($row['distance']) && (float) $row['distance'] > 750.0) {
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
                    if (!is_array($other) || !empty($other['dead']) || !empty($other['is_creature']) || !empty($other['far'])) {
                        continue;
                    }
                    if (isset($other['distance']) && is_numeric($other['distance']) && (float) $other['distance'] > 750.0) {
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
    public static function isPrivacyBlocked(?array $profile, int $witnessCount): bool
    {
        if ($witnessCount <= 0) {
            return false;
        }
        $pref = strtolower(trim((string) ($profile['privacy_preference'] ?? 'discreet')));
        return match ($pref) {
            'exhibitionist' => false,
            'opportunistic' => $witnessCount >= 3,
            default => true, // discreet
        };
    }

    /**
     * Evaluates whether an action of $category may be offered to the given NPC.
     *
     * @param array{
     *   use_sentiments: bool,
     *   allow_when_no_sentiment: bool,
     *   min_affection_hug: int,
     *   min_affection_kiss: int,
     *   min_desire_sex: int,
     *   min_trust_anal: int,
     *   max_negative_block: int,
     *   open_mode?: bool,
     *   bold_mode?: bool,
     *   skooma_affects_intimacy?: bool,
     *   skooma_addiction_bargain?: bool,
     *   enable_arousal_warmup?: bool,
     *   enforce_privacy_witnesses?: bool,
     *   enforce_worker_payment?: bool
     * } $thresholds
     * @param array<string, int>|null $vector Pre-fetched sentiment vector, or null if absent.
     * @param array<string, mixed>|null $profile Optional NPC intimacy profile.
     * @param string|null $actionName Optional wire action name for hard-limit checks.
     * @param int $skoomaStage Active Skooma stage (0=sober, 1=euphoric, 2=wired, 3=withdrawal).
     * @param bool $bargainBlocked True when NPC was recently stiffed and refuses new bargains until paid upfront.
     * @param int $arousal Session warm-up arousal (0..100).
     * @param int $witnessCount Count of living adult bystanders nearby.
     * @param bool $workerUnpaidBlock True when worker NPC has an outstanding unpaid fee.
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
    ): bool {
        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            // Even RemoveClothes obeys privacy witnesses when enforced.
            if ($actionName === 'RemoveClothes' && (bool) ($thresholds['enforce_privacy_witnesses'] ?? false)) {
                if (self::isPrivacyBlocked($profile, $witnessCount)) {
                    return false;
                }
            }
            return true;
        }

        if (self::isProtectedMinorName($actorName)) {
            return false;
        }

        // Enforce personal hard limits regardless of world mode, arousal, or sentiments.
        if ($profile !== null && $actionName !== null && IntimacyProfileStore::hasHardLimit($profile, $actionName)) {
            return false;
        }

        // Asexual NPCs keep light/deep affection (Hug, HoldHands, Kiss) but decline sexual acts.
        if ($profile !== null && strtolower((string) ($profile['orientation'] ?? '')) === 'asexual'
            && in_array($category, [self::CATEGORY_SEXUAL, self::CATEGORY_SEXUAL_ANAL], true)) {
            return false;
        }

        $isSexualCat = in_array($category, [self::CATEGORY_SEXUAL, self::CATEGORY_SEXUAL_ANAL], true);

        // Enforce real witness privacy rules for sexual acts & undressing.
        if ((bool) ($thresholds['enforce_privacy_witnesses'] ?? false)
            && ($isSexualCat || $actionName === 'RemoveClothes')
            && self::isPrivacyBlocked($profile, $witnessCount)) {
            return false;
        }

        $isWorker = (bool) ($profile['is_worker'] ?? false);
        $skoomaBargain = !$bargainBlocked && (bool) ($thresholds['skooma_addiction_bargain'] ?? false) && $skoomaStage >= 3;

        // Enforce worker payment gate (Skooma L3 bargain overrides only if explicitly enabled and not stiffed).
        if ((bool) ($thresholds['enforce_worker_payment'] ?? false) && $isWorker && $workerUnpaidBlock && $isSexualCat && !$skoomaBargain) {
            return false;
        }

        if (!$thresholds['use_sentiments']) {
            return true;
        }

        $openMode = (bool) ($thresholds['open_mode'] ?? false);
        $boldMode = (bool) ($thresholds['bold_mode'] ?? false) || (bool) ($profile['is_bold'] ?? false);
        $skoomaAffects = (bool) ($thresholds['skooma_affects_intimacy'] ?? false);
        $arousalEnabled = (bool) ($thresholds['enable_arousal_warmup'] ?? false);
        $arousalBonus = $arousalEnabled ? ArousalTracker::arousalBonusForDesire($arousal) : 0;

        if ($vector === null) {
            if ($openMode || $isWorker || ($skoomaBargain && $category === self::CATEGORY_SEXUAL) || $thresholds['allow_when_no_sentiment']) {
                return true;
            }
            if ($arousalEnabled && $arousal >= 60 && $category === self::CATEGORY_AFFECTION_LIGHT) {
                return true;
            }
            return false;
        }

        $love = $vector['Love'] ?? 0;
        $affection = $vector['Affection'] ?? 0;
        $desire = min(100, ($vector['Desire'] ?? 0) + $arousalBonus);
        $trust = $vector['Trust'] ?? 0;
        $maxNegative = max(
            $vector['Distrust'] ?? 0,
            $vector['Resentment'] ?? 0,
            $vector['Fear'] ?? 0,
            $vector['Hate'] ?? 0,
            $vector['Contempt'] ?? 0,
        );

        // Negative ceiling is ALWAYS honored even in open/bold/worker/bargain/arousal modes.
        if ($maxNegative >= $thresholds['max_negative_block']) {
            return false;
        }

        if ($openMode || $isWorker) {
            return true;
        }

        if ($skoomaBargain && $category === self::CATEGORY_SEXUAL) {
            return true;
        }

        $minHug = $boldMode ? max(10, intdiv($thresholds['min_affection_hug'], 2)) : $thresholds['min_affection_hug'];
        $minKiss = $boldMode ? max(10, intdiv($thresholds['min_affection_kiss'], 2)) : $thresholds['min_affection_kiss'];
        $minSex = $boldMode ? max(10, intdiv($thresholds['min_desire_sex'], 2)) : $thresholds['min_desire_sex'];
        $minAnal = $boldMode ? max(10, intdiv($thresholds['min_trust_anal'], 2)) : $thresholds['min_trust_anal'];

        if ($skoomaAffects) {
            if ($skoomaStage === 1) {
                $minHug = max(10, $minHug - 10);
                $minKiss = max(10, $minKiss - 10);
                $minSex = max(10, $minSex - 10);
            } elseif ($skoomaStage === 2) {
                $minHug = max(10, $minHug - 20);
                $minKiss = max(10, $minKiss - 20);
                $minSex = max(10, $minSex - 20);
                $minAnal = max(20, $minAnal - 10);
            }
        }

        return match ($category) {
            self::CATEGORY_AFFECTION_LIGHT => max($affection, $love) >= $minHug,
            self::CATEGORY_AFFECTION_DEEP => max($affection, $love, $desire) >= $minKiss,
            self::CATEGORY_SEXUAL => ($desire >= $minSex)
                || ($love >= $minSex && $affection >= $minKiss),
            self::CATEGORY_SEXUAL_ANAL => (
                ($desire >= $minSex)
                || ($love >= $minSex && $affection >= $minKiss)
            ) && $trust >= $minAnal,
            default => false,
        };
    }

    /**
     * Convenience wrapper that resolves the NPC's sentiment vector and evaluates eligibility.
     *
     * @param array{
     *   use_sentiments: bool,
     *   allow_when_no_sentiment: bool,
     *   min_affection_hug: int,
     *   min_affection_kiss: int,
     *   min_desire_sex: int,
     *   min_trust_anal: int,
     *   max_negative_block: int,
     *   open_mode?: bool,
     *   bold_mode?: bool,
     *   skooma_affects_intimacy?: bool,
     *   skooma_addiction_bargain?: bool,
     *   enable_arousal_warmup?: bool,
     *   enforce_privacy_witnesses?: bool,
     *   enforce_worker_payment?: bool
     * } $thresholds
     * @param array<string, mixed>|null $profile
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
    ): bool {
        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            if ($actionName === 'RemoveClothes' && (bool) ($thresholds['enforce_privacy_witnesses'] ?? false)) {
                if (self::isPrivacyBlocked($profile, $witnessCount)) {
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
        );
    }
}
