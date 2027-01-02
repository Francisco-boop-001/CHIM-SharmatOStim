<?php

/**
 * Parameterized ActionProvider for sharmat-ostim actions.
 *
 * Enforces sentiment gating, active-scene visibility, protected minor checks,
 * and CHIM 4 ActionOutcome byte limits before handing data to CHIM_SharmatOStim.OnChimAction.
 */
declare(strict_types=1);

namespace SharmatOStim\Actions;

use Chim\Managers\PluginManager\Api\ActionArgument;
use Chim\Managers\PluginManager\Api\ActionCall;
use Chim\Managers\PluginManager\Api\ActionContract;
use Chim\Managers\PluginManager\Api\ActionOutcome;
use Chim\Managers\PluginManager\Api\ActionProvider;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use SharmatOStim\ArousalTracker;
use SharmatOStim\DeviceTracker;
use SharmatOStim\FertilityLineageReader;
use SharmatOStim\FertilityTracker;
use SharmatOStim\IntimacyMemory;
use SharmatOStim\IntimacyProfileStore;
use SharmatOStim\PromptRegistry;
use SharmatOStim\RequestCache;
use SharmatOStim\SceneStateTracker;
use SharmatOStim\SentimentGate;
use SharmatOStim\SkoomaTracker;
use SharmatOStim\TuningStore;
use SharmatOStim\TurnEvaluationCache;
use SharmatOStim\WorkerLedger;
use Throwable;

final class SharmatAction implements ActionProvider
{
    private ?TurnEvaluationCache $turnCache = null;
    private ?DeviceTracker $deviceTracker = null;
    private ?RequestCache $requestCache = null;

    public function attachOptimizations(?TurnEvaluationCache $turnCache, ?DeviceTracker $deviceTracker, ?RequestCache $requestCache = null): void
    {
        $this->turnCache = $turnCache;
        $this->deviceTracker = $deviceTracker;
        $this->requestCache = $requestCache;
    }
    /**
     * @param list<ActionArgument> $arguments
     */
    public function __construct(
        private readonly PluginContext $pluginContext,
        private readonly SentimentGate $sentimentGate,
        private readonly SceneStateTracker $sceneTracker,
        private readonly string $wireName,
        private readonly string $actKey,
        private readonly string $descriptionText,
        private readonly string $sentimentCategory,
        private readonly array $arguments,
        private readonly bool $isGameBacked,
        private readonly bool $inSceneOnly = false,
        private readonly bool $outOfSceneOnly = true,
        private readonly bool $supportsConfirmation = false,
        private readonly ?IntimacyProfileStore $profileStore = null,
        private readonly ?IntimacyMemory $intimacyMemory = null,
        private readonly bool $isDirectionAction = false,
        private readonly ?SkoomaTracker $skoomaTracker = null,
        private readonly bool $isInternalOnly = false,
        private readonly ?ArousalTracker $arousalTracker = null,
        private readonly ?WorkerLedger $workerLedger = null,
        private readonly ?PromptRegistry $prompts = null,
        private readonly ?TuningStore $tuning = null,
        private readonly ?FertilityLineageReader $lineageReader = null,
        private readonly ?FertilityTracker $fertilityTracker = null,
    ) {
    }

    public function name(): string
    {
        return $this->wireName;
    }

