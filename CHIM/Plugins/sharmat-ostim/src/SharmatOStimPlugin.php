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
use Chim\Workers\WorkerLimits;
use SharmatOStim\Actions\ActionCatalog;
use SharmatOStim\Workers\ProfileBackfillWorker;
use SharmatOStim\Workers\SceneDescriptionWorker;
use Throwable;

final class SharmatOStimPlugin implements PluginInterface
{
    public const EVENT_SCENE_STARTED = 'plugin.sharmat-ostim.scene_started';
    public const EVENT_SCENE_CHANGED = 'plugin.sharmat-ostim.scene_changed';
    public const EVENT_ACTOR_ORGASM = 'plugin.sharmat-ostim.actor_orgasm';
    public const EVENT_SCENE_ENDED = 'plugin.sharmat-ostim.scene_ended';
    public const EVENT_OCUM_EVENT = 'plugin.sharmat-ostim.ocum_event';
    public const EVENT_SCENE_PULSE = 'plugin.sharmat-ostim.scene_pulse';
    public const EVENT_NPC_INVITE = 'plugin.sharmat-ostim.npc_invite';

    public const EVENT_FERTILITY_STATUS = 'plugin.sharmat-ostim.fertility_status';
    public const EVENT_FERTILITY_CONCEPTION = 'plugin.sharmat-ostim.fertility_conception';
    public const EVENT_FERTILITY_LABOR = 'plugin.sharmat-ostim.fertility_labor';
    public const EVENT_FERTILITY_BABY_STRESS = 'plugin.sharmat-ostim.fertility_baby_stress';
    public const EVENT_FERTILITY_BABY_LOSS = 'plugin.sharmat-ostim.fertility_baby_loss';
    public const EVENT_FERTILITY_TRAGEDY = 'plugin.sharmat-ostim.fertility_tragedy';

    public const EVENT_CBPC_CONTACT = 'plugin.sharmat-ostim.cbpc_contact';
    public const EVENT_DDI_DEVICES = 'plugin.sharmat-ostim.ddi_devices';
    public const EVENT_ACHERON_DEFEAT = 'plugin.sharmat-ostim.acheron_defeat';

    private RequestCache $cache;
    private TurnEvaluationCache $turnCache;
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
    private ArousalTracker $arousalTracker;
    private WorkerLedger $workerLedger;
    private PromptRegistry $promptRegistry;
    private TuningStore $tuningStore;
    private HistoryLog $historyLog;
    private ContactTracker $contactTracker;
    private DeviceTracker $deviceTracker;
    private DefeatTracker $defeatTracker;
    private SceneDescriptionGenerator $sceneDescGenerator;

    /** @var array<string, mixed>|null Active NPC Skooma state correlated within the current dialogue HTTP request for tts.text. */
    private ?array $activeTurnSkoomaState = null;

    /** @var list<array<string, mixed>> Deferred arousal gains queued during dialogue.context.sections. */
    private array $pendingNakedGains = [];

