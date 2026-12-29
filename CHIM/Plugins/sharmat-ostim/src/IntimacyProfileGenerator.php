<?php

/**
 * Generates lore-consistent per-NPC intimacy profiles using CHIM 4's native LLM service.
 *
 * ONLY call from deferred hooks (dialogue.reply.completed) or REST/web routes — never from
 * synchronous hooks the game waits on. Hard-blocks minors and protects manual 'user' edits
 * unless $force === true.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Closure;
use RuntimeException;
use Throwable;

final class IntimacyProfileGenerator
{
    private const COOLDOWNS_KEY = 'profile_gen_cooldowns';
    private const RETRY_BACKOFF_SECONDS = 600;

    public const INTENSITY_LEVELS = ['tame', 'sensual', 'explicit', 'vulgar'];

    /** @var array<string, array{id: string, level: int, label: string, prompt_key: string}> */
    public const INTENSITY_META = [
        'tame' => ['id' => 'tame', 'level' => 1, 'label' => 'Tame / Romantic', 'prompt_key' => 'profile_gen_level_1'],
        'sensual' => ['id' => 'sensual', 'level' => 2, 'label' => 'Sensual / Natural', 'prompt_key' => 'profile_gen_level_2'],
        'explicit' => ['id' => 'explicit', 'level' => 3, 'label' => 'Bold / Explicit', 'prompt_key' => 'profile_gen_level_3'],
        'vulgar' => ['id' => 'vulgar', 'level' => 4, 'label' => 'Deeply Vulgar / Raw', 'prompt_key' => 'profile_gen_level_4'],
    ];

    public static function normalizeIntensity(mixed $raw, string $fallback = 'sensual'): string
    {
        if (is_int($raw) || (is_string($raw) && ctype_digit(trim($raw)))) {
            return match ((int) trim((string) $raw)) {
                1 => 'tame',
                2 => 'sensual',
                3 => 'explicit',
                4 => 'vulgar',
                default => $fallback,
            };
        }
        if (!is_string($raw)) {
            return $fallback;
        }
        $norm = strtolower(trim(str_replace(['-', ' '], '_', $raw)));
        return match ($norm) {
            'tame', 'romantic', 'clean', 'soft' => 'tame',
            'sensual', 'natural', 'mild', 'moderate', 'normal' => 'sensual',
            'explicit', 'bold', 'intense' => 'explicit',
            'vulgar', 'deeply_vulgar', 'raw', 'filthy' => 'vulgar',
            default => $fallback,
        };
    }

    public static function resolveIntensity(PluginContext $context, mixed $override = null): string
    {
        if ($override !== null && trim((string) $override) !== '') {
            return self::normalizeIntensity($override);
        }
        try {
            return self::normalizeIntensity($context->setting('profile_gen_intensity'));
        } catch (Throwable) {
            return 'sensual';
        }
    }

    /** @var Closure(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string */
    private Closure $chatFn;

    private SpeakStyleStore $styleStore;
    private PromptRegistry $prompts;

    /**
     * @param (callable(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string)|(callable(PluginContext, list<array{role: string, content: string}>): string)|null $chatFn Optional test double.
     */
    public function __construct(
        private readonly IntimacyProfileStore $store,
        ?callable $chatFn = null,
        ?SpeakStyleStore $styleStore = null,
        ?PromptRegistry $prompts = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
        $this->prompts = $prompts ?? new PromptRegistry();
        if ($chatFn !== null) {
            $closure = Closure::fromCallable($chatFn);
            $this->chatFn = static function (PluginContext $ctx, array $messages, array $options = []) use ($closure): string {
                return (string) $closure($ctx, $messages, $options);
            };
        } else {
            $this->chatFn = static function (PluginContext $ctx, array $messages, array $options = []): string {
                $opts = $options !== [] ? $options : [
                    'max_tokens' => 4096,
                    'temperature' => 0.7,
                    'json' => true,
                ];
                return $ctx->llm()->chat($messages, 'profile_llm_connector', $opts);
            };
        }
    }

    /**
     * Generates and persists an intimacy profile for one adult NPC.
     *
     * @param array<string, mixed>|null $npcInfoOverride Optional NPC info array (used in unit tests).
     * @return array{ok: bool, status: string, profile: ?array<string, mixed>, error: ?string, intensity?: string}
     */
    public function generate(
        PluginContext $context,
        int $characterId,
        bool $force = false,
        ?array $npcInfoOverride = null,
        int $nowUnix = 0,
        ?string $intensity = null,
    ): array {
        if ($characterId <= 0) {
            return ['ok' => false, 'status' => 'invalid_id', 'profile' => null, 'error' => 'Invalid character ID.'];
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $resolvedIntensity = self::resolveIntensity($context, $intensity);
        $existing = $this->store->get($context, $characterId);
        if (!$force && $existing !== null) {
            return ['ok' => true, 'status' => 'exists', 'profile' => $existing, 'error' => null, 'intensity' => $resolvedIntensity];
        }
        if ($existing !== null && ($existing['source'] ?? '') === 'user' && !$force) {
            return ['ok' => true, 'status' => 'protected_user', 'profile' => $existing, 'error' => null, 'intensity' => $resolvedIntensity];
        }

        $npc = $npcInfoOverride;
        $factions = [];
        if ($npc === null) {
            try {
                $npc = $context->core()->npcs()->get($characterId);
                if ($npc !== null) {
                    $factions = array_map(
                        static fn (array $f): string => (string) ($f['name'] ?? ''),
                        array_slice($context->core()->npcs()->factions($characterId), 0, 8),
                    );
                }
            } catch (Throwable $e) {
                return ['ok' => false, 'status' => 'npc_lookup_failed', 'profile' => null, 'error' => $e->getMessage(), 'intensity' => $resolvedIntensity];
            }
        }

        if ($npc === null) {
            return ['ok' => false, 'status' => 'not_found', 'profile' => null, 'error' => 'NPC not found.', 'intensity' => $resolvedIntensity];
        }

        $name = trim((string) ($npc['name'] ?? ''));
        if (($npc['isChild'] ?? false) === true || SentimentGate::isProtectedMinorName($name)) {
            return ['ok' => false, 'status' => 'blocked_minor', 'profile' => null, 'error' => 'Protected minor NPCs cannot receive intimacy profiles.', 'intensity' => $resolvedIntensity];
        }

        // Backoff failed automatic attempts so we never hammer the LLM on every dialogue line.
        if (!$force && $this->isOnCooldown($context, $characterId, $now)) {
            return ['ok' => false, 'status' => 'cooldown', 'profile' => null, 'error' => 'Recent generation attempt is cooling down.', 'intensity' => $resolvedIntensity];
        }
        $this->markAttempt($context, $characterId, $now);

        $tagBanks = $this->store->getTagBanks($context);
        $styles = $this->styleStore->all($context);
        $messages = $this->buildPromptMessages($context, $npc, $factions, $tagBanks, $styles, $resolvedIntensity);

        try {
            $rawReply = ($this->chatFn)($context, $messages, [
                'max_tokens' => 4096,
                'temperature' => 0.7,
                'json' => true,
            ]);
            $decoded = self::extractJsonObject($rawReply);
            if ($decoded === null) {
                $retryMessages = array_merge($messages, [[
                    'role' => 'user',
                    'content' => 'Return ONLY one compact valid JSON object matching the exact schema above. Keep values concise; no markdown, no extra text.',
                ]]);
                $rawReply = ($this->chatFn)($context, $retryMessages, [
                    'max_tokens' => 6144,
                    'temperature' => 0.35,
                    'json' => true,
                ]);
                $decoded = self::extractJsonObject($rawReply);
            }
            if ($decoded === null) {
                $len = strlen(trim($rawReply));
                if ($len === 0) {
                    throw new RuntimeException('Model returned an empty response (likely exhausted max_tokens while thinking). Choose a non-thinking connector in Generator Model.');
                }
                throw new RuntimeException("Model did not return a valid JSON object (len={$len}). If using a thinking model, pick a non-thinking connector in Generator Model.");
            }
            $decoded['source'] = 'ai';
            $saved = $this->store->save($context, $characterId, $decoded, forceOverwriteUser: $force, nowUnix: $now);
            return ['ok' => true, 'status' => 'generated', 'profile' => $saved, 'error' => null, 'intensity' => $resolvedIntensity];
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 'llm_failed', 'profile' => null, 'error' => $e->getMessage(), 'intensity' => $resolvedIntensity];
        }
    }

    /**
     * Public helper so unit tests can inspect the rendered generator system prompt.
     *
     * @param array<string, mixed> $npc
     * @param list<string> $factions
     * @param array{normal: list<string>, secret: list<string>} $tagBanks
     * @param array<string, array<string, mixed>> $styles
     * @return list<array{role: string, content: string}>
     */
    public function buildPromptMessages(
        PluginContext $context,
        array $npc,
        array $factions,
        array $tagBanks,
        array $styles = [],
        ?string $intensity = null,
    ): array {
        $resolved = self::resolveIntensity($context, $intensity);
        $meta = self::INTENSITY_META[$resolved];
        $guidance = trim($this->prompts->get($context, $meta['prompt_key']));

        $styleLines = [];
        foreach ($styles as $id => $s) {
            $desc = trim((string) ($s['description'] ?? ''));
            $styleLines[] = "  * {$id}" . ($desc !== '' ? ": {$desc}" : '');
        }
        $styleListText = $styleLines !== [] ? implode("\n", $styleLines) : '  * passionate | tender | teasing | bratty | dominant | submissive | shy | rough | stoic | playful | poetic | clinical | aggressor | desperate | primal | worshipful | filthy | slutty | intimate | reluctant';

        $system = $this->prompts->render($context, 'profile_generator_system', [
            'styles' => $styleListText,
            'profanity_levels' => implode(' | ', IntimacyProfileStore::PROFANITY_LEVELS),
            'orientations' => implode(' | ', IntimacyProfileStore::ORIENTATIONS),
            'rel_prefs' => implode(' | ', IntimacyProfileStore::RELATIONSHIP_PREFS),
            'spousal_statuses' => implode(' | ', IntimacyProfileStore::SPOUSAL_STATUSES),
            'privacy_prefs' => implode(' | ', IntimacyProfileStore::PRIVACY_PREFS),
            'intensity_level' => (string) $meta['level'],
            'intensity_label' => $meta['label'],
            'intensity_guidance' => $guidance,
        ]);
        if ($guidance !== '' && !str_contains($system, $guidance)) {
            $system .= "\n\nSelected Tone Level ({$meta['level']}/4 — {$meta['label']}):\n{$guidance}";
        }

        $dossier = [
            'name' => (string) ($npc['name'] ?? ''),
            'race' => (string) ($npc['race'] ?? ''),
            'gender' => (string) ($npc['gender'] ?? ''),
            'occupation' => (string) ($npc['occupation'] ?? ''),
            'personality' => (string) ($npc['personality'] ?? ''),
            'speech_style' => (string) ($npc['speechStyle'] ?? ''),
            'bio' => mb_strcut((string) ($npc['bio'] ?? ''), 0, 1200, 'UTF-8'),
            'factions' => array_values(array_filter($factions)),
            'suggested_normal_tags' => $tagBanks['normal'],
            'suggested_secret_tags' => $tagBanks['secret'],
        ];

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => "Character dossier:\n" . json_encode($dossier, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
        ];
    }

    /**
     * Extracts the first valid JSON object from raw model output (tolerates thinking blocks,
     * markdown fences, surrounding prose, and trailing commas).
     *
     * @return array<string, mixed>|null
     */
    public static function extractJsonObject(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        $cleaned = preg_replace('/<(?:think|reasoning)>.*?<\/(?:think|reasoning)>/is', '', $trimmed);
        $trimmed = trim(is_string($cleaned) ? $cleaned : $trimmed);
        if ($trimmed === '') {
            return null;
        }

        $candidates = [$trimmed];
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/is', $trimmed, $m) === 1) {
            $candidates[] = $m[1];
        }
        $start = strpos($trimmed, '{');
        $end = strrpos($trimmed, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidates[] = substr($trimmed, $start, $end - $start + 1);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode($candidate, true);
            if (is_array($decoded) && !array_is_list($decoded)) {
                return $decoded;
            }
            $noTrailing = preg_replace('/,\s*([}\]])/', '$1', $candidate);
            if (is_string($noTrailing) && $noTrailing !== $candidate) {
                $decoded = json_decode($noTrailing, true);
                if (is_array($decoded) && !array_is_list($decoded)) {
                    return $decoded;
                }
            }
        }
        return null;
    }

    private function isOnCooldown(PluginContext $context, int $characterId, int $now): bool
    {
        try {
            $map = $context->globalStore()->get(self::COOLDOWNS_KEY, []);
            if (is_array($map)) {
                $last = (int) ($map[(string) $characterId] ?? 0);
                return $last > 0 && ($now - $last) < self::RETRY_BACKOFF_SECONDS;
            }
        } catch (Throwable) {
            // Ignore.
        }
        return false;
    }

    private function markAttempt(PluginContext $context, int $characterId, int $now): void
    {
        try {
            $map = $context->globalStore()->get(self::COOLDOWNS_KEY, []);
            $map = is_array($map) ? $map : [];
            $map[(string) $characterId] = $now;
            if (count($map) > 500) {
                arsort($map);
                $map = array_slice($map, 0, 500, true);
            }
            $context->globalStore()->set(self::COOLDOWNS_KEY, $map);
        } catch (Throwable) {
            // Ignore.
        }
    }
}
