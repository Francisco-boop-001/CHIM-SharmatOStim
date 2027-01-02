<?php

/**
 * Original, customizable Skooma & substance prompts and item classifier for sharmat-ostim v0.5.0.
 *
 * Overrides persist in globalStore() under 'skooma_prompts' and 'skooma_match_terms'.
 * Canonical Skyrim.esm / Dawnguard.esm FormIDs are checked first, with name-based fallback.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;

final class SkoomaPromptStore
{
    public const GLOBAL_KEY_PROMPTS = 'skooma_prompts';
    public const GLOBAL_KEY_TERMS = 'skooma_match_terms';

    /** @var array<string, array{kind: string, label: string, potency: int, sap_haze: bool, mild: bool}> */
    private const KNOWN_FORM_IDS = [
        'skyrim.esm|00057A7A' => [
            'kind' => 'skooma',
            'label' => 'Skooma',
            'potency' => 1,
            'sap_haze' => false,
            'mild' => false,
        ],
        'dawnguard.esm|0001391D' => [
            'kind' => 'redwater_skooma',
            'label' => 'Redwater Skooma',
            'potency' => 2,
            'sap_haze' => false,
            'mild' => false,
        ],
        'skyrim.esm|000D8E3F' => [
            'kind' => 'moon_sugar',
            'label' => 'Moon Sugar',
            'potency' => 1,
            'sap_haze' => false,
            'mild' => true,
        ],
        'skyrim.esm|000E3CB7' => [
            'kind' => 'sleeping_tree_sap',
            'label' => 'Sleeping Tree Sap',
            'potency' => 1,
            'sap_haze' => true,
            'mild' => false,
        ],
    ];

    /** @var list<string> */
    private const REJECT_SUBSTRINGS = ['empty', 'satchel'];

    /** @var list<string> */
    private const POTENT_TERMS = ['redwater', 'balmora blue', 'double-distilled'];

    /** @var list<string> */
    private const SAP_TERMS = ['sleeping tree sap'];

    /** @var list<string> */
    private const MILD_TERMS = ['moon sugar'];

    /** @var list<string> */
    private const STANDARD_TERMS = ['skooma', 'skuma', 'scuma', 'schuma', 'skoomah'];

    /**
     * Original default prompt templates. Supports {{substance}} and {{hours_left}} tokens.
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'skooma_stage_1' => 'A warm {{substance}} rush has just settled in ({{hours_left}}h left). You feel buoyant, unusually chatty, confident, and your guard is slightly lowered.',
            'skooma_stage_2' => 'You are peaking hard on {{substance}} — wired, restless, and buzzing with manic energy. Your thoughts jump quickly, your speech comes faster, your pupils are wide, and impulsive bravado overrides caution.',
            'skooma_stage_3' => 'You are deep in skooma withdrawal ({{hours_left}}h to detox). Your hands tremble, your jaw feels tight, a cold sweat clings to your skin, and you are irritable, aching, and desperate for another bottle.',
            'skooma_sap_haze' => 'Sleeping Tree Sap has pulled you into a dreamy, dissociative purple-tinted haze ({{hours_left}}h left). Your thoughts drift slowly, edges soften, and words come unhurried and floaty.',
            'skooma_sap_collapsed' => 'You collapsed from too much Sleeping Tree Sap and are limp in a heavy purple stupor. You can barely whisper until roused or time passes.',
            'skooma_sap_roused' => 'You are waking groggily from a Sleeping Tree Sap collapse — blinking away violet fog, unsteady on your feet, and slow to gather your thoughts.',
            'skooma_addiction_bargain' => 'Your craving is overriding pride right now. If someone offers skooma or moon sugar, you are willing to barter favors or intimacy to quiet the shaking.',
            'skooma_bargain_paid_upfront' => 'The player just handed you {{item}} upfront to honor your craving bargain. Keep your word — or take the hit right away.',
            'skooma_bargain_owed' => 'You just went through with an intimate scene during withdrawal expecting skooma in return, and you still have not been paid. Demand the bottle now.',
            'skooma_bargain_stiffed' => 'You gave in during withdrawal expecting skooma, and the player stiffed you without paying. You feel used, furious, and refuse to bargain again until you hold a bottle in your hand first.',
            'skooma_player_high' => 'The player is visibly riding {{substance}} right now — flushed, bright-eyed, and unusually keyed up.',
        ];
    }

    /**
     * @return list<string>
     */
    public static function defaultMatchTerms(): array
    {
        return [
            'skooma',
            'skuma',
            'scuma',
            'schuma',
            'skoomah',
            'balmora blue',
            'redwater',
            'redwater skooma',
            'double-distilled skooma',
            'moon sugar',
            'sleeping tree sap',
        ];
    }

    /**
     * Classifies a consumed item by canonical FormID first, then case-insensitive name match.
     *
     * @param list<string>|null $customTerms
     * @return array{kind: string, label: string, potency: int, sap_haze: bool, mild: bool}|null
     */
    public static function classifyItem(
        ?string $itemName,
        ?string $baseRid,
        ?string $basePlugin,
        ?array $customTerms = null,
    ): ?array {
        $cleanName = trim((string) ($itemName ?? ''));
        $lowerName = strtolower($cleanName);

        if ($lowerName !== '') {
            foreach (self::REJECT_SUBSTRINGS as $bad) {
                if (str_contains($lowerName, $bad)) {
                    return null;
                }
            }
        }

        // 1. Canonical FormID match
        $plugin = strtolower(trim((string) ($basePlugin ?? '')));
        $ridRaw = trim((string) ($baseRid ?? ''));
        if ($plugin !== '' && $ridRaw !== '') {
            $hex = strtoupper(ltrim(preg_replace('/^0x/i', '', $ridRaw) ?? '', '0'));
            $hex = $hex === '' ? '0' : $hex;
            $padded = str_pad($hex, 8, '0', STR_PAD_LEFT);
            $key = $plugin . '|' . $padded;
            if (isset(self::KNOWN_FORM_IDS[$key])) {
                return self::KNOWN_FORM_IDS[$key];
            }
        }

        if ($lowerName === '') {
            return null;
        }

        // 2. Potent variants (jump directly to Stage 2)
        foreach (self::POTENT_TERMS as $term) {
            if (str_contains($lowerName, $term)) {
                return [
                    'kind' => str_contains($lowerName, 'redwater') ? 'redwater_skooma' : 'potent_skooma',
                    'label' => $cleanName !== '' ? $cleanName : 'Redwater Skooma',
                    'potency' => 2,
                    'sap_haze' => false,
                    'mild' => false,
                ];
            }
        }

        // 3. Sleeping Tree Sap (dreamy dissociative haze)
        foreach (self::SAP_TERMS as $term) {
            if (str_contains($lowerName, $term)) {
                return [
                    'kind' => 'sleeping_tree_sap',
                    'label' => $cleanName !== '' ? $cleanName : 'Sleeping Tree Sap',
                    'potency' => 1,
                    'sap_haze' => true,
                    'mild' => false,
                ];
            }
        }

        // 4. Mild stimulant (Moon Sugar)
        foreach (self::MILD_TERMS as $term) {
            if (str_contains($lowerName, $term)) {
                return [
                    'kind' => 'moon_sugar',
                    'label' => $cleanName !== '' ? $cleanName : 'Moon Sugar',
                    'potency' => 1,
                    'sap_haze' => false,
                    'mild' => true,
                ];
            }
        }

        // 5. Standard skooma spellings
        foreach (self::STANDARD_TERMS as $term) {
            if (str_contains($lowerName, $term)) {
                return [
                    'kind' => 'skooma',
                    'label' => $cleanName !== '' ? $cleanName : 'Skooma',
                    'potency' => 1,
                    'sap_haze' => false,
                    'mild' => false,
                ];
            }
        }

        // 6. User-configured custom match terms (treated as standard potency 1)
        if ($customTerms !== null) {
            foreach ($customTerms as $term) {
                $t = strtolower(trim($term));
                if ($t !== '' && str_contains($lowerName, $t)) {
                    return [
                        'kind' => 'custom_substance',
                        'label' => $cleanName !== '' ? $cleanName : $term,
                        'potency' => 1,
                        'sap_haze' => false,
                        'mild' => false,
                    ];
                }
            }
        }

        return null;
    }

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @return array<string, string>
     */
    public function getAll(PluginContext $context): array
    {
        if ($this->cache !== null) {
            /** @var array<string, string> $all */
            $all = $this->cache->memo($context, 'derived_global', 'skooma_prompts_all', fn (): array => $this->loadAll($context));
            return $all;
        }
        return $this->loadAll($context);
    }

    /**
     * @return array<string, string>
     */
    private function loadAll(PluginContext $context): array
    {
        $defaults = self::defaults();
        $saved = $this->cache !== null
            ? $this->cache->globalGet($context, self::GLOBAL_KEY_PROMPTS)
            : $context->globalStore()->get(self::GLOBAL_KEY_PROMPTS);
        if (!is_array($saved)) {
            return $defaults;
        }
        $merged = $defaults;
        foreach ($defaults as $key => $fallback) {
            if (isset($saved[$key]) && is_string($saved[$key])) {
                $val = trim($saved[$key]);
                $merged[$key] = $val !== '' ? $val : $fallback;
            }
        }
        return $merged;
    }

    /**
     * Saves prompt overrides; empty string resets that prompt back to its default.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function save(PluginContext $context, array $input): array
    {
        $defaults = self::defaults();
        $current = $this->getAll($context);
        $next = [];
        foreach ($defaults as $key => $fallback) {
            if (array_key_exists($key, $input) && is_string($input[$key])) {
                $val = trim($input[$key]);
                if (mb_strlen($val, 'UTF-8') > 1500) {
                    $val = mb_substr($val, 0, 1500, 'UTF-8');
                }
                $next[$key] = $val !== '' ? $val : $fallback;
            } else {
                $next[$key] = $current[$key];
            }
        }
        if ($this->cache !== null) {
            $this->cache->globalSet($context, self::GLOBAL_KEY_PROMPTS, $next);
        } else {
            $context->globalStore()->set(self::GLOBAL_KEY_PROMPTS, $next);
        }
        return $next;
    }

    /**
     * @return list<string>
     */
    public function getMatchTerms(PluginContext $context): array
    {
        $saved = $this->cache !== null
            ? $this->cache->globalGet($context, self::GLOBAL_KEY_TERMS)
            : $context->globalStore()->get(self::GLOBAL_KEY_TERMS);
        if (!is_array($saved)) {
            return self::defaultMatchTerms();
        }
        $clean = self::normalizeTerms($saved);
        return $clean !== [] ? $clean : self::defaultMatchTerms();
    }

    /**
     * @param list<mixed> $terms
     * @return list<string>
     */
    public function saveMatchTerms(PluginContext $context, array $terms): array
    {
        $clean = self::normalizeTerms($terms);
        if ($clean === []) {
            $clean = self::defaultMatchTerms();
        }
        if ($this->cache !== null) {
            $this->cache->globalSet($context, self::GLOBAL_KEY_TERMS, $clean);
        } else {
            $context->globalStore()->set(self::GLOBAL_KEY_TERMS, $clean);
        }
        return $clean;
    }

    /**
     * Replaces {{key}} placeholders cleanly with scalar values.
     *
     * @param array<string, string|int|float> $vars
     */
    public static function render(string $template, array $vars): string
    {
        $pairs = [];
        foreach ($vars as $k => $v) {
            $pairs['{{' . $k . '}}'] = (string) $v;
        }
        return strtr($template, $pairs);
    }

    /**
     * @param list<mixed> $terms
     * @return list<string>
     */
    private static function normalizeTerms(array $terms): array
    {
        $seen = [];
        $out = [];
        foreach ($terms as $raw) {
            if (!is_string($raw)) {
                continue;
            }
            $t = strtolower(trim($raw));
            if ($t === '' || mb_strlen($t, 'UTF-8') > 64) {
                continue;
            }
            if (isset($seen[$t])) {
                continue;
            }
            $seen[$t] = true;
            $out[] = $t;
            if (count($out) >= 100) {
                break;
            }
        }
        return $out;
    }
}
