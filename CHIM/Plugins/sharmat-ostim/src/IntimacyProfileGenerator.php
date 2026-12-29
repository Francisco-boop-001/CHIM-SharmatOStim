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

    /** @var Closure(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string */
    private Closure $chatFn;

    private SpeakStyleStore $styleStore;

    /**
     * @param (callable(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string)|(callable(PluginContext, list<array{role: string, content: string}>): string)|null $chatFn Optional test double.
     */
    public function __construct(
        private readonly IntimacyProfileStore $store,
        ?callable $chatFn = null,
        ?SpeakStyleStore $styleStore = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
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
     * @return array{ok: bool, status: string, profile: ?array<string, mixed>, error: ?string}
     */
    public function generate(
        PluginContext $context,
        int $characterId,
        bool $force = false,
        ?array $npcInfoOverride = null,
        int $nowUnix = 0,
    ): array {
        if ($characterId <= 0) {
            return ['ok' => false, 'status' => 'invalid_id', 'profile' => null, 'error' => 'Invalid character ID.'];
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $existing = $this->store->get($context, $characterId);
        if (!$force && $existing !== null) {
            return ['ok' => true, 'status' => 'exists', 'profile' => $existing, 'error' => null];
        }
        if ($existing !== null && ($existing['source'] ?? '') === 'user' && !$force) {
            return ['ok' => true, 'status' => 'protected_user', 'profile' => $existing, 'error' => null];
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
                return ['ok' => false, 'status' => 'npc_lookup_failed', 'profile' => null, 'error' => $e->getMessage()];
            }
        }

        if ($npc === null) {
            return ['ok' => false, 'status' => 'not_found', 'profile' => null, 'error' => 'NPC not found.'];
        }

        $name = trim((string) ($npc['name'] ?? ''));
        if (($npc['isChild'] ?? false) === true || SentimentGate::isProtectedMinorName($name)) {
            return ['ok' => false, 'status' => 'blocked_minor', 'profile' => null, 'error' => 'Protected minor NPCs cannot receive intimacy profiles.'];
        }

        // Backoff failed automatic attempts so we never hammer the LLM on every dialogue line.
        if (!$force && $this->isOnCooldown($context, $characterId, $now)) {
            return ['ok' => false, 'status' => 'cooldown', 'profile' => null, 'error' => 'Recent generation attempt is cooling down.'];
        }
        $this->markAttempt($context, $characterId, $now);

        $tagBanks = $this->store->getTagBanks($context);
        $styles = $this->styleStore->all($context);
        $messages = self::buildPromptMessages($npc, $factions, $tagBanks, $styles);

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
            return ['ok' => true, 'status' => 'generated', 'profile' => $saved, 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 'llm_failed', 'profile' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $npc
     * @param list<string> $factions
     * @param array{normal: list<string>, secret: list<string>} $tagBanks
     * @param array<string, array<string, mixed>> $styles
     * @return list<array{role: string, content: string}>
     */
    private static function buildPromptMessages(array $npc, array $factions, array $tagBanks, array $styles = []): array
    {
        $styleLines = [];
        foreach ($styles as $id => $s) {
            $desc = trim((string) ($s['description'] ?? ''));
            $styleLines[] = "  * {$id}" . ($desc !== '' ? ": {$desc}" : '');
        }
        $styleListText = $styleLines !== [] ? implode("\n", $styleLines) : '  * passionate | tender | teasing | bratty | dominant | submissive | shy | rough | stoic | playful | poetic | clinical | aggressor | desperate | primal | worshipful | filthy | slutty | intimate | reluctant';

        $system = <<<TXT
You are a character designer for an adult Skyrim roleplay simulation.
Given an NPC's canon/bio details, produce a psychologically believable, distinct intimacy profile as ONE JSON object with NO markdown and NO extra commentary.

Allowed speak_style IDs (pick the sharpest, most distinct match for this character):
{$styleListText}

Other allowed enums:
- profanity_level: clean | mild | moderate | explicit
- orientation: straight | gay | bisexual | pansexual | asexual
- relationship_pref: monogamous | open | polyamorous | casual | devoted
- spousal_status: single | married | betrothed | widowed | complicated
- privacy_preference: private_only | discreet | unbothered | exhibitionist

Required JSON keys:
{
  "speak_style": "...",
  "speak_style_notes": "1 short sentence on vocal cadence/tone during intimacy",
  "climax_style": "1 short vivid sentence describing this NPC's unmistakable signature climax cry/reaction",
  "profanity_level": "...",
  "orientation": "...",
  "relationship_pref": "...",
  "spousal_status": "...",
  "privacy_preference": "...",
  "afterglow_style": "1 short sentence on how they behave right after intimacy ends",
  "sex_prompt": "2-3 crisp, grounded sentences describing their distinct personality, tempo, emotional style, and boundaries during intimate scenes",
  "normal_kinks": ["2 to 4 lowercase preferences fitting their personality"],
  "normal_kinks_threshold": 35,
  "secret_kinks": ["1 to 3 deeper hidden desires they only share with high trust"],
  "secret_kinks_threshold": 75,
  "hard_limits": ["0 to 2 enforceable limits from: no_anal, no_oral, no_threesome, no_rough, no_public, no_degradation"],
  "is_bold": false
}

Ground every detail in the character's personality, background, occupation, and pride. Do NOT make every character identical, overly eager, or submissive.
TXT;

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
