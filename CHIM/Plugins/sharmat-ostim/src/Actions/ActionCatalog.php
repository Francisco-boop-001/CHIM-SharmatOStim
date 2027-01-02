<?php

/**
 * Declares all 16 actions for sharmat-ostim v0.4.0 (including in-scene direction).
 */
declare(strict_types=1);

namespace SharmatOStim\Actions;

use Chim\Managers\PluginManager\Api\ActionArgument;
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

final class ActionCatalog
{
    /** @var list<string> Actions hidden while the NPC is already in an active OStim scene. */
    public const IN_SCENE_HIDDEN = [
        'StartSex',
        'StartThreesome',
        'StartBlowJob',
        'StartAnalSex',
        'StartHandjob',
        'StartTitfuck',
        'StartMassage',
        'Kiss',
        'Hug',
        'HoldHands',
        'RemoveClothes',
        'PutOnClothes',
        'RefuseSex',
        'GiveFreeService',
        'QuitProstitution',
        'StartSelfMasturbation',
        'DrinkBlood',
        'WorshipMaster',
        'AskForFreedom',
        'AcceptFreedom',
        'PoisonMasterFood',
    ];

    /** @var list<string> Actions hidden when the NPC is NOT in an active OStim scene. */
    public const OUT_OF_SCENE_HIDDEN = [
        'StopScene',
        'ShiftPosition',
        'AdjustPace',
    ];

    /**
     * Metadata for all 18 LLM-offered actions (shared source of truth for the Gate Simulator).
     *
     * @return list<array{name: string, category: string, in_scene_only: bool, out_of_scene_only: bool, is_direction: bool}>
     */
    public static function metadataForSimulator(): array
    {
        return [
            ['name' => 'StartSex', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartThreesome', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartBlowJob', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartAnalSex', 'category' => SentimentGate::CATEGORY_SEXUAL_ANAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartHandjob', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartTitfuck', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartMassage', 'category' => SentimentGate::CATEGORY_AFFECTION_DEEP, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'Kiss', 'category' => SentimentGate::CATEGORY_AFFECTION_DEEP, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'Hug', 'category' => SentimentGate::CATEGORY_AFFECTION_LIGHT, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'HoldHands', 'category' => SentimentGate::CATEGORY_AFFECTION_LIGHT, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'RemoveClothes', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'PutOnClothes', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'ShiftPosition', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => true, 'out_of_scene_only' => false, 'is_direction' => true],
            ['name' => 'AdjustPace', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => true, 'out_of_scene_only' => false, 'is_direction' => true],
            ['name' => 'StopScene', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => true, 'out_of_scene_only' => false, 'is_direction' => false],
            ['name' => 'RefuseSex', 'category' => SentimentGate::CATEGORY_REFUSE, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'GiveFreeService', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'QuitProstitution', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'StartSelfMasturbation', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'DrinkBlood', 'category' => SentimentGate::CATEGORY_SEXUAL, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'AcceptSex', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => true, 'out_of_scene_only' => false, 'is_direction' => false],
            ['name' => 'WorshipMaster', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'AskForFreedom', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'AcceptFreedom', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'PoisonMasterFood', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => true, 'is_direction' => false],
            ['name' => 'AgreeToGoTraining', 'category' => SentimentGate::CATEGORY_ALWAYS, 'in_scene_only' => false, 'out_of_scene_only' => false, 'is_direction' => false],
        ];
    }