    private ?ProfileBackfillWorker $profileWorker = null;
    private ?SceneDescriptionWorker $sceneDescWorker = null;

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
        ?ArousalTracker $arousalTracker = null,
        ?WorkerLedger $workerLedger = null,
        ?PromptRegistry $promptRegistry = null,
        ?TuningStore $tuningStore = null,
        ?HistoryLog $historyLog = null,
        ?RequestCache $cache = null,
        ?TurnEvaluationCache $turnCache = null,
        ?ContactTracker $contactTracker = null,
        ?DeviceTracker $deviceTracker = null,
        ?DefeatTracker $defeatTracker = null,
        ?SceneDescriptionGenerator $sceneDescGenerator = null,
    ) {
        $this->cache = $cache ?? new RequestCache();
        $hasExternalUncachedStores = $cache === null && (
            $sceneTracker !== null
            || $fertilityTracker !== null
            || $fertilityPrompts !== null
            || $profileStore !== null
            || $intimacyMemory !== null
            || $skoomaTracker !== null
            || $skoomaPrompts !== null
            || $styleStore !== null
            || $arousalTracker !== null
            || $workerLedger !== null
            || $promptRegistry !== null
            || $tuningStore !== null
            || $historyLog !== null
            || $contactTracker !== null
            || $deviceTracker !== null
            || $defeatTracker !== null
        );
        $this->turnCache = $turnCache ?? new TurnEvaluationCache($this->cache);
        $this->styleStore = $styleStore ?? new SpeakStyleStore($this->cache);
        $this->arousalTracker = $arousalTracker ?? new ArousalTracker($this->cache);
        $this->workerLedger = $workerLedger ?? new WorkerLedger($this->cache);
        $this->promptRegistry = $promptRegistry ?? new PromptRegistry($this->cache);
        $this->tuningStore = $tuningStore ?? new TuningStore($this->cache);
        $this->historyLog = $historyLog ?? new HistoryLog($this->cache);
        $this->sentimentGate = $sentimentGate ?? new SentimentGate();
        $this->sceneTracker = $sceneTracker ?? new SceneStateTracker($this->cache);
        $this->sceneCatalog = $sceneCatalog ?? new SceneCatalog($this->cache);
        $this->fertilityTracker = $fertilityTracker ?? new FertilityTracker($this->cache);
        $this->fertilityPrompts = $fertilityPrompts ?? new FertilityPromptStore($this->cache);
        $this->lineageReader = $lineageReader ?? new FertilityLineageReader($this->cache);
        $this->profileStore = $profileStore ?? new IntimacyProfileStore($this->cache);
        $this->intimacyMemory = $intimacyMemory ?? new IntimacyMemory($this->cache);
        $this->profileGenerator = $profileGenerator ?? new IntimacyProfileGenerator($this->profileStore, null, $this->styleStore, $this->promptRegistry);
        $this->contactTracker = $contactTracker ?? new ContactTracker($this->cache);
        $this->deviceTracker = $deviceTracker ?? new DeviceTracker($this->cache);
        $this->defeatTracker = $defeatTracker ?? new DefeatTracker($this->cache);
        $this->sceneDescGenerator = $sceneDescGenerator ?? new SceneDescriptionGenerator($this->sceneCatalog, $this->promptRegistry);
        $this->promptEngine = $promptEngine ?? new IntimacyPromptEngine(
            $this->sceneTracker,
            $this->sceneCatalog,
            $this->profileStore,
            $this->intimacyMemory,
            $this->sentimentGate,
            $this->fertilityTracker,
            $this->styleStore,
            $this->arousalTracker,
            $this->workerLedger,
            null,
            $this->promptRegistry,
            $this->tuningStore,
        );
        if (!$hasExternalUncachedStores || $turnCache !== null) {
            $this->promptEngine->attachOptimizations(
                $this->cache,
                $this->turnCache,
                function (array $gain): void {
                    $this->pendingNakedGains[] = $gain;
                },
            );
        }
        $this->skoomaTracker = $skoomaTracker ?? new SkoomaTracker($this->cache);
        $this->skoomaPrompts = $skoomaPrompts ?? new SkoomaPromptStore($this->cache);
        $this->useTurnCache = !$hasExternalUncachedStores || $turnCache !== null;
    }

    private bool $useTurnCache = true;

    public function flushCaches(?PluginContext $context = null): void
    {
        $this->cache->flushAll($context);
        $this->turnCache->invalidate();
        $this->sentimentGate->flushCache();
    }

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();

        foreach (ActionCatalog::all(
            $context,
            $this->sentimentGate,
            $this->sceneTracker,
            $this->profileStore,
            $this->intimacyMemory,
            $this->skoomaTracker,
            $this->arousalTracker,
            $this->workerLedger,
            $this->promptRegistry,
            $this->tuningStore,
            $this->lineageReader,
            $this->fertilityTracker,
            $this->useTurnCache ? $this->turnCache : null,
            $this->deviceTracker,
            $this->useTurnCache ? $this->cache : null,
        ) as $action) {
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

        $registrar->promptSection(
            'sharmat_physical_state',
            fn (ContextSectionsPayload $payload): array => $this->physicalPromptLines($context, $payload),
            after: 'character',
        );

        $this->profileWorker = new ProfileBackfillWorker($context, $this->profileStore, $this->profileGenerator, $this->cache);
        $this->sceneDescWorker = new SceneDescriptionWorker($context, $this->sceneCatalog, $this->sceneDescGenerator);
        $registrar->worker($this->profileWorker);
        $registrar->worker($this->sceneDescWorker);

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

        $registrar->on(
            Hooks::PLUGIN_SETTINGS_CHANGED,
            function () use ($context): void {
                $this->cache->flushGlobal($context);
                $this->turnCache->invalidate();
            },
        );

        // save.loaded clears transient OStim scene locks and CBPC contacts only; pregnancy, intimacy memory, devices & skooma persist across save loads.
        $registrar->on(
            Hooks::SAVE_LOADED,
            function () use ($context): void {
                $this->sceneTracker->clearAll($context);
                $this->contactTracker->clearAll($context);
                $this->pendingNakedGains = [];
                $this->cache->flushSave($context);
                $this->turnCache->invalidate();
                $this->sentimentGate->flushCache();
            },
        );

        $registrar->on(
            Hooks::PLAYTHROUGH_STARTED,
            function () use ($context): void {
                $this->sceneTracker->clearAll($context);
                $this->fertilityTracker->clearAll($context);
                $this->intimacyMemory->clearAll($context);
                $this->skoomaTracker->clearAll($context);
                $this->arousalTracker->clearAll($context);
                $this->workerLedger->clearAll($context);
                $this->historyLog->clearAll($context);
                $this->contactTracker->clearAll($context);
                $this->deviceTracker->clearAll($context);
                $this->defeatTracker->clearAll($context);
                $this->pendingNakedGains = [];
                $this->cache->flushSave($context);
                $this->turnCache->invalidate();
                $this->sentimentGate->flushCache();
            },
        );

        $this->registerSceneRoutes($registrar, $context);
        $this->registerFertilityRoutes($registrar, $context);
        $this->registerProfileRoutes($registrar, $context);
        $this->registerSkoomaRoutes($registrar, $context);
        $this->registerSpeakStyleRoutes($registrar, $context);
        $this->registerArousalAndWorkerRoutes($registrar, $context);
        $this->registerPromptRoutes($registrar, $context);
        $this->registerTuningRoutes($registrar, $context);
        $this->registerHistoryRoutes($registrar, $context);
        $this->registerPhysicalAndWorkerRoutes($registrar, $context);
    }

    /**
     * Deferred handler: updates arousal / worker quit / Skooma bargain tick and auto-generates
     * missing adult NPC intimacy profiles in the background.
     */
    public function onDialogueReplyCompleted(PluginContext $context, DialogueReplyCompletedEvent $event, int $nowUnix = 0): ?array
    {
        if (!$context->setting('enabled')) {
            return null;
        }
        $cid = $event->npcCharacterId;
        // Flush any deferred player-naked arousal gains queued during dialogue.context.sections.
        if ($this->pendingNakedGains !== []) {
            $queued = $this->pendingNakedGains;
            $this->pendingNakedGains = [];
            foreach ($queued as $gain) {
                $gCid = (int) ($gain['character_id'] ?? 0);
                if ($gCid <= 0) {
                    continue;
                }
                $this->arousalTracker->addGain(
                    $context,
                    $gCid,
                    (string) ($gain['name'] ?? ''),
                    (int) ($gain['delta'] ?? 0),
                    (int) ($gain['gamets'] ?? 0),
                    (int) ($gain['now'] ?? $nowUnix),
                    (float) ($gain['decay'] ?? 15.0),
                    (string) ($gain['source'] ?? 'naked'),
                    (int) ($gain['cooldown'] ?? 0),
                );
            }
        }
        if ($cid === null || $cid <= 0) {
            return null;
        }

        // Persist worker quit / waiver / refusal with the exact integer character ID.
        $chosenAction = is_string($event->data['action'] ?? null) ? trim((string) $event->data['action']) : '';
        if ($chosenAction === 'QuitProstitution') {
            $prof = $this->profileStore->get($context, $cid);
            if ($prof !== null && !empty($prof['is_worker'])) {
                $prof['is_worker'] = false;
                $prof['source'] = 'user';
                $this->profileStore->save($context, $cid, $prof, forceOverwriteUser: true, nowUnix: $nowUnix);
            }
            $this->workerLedger->resetActor($context, $cid, '');
        } elseif ($chosenAction === 'GiveFreeService') {
            $window = 900;
            try {
                $window = max(120, min(3600, (int) $context->setting('worker_paid_window_seconds')));
            } catch (Throwable) {
                // default
            }
            $this->workerLedger->grantWaiver($context, $cid, '', $window, $nowUnix);
        } elseif ($chosenAction === 'RefuseSex') {
            $penalty = abs($this->tuningStore->getInt($context, 'arousal_refusal_penalty', 25));
            $this->arousalTracker->addGain($context, $cid, '', -$penalty, $event->gamets, $nowUnix);
        } elseif ($chosenAction === 'AskForFreedom') {
            $map = $this->cache->saveGet($context, 'bound_freedom_requested', []);
            if (!is_array($map)) { $map = []; }
            $map[(string) $cid] = $nowUnix > 0 ? $nowUnix : time();
            $this->cache->saveSet($context, 'bound_freedom_requested', $map);
            $this->historyLog->record($context, ['kind' => 'bound_freedom_requested', 'actors' => [(string) ($event->data['character'] ?? ('NPC #' . $cid))], 'summary' => 'Asked for freedom from bond.', 'gamets' => $event->gamets], $nowUnix);
        } elseif ($chosenAction === 'AcceptFreedom') {
            $prof = $this->profileStore->get($context, $cid);
            if ($prof !== null && !empty($prof['is_bound'])) {
                $prof['is_bound'] = false;
                $prof['source'] = 'user';
                $this->profileStore->save($context, $cid, $prof, forceOverwriteUser: true, nowUnix: $nowUnix);
            }
            $map = $this->cache->saveGet($context, 'bound_freedom_requested', []);
            if (is_array($map)) { unset($map[(string) $cid]); $this->cache->saveSet($context, 'bound_freedom_requested', $map); }
            $pmap = $this->cache->saveGet($context, 'bound_poison_armed', []);
            if (is_array($pmap)) { unset($pmap[(string) $cid]); $this->cache->saveSet($context, 'bound_poison_armed', $pmap); }
            $this->historyLog->record($context, ['kind' => 'bound_freed', 'actors' => [(string) ($event->data['character'] ?? ('NPC #' . $cid))], 'summary' => 'Accepted freedom and left bound dynamic.', 'gamets' => $event->gamets], $nowUnix);
        } elseif ($chosenAction === 'PoisonMasterFood') {
            $pmap = $this->cache->saveGet($context, 'bound_poison_armed', []);
            if (!is_array($pmap)) { $pmap = []; }
            $pmap[(string) $cid] = is_string($event->data['poison_type'] ?? null) && trim($event->data['poison_type']) !== '' ? trim($event->data['poison_type']) : 'nightshade';
            $this->cache->saveSet($context, 'bound_poison_armed', $pmap);
            $this->historyLog->record($context, ['kind' => 'bound_poison', 'actors' => [(string) ($event->data['character'] ?? ('NPC #' . $cid))], 'summary' => 'Armed poison trap: ' . $pmap[(string) $cid], 'gamets' => $event->gamets], $nowUnix);
        } elseif ($chosenAction === 'WorshipMaster') {
            $this->historyLog->record($context, ['kind' => 'bound_worship', 'actors' => [(string) ($event->data['character'] ?? ('NPC #' . $cid))], 'summary' => 'Knelt in devotion.', 'gamets' => $event->gamets], $nowUnix);
        } elseif ($chosenAction === 'AgreeToGoTraining') {
            $nm = (string) ($event->data['character'] ?? '');
            if ($nm === '') {
                try { $ni = $context->core()->npcs()->get($cid); $nm = is_array($ni) ? (string) ($ni['name'] ?? '') : ''; } catch (Throwable) {}
            }
            $trade = is_string($event->data['trade'] ?? null) ? trim($event->data['trade']) : '';
            $this->fertilityTracker->markTrainingAgreed($context, $cid, $nm !== '' ? $nm : ('NPC #' . $cid), $trade, $nowUnix);
            $this->historyLog->record($context, ['kind' => 'fmr_training', 'actors' => [$nm !== '' ? $nm : ('NPC #' . $cid)], 'summary' => 'Agreed to leave for trade training' . ($trade !== '' ? ": {$trade}" : '.'), 'gamets' => $event->gamets], $nowUnix);
        } elseif ($chosenAction === 'AcceptSex') {
            $sc = $this->sceneTracker->findSceneForActor($context, $cid, null);
            if ($sc !== null) {
                $this->sceneTracker->markConsented($context, (int) ($sc['thread_id'] ?? 0));
            }
        } else {
            // Subtle warm-up gain during warm out-of-scene conversation (rate-limited).
            $arousalOn = false;
            $decay = 15.0;
            try {
                $arousalOn = (bool) $context->setting('enable_arousal_warmup');
                $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
            } catch (Throwable) {
                // ignore
            }
            if ($arousalOn && !$this->sceneTracker->isActorInScene($context, $cid, null)) {
                $t = $this->tuningStore->getAll($context);
                $minWarmth = (int) ($t['arousal_dialogue_min_warmth'] ?? 30);
                $gainDlg = max(0, (int) ($t['arousal_gain_dialogue'] ?? 4));
                $cdDlg = max(0, (int) ($t['arousal_dialogue_cooldown_sec'] ?? ArousalTracker::DIALOGUE_GAIN_COOLDOWN_SEC));
                $vec = $this->sentimentGate->vectorFor((string) ($event->playthroughId ?? ''), $cid, $event->gamets);
                if ($gainDlg > 0 && $vec !== null && max($vec['Affection'] ?? 0, $vec['Desire'] ?? 0, $vec['Love'] ?? 0) >= $minWarmth) {
                    $this->arousalTracker->addGain(
                        $context,
                        $cid,
                        '',
                        $gainDlg,
                        $event->gamets,
                        $nowUnix,
                        $decay,
                        'dialogue',
                        $cdDlg,
                    );
                }
            }
        }

        // Advance unpaid Skooma bargain tick & maintain/clear in-world Skooma FX.
        if ((bool) $context->setting('skooma_enabled')) {
            $tick = $this->skoomaTracker->recordBargainTurnTick($context, $cid, '', 0, $nowUnix);
            if ($tick !== null && !empty($tick['just_stiffed'])) {
                $this->dispatchCravingBark(
                    $context,
                    $cid,
                    $this->promptRegistry->get($context, 'skooma_stiffed_bark'),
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
        $res = $this->profileGenerator->generate($context, $cid, force: false, nowUnix: $nowUnix);
        $this->turnCache->invalidate();
        return $res;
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

        $registrar->route('POST', 'scenes/generate', function (PluginRoute $route) use ($context): ApiResponse {
            try {
                $body = $route->json() ?? [];
                $sceneId = is_string($body['scene_id'] ?? null) ? trim($body['scene_id']) : '';
                if ($sceneId !== '') {
                    $force = !empty($body['force']);
                    $res = $this->sceneDescGenerator->generateOne($context, $sceneId, $force);
                    return new ApiResponse(!empty($res['ok']) ? 200 : 400, $res);
                }
                $limit = max(1, min(10, (int) ($body['limit'] ?? 5)));
                $res = $this->sceneDescGenerator->generateBatch($context, $limit);
                return new ApiResponse(200, ['ok' => true] + $res);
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
            $rawInt = $body['intensity'] ?? null;
            $intensity = (is_string($rawInt) || is_int($rawInt)) ? (string) $rawInt : null;
            $res = $this->profileGenerator->generate($context, $cid, force: $force, intensity: $intensity);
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

        if ($payload->npcCharacterId === null) {
            return $payload;
        }
        $enabled = (bool) $this->turnCache->get($context, $payload, 'enabled', static fn (): bool => (bool) $context->setting('enabled'));
        if (!$enabled) {
            return $payload;
        }

        $skoomaOn = (bool) $this->turnCache->get($context, $payload, 'skooma_enabled', static fn (): bool => (bool) $context->setting('skooma_enabled'));
        if ($skoomaOn && !SentimentGate::isProtectedMinorName($payload->npcName)) {
            $this->skoomaTracker->recordClock($context, $payload->gamets, persist: false);
            $state = $this->turnCache->get(
                $context,
                $payload,
                'skooma_state',
                fn (): ?array => $this->skoomaTracker->getActorState(
                    $context,
                    $payload->npcCharacterId,
                    (string) ($payload->npcName ?? ''),
                    $payload->gamets,
                ),
            );
            $this->activeTurnSkoomaState = (is_array($state) && (int) ($state['stage'] ?? 0) > 0) ? $state : null;
        }

        $activeScene = $this->turnCache->get(
            $context,
            $payload,
            'active_scene',
            fn (): ?array => $this->sceneTracker->findSceneForActor($context, $payload->npcCharacterId, (string) ($payload->npcName ?? '')),
        );
        if ($activeScene !== null) {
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
        if ($payload->npcCharacterId === null) {
            return [];
        }
        $enabled = (bool) $this->turnCache->get($context, $payload, 'enabled', static fn (): bool => (bool) $context->setting('enabled'));
        if (!$enabled) {
            return [];
        }
        $skoomaOn = (bool) $this->turnCache->get($context, $payload, 'skooma_enabled', static fn (): bool => (bool) $context->setting('skooma_enabled'));
        if (!$skoomaOn) {
            return [];
        }
        $npcName = trim((string) ($payload->npcName ?? ''));
        if (SentimentGate::isProtectedMinorName($npcName)) {
            return [];
        }

        $this->skoomaTracker->recordClock($context, $payload->gamets, persist: false);
        $state = $this->turnCache->get(
            $context,
            $payload,
            'skooma_state',
            fn (): ?array => $this->skoomaTracker->getActorState($context, $payload->npcCharacterId, $npcName, $payload->gamets, $nowUnix),
        );
        $npcStage = is_array($state) ? (int) ($state['stage'] ?? 0) : 0;
        $bargainStatus = is_array($state) ? (string) ($state['bargain_status'] ?? 'none') : 'none';
        $bargainItem = is_array($state) ? (string) ($state['bargain_item'] ?? 'skooma') : 'skooma';

        $playerState = null;
        if ((bool) $context->setting('skooma_player_awareness')) {
            $playerState = $this->skoomaTracker->getPlayerState($context, $payload->gamets, $nowUnix);
        }
        $playerActive = $playerState !== null && (int) ($playerState['stage'] ?? 0) >= 1;

        // Lazy-gate: skip loading skooma prompt template overrides when neither NPC nor player has active state.
        if ($npcStage < 1 && $bargainStatus === 'none' && !$playerActive) {
            return [];
        }

        $templates = $this->skoomaPrompts->getAll($context);
        $lines = [];

        if ($npcStage >= 1 && is_array($state)) {
            $vars = [
                'substance' => (string) ($state['substance_label'] ?? 'Skooma'),
                'hours_left' => (string) ($state['hours_left'] ?? 0),
                'item' => $bargainItem,
            ];
            $key = !empty($state['sap_collapsed'])
                ? 'skooma_sap_collapsed'
                : (($npcStage === 1 && !empty($state['sap_haze'])) ? 'skooma_sap_haze' : 'skooma_stage_' . min(3, $npcStage));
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

        if ($playerActive && $playerState !== null) {
            $lines[] = SkoomaPromptStore::render($templates['skooma_player_high'], [
                'substance' => (string) ($playerState['substance_label'] ?? 'Skooma'),
                'hours_left' => (string) ($playerState['hours_left'] ?? 0),
            ]);
            if ($npcStage >= 3) {
                $lines[] = $this->promptRegistry->get($context, 'skooma_player_high_craving');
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
        if ($payload->npcCharacterId === null) {
            return [];
        }
        $enabled = (bool) $this->turnCache->get($context, $payload, 'enabled', static fn (): bool => (bool) $context->setting('enabled'));
        if (!$enabled || !$context->setting('fertility_enabled')) {
            return [];
        }

        $now = $nowUnix > 0 ? $nowUnix : time();
        $npcName = trim((string) ($payload->npcName ?? ''));
        if ($npcName === '') {
            return [];
        }
        $playerName = 'the player';
        $window = max(60, min(21600, (int) $context->setting('fertility_event_window_seconds')));
        $cycleEnabled = (bool) $context->setting('fertility_cycle_prompts');
        $tragedyEnabled = (bool) $context->setting('fertility_tragedy_enabled');
        $familyEnabled = (bool) $context->setting('fertility_family_enabled');

        $state = $this->fertilityTracker->findActorState($context, $payload->npcCharacterId, $npcName);
        $tragedy = ($tragedyEnabled && $state === null) ? $this->fertilityTracker->recentTragedy($context) : null;
        $hasActiveTragedy = $tragedy !== null
            && ($now - (int) ($tragedy['at'] ?? 0)) <= ($window * 4)
            && trim((string) ($tragedy['summary'] ?? '')) !== '';
        $famLines = $familyEnabled
            ? $this->lineageReader->describeForNpc($context, $npcName, $playerName, $this->fertilityPrompts)
            : [];

        // Lazy-gate: skip loading fertility prompt template overrides when nothing applies to this NPC.
        if ($state === null && !$hasActiveTragedy) {
            return $famLines;
        }

        $templates = $this->fertilityPrompts->getAll($context);
        $lines = [];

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

        if ($hasActiveTragedy && $tragedy !== null) {
            $lines[] = FertilityPromptStore::render($templates['event_tragedy'], [
                'npc' => $npcName,
                'player' => $playerName,
                'cause' => trim((string) ($tragedy['summary'] ?? '')),
            ]);
        }

        foreach ($famLines as $famLine) {
            $lines[] = $famLine;
        }

        return $lines;
    }

    /**
     * Injects CBPC physics contact, Devious Devices worn-state, and Acheron defeat prompt lines.
     *
     * @return list<string>
     */
    public function physicalPromptLines(PluginContext $context, ContextSectionsPayload $payload, int $nowUnix = 0): array
    {
        if ($payload->npcCharacterId === null) {
            return [];
        }
        $enabled = (bool) $this->turnCache->get($context, $payload, 'enabled', static fn (): bool => (bool) $context->setting('enabled'));
        if (!$enabled) {
            return [];
        }
        $npcName = trim((string) ($payload->npcName ?? ''));
        if (SentimentGate::isProtectedMinorName($npcName)) {
            return [];
        }

        $tuning = $this->turnCache->get($context, $payload, 'tuning', fn (): array => $this->tuningStore->getAll($context));
        $lines = [];

        if (self::safeBool($context, 'cbpc_enabled', true)) {
            $ttl = max(5, min(300, (int) ($tuning['cbpc_ttl_seconds'] ?? ContactTracker::DEFAULT_TTL_SECONDS)));
            $contact = $this->contactTracker->findActive($context, $payload->npcCharacterId, $npcName, $ttl, $nowUnix);
            if ($contact !== null) {
                $zone = (string) ($contact['zone'] ?? 'body');
                $action = (string) ($contact['action'] ?? 'touch');
                $blockedBy = (string) ($contact['blocked_by'] ?? '');
                $vector = $this->turnCache->get(
                    $context,
                    $payload,
                    'sentiment',
                    fn (): ?array => $this->sentimentGate->vectorFor($payload->playthroughId, $payload->npcCharacterId, $payload->gamets),
                );
                $tone = ContactTracker::classifyReaction(is_array($vector) ? $vector : null, $zone, $action, $blockedBy);
                $tplKey = match ($tone) {
                    'blocked' => 'cbpc_contact_blocked',
                    'hostile' => 'cbpc_contact_hostile',
                    'affectionate' => 'cbpc_contact_affectionate',
                    'flustered' => 'cbpc_contact_flustered',
                    default => 'cbpc_contact_startled',
                };
                $lines[] = $this->promptRegistry->render($context, $tplKey, [
                    'action' => str_replace('_', ' ', $action),
                    'zone' => $zone,
                    'blocked_by' => $blockedBy,
                ]);
            }
        }

        if (self::safeBool($context, 'ddi_enabled', true)) {
            $devices = $this->turnCache->get(
                $context,
                $payload,
                'ddi_devices',
                fn (): array => $this->deviceTracker->getDevices($context, $payload->npcCharacterId, $npcName),
            );
            if (is_array($devices) && $devices !== []) {
                foreach (DeviceTracker::promptLines($devices, $context, $this->promptRegistry) as $line) {
                    $lines[] = $line;
                }
            }
        }

        if (self::safeBool($context, 'acheron_enabled', true)) {
            $ttl = max(60, min(86400, (int) ($tuning['acheron_defeat_ttl_sec'] ?? DefeatTracker::DEFAULT_TTL_SECONDS)));
            $defeat = $this->defeatTracker->findActive($context, $payload->npcCharacterId, $npcName, $ttl, $nowUnix);
            if ($defeat !== null) {
                $boundClause = !empty($defeat['auto_bound']) ? ' and bound as their captive' : '';
                $lines[] = $this->promptRegistry->render($context, 'acheron_defeated', [
                    'bound_clause' => $boundClause,
                ]);
            }
        }

        return $lines;
    }

    /**
     * Triggers follow-up reactions on first action failure, and updates arousal / undressed
     * state on successful affectionate/undressing actions.
     */
    public function onActionCompleted(PluginContext $context, ActionCompletedPayload $payload): ActionCompletedPayload
    {
        if ($payload->action === 'SkoomaFx' || $payload->action === 'SyncExcitement') {
            return $payload;
        }
        if (!$context->setting('enabled') || !$payload->firstResult || $payload->actorCharacterId === null) {
            return $payload;
        }
        if ($payload->status === 'succeeded') {
            $cid = $payload->actorCharacterId;
            $t = $this->tuningStore->getAll($context);
            $delta = match ($payload->action) {
                'Hug', 'HoldHands' => max(0, (int) ($t['arousal_gain_hug'] ?? 10)),
                'Kiss', 'StartMassage' => max(0, (int) ($t['arousal_gain_kiss'] ?? 18)),
                'RemoveClothes' => max(0, (int) ($t['arousal_gain_undress'] ?? 15)),
                default => 0,
            };
            if ($delta > 0) {
                $decay = 15.0;
                try {
                    $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
                } catch (Throwable) {
                    // default
                }
                $this->arousalTracker->addGain($context, $cid, '', $delta, 0, 0, $decay);
            }
            if ($payload->action === 'RemoveClothes') {
                $this->arousalTracker->setUndressed($context, $cid, '', true);
            } elseif ($payload->action === 'PutOnClothes') {
                $this->arousalTracker->setUndressed($context, $cid, '', false);
            }
            $this->turnCache->invalidate();
            return $payload;
        }
        if ($payload->status !== 'failed') {
            return $payload;
        }

        $detail = trim($payload->detail);
        $reasonText = $detail !== '' ? $detail : 'the action could not start right now';
        $instruction = $this->promptRegistry->render($context, 'action_failed_followup', [
            'action' => $payload->action,
            'reason' => $reasonText,
        ]);
        $maxWords = max(8, min(ActionCompletedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_failed_action', 30)));

        return $payload->followUp($instruction, maxWords: $maxWords);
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

        if ($payload->eventType === self::EVENT_NPC_INVITE) {
            if (!$context->setting('enabled') || !$this->tuningStore->getBool($context, 'enable_npc_invite_turns', true)) {
                return $payload->skip('disabled');
            }
            $partner = is_string($payload->details['partner'] ?? null) ? trim($payload->details['partner']) : 'a nearby partner';
            $inst = $this->promptRegistry->render($context, 'scene_npc_invite_turn', ['partner' => $partner]);
            $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_npc_invite', 26)));
            return $payload->speak($inst, ['length' => TurnRequestedPayload::SHORT, 'situation' => "You just approached {$partner}.", 'max_words' => $maxWords]);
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
        $profCue = $this->promptRegistry->get($context, match ($profanity) {
            'clean' => 'profanity_clean',
            'mild' => 'profanity_mild',
            'explicit' => 'profanity_explicit',
            default => 'profanity_moderate',
        });

        $parts = [];
        if ($role === 'partner') {
            if ($profile !== null && !empty($profile['is_bound']) && trim((string) ($profile['bound_owner_climax'] ?? '')) !== '') {
                $parts[] = trim((string) $profile['bound_owner_climax']);
            } else {
                $parts[] = trim((string) ($styleRec['partner_climax_prompt'] ?? '')) ?: $this->promptRegistry->get($context, 'climax_partner_fallback');
            }
            if ($profile !== null && trim((string) ($profile['speak_style_notes'] ?? '')) !== '') {
                $parts[] = 'Voice note: ' . trim((string) $profile['speak_style_notes']);
            }
        } else {
            $parts[] = trim((string) ($styleRec['climax_prompt'] ?? '')) ?: $this->promptRegistry->get($context, 'climax_self_fallback');
            if ($profile !== null && trim((string) ($profile['climax_style'] ?? '')) !== '') {
                $parts[] = 'Personal signature: ' . trim((string) $profile['climax_style']);
            }
            if ($profile !== null && !empty($profile['is_bound'])) {
                $vec = $payload->speakerCharacterId !== null
                    ? $this->sentimentGate->vectorFor($payload->playthroughId, $payload->speakerCharacterId, 0)
                    : null;
                $love = max($vec['Love'] ?? 0, $vec['Affection'] ?? 0);
                $neg = max($vec['Resentment'] ?? 0, $vec['Hate'] ?? 0, $vec['Fear'] ?? 0);
                $eagerMin = $this->tuningStore->getInt($context, 'bound_eager_min_love', 60);
                $reluctantMin = $this->tuningStore->getInt($context, 'bound_reluctant_min_neg', 50);
                $boundCue = $neg >= $reluctantMin
                    ? trim((string) ($profile['bound_climax_reluctant'] ?? ''))
                    : ($love >= $eagerMin ? trim((string) ($profile['bound_climax_eager'] ?? '')) : trim((string) ($profile['bound_climax_neutral'] ?? '')));
                if ($boundCue !== '') {
                    $parts[] = 'Dynamic: ' . $boundCue;
                }
            }
        }
        $parts[] = $profCue;
        $instruction = implode(' ', array_filter($parts, static fn (string $s): bool => $s !== ''));

        $this->sceneTracker->markOrgasmTurn($context, $payload->speakerCharacterId, $nowUnix);
        $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_orgasm', 30)));

        return $payload->speak(
            $instruction,
            [
                'length' => TurnRequestedPayload::SHORT,
                'situation' => $situation,
                'max_words' => $maxWords,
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
                $this->promptRegistry->get($context, 'fertility_turn_labor'),
                'You just went into labor and are giving birth.',
            ],
            self::EVENT_FERTILITY_BABY_STRESS => [
                $this->promptRegistry->get($context, 'fertility_turn_stress'),
                'Your baby is in danger' . ($health !== null ? " (health {$health}%)" : '') . ($cause !== '' ? " from {$cause}." : '.'),
            ],
            default => [
                $this->promptRegistry->get($context, 'fertility_turn_loss'),
                'You suffered a pregnancy or infant loss' . ($cause !== '' ? " ({$cause})." : '.'),
            ],
        };

        $this->fertilityTracker->markTurn($context, $payload->speakerCharacterId, $nowUnix);
        $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_fertility', 30)));

        return $payload->speak($instruction, [
            'length' => TurnRequestedPayload::SHORT,
            'situation' => $situation,
            'max_words' => $maxWords,
        ]);
    }

    /**
     * Fast synchronous mirror for live active_scenes state before CHIM resolves rid -> character_id.
     * All character-ID-dependent work (memory, arousal, bargains, history, startTurn, Fertility)
     * runs in onGameEventRecorded() once references are resolved.
     */
    public function onGameEventReceived(PluginContext $context, GameEventPayload $payload, int $nowUnix = 0): GameEventPayload
    {
        // In CHIM 4 context events, $event['type'] is 'context.event' while the plugin type is $event['event_type'].
        $eventType = is_string($payload->event['event_type'] ?? null)
            ? $payload->event['event_type']
            : $payload->type();
        match ($eventType) {
            self::EVENT_SCENE_STARTED => $this->sceneTracker->recordSceneStarted($context, $payload->event, $nowUnix),
            self::EVENT_SCENE_CHANGED => $this->sceneTracker->recordSceneChanged($context, $payload->event, $nowUnix),
            self::EVENT_SCENE_PULSE => $this->sceneTracker->recordScenePulse($context, $payload->event, $nowUnix),
            self::EVENT_OCUM_EVENT => $this->sceneTracker->recordOCum($context, $payload->event, $nowUnix),
            self::EVENT_SCENE_ENDED => $this->sceneTracker->recordSceneEnded($context, $payload->event),
            default => null,
        };
        $this->turnCache->invalidate();

        return $payload;
    }

    /**
     * Deferred handler for stored context events (after CHIM 4 resolves rid -> character_id + name).
     * Drives OStim lifecycle side effects, proactive turns, Fertility tracking, and physical facts.
     */
    public function onGameEventRecorded(PluginContext $context, GameEventRecordedEvent $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled')) {
            return;
        }
        $ev = [
            'type' => 'context.event',
            'event_type' => $event->eventType,
            'playthrough_id' => $event->playthroughId,
            'gamets' => $event->gamets,
            'characters_present' => $event->charactersPresent,
            'location_id' => $event->locationId,
            'payload' => $event->payload,
        ];
        match ($event->eventType) {
            self::EVENT_SCENE_STARTED => (function () use ($context, $ev, $nowUnix): void {
                $this->sceneTracker->recordSceneStarted($context, $ev, $nowUnix);
                $this->intimacyMemory->recordSceneStarted($context, $ev, $nowUnix);
                $this->bumpSceneStartArousal($context, $ev, $nowUnix);
                $this->trackBargainForSceneEvent($context, $ev, started: true, nowUnix: $nowUnix);
                $this->recordSceneHistory($context, 'scene_started', $ev, $nowUnix);
                $this->dispatchExcitementSyncForEvent($context, $ev);
                $this->maybeDispatchSceneStartTurn($context, $ev, $nowUnix);
            })(),
            self::EVENT_SCENE_CHANGED => (function () use ($context, $ev, $nowUnix): void {
                $this->sceneTracker->recordSceneChanged($context, $ev, $nowUnix);
                $this->intimacyMemory->recordSceneChanged($context, $ev, $nowUnix);
                $this->bumpSceneChangedArousal($context, $ev, $nowUnix);
                $this->recordSceneHistory($context, 'scene_changed', $ev, $nowUnix);
                $this->maybeDispatchSceneChangeTurn($context, $ev, $nowUnix);
            })(),
            self::EVENT_SCENE_PULSE => (function () use ($context, $ev, $nowUnix): void {
                $this->sceneTracker->recordScenePulse($context, $ev, $nowUnix);
                $this->onScenePulse($context, $ev, $nowUnix);
            })(),
            self::EVENT_NPC_INVITE => (function () use ($context, $ev, $nowUnix): void {
                $this->recordSceneHistory($context, 'npc_invite', $ev, $nowUnix);
            })(),
            self::EVENT_ACTOR_ORGASM => (function () use ($context, $ev, $nowUnix): void {
                $this->intimacyMemory->recordOrgasm($context, $ev, $nowUnix);
                $this->coolOrgasmArousal($context, $ev, $nowUnix);
                $this->recordSceneHistory($context, 'actor_orgasm', $ev, $nowUnix);
            })(),
            self::EVENT_OCUM_EVENT => (function () use ($context, $ev, $nowUnix): void {
                $this->sceneTracker->recordOCum($context, $ev, $nowUnix);
                $this->intimacyMemory->recordOCum($context, $ev, $nowUnix);
                $this->recordSceneHistory($context, 'ocum_event', $ev, $nowUnix);
            })(),
            self::EVENT_SCENE_ENDED => (function () use ($context, $ev, $nowUnix): void {
                $evPayload = is_array($ev['payload'] ?? null) ? $ev['payload'] : [];
                $tid = (int) ($evPayload['thread_id'] ?? 0);
                if ($this->sceneTracker->shouldSkipDuplicateSceneEnd($context, $tid, $nowUnix)) {
                    return;
                }
                $this->sceneTracker->markSceneEndedAt($context, $tid, $nowUnix);
                $sid = (string) ($evPayload['scene_id'] ?? '');
                $names = SceneStateTracker::parseCsvOrArray($evPayload['participants'] ?? null);
                $desc = $sid !== '' ? $this->sceneCatalog->describeForPrompt($context, $sid, $names) : ['summary' => ''];
                $summary = (string) ($desc['summary'] ?? '');
                $this->intimacyMemory->recordSceneEnded($context, $ev, $summary, $nowUnix);
                $this->settleWorkersForSceneEnd($context, $ev, $nowUnix);
                $this->recordSceneHistory($context, 'scene_ended', $ev, $nowUnix, $summary);
                $this->sceneTracker->recordSceneEnded($context, $ev);
                $bargainFiredIds = $this->trackBargainForSceneEvent($context, $ev, started: false, nowUnix: $nowUnix);
                $this->maybeDispatchPillowTalkTurn($context, $ev, $summary, $bargainFiredIds, $nowUnix);
            })(),
            self::EVENT_FERTILITY_STATUS => $this->fertilityTracker->recordStatus($context, $ev, $nowUnix),
            self::EVENT_FERTILITY_CONCEPTION => $this->fertilityTracker->recordConception($context, $ev, $nowUnix),
            self::EVENT_FERTILITY_LABOR => $this->fertilityTracker->recordLabor($context, $ev, $nowUnix),
            self::EVENT_FERTILITY_BABY_STRESS => $this->fertilityTracker->recordBabyStress($context, $ev, $nowUnix),
            self::EVENT_FERTILITY_BABY_LOSS => $this->fertilityTracker->recordBabyLoss($context, $ev, $nowUnix),
            self::EVENT_FERTILITY_TRAGEDY => $this->fertilityTracker->recordTragedy($context, $ev, $nowUnix),
            self::EVENT_CBPC_CONTACT => $this->handleCbpcContactEvent($context, $ev, $nowUnix),
            self::EVENT_DDI_DEVICES => $this->handleDdiDevicesEvent($context, $ev, $nowUnix),
            self::EVENT_ACHERON_DEFEAT => $this->handleAcheronDefeatEvent($context, $ev, $nowUnix),
            'npc.action', 'player.action' => $this->handleSubstanceContextEvent(
                $context,
                $event->eventType,
                $event->payload,
                $event->charactersPresent,
                $event->gamets,
                $nowUnix,
                (string) ($event->playthroughId ?? ''),
            ),
            default => null,
        };
        $this->turnCache->invalidate();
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
            $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_skooma_bark', 28)));
            $context->game()->startTurn($characterId, $instruction, [
                'length' => GameService::SHORT,
                'max_words' => $maxWords,
            ]);
            $this->skoomaTracker->markBark($context, $characterId, $nowUnix);
            return true;
        } catch (Throwable $e) {
            $this->logStartTurnFailure($context, 'skooma_bark', $characterId, $e);
            return false;
        }
    }

    /**
     * Updates bargain state on OStim scene start/end and triggers immediate owed demand bark.
     *
     * @param array<string, mixed> $event
     * @return list<int> Character IDs that received an owed demand bark (so pillow talk skips duplicates).
     */
    private function trackBargainForSceneEvent(PluginContext $context, array $event, bool $started, int $nowUnix = 0): array
    {
        if (!$context->setting('enabled') || !$context->setting('skooma_enabled')) {
            return [];
        }
        $firedIds = [];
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
                    $sent = $this->dispatchCravingBark(
                        $context,
                        $cid,
                        $this->promptRegistry->get($context, 'skooma_owed_bark'),
                        $nowUnix,
                        bypassCooldown: true,
                    );
                    if ($sent) {
                        $firedIds[] = $cid;
                    }
                    $this->dispatchSkoomaFx($context, $cid, SkoomaTracker::pickStageIdle(3, false, false, $nowUnix), 0.0, false);
                }
            }
        }
        return $firedIds;
    }

    /**
     * Registers REST routes for live arousal & worker ledger inspection / test actions.
     */
    private function registerArousalAndWorkerRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'arousal/state/{character_id}', function (PluginRoute $route) use ($context): ApiResponse {
            $cid = (int) ($route->params['character_id'] ?? 0);
            if ($cid <= 0) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid character_id']);
            }
            $decay = 15.0;
            try {
                $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
            } catch (Throwable) {
                // default
            }
            return new ApiResponse(200, ['ok' => true, 'arousal' => $this->arousalTracker->getState($context, $cid, '', 0, $decay)]);
        });

        $registrar->route('POST', 'arousal/action', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid JSON']);
            }
            $cid = (int) ($body['character_id'] ?? 0);
            $name = trim((string) ($body['name'] ?? ''));
            $op = strtolower(trim((string) ($body['op'] ?? 'set')));
            if ($cid <= 0 && $name === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Missing character_id or name']);
            }
            $level = $op === 'reset' ? 0 : (int) ($body['level'] ?? 0);
            $state = $this->arousalTracker->setLevel($context, $cid, $name, $level);
            return new ApiResponse(200, ['ok' => true, 'arousal' => $state]);
        });

        $registrar->route('GET', 'worker/state/{character_id}', function (PluginRoute $route) use ($context): ApiResponse {
            $cid = (int) ($route->params['character_id'] ?? 0);
            if ($cid <= 0) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid character_id']);
            }
            $profile = $this->profileStore->get($context, $cid) ?? [];
            $ws = $this->workerLedger->getState($context, $cid, '', $profile, null);
            return new ApiResponse(200, ['ok' => true, 'worker_ledger' => $ws]);
        });

        $registrar->route('POST', 'worker/action', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid JSON']);
            }
            $cid = (int) ($body['character_id'] ?? 0);
            $name = trim((string) ($body['name'] ?? ''));
            $op = strtolower(trim((string) ($body['op'] ?? 'reset')));
            if ($cid <= 0 && $name === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Missing character_id or name']);
            }
            $profile = $cid > 0 ? ($this->profileStore->get($context, $cid) ?? []) : [];
            $window = 900;
            try {
                $window = max(120, min(3600, (int) $context->setting('worker_paid_window_seconds')));
            } catch (Throwable) {
                // default
            }
            if ($op === 'waive') {
                $this->workerLedger->grantWaiver($context, $cid, $name, $window);
            } elseif ($op === 'pay_full') {
                $price = max(1, (int) ($profile['worker_price_gold'] ?? 150));
                $this->workerLedger->recordGoldReceived($context, $cid, $name, $price, $profile, null, false, $window);
            } else {
                $this->workerLedger->resetActor($context, $cid, $name);
            }
            return new ApiResponse(200, ['ok' => true, 'worker_ledger' => $this->workerLedger->getState($context, $cid, $name, $profile, null, false, $window)]);
        });
    }

    /**
     * Registers REST routes for editable prompts and portable customization preset export/import.
     */
    private function registerPromptRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'prompts', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'categories' => PromptRegistry::categories(),
                'items' => $this->promptRegistry->listForUi($context),
                'fertility_prompts' => $this->fertilityPrompts->getAll($context),
                'skooma_prompts' => $this->skoomaPrompts->getAll($context),
            ]);
        });

        $registrar->route('POST', 'prompts', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid JSON']);
            }
            $updates = is_array($body['updates'] ?? null) ? $body['updates'] : $body;
            $overrides = $this->promptRegistry->saveOverrides($context, $updates);
            return new ApiResponse(200, [
                'ok' => true,
                'overrides' => $overrides,
                'items' => $this->promptRegistry->listForUi($context),
            ]);
        });

        $registrar->route('DELETE', 'prompts/{key}', function (PluginRoute $route) use ($context): ApiResponse {
            $key = trim((string) ($route->params['key'] ?? ''));
            if ($key === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Missing key']);
            }
            $this->promptRegistry->resetKey($context, $key);
            return new ApiResponse(200, ['ok' => true, 'key' => $key]);
        });

        $registrar->route('GET', 'customizations/export', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'version' => '1.1.0',
                'exported_at' => gmdate('c'),
                'prompt_overrides' => $this->promptRegistry->getOverrides($context),
                'tuning_overrides' => $this->tuningStore->getOverrides($context),
                'fertility_prompts' => $this->fertilityPrompts->getAll($context),
                'skooma_prompts' => $this->skoomaPrompts->getAll($context),
                'skooma_match_terms' => $this->skoomaPrompts->getMatchTerms($context),
                'speak_styles' => array_values($this->styleStore->all($context)),
                'tag_banks' => $this->profileStore->getTagBanks($context),
            ]);
        });

        $registrar->route('POST', 'customizations/import', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid JSON']);
            }
            $counts = ['prompts' => 0, 'tuning' => 0, 'fertility' => 0, 'skooma' => 0, 'styles' => 0, 'tag_banks' => 0];
            if (is_array($body['prompt_overrides'] ?? null)) {
                $res = $this->promptRegistry->saveOverrides($context, $body['prompt_overrides']);
                $counts['prompts'] = count($res);
            }
            if (is_array($body['tuning_overrides'] ?? null)) {
                $res = $this->tuningStore->saveOverrides($context, $body['tuning_overrides']);
                $counts['tuning'] = count($res);
            }
            if (is_array($body['fertility_prompts'] ?? null)) {
                $this->fertilityPrompts->save($context, $body['fertility_prompts']);
                $counts['fertility'] = count($body['fertility_prompts']);
            }
            if (is_array($body['skooma_prompts'] ?? null)) {
                $this->skoomaPrompts->save($context, $body['skooma_prompts']);
                $counts['skooma'] = count($body['skooma_prompts']);
            }
            if (is_array($body['skooma_match_terms'] ?? null)) {
                $this->skoomaPrompts->saveMatchTerms($context, $body['skooma_match_terms']);
            }
            if (is_array($body['speak_styles'] ?? null)) {
                foreach ($body['speak_styles'] as $style) {
                    if (is_array($style) && !empty($style['id'])) {
                        $this->styleStore->saveStyle($context, $style);
                        $counts['styles']++;
                    }
                }
            }
            if (is_array($body['tag_banks'] ?? null)) {
                $this->profileStore->saveTagBanks($context, $body['tag_banks']);
                $counts['tag_banks'] = 1;
            }
            return new ApiResponse(200, ['ok' => true, 'imported' => $counts]);
        });
    }

    /**
     * Registers REST routes for typed gate/rule/injection tuning and live simulation.
     */
    private function registerTuningRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'tuning', function () use ($context): ApiResponse {
            return new ApiResponse(200, [
                'ok' => true,
                'categories' => TuningStore::categories(),
                'items' => $this->tuningStore->listForUi($context),
                'overrides' => $this->tuningStore->getOverrides($context),
            ]);
        });

        $registrar->route('POST', 'tuning', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json();
            if ($body === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Invalid JSON']);
            }
            $updates = is_array($body['updates'] ?? null) ? $body['updates'] : $body;
            $overrides = $this->tuningStore->saveOverrides($context, $updates);
            return new ApiResponse(200, [
                'ok' => true,
                'overrides' => $overrides,
                'items' => $this->tuningStore->listForUi($context),
            ]);
        });

        $registrar->route('DELETE', 'tuning/{key}', function (PluginRoute $route) use ($context): ApiResponse {
            $key = trim((string) ($route->parameters['key'] ?? ''));
            if ($key === '') {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Missing key']);
            }
            $this->tuningStore->resetKey($context, $key);
            return new ApiResponse(200, ['ok' => true, 'key' => $key]);
        });

        $registrar->route('POST', 'gate/simulate', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json() ?? [];
            $tuning = $this->tuningStore->getAll($context);
            $thresholds = \SharmatOStim\Actions\SharmatAction::readThresholds($context);
            $vector = is_array($body['vector'] ?? null) ? $body['vector'] : [
                'Love' => 0, 'Affection' => 0, 'Desire' => 0, 'Trust' => 0,
                'Distrust' => 0, 'Resentment' => 0, 'Fear' => 0, 'Hate' => 0, 'Contempt' => 0,
            ];
            $profile = is_array($body['profile'] ?? null) ? $body['profile'] : [];
            $inScene = !empty($body['in_scene']);
            $arousal = max(0, min(100, (int) ($body['arousal'] ?? 0)));
            $witnessCount = max(0, (int) ($body['witnesses'] ?? 0));
            $skoomaStage = max(0, min(3, (int) ($body['skooma_stage'] ?? 0)));
            $bargainBlocked = !empty($body['bargain_blocked']);
            $workerPaid = !empty($body['worker_paid']);
            $actorName = is_string($body['actor_name'] ?? null) ? $body['actor_name'] : 'Test NPC';

            $results = [];
            foreach (ActionCatalog::metadataForSimulator() as $meta) {
                $name = $meta['name'];
                $cat = $meta['category'];
                if ($meta['in_scene_only'] && !$inScene) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only available during an active OStim scene.'];
                    continue;
                }
                if ($meta['out_of_scene_only'] && $inScene) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Hidden while already inside an active OStim scene.'];
                    continue;
                }
                if ($meta['is_direction'] && !(bool) $context->setting('allow_in_scene_direction')) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'In-scene direction setting is disabled.'];
                    continue;
                }
                if ($name === 'GiveFreeService') {
                    if (empty($profile['is_worker'])) {
                        $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only offered to adult worker NPCs.'];
                        continue;
                    }
                    if ($workerPaid) {
                        $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Session is already paid or waived.'];
                        continue;
                    }
                    $warmth = max((int) ($vector['Affection'] ?? 0), (int) ($vector['Love'] ?? 0));
                    $waiveMin = (int) ($tuning['worker_waive_min_warmth'] ?? 65);
                    $ok = !empty($tuning['enable_action_GiveFreeService']) && ($warmth >= $waiveMin || !empty($thresholds['open_mode']));
                    $results[] = [
                        'action' => $name, 'category' => $cat, 'allowed' => $ok,
                        'reason' => empty($tuning['enable_action_GiveFreeService'])
                            ? 'Action disabled in Gates & Rules.'
                            : ($ok ? "Meets waiver warmth ({$warmth} >= {$waiveMin})." : "Needs Love/Affection >= {$waiveMin} (current {$warmth})."),
                    ];
                    continue;
                }
                if ($name === 'QuitProstitution') {
                    if (empty($profile['is_worker'])) {
                        $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only offered to adult worker NPCs.'];
                        continue;
                    }
                    $love = (int) ($vector['Love'] ?? 0);
                    $aff = (int) ($vector['Affection'] ?? 0);
                    $quitLove = (int) ($tuning['worker_quit_min_love'] ?? 80);
                    $quitAff = (int) ($tuning['worker_quit_min_affection'] ?? 75);
                    $ok = !empty($tuning['enable_action_QuitProstitution']) && $love >= $quitLove && $aff >= $quitAff;
                    $results[] = [
                        'action' => $name, 'category' => $cat, 'allowed' => $ok,
                        'reason' => empty($tuning['enable_action_QuitProstitution'])
                            ? 'Action disabled in Gates & Rules.'
                            : ($ok ? "Meets quit thresholds (Love {$love} >= {$quitLove}, Affection {$aff} >= {$quitAff})." : "Needs Love >= {$quitLove} and Affection >= {$quitAff}."),
                    ];
                    continue;
                }
                $exp = SentimentGate::explain(
                    $cat, $actorName, $vector, $thresholds, $profile, $name,
                    $skoomaStage, $bargainBlocked, $arousal, $witnessCount, !$workerPaid, $tuning,
                );
                $results[] = [
                    'action' => $name,
                    'category' => $cat,
                    'allowed' => $exp['allowed'],
                    'reason' => $exp['reason'],
                    'effective' => $exp['effective'],
                ];
            }
            return new ApiResponse(200, ['ok' => true, 'results' => $results]);
        });
    }

    /**
     * Registers searchable HistoryLog routes (v1.0.0).
     */
    private function registerHistoryRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'history', function (PluginRoute $route) use ($context): ApiResponse {
            $q = (string) ($route->query['q'] ?? '');
            $kind = (string) ($route->query['kind'] ?? '');
            $actor = (string) ($route->query['actor'] ?? '');
            $page = max(1, (int) ($route->query['page'] ?? 1));
            $perPage = max(1, min(100, (int) ($route->query['per_page'] ?? 40)));
            return new ApiResponse(200, ['ok' => true] + $this->historyLog->search($context, $q, $kind, $actor, $page, $perPage) + ['stats' => $this->historyLog->stats($context)]);
        });

        $registrar->route('DELETE', 'history', function () use ($context): ApiResponse {
            $this->historyLog->clearAll($context);
            return new ApiResponse(200, ['ok' => true, 'cleared' => true]);
        });
    }

    /**
     * Registers REST routes for physical integrations (CBPC/DDI/Acheron) and native background workers.
     */
    private function registerPhysicalAndWorkerRoutes(PluginRegistrar $registrar, PluginContext $context): void
    {
        $registrar->route('GET', 'physical/state', function () use ($context): ApiResponse {
            $tuning = $this->tuningStore->getAll($context);
            return new ApiResponse(200, [
                'ok' => true,
                'contacts' => $this->contactTracker->allActive($context, (int) ($tuning['cbpc_ttl_seconds'] ?? ContactTracker::DEFAULT_TTL_SECONDS)),
                'devices' => $this->deviceTracker->allActors($context),
                'defeats' => $this->defeatTracker->allActive($context, (int) ($tuning['acheron_defeat_ttl_sec'] ?? DefeatTracker::DEFAULT_TTL_SECONDS)),
            ]);
        });

        $registrar->route('POST', 'physical/clear', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json() ?? [];
            $target = strtolower(trim((string) ($body['target'] ?? 'all')));
            if ($target === 'contacts' || $target === 'all') {
                $this->contactTracker->clearAll($context);
            }
            if ($target === 'devices' || $target === 'all') {
                $this->deviceTracker->clearAll($context);
            }
            if ($target === 'defeats' || $target === 'all') {
                $this->defeatTracker->clearAll($context);
            }
            return new ApiResponse(200, ['ok' => true, 'cleared' => $target]);
        });

        $registrar->route('GET', 'workers/status', function () use ($context): ApiResponse {
            $pWorker = $this->profileWorker ?? new ProfileBackfillWorker($context, $this->profileStore, $this->profileGenerator, $this->cache);
            $sWorker = $this->sceneDescWorker ?? new SceneDescriptionWorker($context, $this->sceneCatalog, $this->sceneDescGenerator);
            return new ApiResponse(200, [
                'ok' => true,
                'workers' => [
                    [
                        'name' => $pWorker->name(),
                        'description' => $pWorker->description(),
                        'enabled' => self::safeBool($context, 'background_auto_profiling', false),
                        'pending_units' => $pWorker->pendingUnits(),
                    ],
                    [
                        'name' => $sWorker->name(),
                        'description' => $sWorker->description(),
                        'enabled' => self::safeBool($context, 'background_scene_descriptions', false),
                        'pending_units' => $sWorker->pendingUnits(),
                    ],
                ],
                'scene_stats' => $this->sceneCatalog->stats($context),
            ]);
        });

        $registrar->route('POST', 'workers/wake', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json() ?? [];
            $name = trim((string) ($body['name'] ?? ''));
            if (!in_array($name, [ProfileBackfillWorker::NAME, SceneDescriptionWorker::NAME], true)) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Unknown worker name.']);
            }
            $woke = $context->wakeWorker($name);
            return new ApiResponse(200, ['ok' => true, 'worker' => $name, 'woken' => $woke]);
        });

        $registrar->route('POST', 'workers/run', function (PluginRoute $route) use ($context): ApiResponse {
            $body = $route->json() ?? [];
            $name = trim((string) ($body['name'] ?? ''));
            $maxUnits = max(1, min(10, (int) ($body['max_units'] ?? 3)));
            $limits = new WorkerLimits($maxUnits, 30, null);
            $t0 = hrtime(true);
            $worker = match ($name) {
                ProfileBackfillWorker::NAME => $this->profileWorker ?? new ProfileBackfillWorker($context, $this->profileStore, $this->profileGenerator, $this->cache),
                SceneDescriptionWorker::NAME => $this->sceneDescWorker ?? new SceneDescriptionWorker($context, $this->sceneCatalog, $this->sceneDescGenerator),
                default => null,
            };
            if ($worker === null) {
                return new ApiResponse(400, ['ok' => false, 'error' => 'Unknown worker name.']);
            }
            $report = $worker->run($limits);
            $durationMs = (int) round((hrtime(true) - $t0) / 1e6);
            return new ApiResponse(200, ['ok' => true, 'report' => $report->toArray($durationMs)]);
        });
    }

    /**
     * @param array<string, mixed> $ev
     */
    private function handleCbpcContactEvent(PluginContext $context, array $ev, int $nowUnix = 0): void
    {
        if (!self::safeBool($context, 'cbpc_enabled', true)) {
            return;
        }
        $entries = $this->nonPlayerEntries($ev);
        if ($entries === []) {
            return;
        }
        [$cid, $name] = $entries[0];
        $payload = is_array($ev['payload'] ?? null) ? $ev['payload'] : [];
        $tuning = $this->tuningStore->getAll($context);
        $minSpeed = 1.8;
        try {
            $minSpeed = max(0.5, (float) $context->setting('cbpc_spank_min_speed'));
        } catch (Throwable) {
            // default
        }
        $ttl = max(5, min(300, (int) ($tuning['cbpc_ttl_seconds'] ?? ContactTracker::DEFAULT_TTL_SECONDS)));
        $entry = $this->contactTracker->record($context, $cid, $name, $payload, $minSpeed, $ttl, $nowUnix);
        if ($entry === null) {
            return;
        }

        $gamets = (int) ($ev['gamets'] ?? 0);
        if (!empty($entry['sensitive']) && self::safeBool($context, 'enable_arousal_warmup', true)) {
            $gain = max(0, (int) ($tuning['cbpc_arousal_gain_sensitive'] ?? 6));
            if ($gain > 0) {
                $decay = 15.0;
                try {
                    $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
                } catch (Throwable) {
                    // default
                }
                $this->arousalTracker->addGain($context, $cid, $name, $gain, $gamets, $nowUnix, $decay, 'cbpc', 10);
            }
        }

        $this->historyLog->record($context, [
            'kind' => 'cbpc_contact',
            'gamets' => $gamets,
            'actors' => [$name],
            'summary' => sprintf('CBPC %s on %s%s', (string) $entry['action'], (string) $entry['zone'], $entry['blocked_by'] !== '' ? " (blocked by {$entry['blocked_by']})" : ''),
        ], $nowUnix);

        if (self::safeBool($context, 'cbpc_reaction_turns', true) && $cid > 0 && !$this->sceneTracker->isActorInScene($context, $cid, $name)) {
            $cooldown = max(5, min(300, (int) ($tuning['cbpc_reaction_cooldown_sec'] ?? 15)));
            if ($this->contactTracker->canTriggerReactionTurn($context, $cid, $cooldown, $nowUnix)) {
                $vector = $this->sentimentGate->vectorFor((string) ($ev['playthrough_id'] ?? ''), $cid, $gamets);
                $tone = ContactTracker::classifyReaction($vector, (string) $entry['zone'], (string) $entry['action'], (string) $entry['blocked_by']);
                $inst = $this->promptRegistry->render($context, 'cbpc_reaction_turn', [
                    'action' => str_replace('_', ' ', (string) $entry['action']),
                    'zone' => (string) $entry['zone'],
                    'tone' => $tone,
                ]);
                try {
                    $context->game()->startTurn($cid, $inst, [
                        'length' => GameService::SHORT,
                        'max_words' => 22,
                    ]);
                    $this->contactTracker->markReactionTurn($context, $cid, $nowUnix);
                } catch (Throwable $e) {
                    $this->logStartTurnFailure($context, 'cbpc_contact', $cid, $e);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $ev
     */
    private function handleDdiDevicesEvent(PluginContext $context, array $ev, int $nowUnix = 0): void
    {
        if (!self::safeBool($context, 'ddi_enabled', true)) {
            return;
        }
        $entries = $this->nonPlayerEntries($ev);
        if ($entries === []) {
            return;
        }
        [$cid, $name] = $entries[0];
        $payload = is_array($ev['payload'] ?? null) ? $ev['payload'] : [];
        $devices = $this->deviceTracker->record($context, $cid, $name, $payload['devices'] ?? '', $nowUnix);
        $this->historyLog->record($context, [
            'kind' => 'ddi_devices',
            'gamets' => (int) ($ev['gamets'] ?? 0),
            'actors' => [$name],
            'summary' => sprintf(
                'DDI %s: %s (worn: %s)',
                (string) ($payload['event_kind'] ?? 'updated'),
                (string) ($payload['device_name'] ?? 'device'),
                $devices !== [] ? implode(', ', $devices) : 'none',
            ),
        ], $nowUnix);
    }

    /**
     * @param array<string, mixed> $ev
     */
    private function handleAcheronDefeatEvent(PluginContext $context, array $ev, int $nowUnix = 0): void
    {
        if (!self::safeBool($context, 'acheron_enabled', true)) {
            return;
        }
        $entries = $this->nonPlayerEntries($ev);
        if ($entries === []) {
            return;
        }
        [$cid, $name] = $entries[0];
        $payload = is_array($ev['payload'] ?? null) ? $ev['payload'] : [];
        $autoBind = self::safeBool($context, 'acheron_auto_bind', false) || !empty($payload['auto_bound']);
        $rec = $this->defeatTracker->record($context, $cid, $name, $autoBind, $nowUnix);
        if ($rec === null) {
            return;
        }
        if ($autoBind && $cid > 0) {
            $prof = $this->profileStore->get($context, $cid) ?? IntimacyProfileStore::defaults();
            if (empty($prof['is_bound'])) {
                $prof['is_bound'] = true;
                $this->profileStore->save($context, $cid, $prof, forceOverwriteUser: false, nowUnix: $nowUnix);
            }
        }
        $this->historyLog->record($context, [
            'kind' => 'acheron_defeat',
            'gamets' => (int) ($ev['gamets'] ?? 0),
            'actors' => [$name],
            'summary' => 'Acheron defeat recorded' . ($autoBind ? ' (auto-bound).' : '.'),
        ], $nowUnix);
    }

    private static function safeBool(PluginContext $context, string $key, bool $default): bool
    {
        try {
            return (bool) $context->setting($key);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function recordSceneHistory(PluginContext $context, string $kind, array $event, int $nowUnix = 0, string $summaryOverride = ''): void
    {
        $evPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $actors = [];
        foreach (is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [] as $entry) {
            if (is_array($entry) && !empty($entry['name'])) {
                $actors[] = (string) $entry['name'];
            }
        }
        if ($actors === []) {
            $actors = SceneStateTracker::parseCsvOrArray($evPayload['participants'] ?? null);
        }
        $summary = $summaryOverride !== '' ? $summaryOverride : (string) ($evPayload['text'] ?? '');
        $this->historyLog->record($context, [
            'kind' => $kind,
            'gamets' => (int) ($event['gamets'] ?? 0),
            'scene_id' => (string) ($evPayload['scene_id'] ?? ''),
            'scene_name' => (string) ($evPayload['scene_name'] ?? ''),
            'actors' => $actors,
            'summary' => $summary,
            'thread_id' => (int) ($evPayload['thread_id'] ?? 0),
            'npc_only' => !empty($evPayload['npc_only']),
            'excitement_avg' => (int) ($evPayload['excitement_avg'] ?? 0),
        ], $nowUnix);
    }

    /**
     * Pushes current ArousalTracker level to OStim/OSLA via internal SyncExcitement action.
     *
     * @param array<string, mixed> $event
     */
    private function dispatchExcitementSyncForEvent(PluginContext $context, array $event): void
    {
        if (!$context->setting('enabled') || !$this->tuningStore->getBool($context, 'enable_excitement_sync', true)) {
            return;
        }
        $gamets = (int) ($event['gamets'] ?? 0);
        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            if ($cid <= 0) {
                continue;
            }
            $st = $this->arousalTracker->getState($context, $cid, $nm, $gamets);
            $level = max(0, min(100, (int) ($st['arousal'] ?? 0)));
            try {
                $context->game()->runAction($cid, 'SyncExcitement', null, 1.0, [
                    'arousal' => (float) $level,
                    'multiplier' => 1.0,
                ]);
            } catch (Throwable) {
                // Silent when game not connected.
            }
        }
    }

    /**
     * Handles periodic scene_pulse ticks: syncs live excitement into ArousalTracker and
     * optionally fires a timed, excitement-scaled mid-scene reaction beat.
     *
     * @param array<string, mixed> $event
     */
    private function onScenePulse(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled')) {
            return;
        }
        $evPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $excAvg = isset($evPayload['excitement_avg']) ? max(0, min(100, (int) $evPayload['excitement_avg'])) : 0;
        $gamets = (int) ($event['gamets'] ?? 0);

        if ($this->tuningStore->getBool($context, 'enable_excitement_sync', true) && $excAvg > 0) {
            foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
                $this->arousalTracker->syncFromExcitement($context, $cid, $nm, $excAvg, $gamets, $nowUnix);
            }
        }

        if (!$this->tuningStore->getBool($context, 'enable_mid_scene_beats', true)) {
            return;
        }
        $cooldown = max(15, min(180, $this->tuningStore->getInt($context, 'mid_scene_beat_cooldown_sec', 35)));
        $mouthBusy = SceneStateTracker::extractLowerList($evPayload['mouth_busy_names'] ?? []);
        $sceneLabel = trim((string) ($evPayload['scene_name'] ?? 'the scene'));
        $promptKey = $excAvg >= 75 ? 'scene_mid_beat_high' : ($excAvg >= 40 ? 'scene_mid_beat_mid' : 'scene_mid_beat_low');
        $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_mid_scene', 18)));

        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            if ($cid <= 0) {
                continue;
            }
            if ($nm !== '' && in_array(strtolower($nm), $mouthBusy, true)) {
                continue;
            }
            if (!$this->sceneTracker->canTriggerMidSceneBeat($context, $cid, $cooldown, $nowUnix)) {
                continue;
            }
            $inst = $this->promptRegistry->render($context, $promptKey, [
                'scene' => $sceneLabel,
                'excitement' => $excAvg,
            ]);
            try {
                $context->game()->startTurn($cid, $inst, [
                    'length' => GameService::SHORT,
                    'max_words' => $maxWords,
                ]);
                $this->sceneTracker->markMidSceneBeat($context, $cid, $nowUnix);
                return;
            } catch (Throwable $e) {
                $this->logStartTurnFailure($context, 'scene_pulse', $cid, $e);
                return;
            }
        }
    }

    /**
     * Fires a proactive opener line (or explicit AcceptSex/RefuseSex consent prompt for
     * player-hotkey-started scenes) when an OStim scene begins.
     *
     * @param array<string, mixed> $event
     */
    private function maybeDispatchSceneStartTurn(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled')) {
            return;
        }
        $evPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $hotkey = !empty($evPayload['hotkey_started']);
        $wantConsent = $hotkey && $this->tuningStore->getBool($context, 'require_hotkey_consent', false);
        $wantOpener = $this->tuningStore->getBool($context, 'enable_scene_start_turns', true);
        if (!$wantConsent && !$wantOpener) {
            return;
        }
        $mouthBusy = SceneStateTracker::extractLowerList($evPayload['mouth_busy_names'] ?? []);
        $sceneLabel = trim((string) ($evPayload['scene_name'] ?? 'an intimate scene'));
        $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_scene_start', 24)));

        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            if ($cid <= 0) {
                continue;
            }
            if ($nm !== '' && in_array(strtolower($nm), $mouthBusy, true)) {
                continue;
            }
            $key = $wantConsent ? 'scene_hotkey_consent_turn' : 'scene_start_turn';
            $inst = $this->promptRegistry->render($context, $key, ['scene' => $sceneLabel]);
            try {
                $context->game()->startTurn($cid, $inst, [
                    'length' => GameService::SHORT,
                    'max_words' => $maxWords,
                ]);
                $this->sceneTracker->markMidSceneBeat($context, $cid, $nowUnix);
                $this->sceneTracker->markSceneTurn($context, $cid, $nowUnix);
                return;
            } catch (Throwable $e) {
                $this->logStartTurnFailure($context, 'scene_started', $cid, $e);
                return;
            }
        }
    }

    /**
     * Raises non-player scene participants to at least the configured arousal floor when a scene starts.
     *
     * @param array<string, mixed> $event
     */
    private function bumpSceneStartArousal(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $gamets = (int) ($event['gamets'] ?? 0);
        $floor = max(0, min(100, $this->tuningStore->getInt($context, 'arousal_scene_start_floor', 60)));
        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            $this->arousalTracker->recordSceneReset($context, $cid, $nm, $floor, $gamets, $nowUnix, floorOnly: true);
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function bumpSceneChangedArousal(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $gamets = (int) ($event['gamets'] ?? 0);
        $gain = max(0, $this->tuningStore->getInt($context, 'arousal_gain_scene_change', 8));
        if ($gain <= 0) {
            return;
        }
        $decay = 15.0;
        try {
            $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
        } catch (Throwable) {
            // default
        }
        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            $this->arousalTracker->addGain($context, $cid, $nm, $gain, $gamets, $nowUnix, $decay);
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function coolOrgasmArousal(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $gamets = (int) ($event['gamets'] ?? 0);
        $resetLevel = max(0, min(100, $this->tuningStore->getInt($context, 'arousal_orgasm_reset', 15)));
        $chars = is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [];
        foreach ($chars as $entry) {
            if (!is_array($entry) || !empty($entry['player'])) {
                continue;
            }
            $role = strtolower((string) ($entry['role'] ?? ''));
            if ($role !== '' && $role !== 'actor') {
                continue;
            }
            $cid = (int) ($entry['character_id'] ?? 0);
            $nm = trim((string) ($entry['name'] ?? ''));
            if (!SentimentGate::isProtectedMinorName($nm) && ($cid > 0 || $nm !== '')) {
                $this->arousalTracker->recordSceneReset($context, $cid, $nm, $resetLevel, $gamets, $nowUnix, floorOnly: false);
            }
        }
    }

    /**
     * Fires a rate-limited, short reaction turn on OStim position changes (skips mouth_busy actors).
     *
     * @param array<string, mixed> $event
     */
    private function maybeDispatchSceneChangeTurn(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        if (!$context->setting('enabled')) {
            return;
        }
        try {
            if (!(bool) $context->setting('enable_scene_change_turns')) {
                return;
            }
        } catch (Throwable) {
            return;
        }
        $cooldown = 25;
        try {
            $cooldown = max(5, min(180, (int) $context->setting('scene_change_turn_cooldown_seconds')));
        } catch (Throwable) {
            // default
        }

        $evPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $sid = trim((string) ($evPayload['scene_id'] ?? ''));
        $sname = trim((string) ($evPayload['scene_name'] ?? $sid));
        $tags = trim((string) ($evPayload['tags'] ?? ''));
        $participants = SceneStateTracker::parseCsvOrArray($evPayload['participants'] ?? null);
        $mouthBusy = SceneStateTracker::extractLowerList($evPayload['mouth_busy_names'] ?? []);

        $desc = $sid !== '' ? $this->sceneCatalog->describeForPrompt($context, $sid, $participants, $sname, $tags) : ['summary' => ''];
        $sceneDesc = trim((string) ($desc['summary'] ?? '')) !== '' ? trim((string) ($desc['summary'] ?? '')) : $sname;

        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            if ($cid <= 0) {
                continue;
            }
            if ($nm !== '' && in_array(strtolower($nm), $mouthBusy, true)) {
                continue;
            }
            if (!$this->sceneTracker->canTriggerSceneTurn($context, $cid, $cooldown, $nowUnix)) {
                continue;
            }
            $profile = $this->profileStore->get($context, $cid);
            $styleKey = $profile !== null ? (string) ($profile['speak_style'] ?? 'passionate') : 'passionate';
            $styleRec = $this->styleStore->get($context, $styleKey);
            $profanity = $profile !== null ? (string) ($profile['profanity_level'] ?? 'moderate') : 'moderate';
            $parts = [
                $this->promptRegistry->render($context, 'scene_change_turn', ['scene' => $sceneDesc]),
            ];
            if ($styleRec !== null && trim((string) ($styleRec['scene_prompt'] ?? '')) !== '') {
                $parts[] = 'Voice: ' . trim((string) $styleRec['scene_prompt']);
            }
            $parts[] = "Profanity level: {$profanity}.";
            try {
                $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_scene_change', 24)));
                $context->game()->startTurn($cid, implode(' ', $parts), [
                    'length' => GameService::SHORT,
                    'max_words' => $maxWords,
                ]);
                $this->sceneTracker->markSceneTurn($context, $cid, $nowUnix);
                return; // One speaker per position change to avoid talking over each other.
            } catch (Throwable $e) {
                $this->logStartTurnFailure($context, 'scene_changed', $cid, $e);
                return;
            }
        }
    }

    /**
     * Automatically triggers a short pillow-talk turn when an OStim scene ends.
     *
     * @param array<string, mixed> $event
     * @param list<int> $skipCharacterIds
     */
    private function maybeDispatchPillowTalkTurn(
        PluginContext $context,
        array $event,
        string $summary,
        array $skipCharacterIds,
        int $nowUnix = 0,
    ): void {
        if (!$context->setting('enabled')) {
            return;
        }
        try {
            if (!(bool) $context->setting('enable_pillow_talk_turns')) {
                return;
            }
        } catch (Throwable) {
            return;
        }
        $evPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $sceneLabel = trim((string) ($evPayload['scene_name'] ?? 'the intimate scene'));
        $desc = $summary !== '' ? $summary : $sceneLabel;

        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            if ($cid <= 0 || in_array($cid, $skipCharacterIds, true)) {
                continue;
            }
            $profile = $this->profileStore->get($context, $cid);
            $styleKey = $profile !== null ? (string) ($profile['speak_style'] ?? 'passionate') : 'passionate';
            $styleRec = $this->styleStore->get($context, $styleKey);
            $parts = [
                $this->promptRegistry->render($context, 'scene_pillow_talk_turn', ['scene' => $desc]),
            ];
            if ($styleRec !== null && trim((string) ($styleRec['pillow_talk_prompt'] ?? '')) !== '') {
                $parts[] = trim((string) $styleRec['pillow_talk_prompt']);
            }
            if ($profile !== null && trim((string) ($profile['afterglow_style'] ?? '')) !== '') {
                $parts[] = trim((string) $profile['afterglow_style']);
            }
            try {
                $maxWords = max(8, min(TurnRequestedPayload::MAX_WORDS, $this->tuningStore->getInt($context, 'max_words_pillow_talk', 28)));
                $context->game()->startTurn($cid, implode(' ', $parts), [
                    'length' => GameService::SHORT,
                    'max_words' => $maxWords,
                ]);
                return; // One pillow-talk opener per ending thread.
            } catch (Throwable $e) {
                $this->logStartTurnFailure($context, 'pillow_talk', $cid, $e);
                return;
            }
        }
    }

    private function logStartTurnFailure(PluginContext $context, string $label, int $characterId, Throwable $e): void
    {
        try {
            $context->log(1, sprintf('[sharmat-ostim] startTurn failed (%s, cid=%d): %s', $label, $characterId, $e->getMessage()));
        } catch (Throwable) {
            // Never let logging break lifecycle hooks.
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function settleWorkersForSceneEnd(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        foreach ($this->nonPlayerEntries($event) as [$cid, $nm]) {
            $this->workerLedger->settleSession($context, $cid, $nm, $nowUnix);
        }
    }

    /**
     * @param array<string, mixed> $event
     * @return list<array{0: int, 1: string}>
     */
    private function nonPlayerEntries(array $event): array
    {
        $out = [];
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
            $out[] = [$cid, $nm];
        }
        return $out;
    }

    /**
     * Processes npc.action / player.action payloads for items_transferred (gold + skooma),
     * equipment_changed (nudity tracking), consume_item, and death/resurrection.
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
        string $playthroughId = '',
    ): void {
        $action = strtolower(trim((string) ($evPayload['action'] ?? '')));
        if ($action === '') {
            return;
        }
        $isPlayerEvent = $eventType === 'player.action';

        // Physical equipment changes track NPC undressed state even when Skooma is disabled.
        if ($action === 'equipment_changed' && !$isPlayerEvent) {
            $items = is_array($evPayload['items'] ?? null) ? $evPayload['items'] : [];
            $actor = null;
            foreach ($characters as $entry) {
                if (is_array($entry) && empty($entry['player'])) {
                    $role = strtolower((string) ($entry['role'] ?? ''));
                    if ($role === '' || $role === 'actor') {
                        $actor = $entry;
                        break;
                    }
                }
            }
            if ($actor !== null) {
                $aCid = (int) ($actor['character_id'] ?? 0);
                $aName = trim((string) ($actor['name'] ?? ''));
                if (!SentimentGate::isProtectedMinorName($aName) && ($aCid > 0 || $aName !== '')) {
                    foreach ($items as $item) {
                        if (!is_array($item) || !array_key_exists('equipped', $item)) {
                            continue;
                        }
                        $iName = strtolower((string) ($item['name'] ?? ''));
                        if (preg_match('/armor|cuirass|robes|dress|tunic|clothes|garb|outfit|shirt/', $iName) === 1) {
                            $this->arousalTracker->setUndressed($context, $aCid, $aName, !(bool) $item['equipped'], $nowUnix);
                        }
                    }
                }
            }
            return;
        }

        // PhysicalFact items_transferred: check gold for worker payments AND Skooma bottles.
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

            // 1. Gold handover -> WorkerLedger
            $profile = $rCid > 0 ? $this->profileStore->get($context, $rCid) : null;
            if ($profile !== null && !empty($profile['is_worker'])) {
                $goldTotal = 0;
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $iName = is_string($item['name'] ?? null) ? $item['name'] : null;
                    $formId = is_string($item['form_id'] ?? null) ? $item['form_id'] : null;
                    if (WorkerLedger::isGoldItem($iName, $formId)) {
                        $goldTotal += max(1, (int) ($item['count'] ?? 1));
                    }
                }
                if ($goldTotal > 0) {
                    $vec = $playthroughId !== '' && $rCid > 0
                        ? $this->sentimentGate->vectorFor($playthroughId, $rCid, $gamets)
                        : null;
                    $discounts = true;
                    $window = 900;
                    try {
                        $discounts = (bool) $context->setting('worker_affinity_discounts');
                        $window = max(120, min(3600, (int) $context->setting('worker_paid_window_seconds')));
                    } catch (Throwable) {
                        // defaults
                    }
                    $this->workerLedger->recordGoldReceived($context, $rCid, $rName, $goldTotal, $profile, $vec, $discounts, $window, $gamets, $nowUnix, $this->tuningStore->getAll($context));
                }
            }

            // 2. Skooma bottle handover -> SkoomaTracker
            if ((bool) $context->setting('skooma_enabled')) {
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
            }
            return;
        }

        if (!$context->setting('skooma_enabled')) {
            return;
        }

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
                    $doCollapse = !empty($state['sap_haze'])
                        && (int) ($state['sap_doses'] ?? 0) >= 2
                        && $this->tuningStore->getBool($context, 'sap_collapse_enabled', true);
                    if ($doCollapse) {
                        $this->skoomaTracker->triggerSapCollapse($context, $cid, $nm, false, $gamets, $nowUnix);
                        try {
                            $context->game()->runAction($cid, 'SkoomaFx', null, 1.0, ['collapse' => true, 'rouse' => false]);
                        } catch (Throwable) {}
                    } else {
                        $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], true, $nowUnix);
                        $this->dispatchSkoomaFx($context, $cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), false);
                    }
                }
                return;
            }
        }
    }
}
