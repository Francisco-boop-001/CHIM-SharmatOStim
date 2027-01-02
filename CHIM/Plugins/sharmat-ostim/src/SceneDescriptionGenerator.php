<?php

/**
 * Original LLM batch scene description generator for imported OStim scenes.
 *
 * Uses the configured scene_desc_llm_connector (falling back to profile_llm_connector
 * then Global connector), respects the 4-tier profile_gen_intensity scale, validates
 * {actor0} placeholder presence, and stores results with source = 'llm_generated'
 * without overwriting user-edited 'custom' scenes unless explicitly forced.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Closure;
use Throwable;

final class SceneDescriptionGenerator
{
    /** @var Closure(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string */
    private Closure $llmRunner;

    /**
     * @param (callable(PluginContext, list<array{role: string, content: string}>, array<string, mixed>): string)|null $llmRunner
     */
    public function __construct(
        private readonly SceneCatalog $catalog,
        private readonly PromptRegistry $prompts,
        ?callable $llmRunner = null,
    ) {
        if ($llmRunner !== null) {
            $this->llmRunner = Closure::fromCallable($llmRunner);
        } else {
            $this->llmRunner = static function (PluginContext $ctx, array $messages, array $options): string {
                $connector = isset($options['connector']) && is_string($options['connector']) ? $options['connector'] : null;
                unset($options['connector']);
                return (string) $ctx->llm()->chat($messages, $connector, $options);
            };
        }
    }

    /**
     * Generates and persists an original 1-2 sentence description for one scene.
     *
     * @param array<string, mixed>|null $sceneRecord Optional pre-fetched record to avoid extra DB lookup.
     * @return array{ok: bool, scene_id: string, description: string, source: string, skipped?: bool, error?: string}
     */
    public function generateOne(
        PluginContext $context,
        string $sceneId,
        bool $force = false,
        ?array $sceneRecord = null,
    ): array {
        $record = $sceneRecord ?? $this->catalog->lookup($context, $sceneId);
        if ($record === null) {
            return ['ok' => false, 'scene_id' => $sceneId, 'description' => '', 'source' => '', 'error' => 'Scene not found.'];
        }
        $src = (string) ($record['source'] ?? '');
        if (!$force && $src === 'custom') {
            return [
                'ok' => true,
                'skipped' => true,
                'scene_id' => (string) $record['scene_id'],
                'description' => (string) ($record['description'] ?? ''),
                'source' => $src,
            ];
        }

        $intensity = IntimacyProfileGenerator::normalizeIntensity(self::safeStringSetting($context, 'profile_gen_intensity', 'sensual'));
        $intensityInfo = IntimacyProfileGenerator::INTENSITY_META[$intensity] ?? IntimacyProfileGenerator::INTENSITY_META['sensual'];
        $system = $this->prompts->render($context, 'scene_desc_generator_system', [
            'intensity_level' => (string) $intensityInfo['level'],
            'intensity_label' => (string) $intensityInfo['label'],
            'intensity_guidance' => $this->prompts->get($context, 'profile_gen_level_' . $intensityInfo['level']),
        ]);

        $actorCount = max(1, min(5, (int) ($record['actor_count'] ?? 2)));
        $actions = is_array($record['actions'] ?? null) ? implode(', ', array_map('strval', $record['actions'])) : '';
        $tags = is_array($record['tags'] ?? null) ? implode(', ', array_map('strval', $record['tags'])) : '';
        $placeholders = implode(', ', array_map(static fn (int $i): string => '{actor' . $i . '}', range(0, $actorCount - 1)));

        $userPrompt = implode("\n", [
            'Scene ID: ' . (string) ($record['scene_id'] ?? $sceneId),
            'Name: ' . (string) ($record['name'] ?? ''),
            'Modpack: ' . (string) ($record['modpack'] ?? ''),
            'Furniture: ' . (string) ($record['furniture'] ?? 'none'),
            "Actor count: {$actorCount} (use placeholders: {$placeholders})",
            'Actions: ' . ($actions !== '' ? $actions : 'none'),
            'Tags: ' . ($tags !== '' ? $tags : 'none'),
            'Write 1-2 crisp, original, present-tense sentences describing the physical pose and motion using {actor0}..{actor' . ($actorCount - 1) . '}. Return ONLY the prose sentence(s).',
        ]);

        $connectorKey = self::resolveConnectorSetting($context);
        $options = ['temperature' => 0.7, 'max_tokens' => 180];
        if ($connectorKey !== null) {
            $options['connector'] = $connectorKey;
        }

        try {
            $raw = ($this->llmRunner)($context, [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $userPrompt],
            ], $options);
        } catch (Throwable $e) {
            return ['ok' => false, 'scene_id' => (string) $record['scene_id'], 'description' => '', 'source' => $src, 'error' => $e->getMessage()];
        }

        $clean = self::cleanOutput($raw);
        if ($clean === '' || !str_contains($clean, '{actor0}')) {
            return [
                'ok' => false,
                'scene_id' => (string) $record['scene_id'],
                'description' => '',
                'source' => $src,
                'error' => 'Model output was empty or missing {actor0} placeholder.',
            ];
        }

        $record['description'] = $clean;
        $record['source'] = 'llm_generated';
        $this->catalog->upsertOne($context, $record);

        return [
            'ok' => true,
            'scene_id' => (string) $record['scene_id'],
            'description' => $clean,
            'source' => 'llm_generated',
        ];
    }

    /**
     * Generates descriptions for up to $limit pending imported_ostim scenes.
     *
     * @return array{done: int, failed: int, skipped: int, remaining: int, errors: list<string>}
     */
    public function generateBatch(PluginContext $context, int $limit = 5): array
    {
        $rows = $this->catalog->fetchPendingDescriptions($context, $limit);
        $done = 0;
        $failed = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $row) {
            $res = $this->generateOne($context, (string) $row['scene_id'], false, $row);
            if (!empty($res['skipped'])) {
                $skipped++;
            } elseif (!empty($res['ok'])) {
                $done++;
            } else {
                $failed++;
                $errors[] = ((string) $row['scene_id']) . ': ' . (string) ($res['error'] ?? 'failed');
            }
        }

        return [
            'done' => $done,
            'failed' => $failed,
            'skipped' => $skipped,
            'remaining' => $this->catalog->pendingDescriptionCount($context),
            'errors' => $errors,
        ];
    }

    private static function cleanOutput(string $raw): string
    {
        $text = trim($raw);
        $text = (string) preg_replace('/^```[a-z]*\s*/i', '', $text);
        $text = (string) preg_replace('/\s*```$/', '', $text);
        $text = trim($text, " \t\n\r\0\x0B\"'");
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text, 'UTF-8') > 600) {
            $text = mb_substr($text, 0, 600, 'UTF-8');
        }
        return $text;
    }

    private static function resolveConnectorSetting(PluginContext $context): ?string
    {
        foreach (['scene_desc_llm_connector', 'profile_llm_connector'] as $key) {
            try {
                $val = $context->setting($key);
                if (is_int($val) && $val > 0) {
                    return $key;
                }
            } catch (Throwable) {
                // ignore
            }
        }
        return null;
    }

    private static function safeStringSetting(PluginContext $context, string $key, string $default): string
    {
        try {
            $val = $context->setting($key);
            return is_string($val) && trim($val) !== '' ? $val : $default;
        } catch (Throwable) {
            return $default;
        }
    }
}