    public function description(ContextSectionsPayload $context): ?string
    {
        if ($this->isInternalOnly || $context->npcCharacterId === null) {
            return null;
        }
        $enabled = $this->turnCache !== null
            ? (bool) $this->turnCache->get($this->pluginContext, $context, 'enabled', fn (): bool => (bool) $this->pluginContext->setting('enabled'))
            : (bool) $this->pluginContext->setting('enabled');
        if (!$enabled) {
            return null;
        }

        $tuningMap = $this->turnCache !== null
            ? $this->turnCache->get($this->pluginContext, $context, 'tuning', fn (): array => $this->tuning !== null ? $this->tuning->getAll($this->pluginContext) : TuningStore::defaults())
            : ($this->tuning !== null ? $this->tuning->getAll($this->pluginContext) : TuningStore::defaults());

        $toggleKey = 'enable_action_' . $this->wireName;
        if (array_key_exists($toggleKey, $tuningMap) && !$tuningMap[$toggleKey]) {
            return null;
        }

        // Strictly non-sexual FMR NG grown-child send-off action.
        if ($this->wireName === 'AgreeToGoTraining') {
            if (!self::safeBoolSetting($this->pluginContext, 'fertility_enabled', false)
                || !self::safeBoolSetting($this->pluginContext, 'fertility_family_enabled', false)) {
                return null;
            }
            if ($this->lineageReader === null) {
                return null;
            }
            $npcName = trim((string) ($context->npcName ?? ''));
            if ($npcName === '' || $this->lineageReader->findTrainableChild($this->pluginContext, $npcName) === null) {
                return null;
            }
            if ($this->fertilityTracker !== null && $this->fertilityTracker->getTrainingAgreed($this->pluginContext, $context->npcCharacterId, $npcName) !== null) {
                return null;
            }
            return $this->resolveDescription();
        }

        // Cheap-first protected minor check before any store/sentiment lookups.
        $isMinor = $this->turnCache !== null
            ? (bool) $this->turnCache->get($this->pluginContext, $context, 'is_minor', static fn (): bool => SentimentGate::isProtectedMinorName($context->npcName))
            : SentimentGate::isProtectedMinorName($context->npcName);
        if ($isMinor && $this->sentimentCategory !== SentimentGate::CATEGORY_ALWAYS && $this->sentimentCategory !== SentimentGate::CATEGORY_REFUSE) {
            return null;
        }

        $activeScene = $this->turnCache !== null
            ? $this->turnCache->get($this->pluginContext, $context, 'active_scene', fn (): ?array => $this->sceneTracker->findSceneForActor($this->pluginContext, $context->npcCharacterId, $context->npcName))
            : $this->sceneTracker->findSceneForActor($this->pluginContext, $context->npcCharacterId, $context->npcName);
        $inScene = $activeScene !== null;

        // AcceptSex is available inside a hotkey-started scene awaiting consent.
        if ($this->wireName === 'AcceptSex') {
            $awaitingHotkey = $inScene && !empty($activeScene['hotkey_started']);
            if (!$awaitingHotkey || $isMinor) {
                return null;
            }
            return $this->resolveDescription();
        }

        if ($this->inSceneOnly && !$inScene) {
            return null;
        }
        if ($this->outOfSceneOnly && $inScene) {
            return null;
        }
        if ($this->isDirectionAction) {
            $allowDir = $this->turnCache !== null
                ? (bool) $this->turnCache->get($this->pluginContext, $context, 'allow_in_scene_direction', fn (): bool => (bool) $this->pluginContext->setting('allow_in_scene_direction'))
                : (bool) $this->pluginContext->setting('allow_in_scene_direction');
            if (!$allowDir) {
                return null;
            }
        }

        // DDI chastity belt/bra physical gate (reads cached worn devices only when enabled).
        if ($this->deviceTracker !== null && !empty($tuningMap['ddi_enforce_chastity_gates'])) {
            $devices = $this->turnCache !== null
                ? $this->turnCache->get($this->pluginContext, $context, 'ddi_devices', fn (): array => $this->deviceTracker->getDevices($this->pluginContext, $context->npcCharacterId, $context->npcName))
                : $this->deviceTracker->getDevices($this->pluginContext, $context->npcCharacterId, $context->npcName);
            if ($devices !== [] && DeviceTracker::blocksAction($devices, $this->wireName)) {
                return null;
            }
        }

        $profile = null;
        if ($this->profileStore !== null) {
            $profOn = $this->turnCache !== null
                ? (bool) $this->turnCache->get($this->pluginContext, $context, 'profiles_enabled', fn (): bool => (bool) $this->pluginContext->setting('intimacy_profiles_enabled'))
                : (bool) $this->pluginContext->setting('intimacy_profiles_enabled');
            if ($profOn) {
                $profile = $this->turnCache !== null
                    ? $this->turnCache->get($this->pluginContext, $context, 'profile', fn (): ?array => $this->profileStore->get($this->pluginContext, $context->npcCharacterId))
                    : $this->profileStore->get($this->pluginContext, $context->npcCharacterId);
            }
        }

        // Fast-exit role actions before loading skooma/sentiment/arousal/witnesses/worker.
        if (in_array($this->wireName, ['GiveFreeService', 'QuitProstitution'], true) && ($profile === null || empty($profile['is_worker']))) {
            return null;
        }
        if (in_array($this->wireName, ['WorshipMaster', 'AskForFreedom', 'AcceptFreedom', 'PoisonMasterFood'], true) && ($profile === null || empty($profile['is_bound']) || $isMinor)) {
            return null;
        }
        if ($this->wireName === 'PoisonMasterFood' && empty($tuningMap['enable_bound_poison'])) {
            return null;
        }

        $thresholds = $this->turnCache !== null
            ? $this->turnCache->get($this->pluginContext, $context, 'thresholds', fn (): array => self::readThresholds($this->pluginContext))
            : self::readThresholds($this->pluginContext);

        $vector = $this->turnCache !== null
            ? $this->turnCache->get($this->pluginContext, $context, 'sentiment', fn (): ?array => $this->sentimentGate->vectorFor($context->playthroughId, $context->npcCharacterId, $context->gamets))
            : $this->sentimentGate->vectorFor($context->playthroughId, $context->npcCharacterId, $context->gamets);

        $skoomaStage = 0;
        $bargainBlocked = false;
        if ($this->skoomaTracker !== null) {
            $skOn = $this->turnCache !== null
                ? (bool) $this->turnCache->get($this->pluginContext, $context, 'skooma_enabled', fn (): bool => self::safeBoolSetting($this->pluginContext, 'skooma_enabled', false))
                : self::safeBoolSetting($this->pluginContext, 'skooma_enabled', false);
            if ($skOn) {
                $skoomaState = $this->turnCache !== null
                    ? $this->turnCache->get($this->pluginContext, $context, 'skooma_state', fn (): ?array => $this->skoomaTracker->getActorState($this->pluginContext, $context->npcCharacterId, (string) ($context->npcName ?? ''), $context->gamets))
                    : $this->skoomaTracker->getActorState($this->pluginContext, $context->npcCharacterId, (string) ($context->npcName ?? ''), $context->gamets);
                $skoomaStage = is_array($skoomaState) ? (int) ($skoomaState['stage'] ?? 0) : 0;
                $bargainBlocked = is_array($skoomaState) ? (bool) ($skoomaState['bargain_blocked'] ?? false) : false;
            }
        }

        // Special visibility rules for worker waiver / quit actions.
        if ($this->wireName === 'GiveFreeService') {
            if ($this->workerLedger === null) {
                return null;
            }
            $ws = $this->turnCache !== null
                ? $this->turnCache->get($this->pluginContext, $context, 'worker_state', fn (): array => $this->workerLedger->getState(
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    $profile,
                    $vector,
                    self::safeBoolSetting($this->pluginContext, 'worker_affinity_discounts', true),
                    self::safeIntSetting($this->pluginContext, 'worker_paid_window_seconds', 900),
                    0,
                    $tuningMap,
                ))
                : $this->workerLedger->getState(
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    $profile,
                    $vector,
                    self::safeBoolSetting($this->pluginContext, 'worker_affinity_discounts', true),
                    self::safeIntSetting($this->pluginContext, 'worker_paid_window_seconds', 900),
                    0,
                    $tuningMap,
                );
            if ((int) $ws['effective_price'] <= 0 || !empty($ws['can_proceed'])) {
                return null;
            }
            $warmth = max((int) ($vector['Affection'] ?? 0), (int) ($vector['Love'] ?? 0));
            $waiveMin = (int) ($tuningMap['worker_waive_min_warmth'] ?? 65);
            if ($warmth < $waiveMin && empty($thresholds['open_mode'])) {
                return null;
            }
            return $this->resolveDescription();
        }
        if ($this->wireName === 'QuitProstitution') {
            $love = (int) ($vector['Love'] ?? 0);
            $aff = (int) ($vector['Affection'] ?? 0);
            $quitLove = (int) ($tuningMap['worker_quit_min_love'] ?? 80);
            $quitAff = (int) ($tuningMap['worker_quit_min_affection'] ?? 75);
            return ($love >= $quitLove && $aff >= $quitAff) ? $this->resolveDescription() : null;
        }

        // Vampire-only blood-feeding gate (checks profile flag or cached NPC bio/race mentions).
        if ($this->wireName === 'DrinkBlood') {
            $isVamp = !empty($profile['is_vampire']);
            if (!$isVamp) {
                $isVamp = $this->turnCache !== null
                    ? (bool) $this->turnCache->get($this->pluginContext, $context, 'is_vampire_bio', function () use ($context): bool {
                        try {
                            $npcInfo = $this->pluginContext->core()->npcs()->get($context->npcCharacterId);
                            $hay = strtolower(json_encode($npcInfo) ?: '');
                            return str_contains($hay, 'vampire');
                        } catch (Throwable) {
                            return false;
                        }
                    })
                    : (function () use ($context): bool {
                        try {
                            $npcInfo = $this->pluginContext->core()->npcs()->get($context->npcCharacterId);
                            $hay = strtolower(json_encode($npcInfo) ?: '');
                            return str_contains($hay, 'vampire');
                        } catch (Throwable) {
                            return false;
                        }
                    })();
            }
            if (!$isVamp) {
                return null;
            }
        }

        // Bound-role action visibility (v1.0.0)
        if (in_array($this->wireName, ['WorshipMaster', 'AskForFreedom', 'AcceptFreedom', 'PoisonMasterFood'], true)) {
            $maxNeg = $vector !== null ? max(
                (int) ($vector['Distrust'] ?? 0),
                (int) ($vector['Resentment'] ?? 0),
                (int) ($vector['Fear'] ?? 0),
                (int) ($vector['Hate'] ?? 0),
                (int) ($vector['Contempt'] ?? 0),
            ) : 0;
            $love = (int) ($vector['Love'] ?? 0);
            $trust = (int) ($vector['Trust'] ?? 0);
            if ($this->wireName === 'WorshipMaster') {
                return $maxNeg < (int) $thresholds['max_negative_block'] ? $this->resolveDescription() : null;
            }
            if ($this->wireName === 'AskForFreedom') {
                $minTrust = (int) ($tuningMap['bound_freedom_min_trust'] ?? 65);
                $minReluct = (int) ($tuningMap['bound_reluctant_min_neg'] ?? 50);
                return ($trust >= $minTrust || $maxNeg >= $minReluct) ? $this->resolveDescription() : null;
            }
            if ($this->wireName === 'AcceptFreedom') {
                $requested = false;
                try {
                    $reqMap = $this->requestCache !== null
                        ? $this->requestCache->saveGet($this->pluginContext, 'bound_freedom_requested', [])
                        : $this->pluginContext->saveStore()->get('bound_freedom_requested', []);
                    $requested = is_array($reqMap) && !empty($reqMap[(string) $context->npcCharacterId]);
                } catch (Throwable) {
                    $requested = false;
                }
                return ($requested || ($love >= 80 && $trust >= 75)) ? $this->resolveDescription() : null;
            }
            if ($this->wireName === 'PoisonMasterFood') {
                $minPoisonNeg = (int) ($tuningMap['bound_poison_min_neg'] ?? 70);
                return $maxNeg >= $minPoisonNeg ? $this->resolveDescription() : null;
            }
        }

        $arousal = 0;
        if ($this->arousalTracker !== null && $thresholds['enable_arousal_warmup']) {
            $ast = $this->turnCache !== null
                ? $this->turnCache->get($this->pluginContext, $context, 'arousal_state', function () use ($context): array {
                    $decay = (float) self::safeIntSetting($this->pluginContext, 'arousal_decay_per_hour', 15);
                    return $this->arousalTracker->getState($this->pluginContext, $context->npcCharacterId, $context->npcName, $context->gamets, $decay);
                })
                : $this->arousalTracker->getState($this->pluginContext, $context->npcCharacterId, $context->npcName, $context->gamets, (float) self::safeIntSetting($this->pluginContext, 'arousal_decay_per_hour', 15));
            $arousal = (int) ($ast['arousal'] ?? 0);
        }

        $witnessCount = 0;
        if ($thresholds['enforce_privacy_witnesses']) {
            $w = $this->turnCache !== null
                ? $this->turnCache->get($this->pluginContext, $context, 'witnesses', fn (): array => SentimentGate::countWitnesses(
                    $context,
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    (float) ($tuningMap['witness_distance_max'] ?? 750),
                    (bool) ($tuningMap['witness_ignore_creatures'] ?? true),
                ))
                : SentimentGate::countWitnesses(
                    $context,
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    (float) ($tuningMap['witness_distance_max'] ?? 750),
                    (bool) ($tuningMap['witness_ignore_creatures'] ?? true),
                );
            $witnessCount = $w['count'];
        }

        $workerUnpaidBlock = false;
        if ($thresholds['enforce_worker_payment'] && $profile !== null && !empty($profile['is_worker']) && $this->workerLedger !== null) {
            $ws = $this->turnCache !== null
                ? $this->turnCache->get($this->pluginContext, $context, 'worker_state', fn (): array => $this->workerLedger->getState(
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    $profile,
                    $vector,
                    self::safeBoolSetting($this->pluginContext, 'worker_affinity_discounts', true),
                    self::safeIntSetting($this->pluginContext, 'worker_paid_window_seconds', 900),
                    0,
                    $tuningMap,
                ))
                : $this->workerLedger->getState(
                    $this->pluginContext,
                    $context->npcCharacterId,
                    $context->npcName,
                    $profile,
                    $vector,
                    self::safeBoolSetting($this->pluginContext, 'worker_affinity_discounts', true),
                    self::safeIntSetting($this->pluginContext, 'worker_paid_window_seconds', 900),
                    0,
                    $tuningMap,
                );
            $workerUnpaidBlock = empty($ws['can_proceed']);
        }

        $allowed = $this->sentimentGate->allows(
            $this->sentimentCategory,
            $context->playthroughId,
            $context->npcCharacterId,
            $context->npcName,
            $context->gamets,
            $thresholds,
            $profile,
            $this->wireName,
            $skoomaStage,
            $bargainBlocked,
            $arousal,
            $witnessCount,
            $workerUnpaidBlock,
            $tuningMap,
        );

        return $allowed ? $this->resolveDescription() : null;
    }

