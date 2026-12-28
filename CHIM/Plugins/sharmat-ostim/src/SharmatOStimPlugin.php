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

    private SentimentGate $sentimentGate;
    private SceneStateTracker $sceneTracker;
    private SceneCatalog $sceneCatalog;

    public function __construct(
        ?SentimentGate $sentimentGate = null,
        ?SceneStateTracker $sceneTracker = null,
        ?SceneCatalog $sceneCatalog = null,
    ) {
        $this->sentimentGate = $sentimentGate ?? new SentimentGate();
        $this->sceneTracker = $sceneTracker ?? new SceneStateTracker();
        $this->sceneCatalog = $sceneCatalog ?? new SceneCatalog();
    }

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();

        foreach (ActionCatalog::all($context, $this->sentimentGate, $this->sceneTracker) as $action) {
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
            Hooks::SAVE_LOADED,
            fn (): mixed => $this->sceneTracker->clearAll($context),
        );

        $registrar->on(
            Hooks::PLAYTHROUGH_STARTED,
            fn (): mixed => $this->sceneTracker->clearAll($context),
        );

        $this->registerSceneRoutes($registrar, $context);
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
     * Adds a concise active-scene prompt section ONLY when the answering NPC is in an OStim scene.
     *
     * @return list<string>
     */
    public function scenePromptLines(PluginContext $context, ContextSectionsPayload $payload): array
    {
        if (!$context->setting('enabled') || $payload->npcCharacterId === null) {
            return [];
        }

        $scene = $this->sceneTracker->findSceneForActor($context, $payload->npcCharacterId, $payload->npcName);
        if ($scene === null) {
            return [];
        }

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

        $npcLower = strtolower(trim((string) ($payload->npcName ?? '')));
        $mouthBusyNames = is_array($scene['mouth_busy_names'] ?? null) ? $scene['mouth_busy_names'] : [];
        if ($npcLower !== '' && in_array($npcLower, $mouthBusyNames, true)) {
            $lines[] = 'Your mouth is currently occupied by an oral or kissing act; keep reactions brief or muffled.';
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
     * Answers CHIM_API.RequestTurn for plugin.sharmat-ostim.actor_orgasm with cooldown enforcement.
     */
    public function onTurnRequested(PluginContext $context, TurnRequestedPayload $payload, int $nowUnix = 0): TurnRequestedPayload
    {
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
     * Mirrors OStim lifecycle context events into saveStore() without dropping or modifying them.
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
            self::EVENT_SCENE_ENDED => $this->sceneTracker->recordSceneEnded($context, $payload->event),
            default => null,
        };

        return $payload;
    }
}
