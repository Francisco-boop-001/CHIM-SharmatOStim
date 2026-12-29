<?php

/**
 * CHIM 4 Plugin API 1.0.0 entry point for sharmat-ostim.
 *
 * Replaces ShARMAT Alpha's legacy action and OStim lifecycle layer without AIAgent.esp
 * or any edits to /opt/chim core PHP.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\GameService;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ActionCompletedPayload;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\CoreActionCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventRecordedEvent;
use Chim\Managers\PluginManager\Api\Payload\TtsTextPayload;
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
    private SkoomaTracker $skoomaTracker;
    private SkoomaPromptStore $skoomaPrompts;
    private SpeakStyleStore $styleStore;

    /** @var array<string, mixed>|null Active NPC Skooma state correlated within the current dialogue HTTP request for tts.text. */
    private ?array $activeTurnSkoomaState = null;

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
        ?SkoomaTracker $skoomaTracker = null,
        ?SkoomaPromptStore $skoomaPrompts = null,
        ?SpeakStyleStore $styleStore = null,
    ) {
        $this->styleStore = $styleStore ?? new SpeakStyleStore();
        $this->sentimentGate = $sentimentGate ?? new SentimentGate();
        $this->sceneTracker = $sceneTracker ?? new SceneStateTracker();
        $this->sceneCatalog = $sceneCatalog ?? new SceneCatalog();
        $this->fertilityTracker = $fertilityTracker ?? new FertilityTracker();
        $this->fertilityPrompts = $fertilityPrompts ?? new FertilityPromptStore();
        $this->lineageReader = $lineageReader ?? new FertilityLineageReader();
        $this->profileStore = $profileStore ?? new IntimacyProfileStore();
        $this->intimacyMemory = $intimacyMemory ?? new IntimacyMemory();
        $this->profileGenerator = $profileGenerator ?? new IntimacyProfileGenerator($this->profileStore, null, $this->styleStore);
        $this->promptEngine = $promptEngine ?? new IntimacyPromptEngine(
            $this->sceneTracker,
            $this->sceneCatalog,
            $this->profileStore,
            $this->intimacyMemory,
            $this->sentimentGate,
            $this->fertilityTracker,
            $this->styleStore,
        );
        $this->skoomaTracker = $skoomaTracker ?? new SkoomaTracker();
        $this->skoomaPrompts = $skoomaPrompts ?? new SkoomaPromptStore();
    }

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();

        foreach (ActionCatalog::all($context, $this->sentimentGate, $this->sceneTracker, $this->profileStore, $this->intimacyMemory, $this->skoomaTracker) as $action) {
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

        $registrar->promptSection(
            'sharmat_skooma_state',
            fn (ContextSectionsPayload $payload): array => $this->skoomaPromptLines($context, $payload),
            after: 'character',
        );

        $registrar->filter(
            Hooks::TTS_TEXT,
            fn (TtsTextPayload $payload): TtsTextPayload => $this->onTtsText($context, $payload),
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
            Hooks::GAME_EVENT_RECORDED,
            fn (GameEventRecordedEvent $event): mixed => $this->onGameEventRecorded($context, $event),
        );

        $registrar->on(
            Hooks::CORE_ACTION_COMPLETED,
            fn (CoreActionCompletedEvent $event): mixed => $this->onCoreActionCompleted($context, $event),
        );

        $registrar->on(
            Hooks::DIALOGUE_REPLY_COMPLETED,
            fn (DialogueReplyCompletedEvent $event): mixed => $this->onDialogueReplyCompleted($context, $event),
        );

        // save.loaded clears transient OStim scene locks only; pregnancy, intimacy memory & skooma persist across save loads.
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
                $this->skoomaTracker->clearAll($context);
            },
        );

        $this->registerSceneRoutes($registrar, $context);
        $this->registerFertilityRoutes($registrar, $context);
        $this->registerProfileRoutes($registrar, $context);
        $this->registerSkoomaRoutes($registrar, $context);
        $this->registerSpeakStyleRoutes($registrar, $context);
    }

    /**
     * Deferred handler: auto-generates missing adult NPC intimacy profiles in the background
     * when meeting an NPC for the first time ("Generate as NPCs are Met").
     */
    public function onDialogueReplyCompleted(PluginContext $context, DialogueReplyCompletedEvent $event, int $nowUnix = 0): ?array
    {
        if (!$context->setting('enabled')) {
            return null;
        }
        $cid = $event->npcCharacterId;
        if ($cid === null || $cid <= 0) {
            return null;
        }

        // Advance unpaid Skooma bargain tick & maintain/clear in-world Skooma FX.
        if ((bool) $context->setting('skooma_enabled')) {
            $tick = $this->skoomaTracker->recordBargainTurnTick($context, $cid, '', 0, $nowUnix);
            if ($tick !== null && !empty($tick['just_stiffed'])) {
                $this->dispatchCravingBark(
                    $context,
                    $cid,
                    'You went through with an intimate scene during skooma withdrawal expecting skooma, and the player never paid you. Call them out sharply and refuse further bargains until paid upfront.',
                    $nowUnix,
                    bypassCooldown: true,
                );
            }
            $st = $this->skoomaTracker->getActorState($context, $cid, '', 0, $nowUnix);
            if ($st !== null) {
                $stage = (int) ($st['stage'] ?? 0);
                if ($stage > 0 && $this->skoomaTracker->canTriggerIdle($context, $cid, 25, $nowUnix)) {
                    $idle = SkoomaTracker::pickStageIdle($stage, (bool) ($st['sap_haze'] ?? false), false, $nowUnix);
                    $speed = SkoomaTracker::speedDeltaForStage($stage, $context);
                    $this->dispatchSkoomaFx($context, $cid, $idle, $speed, false);
                    $this->skoomaTracker->markIdle($context, $cid, $nowUnix);
                } elseif ($stage === 0 && !empty($st['had_speed_boost'])) {
                    $this->dispatchSkoomaFx($context, $cid, '', 0.0, true);
                    $this->skoomaTracker->markSpeedBoostCleared($context, $cid, '');
                }
            }
        }

        if (!$context->setting('intimacy_profiles_enabled') || !$context->setting('auto_generate_profiles')) {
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

    private function registerSpeakStyleRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'speak-styles', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'styles' => array_values($this->styleStore->all($context)),
            ]);
        });

        $registrar->route('POST', 'speak-styles', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Request body must be valid JSON.']);
            }
            try {
                $saved = $this->styleStore->saveStyle($context, $body);
                return new ApiResponse(200, ['ok' => true, 'style' => $saved, 'styles' => array_values($this->styleStore->all($context))]);
            } catch (\InvalidArgumentException $e) {
                return new ApiResponse(400, ['ok' => false, 'error' => $e->getMessage()]);
            }
        });

        $registrar->route('DELETE', 'speak-styles/{style_id}', function (PluginRoute $route) use ($context): ApiResponse {
            $sid = trim((string) ($route->parameters['style_id'] ?? ''));
            if ($sid === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Missing style_id.']);
            }
            $deleted = $this->styleStore->deleteStyle($context, $sid);
            return new ApiResponse($deleted ? 200 : 404, ['ok' => $deleted, 'deleted' => $deleted, 'styles' => array_values($this->styleStore->all($context))]);
        });
    }

    private function registerSkoomaRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'skooma/state', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'actors' => $this->skoomaTracker->allActors($context),
            ]);
        });

        $registrar->route('POST', 'skooma/action', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Request body must be valid JSON.']);
            }
            $op = strtolower(trim((string) ($body['op'] ?? 'set_stage')));
            $isPlayer = (bool) ($body['is_player'] ?? false);
            $cid = $isPlayer ? 0 : (int) ($body['character_id'] ?? 0);
            $name = trim((string) ($body['name'] ?? ($isPlayer ? 'Player' : '')));
            if (!$isPlayer && $cid <= 0 && $name === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Provide is_player=true or a valid character_id/name.']);
            }
            if ($op === 'sober') {
                $this->skoomaTracker->soberActor($context, $cid, $name, $isPlayer);
                if (!$isPlayer && $cid > 0) {
                    $this->dispatchSkoomaFx($context, $cid, '', 0.0, true);
                }
                return new ApiResponse(200, ['ok' => true, 'actors' => $this->skoomaTracker->allActors($context)]);
            }
            if ($op === 'give_bottle') {
                if ($isPlayer) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'give_bottle targets an NPC.']);
                }
                $itemLabel = trim((string) ($body['item_name'] ?? 'Skooma'));
                $state = $this->skoomaTracker->recordBottleReceived($context, $cid, $name, $itemLabel);
                return new ApiResponse(200, ['ok' => true, 'state' => $state, 'actors' => $this->skoomaTracker->allActors($context)]);
            }
            if ($op === 'mark_stiffed') {
                if ($isPlayer) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'mark_stiffed targets an NPC.']);
                }
                $state = $this->skoomaTracker->markStiffedManual($context, $cid, $name);
                return new ApiResponse(200, ['ok' => true, 'state' => $state, 'actors' => $this->skoomaTracker->allActors($context)]);
            }
            if ($op === 'test_idle') {
                if ($isPlayer || $cid <= 0) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'Provide a valid NPC character_id for test_idle.']);
                }
                $st = $this->skoomaTracker->getActorState($context, $cid, $name);
                $stage = $st !== null ? (int) ($st['stage'] ?? 1) : 1;
                $sap = $st !== null && !empty($st['sap_haze']);
                $idle = SkoomaTracker::pickStageIdle(max(1, $stage), $sap, false);
                $sent = $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage($stage, $context), false);
                return new ApiResponse(200, ['ok' => true, 'sent' => $sent, 'idle' => $idle]);
            }
            if ($op === 'test_bark') {
                if ($isPlayer || $cid <= 0) {
                    return new ApiResponse(400, ['ok' => false, 'error' => 'Provide a valid NPC character_id for test_bark.']);
                }
                $sent = $this->dispatchCravingBark(
                    $context,
                    $cid,
                    'You are aching from skooma withdrawal right now. Mutter a sharp, desperate craving line or hint at wanting a bottle.',
                    0,
                    bypassCooldown: true,
                );
                return new ApiResponse(200, ['ok' => true, 'sent' => $sent]);
            }
            if ($op === 'dose') {
                $itemName = trim((string) ($body['item_name'] ?? 'Skooma'));
                $classified = SkoomaPromptStore::classifyItem(
                    $itemName,
                    is_string($body['base_rid'] ?? null) ? $body['base_rid'] : null,
                    is_string($body['base_plugin'] ?? null) ? $body['base_plugin'] : null,
                    $this->skoomaPrompts->getMatchTerms($context),
                ) ?? ['kind' => 'skooma', 'label' => 'Skooma', 'potency' => 1, 'sap_haze' => false, 'mild' => false];
                $state = $this->skoomaTracker->recordDose($context, $cid, $name, $isPlayer, $classified);
                if (!$isPlayer && $cid > 0) {
                    $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], true);
                    $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), false);
                }
                return new ApiResponse(200, ['ok' => true, 'state' => $state, 'actors' => $this->skoomaTracker->allActors($context)]);
            }
            $stage = (int) ($body['stage'] ?? 0);
            $substance = trim((string) ($body['substance'] ?? 'skooma'));
            $state = $this->skoomaTracker->setManualStage($context, $cid, $name, $isPlayer, $stage, $substance);
            if (!$isPlayer && $cid > 0) {
                $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], false);
                $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), $stage === 0);
            }
            return new ApiResponse(200, ['ok' => true, 'state' => $state, 'actors' => $this->skoomaTracker->allActors($context)]);
        });

        $registrar->route('GET', 'skooma/prompts', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'prompts' => $this->skoomaPrompts->getAll($context),
                'defaults' => SkoomaPromptStore::defaults(),
                'match_terms' => $this->skoomaPrompts->getMatchTerms($context),
                'default_match_terms' => SkoomaPromptStore::defaultMatchTerms(),
            ]);
        });

        $registrar->route('POST', 'skooma/prompts', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Request body must be valid JSON.']);
            }
            $promptsInput = is_array($body['prompts'] ?? null) ? $body['prompts'] : $body;
            $saved = $this->skoomaPrompts->save($context, $promptsInput);
            $terms = array_key_exists('match_terms', $body) && is_array($body['match_terms'])
                ? $this->skoomaPrompts->saveMatchTerms($context, $body['match_terms'])
                : $this->skoomaPrompts->getMatchTerms($context);
            return new ApiResponse(200, ['ok' => true, 'prompts' => $saved, 'match_terms' => $terms]);
        });
    }

    /**
     * Hides incompatible actions based on whether the answering NPC is inside an active OStim scene,
     * and correlates the active speaker's Skooma state for the subsequent tts.text filter.
     */
    public function filterContextSections(PluginContext $context, ContextSectionsPayload $payload): ContextSectionsPayload
    {
        $this->activeTurnSkoomaState = null;

        if (!$context->setting('enabled') || $payload->npcCharacterId === null) {
            return $payload;
        }

        if ($context->setting('skooma_enabled') && !SentimentGate::isProtectedMinorName($payload->npcName)) {
            $this->skoomaTracker->recordClock($context, $payload->gamets);
            $state = $this->skoomaTracker->getActorState(
                $context,
                $payload->npcCharacterId,
                (string) ($payload->npcName ?? ''),
                $payload->gamets,
            );
            $this->activeTurnSkoomaState = ($state !== null && (int) ($state['stage'] ?? 0) > 0) ? $state : null;
        }

        $inScene = $this->sceneTracker->isActorInScene($context, $payload->npcCharacterId, $payload->npcName);
        if ($inScene) {
            return $payload->withoutActions(ActionCatalog::IN_SCENE_HIDDEN);
        }

        return $payload->withoutActions(ActionCatalog::OUT_OF_SCENE_HIDDEN);
    }

    /**
     * Applies native ffmpeg TTS voice parameters (tempo, pitch, wobble) when the current turn's
     * speaking NPC is under the effect of Skooma, Sleeping Tree Sap, or withdrawal.
     */
    public function onTtsText(PluginContext $context, TtsTextPayload $payload): TtsTextPayload
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled') || !$context->setting('skooma_tts_fx_enabled')) {
            return $payload;
        }
        $params = $this->skoomaTracker->ttsVoiceParamsForState($this->activeTurnSkoomaState, $context);
        return $params !== null ? $payload->withVoiceParams($params) : $payload;
    }

    /**
     * Injects active Skooma / Sleeping Tree Sap / withdrawal / bargain / player-awareness prompt lines.
     *
     * @return list<string>
     */
    public function skoomaPromptLines(PluginContext $context, ContextSectionsPayload $payload, int $nowUnix = 0): array
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled') || $payload->npcCharacterId === null) {
            return [];
        }
        $npcName = trim((string) ($payload->npcName ?? ''));
        if (SentimentGate::isProtectedMinorName($npcName)) {
            return [];
        }

        $this->skoomaTracker->recordClock($context, $payload->gamets);
        $templates = $this->skoomaPrompts->getAll($context);
        $lines = [];

        $state = $this->skoomaTracker->getActorState($context, $payload->npcCharacterId, $npcName, $payload->gamets, $nowUnix);
        $npcStage = $state !== null ? (int) ($state['stage'] ?? 0) : 0;
        $bargainStatus = $state !== null ? (string) ($state['bargain_status'] ?? 'none') : 'none';
        $bargainItem = $state !== null ? (string) ($state['bargain_item'] ?? 'skooma') : 'skooma';

        if ($npcStage >= 1 && $state !== null) {
            $vars = [
                'substance' => (string) ($state['substance_label'] ?? 'Skooma'),
                'hours_left' => (string) ($state['hours_left'] ?? 0),
                'item' => $bargainItem,
            ];
            $key = ($npcStage === 1 && !empty($state['sap_haze']))
                ? 'skooma_sap_haze'
                : 'skooma_stage_' . min(3, $npcStage);
            if (isset($templates[$key])) {
                $lines[] = SkoomaPromptStore::render($templates[$key], $vars);
            }
            if ($npcStage >= 3 && (bool) $context->setting('skooma_addiction_bargain') && $bargainStatus !== 'stiffed') {
                $lines[] = SkoomaPromptStore::render($templates['skooma_addiction_bargain'], $vars);
            }
        }

        if ($bargainStatus === 'paid_upfront' && isset($templates['skooma_bargain_paid_upfront'])) {
            $lines[] = SkoomaPromptStore::render($templates['skooma_bargain_paid_upfront'], ['item' => $bargainItem]);
        } elseif ($bargainStatus === 'owed' && isset($templates['skooma_bargain_owed'])) {
            $lines[] = SkoomaPromptStore::render($templates['skooma_bargain_owed'], ['item' => $bargainItem]);
        } elseif ($bargainStatus === 'stiffed' && isset($templates['skooma_bargain_stiffed'])) {
            $lines[] = SkoomaPromptStore::render($templates['skooma_bargain_stiffed'], ['item' => $bargainItem]);
        }

        if ((bool) $context->setting('skooma_player_awareness')) {
            $playerState = $this->skoomaTracker->getPlayerState($context, $payload->gamets, $nowUnix);
            if ($playerState !== null && (int) ($playerState['stage'] ?? 0) >= 1) {
                $lines[] = SkoomaPromptStore::render($templates['skooma_player_high'], [
                    'substance' => (string) ($playerState['substance_label'] ?? 'Skooma'),
                    'hours_left' => (string) ($playerState['hours_left'] ?? 0),
                ]);
                if ($npcStage >= 3) {
                    $lines[] = 'Seeing them high sharpens your own craving — you cannot help eyeing whether they have a spare bottle.';
                }
            }
        }

        return $lines;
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
        if ($payload->action === 'SkoomaFx') {
            return $payload;
        }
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

        $role = strtolower(trim((string) ($payload->details['role'] ?? 'self')));
        $partner = is_string($payload->details['partner'] ?? null) ? trim($payload->details['partner']) : '';
        $orgasmerName = is_string($payload->details['orgasmer'] ?? null) ? trim($payload->details['orgasmer']) : $partner;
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

        if ($role === 'partner') {
            $who = $orgasmerName !== '' ? $orgasmerName : 'your partner';
            $situation = "{$who} just climaxed during your intimate scene";
        } else {
            $situation = $partner !== ''
                ? "You just climaxed during an intimate scene with {$partner}"
                : 'You just climaxed during an intimate scene';
        }
        if ($detailSummary !== '') {
            $situation .= " ({$detailSummary})";
        } elseif ($sceneName !== '') {
            $situation .= " ({$sceneName}).";
        } else {
            $situation .= '.';
        }

        $profile = ($payload->speakerCharacterId !== null && (bool) $context->setting('intimacy_profiles_enabled'))
            ? $this->profileStore->get($context, $payload->speakerCharacterId)
            : null;
        $styleId = $profile !== null ? (string) ($profile['speak_style'] ?? 'passionate') : 'passionate';
        $styleRec = $this->styleStore->get($context, $styleId);
        $profanity = $profile !== null ? (string) ($profile['profanity_level'] ?? 'moderate') : 'moderate';
        $profCue = match ($profanity) {
            'clean' => 'Keep language clean without profanity.',
            'mild' => 'Light earthy phrasing only; minimal profanity.',
            'explicit' => 'Do not hold back explicit language or profanity.',
            default => 'Natural adult tone; moderate profanity if it fits.',
        };

        $parts = [];
        if ($role === 'partner') {
            $parts[] = trim((string) ($styleRec['partner_climax_prompt'] ?? 'React breathlessly in character as your partner climaxes.'));
            if ($profile !== null && trim((string) ($profile['speak_style_notes'] ?? '')) !== '') {
                $parts[] = 'Voice note: ' . trim((string) $profile['speak_style_notes']);
            }
        } else {
            $parts[] = trim((string) ($styleRec['climax_prompt'] ?? 'Give a brief, natural, in-character climax reaction.'));
            if ($profile !== null && trim((string) ($profile['climax_style'] ?? '')) !== '') {
                $parts[] = 'Personal signature: ' . trim((string) $profile['climax_style']);
            }
            if ($profile !== null && !empty($profile['is_bound'])) {
                $vec = $payload->speakerCharacterId !== null
                    ? $this->sentimentGate->vectorFor($payload->playthroughId, $payload->speakerCharacterId, 0)
                    : null;
                $love = max($vec['Love'] ?? 0, $vec['Affection'] ?? 0);
                $neg = max($vec['Resentment'] ?? 0, $vec['Hate'] ?? 0, $vec['Fear'] ?? 0);
                $boundCue = $neg >= 50
                    ? trim((string) ($profile['bound_climax_reluctant'] ?? ''))
                    : ($love >= 60 ? trim((string) ($profile['bound_climax_eager'] ?? '')) : trim((string) ($profile['bound_climax_neutral'] ?? '')));
                if ($boundCue !== '') {
                    $parts[] = 'Dynamic: ' . $boundCue;
                }
            }
        }
        $parts[] = $profCue;
        $instruction = implode(' ', array_filter($parts, static fn (string $s): bool => $s !== ''));

        $this->sceneTracker->markOrgasmTurn($context, $payload->speakerCharacterId, $nowUnix);

        return $payload->speak(
            $instruction,
            [
                'length' => TurnRequestedPayload::SHORT,
                'situation' => $situation,
                'max_words' => 30,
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
                $this->trackBargainForSceneEvent($context, $payload->event, started: true, nowUnix: $nowUnix);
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
                $this->trackBargainForSceneEvent($context, $payload->event, started: false, nowUnix: $nowUnix);
            })(),
            self::EVENT_FERTILITY_STATUS => $this->fertilityTracker->recordStatus($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_CONCEPTION => $this->fertilityTracker->recordConception($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_LABOR => $this->fertilityTracker->recordLabor($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_BABY_STRESS => $this->fertilityTracker->recordBabyStress($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_BABY_LOSS => $this->fertilityTracker->recordBabyLoss($context, $payload->event, $nowUnix),
            self::EVENT_FERTILITY_TRAGEDY => $this->fertilityTracker->recordTragedy($context, $payload->event, $nowUnix),
            'npc.action', 'player.action' => $this->handleSubstanceContextEvent(
                $context,
                $eventType,
                is_array($payload->event['payload'] ?? null) ? $payload->event['payload'] : [],
                is_array($payload->event['characters_present'] ?? null)
                    ? $payload->event['characters_present']
                    : (is_array($payload->event['characters'] ?? null) ? $payload->event['characters'] : []),
                (int) ($payload->event['gamets'] ?? 0),
                $nowUnix,
            ),
            default => null,
        };

        return $payload;
    }

    /**
     * Deferred handler for stored context events (catches consume_item and death/resurrection).
     */
    public function onGameEventRecorded(PluginContext $context, GameEventRecordedEvent $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return;
        }
        if ($event->eventType !== 'npc.action' && $event->eventType !== 'player.action') {
            return;
        }
        $this->handleSubstanceContextEvent(
            $context,
            $event->eventType,
            $event->payload,
            $event->charactersPresent,
            $event->gamets,
            $nowUnix,
        );
    }

    /**
     * Deferred handler for core consume action receipts.
     */
    public function onCoreActionCompleted(PluginContext $context, CoreActionCompletedEvent $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return;
        }
        if ($event->action !== 'consume' || $event->outcome !== 'applied') {
            return;
        }
        $cid = $event->characterId ?? 0;
        if ($cid <= 0) {
            return;
        }
        $consume = is_array($event->result['consume'] ?? null) ? $event->result['consume'] : [];
        $baseRid = is_string($consume['base_rid'] ?? null) ? $consume['base_rid'] : null;
        $basePlugin = is_string($consume['base_plugin'] ?? null) ? $consume['base_plugin'] : null;
        $itemName = is_string($consume['item_name'] ?? null)
            ? $consume['item_name']
            : (is_string($event->result['item_name'] ?? null) ? $event->result['item_name'] : null);

        $classified = SkoomaPromptStore::classifyItem(
            $itemName,
            $baseRid,
            $basePlugin,
            $this->skoomaPrompts->getMatchTerms($context),
        );
        if ($classified === null) {
            return;
        }

        $actorName = '';
        try {
            $npc = $context->core()->npcs()->get($cid);
            if (is_array($npc) && is_string($npc['name'] ?? null)) {
                $actorName = trim($npc['name']);
            }
        } catch (Throwable) {
            // Leave blank if NPC lookup is unavailable outside live DB.
        }
        if (SentimentGate::isProtectedMinorName($actorName)) {
            return;
        }
        $state = $this->skoomaTracker->recordDose($context, $cid, $actorName, false, $classified, 0, $nowUnix);
        $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], true, $nowUnix);
        $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), false);
    }

    /**
     * Dispatches background SkoomaFx idle animation and SpeedMult boost via CHIM 4's GameService.
     * Never throws when no game is connected or in offline unit tests.
     */
    public function dispatchSkoomaFx(
        PluginContext $context,
        int $characterId,
        string $idle,
        float $speedDelta,
        bool $reset = false,
    ): bool {
        if ($characterId <= 0 || !$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return false;
        }
        try {
            if (!(bool) $context->setting('skooma_physical_fx_enabled')) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }
        if (!$reset && $this->sceneTracker->isActorInScene($context, $characterId, null)) {
            return false;
        }
        try {
            $context->game()->runAction($characterId, 'SkoomaFx', null, $reset ? 0.0 : 1.0, [
                'idle' => $idle,
                'speed_delta' => max(0.0, min(35.0, $speedDelta)),
                'reset' => $reset,
            ]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Dispatches a rate-limited short craving or bargain callout turn via CHIM 4's GameService.
     */
    public function dispatchCravingBark(
        PluginContext $context,
        int $characterId,
        string $instruction,
        int $nowUnix = 0,
        bool $bypassCooldown = false,
    ): bool {
        if ($characterId <= 0 || !$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return false;
        }
        try {
            if (!(bool) $context->setting('skooma_unprompted_barks')) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }
        if ($this->sceneTracker->isActorInScene($context, $characterId, null)) {
            return false;
        }
        $cooldown = 180;
        try {
            $cooldown = max(30, min(1800, (int) $context->setting('skooma_bark_cooldown_seconds')));
        } catch (Throwable) {
            // Keep default cooldown.
        }
        if (!$bypassCooldown && !$this->skoomaTracker->canTriggerBark($context, $characterId, $cooldown, $nowUnix)) {
            return false;
        }
        try {
            $context->game()->startTurn($characterId, $instruction, [
                'length' => GameService::SHORT,
                'max_words' => 28,
                'rechat' => false,
            ]);
            $this->skoomaTracker->markBark($context, $characterId, $nowUnix);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Updates bargain state on OStim scene start/end and triggers immediate owed demand bark.
     *
     * @param array<string, mixed> $event
     */
    private function trackBargainForSceneEvent(PluginContext $context, array $event, bool $started, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return;
        }
        $gamets = (int) ($event['gamets'] ?? 0);
        $chars = is_array($event['characters_present'] ?? null)
            ? $event['characters_present']
            : (is_array($event['characters'] ?? null) ? $event['characters'] : []);
        foreach ($chars as $entry) {
            if (!is_array($entry) || !empty($entry['player'])) {
                continue;
            }
            $cid = (int) ($entry['character_id'] ?? 0);
            $nm = trim((string) ($entry['name'] ?? ''));
            if (SentimentGate::isProtectedMinorName($nm) || ($cid <= 0 && $nm === '')) {
                continue;
            }
            if ($started) {
                $this->skoomaTracker->recordBargainSceneStarted($context, $cid, $nm, $gamets, $nowUnix);
            } else {
                $ended = $this->skoomaTracker->recordBargainSceneEnded($context, $cid, $nm, $gamets, $nowUnix);
                if ($ended !== null && ($ended['bargain_status'] ?? '') === 'owed' && $cid > 0) {
                    $this->dispatchCravingBark(
                        $context,
                        $cid,
                        'You just went through with an intimate scene during skooma withdrawal expecting skooma in return and have not been paid yet. Demand the bottle right now.',
                        $nowUnix,
                        bypassCooldown: true,
                    );
                    $this->dispatchSkoomaFx($context, $cid, SkoomaTracker::pickStageIdle(3, false, false, $nowUnix), 0.0, false);
                }
            }
        }
    }

    /**
     * Processes npc.action / player.action payloads for consume_item and death/resurrection.
     *
     * @param array<string, mixed> $evPayload
     * @param array<int, mixed> $characters
     */
    private function handleSubstanceContextEvent(
        PluginContext $context,
        string $eventType,
        array $evPayload,
        array $characters,
        int $gamets,
        int $nowUnix = 0,
    ): void {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return;
        }
        $action = strtolower(trim((string) ($evPayload['action'] ?? '')));
        if ($action === '') {
            return;
        }
        $isPlayerEvent = $eventType === 'player.action';

        // Death / resurrection sobers the actor cleanly.
        if (in_array($action, ['died', 'resurrected', 'killed'], true)) {
            if ($isPlayerEvent) {
                $this->skoomaTracker->soberActor($context, 0, 'Player', true);
                return;
            }
            $targetRole = $action === 'killed' ? 'victim' : 'actor';
            foreach ($characters as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $role = strtolower(trim((string) ($entry['role'] ?? '')));
                if ($role !== '' && $role !== $targetRole) {
                    continue;
                }
                if (!empty($entry['player'])) {
                    $this->skoomaTracker->soberActor($context, 0, 'Player', true);
                } else {
                    $cid = (int) ($entry['character_id'] ?? 0);
                    $nm = trim((string) ($entry['name'] ?? ''));
                    if ($cid > 0 || $nm !== '') {
                        $this->skoomaTracker->soberActor($context, $cid, $nm, false);
                        if ($cid > 0) {
                            $this->dispatchSkoomaFx($context, $cid, '', 0.0, true);
                        }
                    }
                }
            }
            return;
        }

        // Formal Skooma bottle handover tracking (PhysicalFact items_transferred).
        if ($action === 'items_transferred') {
            $direction = strtolower(trim((string) ($evPayload['direction'] ?? '')));
            $items = is_array($evPayload['items'] ?? null) ? $evPayload['items'] : [];
            if ($items === [] || ($direction !== 'give' && $direction !== 'take')) {
                return;
            }
            $actor = null;
            $target = null;
            foreach ($characters as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $role = strtolower(trim((string) ($entry['role'] ?? '')));
                if ($role === 'actor') {
                    $actor = $entry;
                } elseif ($role === 'target') {
                    $target = $entry;
                }
            }
            if ($actor === null || $target === null) {
                return;
            }
            // Player gave to NPC (actor=player, target=NPC, direction=give)
            // OR NPC took from player (actor=NPC, target=player, direction=take)
            $receiver = null;
            if ($direction === 'give' && !empty($actor['player']) && empty($target['player'])) {
                $receiver = $target;
            } elseif ($direction === 'take' && empty($actor['player']) && !empty($target['player'])) {
                $receiver = $actor;
            }
            if ($receiver === null) {
                return;
            }
            $rCid = (int) ($receiver['character_id'] ?? 0);
            $rName = trim((string) ($receiver['name'] ?? ''));
            if (SentimentGate::isProtectedMinorName($rName) || ($rCid <= 0 && $rName === '')) {
                return;
            }
            $customTerms = $this->skoomaPrompts->getMatchTerms($context);
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $iName = is_string($item['name'] ?? null) ? $item['name'] : null;
                $formId = is_string($item['form_id'] ?? null) ? $item['form_id'] : null;
                $classified = SkoomaPromptStore::classifyItem($iName, $formId, 'Skyrim.esm', $customTerms);
                if ($classified !== null) {
                    $this->skoomaTracker->recordBottleReceived($context, $rCid, $rName, $classified['label'], $gamets, $nowUnix);
                    break;
                }
            }
            return;
        }

        if ($action !== 'consume_item') {
            return;
        }

        $itemName = is_string($evPayload['item_name'] ?? null) ? $evPayload['item_name'] : null;
        $baseRid = is_string($evPayload['base_rid'] ?? null) ? $evPayload['base_rid'] : null;
        $basePlugin = is_string($evPayload['base_plugin'] ?? null) ? $evPayload['base_plugin'] : null;

        $classified = SkoomaPromptStore::classifyItem(
            $itemName,
            $baseRid,
            $basePlugin,
            $this->skoomaPrompts->getMatchTerms($context),
        );
        if ($classified === null) {
            return;
        }

        if ($isPlayerEvent) {
            $this->skoomaTracker->recordDose($context, 0, 'Player', true, $classified, $gamets, $nowUnix);
            return;
        }

        foreach ($characters as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $role = strtolower(trim((string) ($entry['role'] ?? '')));
            if ($role !== '' && $role !== 'actor') {
                continue;
            }
            if (!empty($entry['player'])) {
                $this->skoomaTracker->recordDose($context, 0, 'Player', true, $classified, $gamets, $nowUnix);
                return;
            }
            $cid = (int) ($entry['character_id'] ?? 0);
            $nm = trim((string) ($entry['name'] ?? ''));
            if (SentimentGate::isProtectedMinorName($nm)) {
                return;
            }
            if ($cid > 0 || $nm !== '') {
                $state = $this->skoomaTracker->recordDose($context, $cid, $nm, false, $classified, $gamets, $nowUnix);
                if ($cid > 0) {
                    $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], true, $nowUnix);
                    $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), false);
                }
                return;
            }
        }
    }
}