    private function resolveDescription(): string
    {
        if ($this->prompts !== null) {
            $custom = trim($this->prompts->get($this->pluginContext, 'action_desc_' . $this->wireName));
            if ($custom !== '') {
                return $custom;
            }
        }
        return $this->descriptionText;
    }

    public function declaration(): ActionContract
    {
        return ActionContract::server($this->wireName, $this->arguments);
    }

    public function execute(ActionCall $call): ActionOutcome
    {
        if (!$this->isGameBacked) {
            $npcName = trim((string) ($call->reply->data['character'] ?? ''));
            if ($this->wireName === 'GiveFreeService') {
                if ($this->workerLedger !== null) {
                    $window = self::safeIntSetting($this->pluginContext, 'worker_paid_window_seconds', 900);
                    $this->workerLedger->grantWaiver($this->pluginContext, 0, $npcName, $window);
                }
                return ActionOutcome::accepted(null, ['waived' => true]);
            }
            if ($this->wireName === 'QuitProstitution') {
                if ($this->workerLedger !== null) {
                    $this->workerLedger->resetActor($this->pluginContext, 0, $npcName);
                }
                return ActionOutcome::accepted(null, ['quit_worker' => true]);
            }
            // Server-only RefuseSex action keeps the LLM's spoken refusal line untouched.
            $reason = self::truncateUtf8((string) ($call->arguments['reason'] ?? 'declined'), ActionOutcome::MAX_VALUE_BYTES);
            $finalReason = $reason !== '' ? $reason : 'declined';
            if ($this->intimacyMemory !== null) {
                $this->intimacyMemory->recordRefusal($this->pluginContext, 0, $npcName, $finalReason);
            }
            if ($this->arousalTracker !== null && $npcName !== '') {
                $penalty = $this->tuning !== null ? abs($this->tuning->getInt($this->pluginContext, 'arousal_refusal_penalty', 25)) : 25;
                $this->arousalTracker->addGain($this->pluginContext, 0, $npcName, -$penalty);
            }
            return ActionOutcome::accepted(null, [
                'refused' => true,
                'reason' => $finalReason,
            ]);
        }

        if ($this->wireName === 'AskForFreedom') {
            $npcName = trim((string) ($call->reply->data['character'] ?? ''));
            return ActionOutcome::accepted(null, ['freedom_requested' => true, 'actor' => self::truncateUtf8($npcName, 120)]);
        }
        if ($this->wireName === 'AcceptFreedom') {
            $npcName = trim((string) ($call->reply->data['character'] ?? ''));
            return ActionOutcome::accepted(null, ['freed' => true, 'actor' => self::truncateUtf8($npcName, 120)]);
        }

        // Avoid repeating keys already present in $call->arguments (HostRegistrar merges $call->arguments + $outcome->data).
        $data = [];
        if (!array_key_exists('act', $call->arguments)) {
            $data['act'] = self::truncateUtf8($this->actKey, ActionOutcome::MAX_VALUE_BYTES);
        }

        if (isset($call->arguments['target']) && is_string($call->arguments['target']) && trim($call->arguments['target']) !== '') {
            $data['target_name'] = self::truncateUtf8(trim($call->arguments['target']), ActionOutcome::MAX_VALUE_BYTES);
        }
        if ($this->wireName === 'AgreeToGoTraining' && isset($call->arguments['trade']) && is_string($call->arguments['trade'])) {
            $data['trade'] = self::truncateUtf8(trim($call->arguments['trade']), ActionOutcome::MAX_VALUE_BYTES);
        }
        if ($this->wireName === 'PoisonMasterFood' && isset($call->arguments['poison_type']) && is_string($call->arguments['poison_type'])) {
            $data['poison_type'] = self::truncateUtf8(trim($call->arguments['poison_type']), ActionOutcome::MAX_VALUE_BYTES);
        }
        if ($this->supportsConfirmation) {
            $data['require_confirm'] = (bool) $this->pluginContext->setting('require_player_confirmation');
        }

        return ActionOutcome::accepted(null, self::enforceBounds($data));
    }

