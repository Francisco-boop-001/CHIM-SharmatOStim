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
    private PromptRegistry $prompts;
    private TuningStore $tuning;
    /** @var Closure(PluginContext): (?bool) */
    private Closure $playerNakedResolver;

    private ?RequestCache $cache = null;
    private ?TurnEvaluationCache $turnCache = null;
    /** @var (Closure(array<string, mixed>): void)|null Optional deferred queue for naked-arousal gains (avoids sync writes in dialogue.context.sections). */
    private ?Closure $deferNakedGain = null;

    public function attachOptimizations(?RequestCache $cache, ?TurnEvaluationCache $turnCache, ?callable $deferNakedGain = null): void
    {
        $this->cache = $cache;
        $this->turnCache = $turnCache;
        $this->deferNakedGain = $deferNakedGain !== null ? Closure::fromCallable($deferNakedGain) : null;
    }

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
        ?PromptRegistry $prompts = null,
        ?TuningStore $tuning = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
        $this->prompts = $prompts ?? new PromptRegistry();
        $this->tuning = $tuning ?? new TuningStore();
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
        $tuning = $this->turnCache !== null
            ? $this->turnCache->get($context, $payload, 'tuning', fn (): array => $this->tuning->getAll($context))
            : $this->tuning->getAll($context);
        $scene = $this->turnCache !== null
            ? $this->turnCache->get($context, $payload, 'active_scene', fn (): ?array => $this->sceneTracker->findSceneForActor($context, $payload->npcCharacterId, $npcName))
            : $this->sceneTracker->findSceneForActor($context, $payload->npcCharacterId, $npcName);
        $profilesEnabled = $this->turnCache !== null
            ? (bool) $this->turnCache->get($context, $payload, 'profiles_enabled', static fn (): bool => (bool) $context->setting('intimacy_profiles_enabled'))
            : (bool) $context->setting('intimacy_profiles_enabled');
        $profile = null;
        if ($profilesEnabled) {
            $profile = $this->turnCache !== null
                ? $this->turnCache->get($context, $payload, 'profile', fn (): ?array => $this->profileStore->get($context, $payload->npcCharacterId))
                : $this->profileStore->get($context, $payload->npcCharacterId);
        }
        $vector = $this->turnCache !== null
            ? $this->turnCache->get($context, $payload, 'sentiment', fn (): ?array => $this->sentimentGate->vectorFor($payload->playthroughId, $payload->npcCharacterId, $payload->gamets))
            : $this->sentimentGate->vectorFor($payload->playthroughId, $payload->npcCharacterId, $payload->gamets);
        $mem = $this->turnCache !== null
            ? $this->turnCache->get($context, $payload, 'memory', fn (): ?array => $this->memory->findForActor($context, $payload->npcCharacterId, $npcName))
            : $this->memory->findForActor($context, $payload->npcCharacterId, $npcName);

        // ---- CASE A: NPC IS IN AN ACTIVE OSTIM SCENE ----
        if ($scene !== null) {
            return $this->buildInSceneLines($context, $payload, $scene, $profile, $vector, $mem, $npcName, $now, $tuning);
        }

        // ---- CASE B: OUT OF SCENE (afterglow, recent refusal, arousal, courtship, privacy, worker, nudity) ----
        return $this->buildOutOfSceneLines($context, $payload, $profile, $vector, $mem, $npcName, $now, $tuning);
    }

    /**
     * @param array<string, mixed> $scene
     * @param array<string, mixed>|null $profile
     * @param array<string, int>|null $vector
     * @param array<string, mixed>|null $mem
     * @param array<string, bool|int> $tuning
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
        array $tuning = [],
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

        $lines = [];
        if ((bool) ($tuning['inject_scene_description'] ?? true)) {
            if ($desc['matched'] && $desc['summary'] !== '') {
                $sceneLabel = $desc['name'] !== '' ? $desc['name'] : $label;
                $furnNote = $desc['furniture'] !== '' ? ", on {$desc['furniture']}" : '';
                $lines[] = "Current OStim scene ({$sceneLabel}{$furnNote}): {$desc['summary']}";
            } else {
                $lines[] = "You are currently in an active OStim scene ({$label}) with: {$partners}" . ($tags !== '' ? " [tags: {$tags}]." : '.');
            }
        }

        // Mouth-busy gating
        if ((bool) ($tuning['inject_mouth_busy'] ?? true)) {
            $npcLower = strtolower($npcName);
            $mouthBusyNames = is_array($scene['mouth_busy_names'] ?? null) ? $scene['mouth_busy_names'] : [];
            if ($npcLower !== '' && in_array($npcLower, $mouthBusyNames, true)) {
                $lines[] = $this->prompts->get($context, 'scene_mouth_busy');
            }
        }

        // Live OStim excitement telemetry & multi-actor group perspective (v1.0.0)
        $excAvg = isset($scene['excitement_avg']) ? (int) $scene['excitement_avg'] : 0;
        if ((bool) ($tuning['enable_excitement_sync'] ?? true) && $excAvg > 0) {
            $lines[] = "Live scene excitement: {$excAvg}%.";
        }
        if ((bool) ($tuning['inject_group_dynamics'] ?? true) && count($orderedNames) >= 3) {
            $lines[] = $this->prompts->render($context, 'scene_group_dynamic', [
                'count' => count($orderedNames),
                'partners' => implode(', ', $orderedNames),
            ]);
        }

        // Optional OCum Ascended recent finish note
        if ((bool) ($tuning['inject_ocum_finish'] ?? true)) {
            $ocumWindow = max(15, (int) ($tuning['ocum_window_seconds'] ?? 120));
            $ocum = is_array($scene['last_ocum'] ?? null) ? $scene['last_ocum'] : null;
            if ($ocum !== null) {
                $ocumAt = (int) ($ocum['at'] ?? 0);
                if ($ocumAt <= 0 || ($now - $ocumAt) <= $ocumWindow) {
                    $who = trim((string) ($ocum['orgasmer_name'] ?? 'Someone'));
                    $area = trim((string) ($ocum['area'] ?? ''));
                    $target = trim((string) ($ocum['target_name'] ?? ''));
                    $lines[] = $this->prompts->render($context, 'scene_ocum_finish', [
                        'orgasmer' => $who,
                        'area_clause' => $area !== '' ? " ({$area})" : '',
                        'target_clause' => $target !== '' ? " with {$target}" : '',
                    ]);
                }
            }
        }

        // Intimacy personality, speak style, profanity, unlocked kinks, kink-match cue
        if ($profile !== null) {
            if ((bool) ($tuning['inject_speak_style'] ?? true)) {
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
            }

            if ((bool) ($tuning['inject_kinks'] ?? true) || (bool) ($tuning['inject_kink_matches'] ?? true)) {
                [$unlockedNormal, $unlockedSecret] = self::unlockedKinks($profile, $vector);
                if ((bool) ($tuning['inject_kinks'] ?? true)) {
                    if ($unlockedNormal !== []) {
                        $lines[] = 'Preferences: ' . implode(', ', $unlockedNormal) . '.';
                    }
                    if ($unlockedSecret !== []) {
                        $lines[] = 'Hidden desires unlocked by deep trust: ' . implode(', ', $unlockedSecret) . '.';
                    }
                }
                if ((bool) ($tuning['inject_kink_matches'] ?? true)) {
                    $matchedKinks = [];
                    foreach (array_merge($unlockedNormal, $unlockedSecret) as $kink) {
                        if (self::kinkMatchesScene($kink, $sceneHaystack)) {
                            $matchedKinks[] = $kink;
                        }
                    }
                    if ($matchedKinks !== []) {
                        $lines[] = $this->prompts->render($context, 'scene_kink_match', [
                            'kinks' => implode(', ', array_unique($matchedKinks)),
                        ]);
                    }
                }
            }

            // Role/lifestyle overlays
            foreach ($this->roleOverlayLines($context, $profile, $vector, $partners, true, true, $tuning) as $rl) {
                $lines[] = $rl;
            }
        }

        // Lived intimate history continuity
        if ((bool) ($tuning['inject_continuity'] ?? true) && $mem !== null) {
            $count = (int) ($mem['scene_count'] ?? 0);
            $repeatMin = max(2, (int) ($tuning['continuity_repeat_min_scenes'] ?? 3));
            if ($count === 1) {
                $lines[] = $this->prompts->get($context, 'scene_continuity_first');
            } elseif ($count >= $repeatMin) {
                $favs = IntimacyMemory::favoriteActs($mem);
                $favText = $favs !== [] ? ' (familiar favorites: ' . implode(', ', $favs) . ')' : '';
                $lines[] = $this->prompts->render($context, 'scene_continuity_repeat', [
                    'count' => $count,
                    'favorites' => $favText,
                ]);
            }
        }

        // Fertility physical continuity during active scene
        if ((bool) ($tuning['inject_in_scene_fertility'] ?? true) && (bool) $context->setting('fertility_enabled')) {
            $fert = $this->fertilityTracker->findActorState($context, $payload->npcCharacterId, $npcName);
            if ($fert !== null) {
                $stage = (string) ($fert['stage'] ?? '');
                $prog = (int) ($fert['progress'] ?? 0);
                if ($stage === 'pregnant' && $prog >= 91) {
                    $lines[] = $this->prompts->get($context, 'scene_fertility_fullterm');
                } elseif ($stage === 'pregnant' && $prog >= 34) {
                    $lines[] = $this->prompts->render($context, 'scene_fertility_pregnant', ['progress' => $prog]);
                } elseif ($stage === 'cycle' && ($fert['cycle_phase'] ?? '') === 'ovulation') {
                    $lines[] = $this->prompts->get($context, 'scene_fertility_ovulating');
                }
            }
        }

        return $lines;
    }

    /**
     * @param array<string, mixed>|null $profile
     * @param array<string, int>|null $vector
     * @param array<string, mixed>|null $mem
     * @param array<string, bool|int> $tuning
     * @return list<string>
     */
    private function buildOutOfSceneLines(
        PluginContext $context,
        ContextSectionsPayload $payload,
        ?array $profile,
        ?array $vector,
        ?array $mem,
        string $npcName,
        int $now,
        array $tuning = [],
    ): array {
        $lines = [];
        $afterglowWindow = max(0, min(7200, (int) $context->setting('afterglow_window_seconds')));
        $hasRecentRefusal = false;

        // 1. Post-scene Afterglow pillow-talk continuity
        if ((bool) ($tuning['inject_afterglow'] ?? true) && $mem !== null && IntimacyMemory::isInAfterglow($mem, $afterglowWindow, $now)) {
            $lastSummary = trim((string) ($mem['last_scene_summary'] ?? ''));
            $lastLabel = trim((string) ($mem['last_scene_name'] ?? 'an intimate scene'));
            $climaxed = ((int) ($mem['last_climax_at'] ?? 0)) >= ((int) ($mem['last_scene_at'] ?? 0) - 60)
                && ((int) ($mem['last_climax_at'] ?? 0)) > 0;
            $desc = $lastSummary !== '' ? $lastSummary : $lastLabel;
            $line = $this->prompts->render($context, 'afterglow_banner', [
                'scene' => $desc,
                'climax_clause' => $climaxed ? ' and you reached climax.' : '.',
            ]);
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
        if ((bool) ($tuning['inject_recent_refusal'] ?? true) && $mem !== null && $afterglowWindow > 0) {
            $refAt = (int) ($mem['last_refusal_at'] ?? 0);
            if ($refAt > 0 && ($now - $refAt) <= $afterglowWindow) {
                $hasRecentRefusal = true;
                $reason = trim((string) ($mem['last_refusal_reason'] ?? 'declined'));
                $lines[] = $this->prompts->render($context, 'recent_refusal', ['reason' => $reason]);
            }
        }

        // 2b. Bound freedom / poison notes & FMR NG training agreed note (v1.0.0)
        if ($payload->npcCharacterId !== null) {
            if ($profile !== null && !empty($profile['is_bound'])) {
                try {
                    $reqMap = $this->cache !== null
                        ? $this->cache->saveGet($context, 'bound_freedom_requested', [])
                        : $context->saveStore()->get('bound_freedom_requested', []);
                    if (is_array($reqMap) && !empty($reqMap[(string) $payload->npcCharacterId])) {
                        $lines[] = $this->prompts->get($context, 'bound_freedom_requested');
                    }
                    $poisonMap = $this->cache !== null
                        ? $this->cache->saveGet($context, 'bound_poison_armed', [])
                        : $context->saveStore()->get('bound_poison_armed', []);
                    if (is_array($poisonMap) && isset($poisonMap[(string) $payload->npcCharacterId])) {
                        $lines[] = $this->prompts->render($context, 'bound_poison_armed', [
                            'poison' => (string) $poisonMap[(string) $payload->npcCharacterId],
                        ]);
                    }
                } catch (Throwable) {
                    // ignore
                }
            }
            if (self::safeBool($context, 'fertility_enabled', false) && self::safeBool($context, 'fertility_family_enabled', false)) {
                $agreed = $this->fertilityTracker->getTrainingAgreed($context, $payload->npcCharacterId, $npcName);
                if ($agreed !== null) {
                    $tr = trim((string) ($agreed['trade'] ?? ''));
                    $lines[] = $this->prompts->render($context, 'fmr_training_agreed', [
                        'trade' => $tr !== '' ? " ({$tr})" : '',
                    ]);
                }
            }
        }

        // 3. Session warm-up arousal curve & self-undressed state
        $arousalEnabled = self::safeBool($context, 'enable_arousal_warmup', false);
        $arousal = 0;
        $isUndressed = false;
        if ($this->arousalTracker !== null && $payload->npcCharacterId !== null) {
            $arousalState = $this->turnCache !== null
                ? $this->turnCache->get($context, $payload, 'arousal_state', fn (): array => $this->arousalTracker->getState($context, $payload->npcCharacterId, $npcName, $payload->gamets, (float) self::safeInt($context, 'arousal_decay_per_hour', 15)))
                : $this->arousalTracker->getState($context, $payload->npcCharacterId, $npcName, $payload->gamets, (float) self::safeInt($context, 'arousal_decay_per_hour', 15));
            $arousal = (int) ($arousalState['arousal'] ?? 0);
            $isUndressed = (bool) ($arousalState['is_undressed'] ?? false);
            $tierWarm = (int) ($tuning['arousal_tier_warm'] ?? 30);
            $tierFlushed = (int) ($tuning['arousal_tier_flushed'] ?? 55);
            $tierEager = (int) ($tuning['arousal_tier_eager'] ?? 80);
            if ($arousalEnabled && (bool) ($tuning['inject_arousal_state'] ?? true) && $arousal >= $tierWarm) {
                $descKey = $arousal >= $tierEager ? 'arousal_desc_eager' : ($arousal >= $tierFlushed ? 'arousal_desc_flushed' : 'arousal_desc_warm');
                $descLevel = $this->prompts->get($context, $descKey);
                if ($descLevel !== '') {
                    $lines[] = $this->prompts->render($context, 'arousal_state', [
                        'level_text' => $descLevel,
                        'arousal' => $arousal,
                    ]);
                }
            }
        }

        // 4. Native player & NPC nudity awareness
        $nudityEnabled = self::safeBool($context, 'enable_nudity_awareness', false);
        if ($nudityEnabled) {
            if ($isUndressed) {
                $lines[] = $this->prompts->get($context, 'npc_undressed_self');
            }
            $playerNaked = ($this->playerNakedResolver)($context);
            if ($playerNaked === true) {
                $maxNeg = self::maxNegative($vector);
                $maxNegBlock = self::safeInt($context, 'max_negative_block', 60);
                $nakedAttractMin = (int) ($tuning['naked_attracted_min_sentiment'] ?? 35);
                $attracted = max((int) ($vector['Desire'] ?? 0), (int) ($vector['Affection'] ?? 0), (int) ($vector['Love'] ?? 0)) >= $nakedAttractMin
                    || !empty($profile['is_bold'])
                    || (bool) $context->setting('open_mode');
                $isWorker = !empty($profile['is_worker']);
                if ($maxNeg >= $maxNegBlock) {
                    $lines[] = $this->prompts->get($context, 'player_naked_hostile');
                } elseif ($isWorker) {
                    $lines[] = $this->prompts->get($context, 'player_naked_worker');
                } elseif ($attracted) {
                    $lines[] = $this->prompts->get($context, 'player_naked_attracted');
                    if ($this->arousalTracker !== null && $payload->npcCharacterId !== null && $arousalEnabled) {
                        $decay = (float) self::safeInt($context, 'arousal_decay_per_hour', 15);
                        $nakedGain = max(0, (int) ($tuning['arousal_gain_naked'] ?? 8));
                        $nakedCd = max(0, (int) ($tuning['arousal_naked_cooldown_sec'] ?? ArousalTracker::NAKED_GAIN_COOLDOWN_SEC));
                        if ($nakedGain > 0) {
                            if ($this->deferNakedGain !== null) {
                                ($this->deferNakedGain)([
                                    'cid' => $payload->npcCharacterId,
                                    'name' => $npcName,
                                    'gain' => $nakedGain,
                                    'gamets' => $payload->gamets,
                                    'decay' => $decay,
                                    'cd' => $nakedCd,
                                ]);
                            } else {
                                $this->arousalTracker->addGain(
                                    $context,
                                    $payload->npcCharacterId,
                                    $npcName,
                                    $nakedGain,
                                    $payload->gamets,
                                    $now,
                                    $decay,
                                    'naked',
                                    $nakedCd,
                                );
                            }
                        }
                    }
                } else {
                    $lines[] = $this->prompts->get($context, 'player_naked_neutral');
                }
            }
        }

        // 5. Real witness / privacy awareness
        $privacyEnabled = self::safeBool($context, 'enforce_privacy_witnesses', false);
        $witnessCount = 0;
        $privacyBlocked = false;
        if ($privacyEnabled) {
            $wDist = (float) ($tuning['witness_distance_max'] ?? 750);
            $ignoreCreatures = (bool) ($tuning['witness_ignore_creatures'] ?? true);
            $oppMax = max(0, (int) ($tuning['opportunistic_max_witnesses'] ?? 2));
            $w = $this->turnCache !== null
                ? $this->turnCache->get($context, $payload, 'witnesses', fn (): array => SentimentGate::countWitnesses($payload, $context, $payload->npcCharacterId, $npcName, $wDist, $ignoreCreatures))
                : SentimentGate::countWitnesses($payload, $context, $payload->npcCharacterId, $npcName, $wDist, $ignoreCreatures);
            $witnessCount = $w['count'];
            $privacyBlocked = SentimentGate::isPrivacyBlocked($profile, $witnessCount, $oppMax);
            if ($witnessCount > 0) {
                $namesList = implode(', ', array_slice($w['names'], 0, 4));
                $pref = strtolower(trim((string) ($profile['privacy_preference'] ?? 'discreet')));
                if ($pref === 'exhibitionist') {
                    $lines[] = $this->prompts->render($context, 'privacy_exhibitionist', ['names' => $namesList]);
                } elseif ($pref === 'opportunistic') {
                    $lines[] = $this->prompts->render(
                        $context,
                        $witnessCount > $oppMax ? 'privacy_opportunistic_crowd' : 'privacy_opportunistic_low',
                        ['names' => $namesList],
                    );
                } else {
                    $lines[] = $this->prompts->render($context, 'privacy_discreet', ['names' => $namesList]);
                }
            }
        }

        // 6. Lightweight pre-scene attraction / worker ledger / lifestyle notice
        $workerLine = null;
        if ($profile !== null) {
            $desire = $vector['Desire'] ?? 0;
            $threshold = (int) ($profile['normal_kinks_threshold'] ?? 40);
            $hasRole = (bool) ($profile['is_worker'] ?? false) || (bool) ($profile['is_bound'] ?? false);

            if ((bool) ($tuning['inject_role_overlays'] ?? true) && !empty($profile['is_worker']) && $this->workerLedger !== null && self::safeBool($context, 'enforce_worker_payment', false)) {
                $ws = $this->turnCache !== null
                    ? $this->turnCache->get($context, $payload, 'worker_state', fn (): array => $this->workerLedger->getState(
                        $context,
                        $payload->npcCharacterId,
                        $npcName,
                        $profile,
                        $vector,
                        self::safeBool($context, 'worker_affinity_discounts', true),
                        self::safeInt($context, 'worker_paid_window_seconds', 900),
                        $now,
                        $tuning,
                    ))
                    : $this->workerLedger->getState(
                        $context,
                        $payload->npcCharacterId,
                        $npcName,
                        $profile,
                        $vector,
                        self::safeBool($context, 'worker_affinity_discounts', true),
                        self::safeInt($context, 'worker_paid_window_seconds', 900),
                        $now,
                        $tuning,
                    );
                $type = str_replace('_', ' ', (string) ($profile['worker_type'] ?? 'courtesan'));
                $disc = !empty($ws['discount_applied']) ? " (discounted from {$ws['base_price']}g)" : '';
                if (($ws['status'] ?? '') === 'paid') {
                    $workerLine = $this->prompts->render($context, 'worker_paid', ['type' => $type, 'paid' => $ws['paid_gold']]);
                } elseif (($ws['status'] ?? '') === 'waived') {
                    $workerLine = $this->prompts->render($context, 'worker_waived', ['type' => $type]);
                } elseif (($ws['status'] ?? '') === 'partial') {
                    $workerLine = $this->prompts->render($context, 'worker_partial', [
                        'type' => $type,
                        'paid' => $ws['paid_gold'],
                        'remaining' => $ws['remaining_gold'],
                        'price' => $ws['effective_price'],
                        'discount' => $disc,
                    ]);
                } else {
                    $workerLine = $this->prompts->render($context, 'worker_unpaid', [
                        'type' => $type,
                        'price' => $ws['effective_price'],
                        'discount' => $disc,
                    ]);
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
                foreach ($this->roleOverlayLines($context, $profile, $vector, '', false, $workerLine === null, $tuning) as $rl) {
                    $lines[] = $rl;
                }
            }
        }

        // 7. Courtship & initiative nudge (encourages NPCs to flirt/act rather than always waiting)
        if (self::safeBool($context, 'enable_courtship_nudges', false) && !$hasRecentRefusal && !$privacyBlocked) {
            $maxNeg = self::maxNegative($vector);
            $maxNegBlock = self::safeInt($context, 'max_negative_block', 60);
            $minKiss = self::safeInt($context, 'min_affection_kiss', 35);
            $courtArousal = (int) ($tuning['courtship_min_arousal'] ?? 35);
            $desire = (int) ($vector['Desire'] ?? 0);
            $isBold = !empty($profile['is_bold']);
            $openMode = (bool) $context->setting('open_mode');
            $isAsexual = strtolower((string) ($profile['orientation'] ?? '')) === 'asexual';
            if (!$isAsexual && $maxNeg < $maxNegBlock && ($desire >= $minKiss || $arousal >= $courtArousal || $isBold || $openMode)) {
                $lines[] = $this->prompts->get($context, 'courtship_initiative');
            }
        }

        if ((bool) ($tuning['inject_world_mood'] ?? true)) {
            if ((bool) $context->setting('open_mode')) {
                $lines[] = $this->prompts->get($context, 'world_open_mode');
            } elseif ((bool) $context->setting('bold_mode')) {
                $lines[] = $this->prompts->get($context, 'world_bold_mode');
            }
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
     * @param array<string, bool|int> $tuning
     * @return list<string>
     */
    private function roleOverlayLines(PluginContext $context, array $profile, ?array $vector, string $partners, bool $inScene, bool $includeWorkerLine = true, array $tuning = []): array
    {
        $lines = [];
        $injectRoles = (bool) ($tuning['inject_role_overlays'] ?? true);

        if ($injectRoles && $includeWorkerLine && (bool) ($profile['is_worker'] ?? false)) {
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

        if ($injectRoles && (bool) ($profile['is_bound'] ?? false)) {
            $love = max($vector['Love'] ?? 0, $vector['Affection'] ?? 0);
            $neg = max($vector['Resentment'] ?? 0, $vector['Hate'] ?? 0, $vector['Fear'] ?? 0);
            $eagerMin = (int) ($tuning['bound_eager_min_love'] ?? 60);
            $reluctantMin = (int) ($tuning['bound_reluctant_min_neg'] ?? 50);
            if ($inScene) {
                $cue = trim((string) ($profile['bound_scene_cues'] ?? ''));
                $style = trim((string) ($profile['bound_speak_style'] ?? ''));
                $mood = $neg >= $reluctantMin
                    ? (trim((string) ($profile['bound_climax_reluctant'] ?? '')) ?: 'reluctant and guarded')
                    : ($love >= $eagerMin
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

        if ((bool) ($tuning['inject_married_affair'] ?? true) && $inScene && (string) ($profile['spousal_status'] ?? '') === 'married') {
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
                    $lines[] = $this->prompts->render($context, 'scene_married_affair', [
                        'spouses' => implode(', ', $spouses),
                    ]);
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