    /**
     * Builds the full list of 28 ActionProvider instances (26 LLM-offered + 2 internal).
     *
     * @return list<SharmatAction>
     */
    public static function all(
        PluginContext $context,
        SentimentGate $sentimentGate,
        SceneStateTracker $sceneTracker,
        ?IntimacyProfileStore $profileStore = null,
        ?IntimacyMemory $intimacyMemory = null,
        ?SkoomaTracker $skoomaTracker = null,
        ?ArousalTracker $arousalTracker = null,
        ?WorkerLedger $workerLedger = null,
        ?PromptRegistry $prompts = null,
        ?TuningStore $tuning = null,
        ?FertilityLineageReader $lineageReader = null,
        ?FertilityTracker $fertilityTracker = null,
        ?TurnEvaluationCache $turnCache = null,
        ?DeviceTracker $deviceTracker = null,
        ?RequestCache $requestCache = null,
    ): array {
        $optTarget = ActionArgument::string('target', false, 'Name of the partner to interact with (defaults to the player).');
        $reqTarget = ActionArgument::string('target', true, 'Name of the first partner (or player).');
        $reqSecondTarget = ActionArgument::string('second_target', true, 'Name of the second nearby partner to include.', 80);
        $optSceneTag = ActionArgument::string('scene_tag', false, 'Optional OStim position or tag hint (e.g. vaginal, missionary, doggy, cowgirl).', 64);
        $optAct = ActionArgument::string('act', false, 'Optional act category to shift toward (e.g. vaginal, oral, anal, handjob, boobjob, massage, kiss).', 32);
        $reqPace = ActionArgument::string('pace', true, 'Desired pace adjustment: slower or faster.', 16);
        $optReason = ActionArgument::string('reason', false, 'Short in-character reason for refusing intimacy.', 120);
        $optIdle = ActionArgument::string('idle', false, 'Internal idle animation name for SkoomaFx.', 64);
        $optSpeedDelta = ActionArgument::number('speed_delta', false, 'Internal SpeedMult delta (0 to 35).', 0, 35);
        $optReset = ActionArgument::boolean('reset', false, 'Reset tracked SpeedMult boost.');
        $optTrade = ActionArgument::string('trade', false, 'Optional trade or place to train in.', 80);
        $optPoisonType = ActionArgument::string('poison_type', false, 'Optional poison description.', 64);
        $optArousal = ActionArgument::number('arousal', false, 'Internal arousal level (0 to 100).', 0, 100);
        $optMult = ActionArgument::number('multiplier', false, 'Internal excitement multiplier (0.25 to 3.0).', 0.25, 3.0);

        $actions = [
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartSex', 'vaginal',
                'Initiate consensual intimacy / sex in OStim with the player or a nearby partner.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartThreesome', 'threesome',
                'Initiate a consensual threesome scene in OStim with two nearby partners (player and/or NPCs).',
                SentimentGate::CATEGORY_SEXUAL,
                [$reqTarget, $reqSecondTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartBlowJob', 'oral',
                'Initiate an oral sex / blowjob scene in OStim with the player or a nearby partner.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartAnalSex', 'anal',
                'Initiate an anal sex scene in OStim with a deeply trusted partner.',
                SentimentGate::CATEGORY_SEXUAL_ANAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartHandjob', 'handjob',
                'Initiate a handjob scene in OStim with the player or a nearby partner.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartTitfuck', 'boobjob',
                'Initiate a boobjob / titfuck scene in OStim with the player or a nearby partner.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartMassage', 'massage',
                'Initiate a sensual non-penetrative massage scene in OStim.',
                SentimentGate::CATEGORY_AFFECTION_DEEP,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'Kiss', 'kiss',
                'Share a brief standing kiss with the player or a nearby partner.',
                SentimentGate::CATEGORY_AFFECTION_DEEP,
                [$optTarget],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'Hug', 'hug',
                'Share a warm standing hug with the player or a nearby partner.',
                SentimentGate::CATEGORY_AFFECTION_LIGHT,
                [$optTarget],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'HoldHands', 'holdhands',
                'Hold hands affectionately with the player or a nearby partner.',
                SentimentGate::CATEGORY_AFFECTION_LIGHT,
                [$optTarget],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'RemoveClothes', 'undress',
                'Remove worn clothing (safely tracked so it can be put back on later).',
                SentimentGate::CATEGORY_SEXUAL,
                [],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'PutOnClothes', 'redress',
                'Put back on clothing that was previously removed.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'ShiftPosition', 'shift',
                'Transition the active OStim scene to a different position or act you want right now.',
                SentimentGate::CATEGORY_ALWAYS,
                [$optAct, $optSceneTag],
                isGameBacked: true, inSceneOnly: true, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker, isDirectionAction: true,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'AdjustPace', 'pace',
                'Change the tempo of the active OStim scene (slower or faster).',
                SentimentGate::CATEGORY_ALWAYS,
                [$reqPace],
                isGameBacked: true, inSceneOnly: true, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker, isDirectionAction: true,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StopScene', 'stop',
                'End the active OStim scene you are currently participating in.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: true, inSceneOnly: true, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'RefuseSex', 'refuse',
                'Decline an intimate or sexual advance in character without starting a scene.',
                SentimentGate::CATEGORY_REFUSE,
                [$optReason],
                isGameBacked: false, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'GiveFreeService', 'waive_fee',
                'Waive your usual fee once out of genuine fondness or affection so you can be intimate without charging gold.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: false, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'QuitProstitution', 'quit_worker',
                'Leave paid work behind for good because you truly love and trust the player.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: false, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'StartSelfMasturbation', 'masturbation',
                'Start a solo intimate scene in OStim by yourself.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'DrinkBlood', 'bloodfeed',
                'Initiate an intimate vampire blood-feeding scene in OStim with the player or a nearby partner.',
                SentimentGate::CATEGORY_SEXUAL,
                [$optTarget, $optSceneTag],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: true,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'AcceptSex', 'accept',
                'Explicitly accept and consent to the intimate scene.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: true, inSceneOnly: true, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'WorshipMaster', 'worship',
                'Kneel and offer quiet devotion or submission to your master.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'AskForFreedom', 'ask_freedom',
                'Ask honestly to be freed from your bond.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: false, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'AcceptFreedom', 'accept_freedom',
                'Accept your freedom and step out of the bound dynamic.',
                SentimentGate::CATEGORY_ALWAYS,
                [],
                isGameBacked: false, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'PoisonMasterFood', 'poison_master',
                'Secretly prepare a poisoned meal trap out of deep resentment (opt-in roleplay event).',
                SentimentGate::CATEGORY_ALWAYS,
                [$optPoisonType],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: true, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'AgreeToGoTraining', 'go_training',
                'Agree it is time to leave home and train in a trade (only when training came up in conversation).',
                SentimentGate::CATEGORY_ALWAYS,
                [$optTrade],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                arousalTracker: $arousalTracker, workerLedger: $workerLedger, prompts: $prompts, tuning: $tuning,
                lineageReader: $lineageReader, fertilityTracker: $fertilityTracker,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'SkoomaFx', 'skooma_fx',
                'Internal server-triggered Skooma animation and speed boost action.',
                SentimentGate::CATEGORY_ALWAYS,
                [$optIdle, $optSpeedDelta, $optReset],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                isInternalOnly: true, arousalTracker: $arousalTracker, workerLedger: $workerLedger, tuning: $tuning,
            ),
            new SharmatAction(
                $context, $sentimentGate, $sceneTracker,
                'SyncExcitement', 'sync_excitement',
                'Internal server-triggered OSLAroused and OStim excitement sync action.',
                SentimentGate::CATEGORY_ALWAYS,
                [$optArousal, $optMult],
                isGameBacked: true, inSceneOnly: false, outOfSceneOnly: false, supportsConfirmation: false,
                profileStore: $profileStore, intimacyMemory: $intimacyMemory, skoomaTracker: $skoomaTracker,
                isInternalOnly: true, arousalTracker: $arousalTracker, workerLedger: $workerLedger, tuning: $tuning,
            ),
        ];
        if ($turnCache !== null || $deviceTracker !== null || $requestCache !== null) {
            foreach ($actions as $act) {
                $act->attachOptimizations($turnCache, $deviceTracker, $requestCache);
            }
        }
        return $actions;
    }
}