    /**
     * Reads sentiment gating thresholds and world-mode flags from plugin settings.
     *
     * @return array{
     *   use_sentiments: bool,
     *   allow_when_no_sentiment: bool,
     *   min_affection_hug: int,
     *   min_affection_kiss: int,
     *   min_desire_sex: int,
     *   min_trust_anal: int,
     *   max_negative_block: int,
     *   open_mode: bool,
     *   bold_mode: bool,
     *   skooma_affects_intimacy: bool,
     *   skooma_addiction_bargain: bool,
     *   enable_arousal_warmup: bool,
     *   enforce_privacy_witnesses: bool,
     *   enforce_worker_payment: bool
     * }
     */
    public static function readThresholds(PluginContext $context): array
    {
        return [
            'use_sentiments' => (bool) $context->setting('use_sentiments'),
            'allow_when_no_sentiment' => (bool) $context->setting('allow_when_no_sentiment'),
            'min_affection_hug' => max(0, min(100, (int) $context->setting('min_affection_hug'))),
            'min_affection_kiss' => max(0, min(100, (int) $context->setting('min_affection_kiss'))),
            'min_desire_sex' => max(0, min(100, (int) $context->setting('min_desire_sex'))),
            'min_trust_anal' => max(0, min(100, (int) $context->setting('min_trust_anal'))),
            'max_negative_block' => max(0, min(100, (int) $context->setting('max_negative_block'))),
            'open_mode' => (bool) $context->setting('open_mode'),
            'bold_mode' => (bool) $context->setting('bold_mode'),
            'skooma_affects_intimacy' => self::safeBoolSetting($context, 'skooma_affects_intimacy', false),
            'skooma_addiction_bargain' => self::safeBoolSetting($context, 'skooma_addiction_bargain', false),
            'enable_arousal_warmup' => self::safeBoolSetting($context, 'enable_arousal_warmup', false),
            'enforce_privacy_witnesses' => self::safeBoolSetting($context, 'enforce_privacy_witnesses', false),
            'enforce_worker_payment' => self::safeBoolSetting($context, 'enforce_worker_payment', false),
        ];
    }

