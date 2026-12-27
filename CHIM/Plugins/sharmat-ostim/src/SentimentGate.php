<?php

/**
 * Sentiment-based eligibility gate and protected-actor guard for sharmat-ostim actions.
 *
 * Uses CHIM 4's native 17-dimension Title Case Sentiment vectors (Love, Affection, Desire,
 * Trust, Distrust, Resentment, Fear, Hate, Contempt, Jealousy, ...).
 */
declare(strict_types=1);

namespace SharmatOStim;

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
     * Evaluates whether an action of $category may be offered to the given NPC.
     *
     * @param array{
     *   use_sentiments: bool,
     *   allow_when_no_sentiment: bool,
     *   min_affection_hug: int,
     *   min_affection_kiss: int,
     *   min_desire_sex: int,
     *   min_trust_anal: int,
     *   max_negative_block: int
     * } $thresholds
     * @param array<string, int>|null $vector Pre-fetched sentiment vector, or null if absent.
     */
    public static function evaluate(
        string $category,
        ?string $actorName,
        ?array $vector,
        array $thresholds,
    ): bool {
        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            return true;
        }

        if (self::isProtectedMinorName($actorName)) {
            return false;
        }

        if (!$thresholds['use_sentiments']) {
            return true;
        }

        if ($vector === null) {
            return $thresholds['allow_when_no_sentiment'];
        }

        $love = $vector['Love'] ?? 0;
        $affection = $vector['Affection'] ?? 0;
        $desire = $vector['Desire'] ?? 0;
        $trust = $vector['Trust'] ?? 0;
        $maxNegative = max(
            $vector['Distrust'] ?? 0,
            $vector['Resentment'] ?? 0,
            $vector['Fear'] ?? 0,
            $vector['Hate'] ?? 0,
            $vector['Contempt'] ?? 0,
        );

        if ($maxNegative >= $thresholds['max_negative_block']) {
            return false;
        }

        return match ($category) {
            self::CATEGORY_AFFECTION_LIGHT => max($affection, $love) >= $thresholds['min_affection_hug'],
            self::CATEGORY_AFFECTION_DEEP => max($affection, $love, $desire) >= $thresholds['min_affection_kiss'],
            self::CATEGORY_SEXUAL => ($desire >= $thresholds['min_desire_sex'])
                || ($love >= $thresholds['min_desire_sex'] && $affection >= $thresholds['min_affection_kiss']),
            self::CATEGORY_SEXUAL_ANAL => (
                ($desire >= $thresholds['min_desire_sex'])
                || ($love >= $thresholds['min_desire_sex'] && $affection >= $thresholds['min_affection_kiss'])
            ) && $trust >= $thresholds['min_trust_anal'],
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
     *   max_negative_block: int
     * } $thresholds
     */
    public function allows(
        string $category,
        string $playthroughId,
        int $characterId,
        ?string $actorName,
        int $gamets,
        array $thresholds,
    ): bool {
        if ($category === self::CATEGORY_ALWAYS || $category === self::CATEGORY_REFUSE) {
            return true;
        }
        if (self::isProtectedMinorName($actorName)) {
            return false;
        }
        if (!$thresholds['use_sentiments']) {
            return true;
        }
        $vector = $this->vectorFor($playthroughId, $characterId, $gamets);
        return self::evaluate($category, $actorName, $vector, $thresholds);
    }
}
