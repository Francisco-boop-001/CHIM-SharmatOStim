<?php

/**
 * Per-NPC sexual personality, kink, boundary, and lifestyle/role profile storage.
 *
 * Persisted inside CHIM 4's native per-NPC plugin data ($context->npcData / setNpcData)
 * under key "intimacy_profile", so profiles live directly on CHIM's NPC records without
 * modifying core tables. Quick-add kink tag banks live in globalStore().
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class IntimacyProfileStore
{
    public const NPC_DATA_KEY = 'intimacy_profile';
    public const TAG_BANKS_KEY = 'kink_tag_banks';

    public const SPEAK_STYLES = [
        'passionate', 'tender', 'teasing', 'bratty', 'dominant', 'submissive',
        'shy', 'rough', 'stoic', 'playful', 'poetic', 'clinical',
        'aggressor', 'desperate', 'primal', 'worshipful', 'filthy', 'slutty',
        'intimate', 'reluctant',
    ];

    public const PROFANITY_LEVELS = ['clean', 'mild', 'moderate', 'explicit'];
    public const ORIENTATIONS = ['straight', 'gay', 'bisexual', 'pansexual', 'asexual'];
    public const RELATIONSHIP_PREFS = ['monogamous', 'open', 'polyamorous', 'casual', 'devoted'];
    public const SPOUSAL_STATUSES = ['single', 'married', 'betrothed', 'widowed', 'complicated'];
    public const PRIVACY_PREFS = ['private_only', 'discreet', 'unbothered', 'exhibitionist'];
    public const WORKER_TYPES = [
        'streetwalker', 'tavern_worker', 'courtesan', 'escort', 'temple_devotee', 'camp_follower',
    ];

    /** @var array{normal: list<string>, secret: list<string>} */
    public const DEFAULT_TAG_BANKS = [
        'normal' => [
            'outdoors', 'rough', 'gentle', 'biting', 'hair pulling', 'dirty talk',
            'praise', 'teasing', 'blindfold', 'massage', 'cowgirl', 'doggystyle',
            'oral', 'eye contact', 'wall sex', 'public risk',
        ],
        'secret' => [
            'breeding', 'submission', 'dominance', 'voyeurism', 'exhibitionism',
            'bondage', 'degradation', 'worship', 'marking', 'begging',
            'roleplay', 'overstimulation',
        ],
    ];

    /** @var list<string> Standard enforceable hard-limit tokens. */
    public const DEFAULT_HARD_LIMITS = [
        'no_anal', 'no_oral', 'no_threesome', 'no_sex', 'no_handjob',
        'no_boobjob', 'no_massage', 'no_rough', 'no_public', 'no_degradation',
    ];

    /** @var array<string, list<string>> Action/act → hard-limit tokens that block it. */
    private const ACTION_LIMIT_MAP = [
        'StartAnalSex' => ['no_anal'],
        'anal' => ['no_anal'],
        'StartBlowJob' => ['no_oral'],
        'oral' => ['no_oral'],
        'StartThreesome' => ['no_threesome'],
        'threesome' => ['no_threesome'],
        'StartSex' => ['no_sex'],
        'vaginal' => ['no_sex'],
        'StartHandjob' => ['no_handjob'],
        'handjob' => ['no_handjob'],
        'StartTitfuck' => ['no_boobjob'],
        'boobjob' => ['no_boobjob'],
        'StartMassage' => ['no_massage'],
        'massage' => ['no_massage'],
        'StartSelfMasturbation' => ['no_solo'],
        'masturbation' => ['no_solo'],
        'DrinkBlood' => ['no_vampire'],
        'bloodfeed' => ['no_vampire'],
    ];

    /** @var array<int, array<string, mixed>> Fallback in-memory mirror for tests. */
    private array $memory = [];

    /** @var array{normal: list<string>, secret: list<string>}|null */
    private ?array $memoryTagBanks = null;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'source' => 'user',
            'speak_style' => 'passionate',
            'speak_style_notes' => '',
            'profanity_level' => 'moderate',
            'orientation' => 'bisexual',
            'relationship_pref' => 'devoted',
            'spousal_status' => 'single',
            'spouse_names' => [],
            'privacy_preference' => 'discreet',
            'afterglow_style' => '',
            'climax_style' => '',
            'sex_prompt' => '',
            'normal_kinks' => [],
            'normal_kinks_threshold' => 40,
            'secret_kinks' => [],
            'secret_kinks_threshold' => 75,
            'hard_limits' => [],
            'is_bold' => false,
            'is_vampire' => false,
            'is_worker' => false,
            'worker_type' => 'courtesan',
            'worker_motivation' => '',
            'worker_price_gold' => 150,
            'worker_notes' => '',
            'is_bound' => false,
            'bound_speak_style' => '',
            'bound_scene_cues' => '',
            'bound_climax_eager' => '',
            'bound_climax_neutral' => '',
            'bound_climax_reluctant' => '',
            'bound_owner_climax' => '',
            'bound_aftermath' => '',
            'updated_at' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function normalize(array $raw, int $nowUnix = 0): array
    {
        $def = self::defaults();

        $source = strtolower(trim((string) ($raw['source'] ?? $def['source'])));
        if (!in_array($source, ['user', 'ai'], true)) {
            $source = 'user';
        }

        $rawStyle = strtolower(trim((string) ($raw['speak_style'] ?? $def['speak_style'])));
        $speakStyle = (preg_match(SpeakStyleStore::SLUG_PATTERN, $rawStyle) === 1) ? $rawStyle : $def['speak_style'];
        $profanity = self::pickEnum($raw['profanity_level'] ?? null, self::PROFANITY_LEVELS, $def['profanity_level']);
        $orientation = self::pickEnum($raw['orientation'] ?? null, self::ORIENTATIONS, $def['orientation']);
        $relPref = self::pickEnum($raw['relationship_pref'] ?? null, self::RELATIONSHIP_PREFS, $def['relationship_pref']);
        $spousal = self::pickEnum($raw['spousal_status'] ?? null, self::SPOUSAL_STATUSES, $def['spousal_status']);
        $privacy = self::pickEnum($raw['privacy_preference'] ?? null, self::PRIVACY_PREFS, $def['privacy_preference']);
        $workerType = self::pickEnum($raw['worker_type'] ?? null, self::WORKER_TYPES, $def['worker_type']);

        return [
            'source' => $source,
            'speak_style' => $speakStyle,
            'speak_style_notes' => self::cleanText($raw['speak_style_notes'] ?? '', 400),
            'profanity_level' => $profanity,
            'orientation' => $orientation,
            'relationship_pref' => $relPref,
            'spousal_status' => $spousal,
            'spouse_names' => self::cleanTagList($raw['spouse_names'] ?? [], 10, false),
            'privacy_preference' => $privacy,
            'afterglow_style' => self::cleanText($raw['afterglow_style'] ?? '', 300),
            'climax_style' => self::cleanText($raw['climax_style'] ?? '', 300),
            'sex_prompt' => self::cleanText($raw['sex_prompt'] ?? '', 1500),
            'normal_kinks' => self::cleanTagList($raw['normal_kinks'] ?? [], 32, true),
            'normal_kinks_threshold' => self::clampInt($raw['normal_kinks_threshold'] ?? 40, 0, 100),
            'secret_kinks' => self::cleanTagList($raw['secret_kinks'] ?? [], 32, true),
            'secret_kinks_threshold' => self::clampInt($raw['secret_kinks_threshold'] ?? 75, 0, 100),
            'hard_limits' => self::cleanLimitList($raw['hard_limits'] ?? []),
            'is_bold' => (bool) ($raw['is_bold'] ?? false),
            'is_vampire' => (bool) ($raw['is_vampire'] ?? false),
            'is_worker' => (bool) ($raw['is_worker'] ?? false),
            'worker_type' => $workerType,
            'worker_motivation' => self::cleanText($raw['worker_motivation'] ?? '', 200),
            'worker_price_gold' => self::clampInt($raw['worker_price_gold'] ?? 150, 0, 50000),
            'worker_notes' => self::cleanText($raw['worker_notes'] ?? '', 400),
            'is_bound' => (bool) ($raw['is_bound'] ?? false),
            'bound_speak_style' => self::cleanText($raw['bound_speak_style'] ?? '', 400),
            'bound_scene_cues' => self::cleanText($raw['bound_scene_cues'] ?? '', 400),
            'bound_climax_eager' => self::cleanText($raw['bound_climax_eager'] ?? '', 300),
            'bound_climax_neutral' => self::cleanText($raw['bound_climax_neutral'] ?? '', 300),
            'bound_climax_reluctant' => self::cleanText($raw['bound_climax_reluctant'] ?? '', 300),
            'bound_owner_climax' => self::cleanText($raw['bound_owner_climax'] ?? '', 300),
            'bound_aftermath' => self::cleanText($raw['bound_aftermath'] ?? '', 300),
            'updated_at' => $nowUnix > 0 ? $nowUnix : (isset($raw['updated_at']) && is_numeric($raw['updated_at']) ? (int) $raw['updated_at'] : time()),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(PluginContext $context, int $characterId): ?array
    {
        if ($characterId <= 0) {
            return null;
        }
        try {
            $data = $this->cache !== null
                ? $this->cache->npcDataGet($context, $characterId)
                : $context->npcData($characterId);
            $raw = $data[self::NPC_DATA_KEY] ?? null;
            if (is_array($raw)) {
                return self::normalize($raw, (int) ($raw['updated_at'] ?? 0));
            }
        } catch (Throwable) {
            // Fall through to in-memory mirror.
        }
        return $this->memory[$characterId] ?? null;
    }

    /**
     * Saves an NPC intimacy profile. Returns the saved profile (or the existing user profile
     * when $forceOverwriteUser is false and the existing record has source === 'user').
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function save(PluginContext $context, int $characterId, array $data, bool $forceOverwriteUser = true, int $nowUnix = 0): array
    {
        if ($characterId <= 0) {
            throw new \InvalidArgumentException('A valid positive characterId is required.');
        }

        $existing = $this->get($context, $characterId);
        if (!$forceOverwriteUser && $existing !== null && ($existing['source'] ?? '') === 'user') {
            return $existing;
        }

        $normalized = self::normalize($data, $nowUnix > 0 ? $nowUnix : time());
        $this->memory[$characterId] = $normalized;

        try {
            $all = $this->cache !== null
                ? $this->cache->npcDataGet($context, $characterId)
                : $context->npcData($characterId);
            $all[self::NPC_DATA_KEY] = $normalized;
            if ($this->cache !== null) {
                $this->cache->npcDataSet($context, $characterId, $all);
            } else {
                $context->setNpcData($characterId, $all);
            }
        } catch (Throwable) {
            // Keep in-memory mirror when running outside live DB.
        }

        return $normalized;
    }

    public function delete(PluginContext $context, int $characterId): bool
    {
        if ($characterId <= 0) {
            return false;
        }
        $existed = $this->get($context, $characterId) !== null;
        unset($this->memory[$characterId]);
        try {
            $all = $this->cache !== null
                ? $this->cache->npcDataGet($context, $characterId)
                : $context->npcData($characterId);
            if (array_key_exists(self::NPC_DATA_KEY, $all)) {
                unset($all[self::NPC_DATA_KEY]);
                if ($this->cache !== null) {
                    $this->cache->npcDataSet($context, $characterId, $all);
                } else {
                    $context->setNpcData($characterId, $all);
                }
                return true;
            }
        } catch (Throwable) {
            // Ignore outside live DB.
        }
        return $existed;
    }

    /**
     * @return array{normal: list<string>, secret: list<string>}
     */
    public function getTagBanks(PluginContext $context): array
    {
        try {
            $saved = $this->cache !== null
                ? $this->cache->globalGet($context, self::TAG_BANKS_KEY, null)
                : $context->globalStore()->get(self::TAG_BANKS_KEY, null);
            if (is_array($saved)) {
                return [
                    'normal' => self::cleanTagList($saved['normal'] ?? self::DEFAULT_TAG_BANKS['normal'], 64, true),
                    'secret' => self::cleanTagList($saved['secret'] ?? self::DEFAULT_TAG_BANKS['secret'], 64, true),
                ];
            }
        } catch (Throwable) {
            // Fall through.
        }
        return $this->memoryTagBanks ?? self::DEFAULT_TAG_BANKS;
    }

    /**
     * @param array<string, mixed> $banks
     * @return array{normal: list<string>, secret: list<string>}
     */
    public function saveTagBanks(PluginContext $context, array $banks): array
    {
        $clean = [
            'normal' => self::cleanTagList($banks['normal'] ?? self::DEFAULT_TAG_BANKS['normal'], 64, true),
            'secret' => self::cleanTagList($banks['secret'] ?? self::DEFAULT_TAG_BANKS['secret'], 64, true),
        ];
        $this->memoryTagBanks = $clean;
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($context, self::TAG_BANKS_KEY, $clean);
            } else {
                $context->globalStore()->set(self::TAG_BANKS_KEY, $clean);
            }
        } catch (Throwable) {
            // Ignore outside live DB.
        }
        return $clean;
    }

    /**
     * Returns true when the NPC's hard_limits forbid the given action wire name or act key.
     *
     * @param array<string, mixed>|null $profile
     */
    public static function hasHardLimit(?array $profile, string $actionOrAct): bool
    {
        if ($profile === null) {
            return false;
        }
        $limits = is_array($profile['hard_limits'] ?? null) ? $profile['hard_limits'] : [];
        if ($limits === []) {
            return false;
        }

        $tokens = self::ACTION_LIMIT_MAP[$actionOrAct] ?? [];
        if ($tokens === []) {
            $low = strtolower(trim($actionOrAct));
            $tokens = [str_starts_with($low, 'no_') ? $low : 'no_' . $low];
        }

        foreach ($tokens as $tok) {
            if (in_array($tok, $limits, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<string> $allowed
     */
    private static function pickEnum(mixed $value, array $allowed, string $fallback): string
    {
        if (!is_string($value)) {
            return $fallback;
        }
        $low = strtolower(trim($value));
        return in_array($low, $allowed, true) ? $low : $fallback;
    }

    /**
     * @return list<string>
     */
    private static function cleanTagList(mixed $raw, int $maxItems, bool $lowercase): array
    {
        if (is_string($raw)) {
            $items = explode(',', $raw);
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }
            $trimmed = trim(preg_replace('/\s+/', ' ', $item) ?? $item);
            if ($trimmed === '') {
                continue;
            }
            $trimmed = strlen($trimmed) <= 64 ? $trimmed : mb_strcut($trimmed, 0, 64, 'UTF-8');
            $key = strtolower($trimmed);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $lowercase ? $key : $trimmed;
            }
            if (count($out) >= $maxItems) {
                break;
            }
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private static function cleanLimitList(mixed $raw): array
    {
        $items = self::cleanTagList($raw, 32, true);
        $out = [];
        foreach ($items as $item) {
            $token = str_replace([' ', '-'], '_', $item);
            if (!str_starts_with($token, 'no_')) {
                $token = 'no_' . $token;
            }
            if (!in_array($token, $out, true)) {
                $out[] = $token;
            }
        }
        return $out;
    }

    private static function clampInt(mixed $value, int $min, int $max): int
    {
        if (!is_numeric($value)) {
            return $min;
        }
        return max($min, min($max, (int) $value));
    }

    private static function cleanText(mixed $value, int $maxBytes): string
    {
        if (!is_string($value)) {
            return '';
        }
        $trimmed = trim(str_replace("\r", '', $value));
        return strlen($trimmed) <= $maxBytes ? $trimmed : mb_strcut($trimmed, 0, $maxBytes, 'UTF-8');
    }
}