    private static function safeIntSetting(PluginContext $context, string $key, int $default): int
    {
        try {
            return (int) $context->setting($key);
        } catch (Throwable) {
            return $default;
        }
    }

    private static function safeBoolSetting(PluginContext $context, string $key, bool $default): bool
    {
        try {
            return (bool) $context->setting($key);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Ensures an ActionOutcome data map strictly obeys MAX_ENTRIES, MAX_VALUE_BYTES, and MAX_DATA_BYTES.
     *
     * @param array<string, bool|int|string> $data
     * @return array<string, bool|int|string>
     */
    public static function enforceBounds(array $data): array
    {
        $bounded = [];
        foreach ($data as $key => $value) {
            if (count($bounded) >= ActionOutcome::MAX_ENTRIES) {
                break;
            }
            if (is_string($value)) {
                $bounded[$key] = self::truncateUtf8($value, ActionOutcome::MAX_VALUE_BYTES);
            } elseif (is_int($value)) {
                $bounded[$key] = max(-1000000, min(1000000, $value));
            } else {
                $bounded[$key] = (bool) $value;
            }
        }
        return $bounded;
    }

    public static function truncateUtf8(string $value, int $maxBytes): string
    {
        if (strlen($value) <= $maxBytes) {
            return $value;
        }
        return mb_strcut($value, 0, $maxBytes, 'UTF-8');
    }
}
