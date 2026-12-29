<?php

/**
 * Synthesizes crisp, deeply believable intimacy prompt lines combining:
 *   - Active OStim scene metadata from the 7,217-scene DB
 *   - Per-NPC sexual personality, speak style, profanity level, and sex_prompt
 *   - Sentiment-gated Normal Kinks (Desire/Affection) and Secret Kinks (Trust)
 *   - Live kink-to-scene match cues when the running animation hits a preference
 *   - Lived history (first time vs familiar lovers, favorite acts, recent refusal)
 *   - Post-scene Afterglow pillow-talk window
 *   - Lifestyle/role overlays (Bold, Adult Worker, Bound Dynamic driven by sentiment)
 *   - Fertility Mode physical continuity (Trimester 2/3/Full Term, Ovulation)
 *
 * Keeps mundane tavern/combat chatter clean: full intimacy guidance only injects
 * in-scene, during afterglow, or when attraction/role flags make it relevant.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Closure;
use Throwable;

final class IntimacyPromptEngine
{
    private SpeakStyleStore $styleStore;
    /** @var Closure(PluginContext): (?bool) */
    private Closure $playerNakedResolver;

    /**
     * @param (callable(PluginContext): (?bool))|null $playerNakedResolver Optional test double for core()->player()->summary()['naked'].
     */
    public function __construct(
        private readonly SceneStateTracker $sceneTracker,
        private readonly SceneCatalog $sceneCatalog,
        private readonly IntimacyProfileStore $profileStore,
        private readonly IntimacyMemory $memory,
        private readonly SentimentGate $sentimentGate,
        private readonly FertilityTracker $fertilityTracker,
        ?SpeakStyleStore $styleStore = null,
        private readonly ?ArousalTracker $arousalTracker = null,
        private readonly ?WorkerLedger $workerLedger = null,
        ?callable $playerNakedResolver = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
        $this->playerNakedResolver = $playerNakedResolver !== null
            ? Closure::fromCallable($playerNakedResolver)
            : static function (PluginContext $ctx): ?bool {
                try {
                    $sum = $ctx->core()->player()->summary();
                    return isset($sum['naked']) && is_bool($sum['naked']) ? $sum['naked'] : null;
                } catch (Throwable) {
                    return null;
                }
            };
    }

    /**
     * @return list<string>
     */
    public function buildLines(PluginContext $context, ContextSectionsPayload $payload, int $nowUnix = 0): array
    {
        if (!$context->setting('enabled') || $payload->npcCharacterId === null) {
            return [];
        }
        $npcName = trim((string) ($payload->npcName ?? ''));
        if (SentimentGate::isProtectedMinorName($npcName)) {
            return [];
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $scene = $this->sceneTracker->findSceneForActor($context, $payload->npcCharacterId, $npcName);
        $profilesEnabled = (bool) $context->setting('intimacy_profiles_enabled');
        $profile = $profilesEnabled ? $this->profileStore->get($context, $payload->npcCharacterId) : null;
        $vector = $this->sentimentGate->vectorFor($payload->playthroughId, $payload->npcCharacterId, $payload->gamets);
        $mem = $this->memory->findForActor($context, $payload->npcCharacterId, $npcName);

        // ---- CASE A: NPC IS IN AN ACTIVE OSTIM SCENE ----
        if ($scene !== null) {
            return $this->buildInSceneLines($context, $payload, $scene, $profile, $vector, $mem, $npcName, $now);
        }

        // ---- CASE B: OUT OF SCENE (afterglow, recent refusal, arousal, courtship, privacy, worker, nudity) ----
        return $this->buildOutOfSceneLines($context, $payload, $profile, $vector, $mem, $npcName, $now);
    }

    /**
     * @param array<string, mixed> $scene
     * @param array<string, mixed>|null $profile
     * @param array<string, int>|null $vector
     * @param array<string, mixed>|null $mem
     * @return list<string>
     */
    private function buildInSceneLines(
        PluginContext $context,
        ContextSectionsPayload $payload,
        array $scene,
        ?array $profile,
        ?array $vector,
        ?array $mem,
        string $npcName,
        int $now = 0,
    ): array {
        $sceneName = trim((string) ($scene['scene_name'] ?? ''));
        $sceneId = trim((string) ($scene['scene_id'] ?? ''));
        $label = $sceneName !== '' ? $sceneName : ($sceneId !== '' ? $sceneId : 'intimate scene');

        $actors = is_array($scene['actor_names'] ?? null) ? $scene['actor_names'] : [];
        $orderedNames = is_array($scene['ordered_actor_names'] ?? null) && $scene['ordered_actor_names'] !== []
            ? $scene['ordered_actor_names']
            : $actors;
        $partners = $orderedNames !== [] ? implode(', ', $orderedNames) : 'nearby partner';
        $tags = trim((string) ($scene['tags'] ?? ''));

        $desc = $this->sceneCatalog->describeForPrompt($context, $sceneId, $orderedNames, $label, $tags);
        $sceneHaystack = strtolower($sceneId . ' ' . $label . ' ' . $tags . ' ' . ($desc['summary'] ?? ''));

        if ($desc['matched'] && $desc['summary'] !== '') {
            $sceneLabel = $desc['name'] !== '' ? $desc['name'] : $label;
            $furnNote = $desc['furniture'] !== '' ? ", on {$desc['furniture']}" : '';
            $lines = [
                "Current OStim scene ({$sceneLabel}{$furnNote}): {$desc['summary']}",
            ];
        } else {
            $lines = [
                "You are currently in an active OStim scene ({$label}) with: {$partners}" . ($tags !== '' ? " [tags: {$tags}]." : '.'),
            ];
        }

        // Mouth-busy gating
        $npcLower = strtolower($npcName);
        $mouthBusyNames = is_array($scene['mouth_busy_names'] ?? null) ? $scene['mouth_busy_names'] : [];
        if ($npcLower !== '' && in_array($npcLower, $mouthBusyNames, true)) {
            $lines[] = 'Your mouth is currently occupied by an oral or kissing act; keep reactions brief or muffled.';
        }

        // Optional OCum Ascended recent finish note
        $ocum = is_array($scene['last_ocum'] ?? null) ? $scene['last_ocum'] : null;
        if ($ocum !== null) {
            $ocumAt = (int) ($ocum['at'] ?? 0);
            if ($ocumAt <= 0 || ($now - $ocumAt) <= 120) {
                $who = trim((string) ($ocum['orgasmer_name'] ?? 'Someone'));
                $area = trim((string) ($ocum['area'] ?? ''));
                $target = trim((string) ($ocum['target_name'] ?? ''));
                $note = "Recent finish (OCum): {$who} just finished";
                if ($area !== '') {
                    $note .= " ({$area})";
                }
                if ($target !== '') {
                    $note .= " with {$target}";
                }
                $lines[] = $note . '. React naturally to the physical aftermath.';
            }
        }

        // Intimacy personality, speak style, profanity, unlocked kinks, kink-match cue
        if ($profile !== null) {
            $style = (string) ($profile['speak_style'] ?? 'passionate');
            $styleRec = $this->styleStore->get($context, $style);
            $styleNotes = trim((string) ($profile['speak_style_notes'] ?? ''));
            $profanity = (string) ($profile['profanity_level'] ?? 'moderate');
            $tone = "Intimate voice: {$style}, profanity: {$profanity}" . ($styleNotes !== '' ? " ({$styleNotes})" : '') . '.';
            $lines[] = $tone;
            if ($styleRec !== null && trim((string) ($styleRec['scene_prompt'] ?? '')) !== '') {
                $lines[] = 'Style direction: ' . trim((string) $styleRec['scene_prompt']);
            }

            $sexPrompt = trim((string) ($profile['sex_prompt'] ?? ''));
            if ($sexPrompt !== '') {
                $lines[] = "Intimate demeanor: {$sexPrompt}";
            }

            [$unlockedNormal, $unlockedSecret] = self::unlockedKinks($profile, $vector);
            $matchedKinks = [];
            foreach (array_merge($unlockedNormal, $unlockedSecret) as $kink) {
                if (self::kinkMatchesScene($kink, $sceneHaystack)) {
                    $matchedKinks[] = $kink;
                }
            }
            if ($unlockedNormal !== []) {
                $lines[] = 'Preferences: ' . implode(', ', $unlockedNormal) . '.';
            }
            if ($unlockedSecret !== []) {
                $lines[] = 'Hidden desires unlocked by deep trust: ' . implode(', ', $unlockedSecret) . '.';
            }
            if ($matchedKinks !== []) {
                $lines[] = 'This exact scene hits your preference for: ' . implode(', ', array_unique($matchedKinks)) . ' — let that heighten your reaction naturally.';
            }

            // Role/lifestyle overlays
            foreach (self::roleOverlayLines($profile, $vector, $partners, true) as $rl) {
                $lines[] = $rl;
            }
        }

        // Lived intimate history continuity
        if ($mem !== null) {
            $count = (int) ($mem['scene_count'] ?? 0);
            if ($count === 1) {
                $lines[] = 'Continuity: This is your first intimate scene together in this playthrough.';
            } elseif ($count >= 3) {
                $favs = IntimacyMemory::favoriteActs($mem);
                $favText = $favs !== [] ? ' (familiar favorites: ' . implode(', ', $favs) . ')' : '';
                $lines[] = "Continuity: You have been intimate {$count} times before{$favText}.";
            }
        }

        // Fertility physical continuity during active scene
        if ((bool) $context->setting('fertility_enabled')) {
            $fert = $this->fertilityTracker->findActorState($context, $payload->npcCharacterId, $npcName);
            if ($fert !== null) {
                $stage = (string) ($fert['stage'] ?? '');
                $prog = (int) ($fert['progress'] ?? 0);
                if ($stage === 'pregnant' && $prog >= 91) {
                    $lines[] = 'Physical note: You are full term; be extremely gentle and mindful of the baby.';
                } elseif ($stage === 'pregnant' && $prog >= 34) {
                    $lines[] = "Physical note: You are visibly pregnant ({$prog}%); be mindful of your belly and comfort.";
                } elseif ($stage === 'cycle' && ($fert['cycle_phase'] ?? '') === 'ovulation') {
                    $lines[] = 'Physical note: You are ovulating — heightened arousal and awareness that conception is possible.';
                }
            }
        }

        return $lines;
    }

    /**
     * @param array<string, mixed>|null $profile
     * @param array<string, int>|null $vector
     * @param array<string, mixed>|null $mem
     * @return list<string>
     */
    private function buildOutOfSceneLines(
        PluginContext $context,
        ContextSectionsPayload $payload,
        ?array $profile,
        ?array $vector,
        ?array $mem,
        string $npcName,
        int $now
    ): array {
        $lines = [];
        $afterglowWindow = max(0, min(7200, (int) $context->setting('afterglow_window_seconds')));
        $hasRecentRefusal = false;

        // 1. Post-scene Afterglow pillow-talk continuity
        if ($mem !== null && IntimacyMemory::isInAfterglow($mem, $afterglowWindow, $now)) {
            $lastSummary = trim((string) ($mem['last_scene_summary'] ?? ''));
            $lastLabel = trim((string) ($mem['last_scene_name'] ?? 'an intimate scene'));
            $climaxed = ((int) ($mem['last_climax_at'] ?? 0)) >= ((int) ($mem['last_scene_at'] ?? 0) - 60)
                && ((int) ($mem['last_climax_at'] ?? 0)) > 0;
            $desc = $lastSummary !== '' ? $lastSummary : $lastLabel;
            $line = "Afterglow: You just finished being intimate ({$desc})" . ($climaxed ? ' and you reached climax.' : '.');
            if ($profile !== null) {
                $styleRec = $this->styleStore->get($context, (string) ($profile['speak_style'] ?? 'passionate'));
                if ($styleRec !== null && trim((string) ($styleRec['pillow_talk_prompt'] ?? '')) !== '') {
                    $line .= ' ' . trim((string) $styleRec['pillow_talk_prompt']);
                }
                if (trim((string) ($profile['afterglow_style'] ?? '')) !== '') {
                    $line .= ' ' . trim((string) ($profile['afterglow_style'] ?? ''));
                }
            }
            $lines[] = $line;
        }

        // 2. Recent refusal continuity
        if ($mem !== null && $afterglowWindow > 0) {
            $refAt = (int) ($mem['last_refusal_at'] ?? 0);
            if ($refAt > 0 && ($now - $refAt) <= $afterglowWindow) {
                $hasRecentRefusal = true;
                $reason = trim((string) ($mem['last_refusal_reason'] ?? 'declined'));
                $lines[] = "Recent refusal: You recently turned down an intimate advance ({$reason}). Stay consistent unless the mood genuinely shifts.";
            }
        }

        // 3. Session warm-up arousal curve & self-undressed state
        $arousalEnabled = self::safeBool($context, 'enable_arousal_warmup', false);
        $arousal = 0;
        $isUndressed = false;
        if ($this->arousalTracker !== null && $payload->npcCharacterId !== null) {
            $decay = (float) self::safeInt($context, 'arousal_decay_per_hour', 15);
            $arousalState = $this->arousalTracker->getState($context, $payload->npcCharacterId, $npcName, $payload->gamets, $decay);
            $arousal = (int) ($arousalState['arousal'] ?? 0);
            $isUndressed = (bool) ($arousalState['is_undressed'] ?? false);
            if ($arousalEnabled && $arousal >= 30) {
                $descLevel = ArousalTracker::describeLevel($arousal);
                if ($descLevel !== '') {
                    $lines[] = "Physical state: You feel {$descLevel} (arousal {$arousal}/100).";
                }
            }
        }

        // 4. Native player & NPC nudity awareness
        $nudityEnabled = self::safeBool($context, 'enable_nudity_awareness', false);
        if ($nudityEnabled) {
            if ($isUndressed) {
                $lines[] = 'State: You are currently undressed outside a scene — let your posture, voice, and attitude reflect it.';
            }
            $playerNaked = ($this->playerNakedResolver)($context);
            if ($playerNaked === true) {
                $maxNeg = self::maxNegative($vector);
                $maxNegBlock = self::safeInt($context, 'max_negative_block', 60);
                $attracted = max((int) ($vector['Desire'] ?? 0), (int) ($vector['Affection'] ?? 0), (int) ($vector['Love'] ?? 0)) >= 35
                    || !empty($profile['is_bold'])
                    || (bool) $context->setting('open_mode');
                $isWorker = !empty($profile['is_worker']);
                if ($maxNeg >= $maxNegBlock) {
                    $lines[] = 'Notice: The player is standing naked in front of you. React with sharp disgust, offense, or hostility.';
                } elseif ($isWorker) {
                    $lines[] = 'Notice: The player is naked in front of you. React with professional poise — flirtatiously noting your terms if unpaid.';
                } elseif ($attracted) {
                    $lines[] = 'Notice: The player is naked in front of you. React with genuine heat, teasing, or appreciation in character.';
                    if ($this->arousalTracker !== null && $payload->npcCharacterId !== null && $arousalEnabled) {
                        $decay = (float) self::safeInt($context, 'arousal_decay_per_hour', 15);
                        $this->arousalTracker->addGain(
                            $context,
                            $payload->npcCharacterId,
                            $npcName,
                            8,
                            $payload->gamets,
                            $now,
                            $decay,
                            'naked',
                            ArousalTracker::NAKED_GAIN_COOLDOWN_SEC,
                        );
                    }
                } else {
                    $lines[] = 'Notice: The player is naked in front of you. React naturally with surprise, embarrassment, dry amusement, or disapproval.';
                }
            }
        }

        // 5. Real witness / privacy awareness
        $privacyEnabled = self::safeBool($context, 'enforce_privacy_witnesses', false);
        $witnessCount = 0;
        $privacyBlocked = false;
        if ($privacyEnabled) {
            $w = SentimentGate::countWitnesses($payload, $context, $payload->npcCharacterId, $npcName);
            $witnessCount = $w['count'];
            $privacyBlocked = SentimentGate::isPrivacyBlocked($profile, $witnessCount);
            if ($witnessCount > 0) {
                $namesList = implode(', ', array_slice($w['names'], 0, 4));
                $pref = strtolower(trim((string) ($profile['privacy_preference'] ?? 'discreet')));
                if ($pref === 'exhibitionist') {
                    $lines[] = "Privacy: {$namesList} nearby — the possibility of being seen excites you.";
                } elseif ($pref === 'opportunistic') {
                    $lines[] = $witnessCount >= 3
                        ? "Privacy: Too many people nearby ({$namesList}) — find somewhere quieter before getting intimate."
                        : "Privacy: {$namesList} nearby — the risk of being caught adds quiet tension; keep voices low.";
                } else {
                    $lines[] = "Privacy: {$namesList} nearby — wait until you are alone before stripping or getting intimate.";
                }
            }
        }

        // 6. Lightweight pre-scene attraction / worker ledger / lifestyle notice
        $workerLine = null;
        if ($profile !== null) {
            $desire = $vector['Desire'] ?? 0;
            $threshold = (int) ($profile['normal_kinks_threshold'] ?? 40);
            $hasRole = (bool) ($profile['is_worker'] ?? false) || (bool) ($profile['is_bound'] ?? false);

            if (!empty($profile['is_worker']) && $this->workerLedger !== null && self::safeBool($context, 'enforce_worker_payment', false)) {
                $ws = $this->workerLedger->getState(
                    $context,
                    $payload->npcCharacterId,
                    $npcName,
                    $profile,
                    $vector,
                    self::safeBool($context, 'worker_affinity_discounts', true),
                    self::safeInt($context, 'worker_paid_window_seconds', 900),
                    $now,
                );
                $type = str_replace('_', ' ', (string) ($profile['worker_type'] ?? 'courtesan'));
                $disc = !empty($ws['discount_applied']) ? " (discounted from {$ws['base_price']}g)" : '';
                if (($ws['status'] ?? '') === 'paid') {
                    $workerLine = "Role: Adult {$type} — PAID IN FULL ({$ws['paid_gold']}g received). You are ready to proceed whenever they are.";
                } elseif (($ws['status'] ?? '') === 'waived') {
                    $workerLine = "Role: Adult {$type} — you waived your fee out of fondness for this session.";
                } elseif (($ws['status'] ?? '') === 'partial') {
                    $workerLine = "Role: Adult {$type} — PARTIAL PAYMENT ({$ws['paid_gold']}g paid, {$ws['remaining_gold']}g still owed out of {$ws['effective_price']}g{$disc}). Hold off on sex until the rest is paid.";
                } else {
                    $workerLine = "Role: Adult {$type} — UNPAID (rate: {$ws['effective_price']}g{$disc}). You expect payment upfront unless you genuinely waive your fee.";
                }
            }

            if ($desire >= $threshold || $hasRole || $workerLine !== null) {
                $privacy = (string) ($profile['privacy_preference'] ?? 'discreet');
                $orientation = (string) ($profile['orientation'] ?? 'bisexual');
                if ($desire >= $threshold) {
                    $lines[] = "Intimacy profile: {$orientation}, prefers {$privacy} settings" . ((bool) ($profile['is_bold'] ?? false) ? ', bold/forward.' : '.');
                }
                if ($workerLine !== null) {
                    $lines[] = $workerLine;
                }
                foreach (self::roleOverlayLines($profile, $vector, '', false, $workerLine === null) as $rl) {
                    $lines[] = $rl;
                }
            }
        }

        // 7. Courtship & initiative nudge (encourages NPCs to flirt/act rather than always waiting)
        if (self::safeBool($context, 'enable_courtship_nudges', false) && !$hasRecentRefusal && !$privacyBlocked) {
            $maxNeg = self::maxNegative($vector);
            $maxNegBlock = self::safeInt($context, 'max_negative_block', 60);
            $minKiss = self::safeInt($context, 'min_affection_kiss', 35);
            $desire = (int) ($vector['Desire'] ?? 0);
            $isBold = !empty($profile['is_bold']);
            $openMode = (bool) $context->setting('open_mode');
            $isAsexual = strtolower((string) ($profile['orientation'] ?? '')) === 'asexual';
            if (!$isAsexual && $maxNeg < $maxNegBlock && ($desire >= $minKiss || $arousal >= 35 || $isBold || $openMode)) {
                $lines[] = 'Initiative: If the moment feels right, do not always wait to be asked — flirt openly, lean closer, or make the first move in your own voice.';
            }
        }

        if ((bool) $context->setting('open_mode')) {
            $lines[] = 'World mood: Open desire mode is active — attraction flows freely between consenting adults, though personal taste and boundaries still apply.';
        } elseif ((bool) $context->setting('bold_mode')) {
            $lines[] = 'World mood: Attraction moves quickly — flirtation and intimacy require less formal courtship, though dislike or hard limits still refuse.';
        }

        return $lines;
    }

    /**
     * @param array<string, int>|null $vector
     */
    private static function maxNegative(?array $vector): int
    {
        if ($vector === null) {
            return 0;
        }
        return max(
            (int) ($vector['Distrust'] ?? 0),
            (int) ($vector['Resentment'] ?? 0),
            (int) ($vector['Fear'] ?? 0),
            (int) ($vector['Hate'] ?? 0),
            (int) ($vector['Contempt'] ?? 0),
        );
    }

    private static function safeBool(PluginContext $context, string $key, bool $default): bool
    {
        try {
            return (bool) $context->setting($key);
        } catch (Throwable) {
            return $default;
        }
    }

    private static function safeInt(PluginContext $context, string $key, int $default): int
    {
        try {
            return (int) $context->setting($key);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, int>|null $vector
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function unlockedKinks(array $profile, ?array $vector): array
    {
        $desire = $vector['Desire'] ?? 0;
        $affection = $vector['Affection'] ?? 0;
        $trust = $vector['Trust'] ?? 0;

        $normalThresh = (int) ($profile['normal_kinks_threshold'] ?? 40);
        $secretThresh = (int) ($profile['secret_kinks_threshold'] ?? 75);

        $normal = ($vector !== null && max($desire, $affection) >= $normalThresh)
            ? (is_array($profile['normal_kinks'] ?? null) ? $profile['normal_kinks'] : [])
            : [];
        $secret = ($vector !== null && $trust >= $secretThresh)
            ? (is_array($profile['secret_kinks'] ?? null) ? $profile['secret_kinks'] : [])
            : [];

        return [$normal, $secret];
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, int>|null $vector
     * @return list<string>
     */
    private static function roleOverlayLines(array $profile, ?array $vector, string $partners, bool $inScene, bool $includeWorkerLine = true): array
    {
        $lines = [];

        if ($includeWorkerLine && (bool) ($profile['is_worker'] ?? false)) {
            $type = str_replace('_', ' ', (string) ($profile['worker_type'] ?? 'courtesan'));
            $price = (int) ($profile['worker_price_gold'] ?? 150);
            $mot = trim((string) ($profile['worker_motivation'] ?? ''));
            $notes = trim((string) ($profile['worker_notes'] ?? ''));
            $line = "Role: Adult {$type} (typical rate: {$price} gold)";
            if ($mot !== '') {
                $line .= " — motivation: {$mot}";
            }
            $line .= '.';
            if ($notes !== '') {
                $line .= ' ' . $notes;
            }
            $lines[] = $line;
        }

        if ((bool) ($profile['is_bound'] ?? false)) {
            $love = max($vector['Love'] ?? 0, $vector['Affection'] ?? 0);
            $neg = max($vector['Resentment'] ?? 0, $vector['Hate'] ?? 0, $vector['Fear'] ?? 0);
            if ($inScene) {
                $cue = trim((string) ($profile['bound_scene_cues'] ?? ''));
                $style = trim((string) ($profile['bound_speak_style'] ?? ''));
                $mood = $neg >= 50
                    ? (trim((string) ($profile['bound_climax_reluctant'] ?? '')) ?: 'reluctant and guarded')
                    : ($love >= 60
                        ? (trim((string) ($profile['bound_climax_eager'] ?? '')) ?: 'devoted and eager to please')
                        : (trim((string) ($profile['bound_climax_neutral'] ?? '')) ?: 'measured and obedient'));
                $lines[] = 'Bound dynamic: ' . ($style !== '' ? $style . ' ' : '') . ($cue !== '' ? $cue . ' ' : '') . "Disposition: {$mood}.";
            } else {
                $after = trim((string) ($profile['bound_aftermath'] ?? ''));
                if ($after !== '') {
                    $lines[] = "Bound dynamic: {$after}";
                }
            }
        }

        if ($inScene && (string) ($profile['spousal_status'] ?? '') === 'married') {
            $spouses = is_array($profile['spouse_names'] ?? null) ? $profile['spouse_names'] : [];
            if ($spouses !== []) {
                $partnersLow = strtolower($partners);
                $spousePresent = false;
                foreach ($spouses as $sp) {
                    if ($sp !== '' && str_contains($partnersLow, strtolower($sp))) {
                        $spousePresent = true;
                        break;
                    }
                }
                if (!$spousePresent) {
                    $lines[] = 'Relationship note: You are married to ' . implode(', ', $spouses) . ' — let guilt, secrecy, defiance, or boldness color this moment.';
                }
            }
        }

        return $lines;
    }

    private static function kinkMatchesScene(string $kink, string $sceneHaystack): bool
    {
        $k = strtolower(trim($kink));
        if ($k === '' || $sceneHaystack === '') {
            return false;
        }
        if (str_contains($sceneHaystack, $k)) {
            return true;
        }
        $compact = str_replace([' ', '-', '/'], '', $k);
        return strlen($compact) >= 4 && str_contains(str_replace([' ', '-', '_'], '', $sceneHaystack), $compact);
    }
}
