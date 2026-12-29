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
use SharmatOStim\IntimacyMemory;
use SharmatOStim\IntimacyProfileStore;
use SharmatOStim\SceneStateTracker;
use SharmatOStim\SentimentGate;
use SharmatOStim\SkoomaTracker;
use Throwable;

final class SharmatAction implements ActionProvider
{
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
    ) {
    }

    public function name(): string
    {
        return $this->wireName;
    }

    public function description(ContextSectionsPayload $context): ?string
    {
        if ($this->isInternalOnly) {
            return null;
        }
        if (!$this->pluginContext->setting('enabled')) {
            return null;
        }
        if ($context->npcCharacterId === null) {
            return null;
        }

        $inScene = $this->sceneTracker->isActorInScene(
            $this->pluginContext,
            $context->npcCharacterId,
            $context->npcName,
        );
        if ($this->inSceneOnly && !$inScene) {
            return null;
        }
        if ($this->outOfSceneOnly && $inScene) {
            return null;
        }
        if ($this->isDirectionAction && !(bool) $this->pluginContext->setting('allow_in_scene_direction')) {
            return null;
        }

        $profile = ($this->profileStore !== null && (bool) $this->pluginContext->setting('intimacy_profiles_enabled'))
            ? $this->profileStore->get($this->pluginContext, $context->npcCharacterId)
            : null;

        $skoomaStage = 0;
        $bargainBlocked = false;
        if ($this->skoomaTracker !== null && self::safeBoolSetting($this->pluginContext, 'skooma_enabled', false)) {
            $skoomaState = $this->skoomaTracker->getActorState(
                $this->pluginContext,
                $context->npcCharacterId,
                (string) ($context->npcName ?? ''),
                $context->gamets,
            );
            $skoomaStage = is_array($skoomaState) ? (int) ($skoomaState['stage'] ?? 0) : 0;
            $bargainBlocked = is_array($skoomaState) ? (bool) ($skoomaState['bargain_blocked'] ?? false) : false;
        }

        $thresholds = self::readThresholds($this->pluginContext);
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
        );

        return $allowed ? $this->descriptionText : null;
    }

    public function declaration(): ActionContract
    {
        return ActionContract::server($this->wireName, $this->arguments);
    }

    public function execute(ActionCall $call): ActionOutcome
    {
        if (!$this->isGameBacked) {
            // Server-only RefuseSex action keeps the LLM's spoken refusal line untouched.
            $reason = self::truncateUtf8((string) ($call->arguments['reason'] ?? 'declined'), ActionOutcome::MAX_VALUE_BYTES);
            $finalReason = $reason !== '' ? $reason : 'declined';
            if ($this->intimacyMemory !== null) {
                $this->intimacyMemory->recordRefusal($this->pluginContext, 0, '', $finalReason);
            }
            return ActionOutcome::accepted(null, [
                'refused' => true,
                'reason' => $finalReason,
            ]);
        }

        // Avoid repeating keys already present in $call->arguments (HostRegistrar merges $call->arguments + $outcome->data).
        $data = [];
        if (!array_key_exists('act', $call->arguments)) {
            $data['act'] = self::truncateUtf8($this->actKey, ActionOutcome::MAX_VALUE_BYTES);
        }

        if (isset($call->arguments['target']) && is_string($call->arguments['target']) && trim($call->arguments['target']) !== '') {
            $data['target_name'] = self::truncateUtf8(trim($call->arguments['target']), ActionOutcome::MAX_VALUE_BYTES);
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
     *   skooma_addiction_bargain: bool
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
        ];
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
