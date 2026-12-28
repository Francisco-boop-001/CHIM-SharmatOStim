<?php

/**
 * CHIM 4 Plugin API 1.0.0 entry point for sharmat-ostim.
 *
 * Replaces ShARMAT Alpha's legacy action and OStim lifecycle layer without AIAgent.esp
 * or any edits to /opt/chim core PHP.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ActionCompletedPayload;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\Payload\TurnRequestedPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginInterface;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginRoute;
use SharmatOStim\Actions\ActionCatalog;
use Throwable;

final class SharmatOStimPlugin implements PluginInterface
{
    public const EVENT_SCENE_STARTED = 'plugin.sharmat-ostim.scene_started';
    public const EVENT_SCENE_CHANGED = 'plugin.sharmat-ostim.scene_changed';
    public const EVENT_ACTOR_ORGASM = 'plugin.sharmat-ostim.actor_orgasm';
    public const EVENT_SCENE_ENDED = 'plugin.sharmat-ostim.scene_ended';

    public const EVENT_FERTILITY_STATUS = 'plugin.sharmat-ostim.fertility_status';
    public const EVENT_FERTILITY_CONCEPTION = 'plugin.sharmat-ostim.fertility_conception';
    public const EVENT_FERTILITY_LABOR = 'plugin.sharmat-ostim.fertility_labor';
    public const EVENT_FERTILITY_BABY_STRESS = 'plugin.sharmat-ostim.fertility_baby_stress';
    public const EVENT_FERTILITY_BABY_LOSS = 'plugin.sharmat-ostim.fertility_baby_loss';
    public const EVENT_FERTILITY_TRAGEDY = 'plugin.sharmat-ostim.fertility_tragedy';

    private SentimentGate $sentimentGate;
    private SceneStateTracker $sceneTracker;
    private SceneCatalog $sceneCatalog;
    private FertilityTracker $fertilityTracker;
    private FertilityPromptStore $fertilityPrompts;
    private FertilityLineageReader $lineageReader;
    private IntimacyProfileStore $profileStore;
    private IntimacyMemory $intimacyMemory;
    private IntimacyProfileGenerator $profileGenerator;
    private IntimacyPromptEngine $promptEngine;

    public function __construct(
        ?SentimentGate $sentimentGate = null,
        ?SceneStateTracker $sceneTracker = null,
        ?SceneCatalog $sceneCatalog = null,
        ?FertilityTracker $fertilityTracker = null,
        ?FertilityPromptStore $fertilityPrompts = null,
        ?FertilityLineageReader $lineageReader = null,
        ?IntimacyProfileStore $profileStore = null,
        ?IntimacyMemory $intimacyMemory = null,
        ?IntimacyProfileGenerator $profileGenerator = null,
        ?IntimacyPromptEngine $promptEngine = null,
    ) {
        $this->sentimentGate = $sentimentGate ?? new SentimentGate();
        $this->sceneTracker = $sceneTracker ?? new SceneStateTracker();
        $this->sceneCatalog = $sceneCatalog ?? new SceneCatalog();
        $this->fertilityTracker = $fertilityTracker ?? new FertilityTracker();
        $this->fertilityPrompts = $fertilityPrompts ?? new FertilityPromptStore();
        $this->lineageReader = $lineageReader ?? new FertilityLineageReader();
        $this->profileStore = $profileStore ?? new IntimacyProfileStore();
        $this->intimacyMemory = $intimacyMemory ?? new IntimacyMemory();
        $this->profileGenerator = $profileGenerator ?? new IntimacyProfileGenerator($this->profileStore);
        $this->promptEngine = $promptEngine ?? new IntimacyPromptEngine(
            $this->sceneTracker,
            $this->sceneCatalog,
            $this->profileStore,
            $this->intimacyMemory,
            $this->sentimentGate,
            $this->fertilityTracker,
        );
    }

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();

        foreach (ActionCatalog::all($context, $this->sentimentGate, $this->sceneTracker, $this->profileStore, $this->intimacyMemory) as $action) {
            $registrar->action($action);
        }

        $registrar->filter(
            Hooks::DIALOGUE_CONTEXT_SECTIONS,
            fn (ContextSectionsPayload $payload): ContextSectionsPayload => $this->filterContextSections($context, $payload),
            priority: 120,
        );

        $registrar->promptSection(
            'sharmat_ostim_scene',
            fn (ContextSectionsPayload $payload): array => $this->scenePromptLines($context, $payload),
            after: 'character',
        );

        $registrar->promptSection(
            'sharmat_fertility_state',
            fn (ContextSectionsPayload $payload): array => $this->fertilityPromptLines($context, $payload),
            after: 'character',
        );

        $registrar->filter(
            Hooks::PLUGIN_ACTION_COMPLETED,
            fn (ActionCompletedPayload $payload): ActionCompletedPayload => $this->onActionCompleted($context, $payload),
        );

        $registrar->filter(
            Hooks::PLUGIN_TURN_REQUESTED,
            fn (TurnRequestedPayload $payload): TurnRequestedPayload => $this->onTurnRequested($context, $payload),
        );

        $registrar->filter(
            Hooks::GAME_EVENT_RECEIVED,
            fn (GameEventPayload $payload): GameEventPayload => $this->onGameEventReceived($context, $payload),
        );

        $registrar->on(
            Hooks::DIALOGUE_REPLY_COMPLETED,
            fn (DialogueReplyCompletedEvent $event): mixed => $this->onDialogueReplyCompleted($context, $event),
        );

        // save.loaded clears transient OStim scene locks only; pregnancy & intimacy memory persist across save loads.
        $registrar->on(
            Hooks::SAVE_LOADED,
            fn (): mixed => $this->sceneTracker->clearAll($context),
        );

        $registrar->on(
            Hooks::PLAYTHROUGH_STARTED,
            function () use ($context): void {
                $this->sceneTracker->clearAll($context);
                $this->fertilityTracker->clearAll($context);
                $this->intimacyMemory->clearAll($context);
            },
        );

        $this->registerSceneRoutes($registrar, $context);
        $this->registerFertilityRoutes($registrar, $context);
        $this->registerProfileRoutes($registrar, $context);
    }

    /**
     * Deferred handler: auto-generates missing adult NPC intimacy profiles in the background
     * when meeting an NPC for the first time ("Generate as NPCs are Met").
     */
    public function onDialogueReplyCompleted(PluginContext $context, DialogueReplyCompletedEvent $event, int $nowUnix = 0): ?array
    {
        if (!$context->setting('enabled') || !$context->setting('intimacy_profiles_enabled') || !$context->setting('auto_generate_profiles')) {
            return null;
        }
        $cid = $event->npcCharacterId;
        if ($cid === null || $cid <= 0) {
            return null;
        }
        if ($this->profileStore->get($context, $cid) !== null) {
            return null;
        }
        return $this->profileGenerator->generate($context, $cid, force: false, nowUnix: $nowUnix);
    }

    private function registerSceneRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'scenes', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $q = (string) ($route->query['q'] ?? '');
                $modpack = (string) ($route->query['modpack'] ?? '');
                $source = (string) ($route->query['source'] ?? '');
                $page = max(1, (int) ($route->query['page'] ?? 1));
                $perPage = max(1, min(200, (int) ($route->query['per_page'] ?? 50)));
                $result = $this->sceneCatalog->search($context, $q, $modpack, $source, $page, $perPage);
                $stats = $this->sceneCatalog->stats($context);
                return new ApiResponse(200, ['ok' => true] + $result + ['stats' => $stats]);
            } catch (Throwable $e) {
                return new ApiResponse(500, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });

        $registrar->route('POST', 'scenes/import', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $payload = $route->json();
                if ($payload === null) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'Request body must be valid JSON.']);
                }
                $overwrite = (bool) ($payload['overwrite_custom'] ?? false);
                $rawBody = $route->body;
                $records = SceneImportParser::parseJsonPayload($rawBody);
                if (count($records) > 500) {
                    return new ApiResponse(413, ['ok' => false, 'error' => 'Maximum 500 scenes per API batch request.']);
                }
                if ($records === []) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'No valid scene records found in JSON body.']);
                }
                $counts = $this->sceneCatalog->upsertBatch($context, $records, $overwrite);
                return new ApiResponse(200, ['ok' => true] + $counts);
            } catch (Throwable $e) {
                return new ApiResponse(500, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });

        $registrar->route('POST', 'scenes/upsert', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $payload = $route->json();
                if ($payload === null || !is_string($payload['scene_id'] ?? null) || trim($payload['scene_id']) === '') {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'A valid scene_id is required.']);
                }
                $saved = $this->sceneCatalog->upsertOne($context, $payload);
                return new ApiResponse(200, ['ok' => true, 'scene' => $saved]);
            } catch (Throwable $e) {
                return new ApiResponse(400, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });

        $registrar->route('DELETE', 'scenes/{scene_id}', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $sceneId = trim((string) ($route->parameters['scene_id'] ?? ''));
                if ($sceneId === '') {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'Missing scene_id.']);
                }
                $deleted = $this->sceneCatalog->deleteOne($context, $sceneId);
                return new ApiResponse($deleted ? 200 : 404, ['ok' => $deleted, 'deleted' => $deleted]);
            } catch (Throwable $e) {
                return new ApiResponse(500, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });
    }

    private function registerFertilityRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'fertility/state', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'actors' => $this->fertilityTracker->allActors($context),
                'lineage' => $this->lineageReader->status($context),
            ]);
        });

        $registrar->route('GET', 'fertility/prompts', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'prompts' => $this->fertilityPrompts->getAll($context),
                'defaults' => FertilityPromptStore::defaults(),
            ]);
        });

        $registrar->route('POST', 'fertility/prompts', function (PluginRoute $route) use ($context): ApiResponse {
            $payload = $route->json();
            if ($payload === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Request body must be valid JSON.']);
            }
            $saved = $this->fertilityPrompts->save($context, $payload);
            return new ApiResponse(200, ['ok' => true, 'prompts' => $saved]);
        });
    }

    private function registerProfileRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'npcs', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $q = (string) ($route->query['q'] ?? '');
                $limit = max(1, min(200, (int) ($route->query['limit'] ?? 80)));
                $offset = max(0, (int) ($route->query['offset'] ?? 0));
                $list = $context->core()->npcs()->list($q, $limit, $offset);
                $items = [];
                foreach ($list as $npc) {
                    $cid = (int) ($npc['characterId'] ?? 0);
                    $prof = $cid > 0 ? $this->profileStore->get($context, $cid) : null;
                    $items[] = [
                        'character_id' => $cid,
                        'name' => (string) ($npc['name'] ?? ''),
                        'has_profile' => $prof !== null,
                        'source' => $prof !== null ? (string) ($prof['source'] ?? 'user') : null,
                        'speak_style' => $prof !== null ? (string) ($prof['speak_style'] ?? '') : '',
                    ];
                }
                return new ApiResponse(200, ['ok' => true, 'items' => $items]);
            } catch (Throwable $e) {
                return new ApiResponse(500, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });

        $registrar->route('GET', 'npcs/{character_id}', function (PluginRoute $route) use ($context): ApiResponse {
            $cid = (int) ($route->parameters['character_id'] ?? 0);
            if ($cid <= 0) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid character_id.']);
            }
            $npc = null;
            try {
                $npc = $context->core()->npcs()->get($cid);
            } catch (Throwable) {
                // Ignore if unavailable outside live DB.
            }
            $name = is_array($npc) ? (string) ($npc['name'] ?? '') : '';
            return new ApiResponse(200, [
                'ok' => true,
                'character_id' => $cid,
                'npc' => $npc,
                'profile' => $this->profileStore->get($context, $cid),
                'memory' => $this->intimacyMemory->findForActor($context, $cid, $name),
                'tag_banks' => $this->profileStore->getTagBanks($context),
            ]);
        });

        $registrar->route('POST', 'npcs/{character_id}', function (PluginRoute $route) use ($context): ApiResponse {
            $cid = (int) ($route->parameters['character_id'] ?? 0);
            $body = $route->json();
            if ($cid <= 0 || $body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Valid character_id and JSON body required.']);
            }
            $body['source'] = 'user';
            $saved = $this->profileStore->save($context, $cid, $body, forceOverwriteUser: true);
            return new ApiResponse(200, ['ok' => true, 'profile' => $saved]);
        });

        $registrar->route('POST', 'npcs/{character_id}/generate', function (PluginRoute $route) use ($context): ApiResponse {
            $cid = (int) ($route->parameters['character_id'] ?? 0);
            $body = $route->json() ?? [];
            $force = (bool) ($body['force'] ?? false);
            $res = $this->profileGenerator->generate($context, $cid, force: $force);
            return new ApiResponse($res['ok'] ? 200 : 400, $res);
        });

        $registrar->route('GET', 'kinks/tags', function () use ($context): ApiResponse {
            return new ApiResponse(200, ['ok' => true, 'tag_banks' => $this->profileStore->getTagBanks($context)]);
        });

        $registrar->route('POST', 'kinks/tags', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Expected JSON body.']);
            }
            return new ApiResponse(200, ['ok' => true, 'tag_banks' => $this->profileStore->saveTagBanks($context, $body)]);
        });
    }

    /**
     * Hides incompatible actions based on whether the answering NPC is inside an active OStim scene.
     */
    public function filterContextSections(PluginContext $context, ContextSectionsPayload $payload): ContextSectionsPayload
    {
        if (!$context->setting('enabled') || $payload->npcCharacterId === null) {
            return $payload;
        }

        $inScene = $this->sceneTracker->isActorInScene($context, $payload->npcCharacterId, $payload->npcName);
        if ($inScene) {
            return $payload->withoutActions(ActionCatalog::IN_SCENE_HIDDEN);
        }

        return $payload->withoutActions(ActionCatalog::OUT_OF_SCENE_HIDDEN);
    }

    /**
     * Synthesizes active-scene, personality, unlocked kink, memory, afterglow, and role prompt lines.
     *
     * @return list<string>
     */
    public function scenePromptLines(PluginContext $context, ContextSectionsPayload $payload, int $nowUnix = 0): array
    {
        return $this->promptEngine->buildLines($context, $payload, $nowUnix);
    }

    /**
     * Injects active Fertility Mode Reloaded / FMR NG stage, cycle, recent events, and optional
     * lineage context for the answering NPC.
     *
     * @return list<string>
     */
    public function fertilityPromptLines(PluginContext $context, ContextSectionsPayload $payload, int $nowUnix = 0): array
    {
        if (!$context->setting('enabled') || !$context->setting('fertility_enabled') || $payload->npcCharacterId === null) {
            return [];
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $npcName = trim((string) ($payload->npcName ?? ''));
        if ($npcName === '') {
            return [];
        }
        $playerName = 'the player';
        $templates = $this->fertilityPrompts->getAll($context);
        $window = max(60, min(21600, (int) $context->setting('fertility_event_window_seconds')));
        $cycleEnabled = (bool) $context->setting('fertility_cycle_prompts');
        $tragedyEnabled = (bool) $context->setting('fertility_tragedy_enabled');
        $familyEnabled = (bool) $context->setting('fertility_family_enabled');

        $lines = [];
        $state = $this->fertilityTracker->findActorState($context, $payload->npcCharacterId, $npcName);

        if ($state !== null) {
            $stage = (string) ($state['stage'] ?? 'cleared');
            $progress = (int) ($state['progress'] ?? 0);
            $recoveryDay = (int) ($state['recovery_day'] ?? 0);
            $cyclePhase = (string) ($state['cycle_phase'] ?? '');
            $father = trim((string) ($state['father_name'] ?? ''));

            $vars = [
                'npc' => $npcName,
                'player' => $playerName,
                'father' => $father,
                'mother' => $npcName,
                'progress' => $progress,
                'recovery_day' => $recoveryDay,
            ];

            if ($stage === 'pregnant') {
                $key = $progress >= 91 ? 'fullterm' : ($progress >= 67 ? 'tri3' : ($progress >= 34 ? 'tri2' : 'tri1'));
                $lines[] = FertilityPromptStore::render($templates[$key], $vars);
            } elseif ($stage === 'recovery') {
                $lines[] = FertilityPromptStore::render($templates['recovery'], $vars);
            } elseif ($stage === 'cycle' && $cycleEnabled) {
                $cycleKey = match ($cyclePhase) {
                    'menses' => 'cycle_menses',
                    'ovulation' => 'cycle_ovulation',
                    'pms' => 'cycle_pms',
                    default => '',
                };
                if ($cycleKey !== '') {
                    $lines[] = FertilityPromptStore::render($templates[$cycleKey], $vars);
                }
            }

            $events = is_array($state['recent_events'] ?? null) ? $state['recent_events'] : [];
            foreach (array_reverse($events) as $ev) {
                if (!is_array($ev)) {
                    continue;
                }
                $kind = (string) ($ev['kind'] ?? '');
                $at = (int) ($ev['at'] ?? 0);
                if ($at <= 0) {
                    continue;
                }
                $ttl = in_array($kind, ['loss', 'tragedy'], true) ? $window * 4 : $window;
                if (($now - $at) > $ttl) {
                    continue;
                }
                if (in_array($kind, ['loss', 'tragedy'], true) && !$tragedyEnabled) {
                    continue;
                }
                $evKey = 'event_' . $kind;
                if (!isset($templates[$evKey])) {
                    continue;
                }
                $lines[] = FertilityPromptStore::render($templates[$evKey], $vars + [
                    'cause' => (string) ($ev['cause'] ?? ''),
                    'health' => (int) ($ev['health_pct'] ?? 100),
                ]);
                break; // Inject the single newest active event line to keep prompts focused.
            }
        }

        if ($tragedyEnabled && $state === null) {
            $tragedy = $this->fertilityTracker->recentTragedy($context);
            if ($tragedy !== null && ($now - (int) ($tragedy['at'] ?? 0)) <= ($window * 4)) {
                $summary = trim((string) ($tragedy['summary'] ?? ''));
                if ($summary !== '') {
                    $lines[] = FertilityPromptStore::render($templates['event_tragedy'], [
                        'npc' => $npcName,
                        'player' => $playerName,
                        'cause' => $summary,
                    ]);
                }
            }
        }

        if ($familyEnabled) {
            foreach ($this->lineageReader->describeForNpc($context, $npcName, $playerName, $this->fertilityPrompts) as $famLine) {
                $lines[] = $famLine;
            }
        }

        return $lines;
    }

    /**
     * Triggers one brief follow-up line when a game-side action fails on its first report.
     */
    public function onActionCompleted(PluginContext $context, ActionCompletedPayload $payload): ActionCompletedPayload
    {
        if (!$context->setting('enabled') || !$payload->firstResult || $payload->actorCharacterId === null) {
            return $payload;
        }
        if ($payload->status !== 'failed') {
            return $payload;
        }

        $detail = trim($payload->detail);
        $reasonText = $detail !== '' ? $detail : 'the action could not start right now';
        $instruction = "Your attempted {$payload->action} action could not be completed ({$reasonText}). "
            . 'React briefly in character to the interruption without inventing a scene that did not start.';

        return $payload->followUp($instruction, maxWords: 30);
    }

    /**
     * Answers CHIM_API.RequestTurn for actor_orgasm and Fertility Mode urgent events.
     */
    public function onTurnRequested(PluginContext $context, TurnRequestedPayload $payload, int $nowUnix = 0): TurnRequestedPayload
    {
        if (in_array($payload->eventType, [
            self::EVENT_FERTILITY_LABOR,
            self::EVENT_FERTILITY_BABY_STRESS,
            self::EVENT_FERTILITY_BABY_LOSS,
        ], true)) {
            return $this->onFertilityTurnRequested($context, $payload, $nowUnix);
        }

        if ($payload->eventType !== self::EVENT_ACTOR_ORGASM) {
            return $payload;
        }
        if (!$context->setting('enabled') || !$context->setting('enable_orgasm_turns')) {
            return $payload->skip('disabled');
        }

        $cooldown = max(0, min(300, (int) $context->setting('orgasm_turn_cooldown_seconds')));
        if (!$this->sceneTracker->canTriggerOrgasmTurn($context, $payload->speakerCharacterId, $cooldown, $nowUnix)) {
            return $payload->skip('cooldown');
        }

        $partner = is_string($payload->details['partner'] ?? null) ? trim($payload->details['partner']) : '';
        $sceneName = is_string($payload->details['scene_name'] ?? null) ? trim($payload->details['scene_name']) : '';
        $sceneId = is_string($payload->details['scene_id'] ?? null) ? trim($payload->details['scene_id']) : '';

        $activeScene = $this->sceneTracker->findSceneForActor($context, $payload->speakerCharacterId, $payload->speakerName);
        if ($sceneId === '' && $activeScene !== null) {
            $sceneId = trim((string) ($activeScene['scene_id'] ?? ''));
        }
        $orderedNames = ($activeScene !== null && is_array($activeScene['ordered_actor_names'] ?? null) && $activeScene['ordered_actor_names'] !== [])
            ? $activeScene['ordered_actor_names']
            : array_values(array_filter([$payload->speakerName, $partner], static fn (string $s): bool => trim($s) !== ''));

        $detailSummary = '';
        if ($sceneId !== '') {
            $desc = $this->sceneCatalog->describeForPrompt($context, $sceneId, $orderedNames, $sceneName);
            if ($desc['matched'] && $desc['summary'] !== '') {
                $detailSummary = strlen($desc['summary']) > 200
                    ? rtrim(mb_strcut($desc['summary'], 0, 197, 'UTF-8')) . '...'
                    : $desc['summary'];
            }
        }

        $situation = $partner !== ''
            ? "You just climaxed during an intimate scene with {$partner}"
            : 'You just climaxed during an intimate scene';
        if ($detailSummary !== '') {
            $situation .= " ({$detailSummary})";
        } elseif ($sceneName !== '') {
            $situation .= " ({$sceneName}).";
        } else {
            $situation .= '.';
        }

        $this->sceneTracker->markOrgasmTurn($context, $payload->speakerCharacterId, $nowUnix);

        return $payload->speak(
            'Give a brief, natural, in-character reaction to the moment.',
            [
                'length' => TurnRequestedPayload::SHORT,
                'situation' => $situation,
                'max_words' => 25,
            ],
        );
    }

    /**
     * Handles rate-limited NPC reactions for labor, critical baby danger, and loss.
     */
    private function onFertilityTurnRequested(PluginContext $context, TurnRequestedPayload $payload, int $nowUnix = 0): TurnRequestedPayload
    {
        if (!$context->setting('enabled') || !$context->setting('fertility_enabled') || !$context->setting('fertility_turn_reactions')) {
            return $payload->skip('disabled');
        }
        if ($payload->eventType === self::EVENT_FERTILITY_BABY_LOSS && !$context->setting('fertility_tragedy_enabled')) {
            return $payload->skip('disabled');
        }

        $cooldown = max(0, min(300, (int) $context->setting('fertility_turn_cooldown_seconds')));
        if (!$this->fertilityTracker->canTriggerTurn($context, $payload->speakerCharacterId, $cooldown, $nowUnix)) {
            return $payload->skip('cooldown');
        }

        $cause = is_string($payload->details['cause'] ?? null) ? trim($payload->details['cause']) : '';
        $health = isset($payload->details['health_pct']) ? (int) $payload->details['health_pct'] : null;

        [$instruction, $situation] = match ($payload->eventType) {
            self::EVENT_FERTILITY_LABOR => [
                'Express the immediate pain, urgency, and emotion of going into labor right now.',
                'You just went into labor and are giving birth.',
            ],
            self::EVENT_FERTILITY_BABY_STRESS => [
                'Express genuine fear and urgency for your unborn or infant child in danger.',
                'Your baby is in danger' . ($health !== null ? " (health {$health}%)" : '') . ($cause !== '' ? " from {$cause}." : '.'),
            ],
            default => [
                'Express sincere grief and shock over the loss in character.',
                'You suffered a pregnancy or infant loss' . ($cause !== '' ? " ({$cause})." : '.'),
            ],
        };

        $this->fertilityTracker->markTurn($context, $payload->speakerCharacterId, $nowUnix);

        return $payload->speak($instruction, [
            'length' => TurnRequestedPayload::SHORT,
            'situation' => $situation,
            'max_words' => 30,
        ]);
    }

    /**
     * Mirrors OStim and Fertility Mode lifecycle context events into saveStore().
     */
    public function onGameEventReceived(PluginContext $context, GameEventPayload $payload, int $nowUnix = 0): GameEventPayload
    {
        // In CHIM 4 context events, $event['type'] is 'context.event' while the plugin type is $event['event_type'].
        $eventType = is_string($payload->event['event_type'] ?? null)
            ? $payload->event['event_type']
            : $payload->type();
        match ($eventType) {
            self::EVENT_SCENE_STARTED => (function () use ($context, $payload, $nowUnix): void {
                $this->sceneTracker->recordSceneStarted($context, $payload->event, $nowUnix);
                $this->intimacyMemory->recordSceneStarted($context, $payload->event, $nowUnix);
            })(),
            self::EVENT_SCENE_CHANGED => (function () use ($context, $payload, $nowUnix): void {
                $this->sceneTracker->recordSceneChanged($context, $payload->event, $nowUnix);
                $this->intimacyMemory->recordSceneChanged($context, $payload->event, $nowUnix);
            })(),
            self::EVENT_ACTOR_ORGASM => $this->intimacyMemory->recordOrgasm($context, $payload->event, $nowUnix),
            self::EVENT_SCENE_ENDED => (function () use ($context, $payload, $nowUnix): void {
                $evPayload = is_array($payload->event['payload'] ?? null) ? $payload->event['payload'] : [];
                $sid = (string) ($evPayload['scene_id'] ?? '');
                $names = is_array($evPayload['participants'] ?? null) ? $evPayload['participants'] : [];
                $desc = $sid !== '' ? $this->sceneCatalog->describeForPrompt($context, $sid, $names) : ['summary' => ''];
                $this->intimacyMemory->recordSceneEnded($context, $payload->event, (string) ($desc['summary'] ?? ''), $nowUnix);
                $this->sceneTracker->recordSceneEnded($context, $payload->event);
            })(),
            self::EVENT_FERTILITY_STATUS => $this->fertilityTracker->recordStatus($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_CONCEPTION => $this->fertilityTracker->recordConception($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_LABOR => $this->fertilityTracker->recordLabor($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_BABY_STRESS => $this->fertilityTracker->recordBabyStress($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_BABY_LOSS => $this->fertilityTracker->recordBabyLoss($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_TRAGEDY => $this->fertilityTracker->recordTragedy($context, $payload->event, $nowUnix),
            default => null,
        };

        return $payload;
    }
}
