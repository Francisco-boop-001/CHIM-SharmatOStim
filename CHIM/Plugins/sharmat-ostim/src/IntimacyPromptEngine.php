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

final class IntimacyPromptEngine
{
    private SpeakStyleStore $styleStore;

    public function __construct(
        private readonly SceneStateTracker $sceneTracker,
        private readonly SceneCatalog $sceneCatalog,
        private readonly IntimacyProfileStore $profileStore,
        private readonly IntimacyMemory $memory,
        private readonly SentimentGate $sentimentGate,
        private readonly FertilityTracker $fertilityTracker,
        ?SpeakStyleStore $styleStore = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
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
            return $this->buildInSceneLines($context, $payload, $scene, $profile, $vector, $mem, $npcName);
        }

        // ---- CASE B: OUT OF SCENE (afterglow, recent refusal, subtle attraction/role context) ----
        return $this->buildOutOfSceneLines($context, $profile, $vector, $mem, $npcName, $now);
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
        string $npcName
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
        ?array $profile,
        ?array $vector,
        ?array $mem,
        string $npcName,
        int $now
    ): array {
        $lines = [];
        $afterglowWindow = max(0, min(7200, (int) $context->setting('afterglow_window_seconds')));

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
                    $line .= ' ' . trim((string) $profile['afterglow_style']);
                }
            }
            $lines[] = $line;
        }

        // 2. Recent refusal continuity
        if ($mem !== null && $afterglowWindow > 0) {
            $refAt = (int) ($mem['last_refusal_at'] ?? 0);
            if ($refAt > 0 && ($now - $refAt) <= $afterglowWindow) {
                $reason = trim((string) ($mem['last_refusal_reason'] ?? 'declined'));
                $lines[] = "Recent refusal: You recently turned down an intimate advance ({$reason}). Stay consistent unless the mood genuinely shifts.";
            }
        }

        // 3. Lightweight pre-scene attraction / lifestyle notice (only when relevant — zero tavern clutter!)
        if ($profile !== null) {
            $desire = $vector['Desire'] ?? 0;
            $threshold = (int) ($profile['normal_kinks_threshold'] ?? 40);
            $hasRole = (bool) ($profile['is_worker'] ?? false) || (bool) ($profile['is_bound'] ?? false);

            if ($desire >= $threshold || $hasRole) {
                $privacy = (string) ($profile['privacy_preference'] ?? 'discreet');
                $orientation = (string) ($profile['orientation'] ?? 'bisexual');
                if ($desire >= $threshold) {
                    $lines[] = "Intimacy profile: {$orientation}, prefers {$privacy} settings" . ((bool) ($profile['is_bold'] ?? false) ? ', bold/forward.' : '.');
                }
                foreach (self::roleOverlayLines($profile, $vector, '', false) as $rl) {
                    $lines[] = $rl;
                }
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
    private static function roleOverlayLines(array $profile, ?array $vector, string $partners, bool $inScene): array
    {
        $lines = [];

        if ((bool) ($profile['is_worker'] ?? false)) {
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
