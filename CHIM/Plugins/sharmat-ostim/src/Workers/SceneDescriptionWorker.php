<?php

/**
 * Native CHIM 4 background worker that enriches imported OStim scenes with
 * original {actor0}..{actor4} LLM-generated descriptions in bounded batches.
 */
declare(strict_types=1);

namespace SharmatOStim\Workers;

use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Workers\WorkerInterface;
use Chim\Workers\WorkerLimits;
use Chim\Workers\WorkerReport;
use SharmatOStim\SceneCatalog;
use SharmatOStim\SceneDescriptionGenerator;
use Throwable;

final class SceneDescriptionWorker implements WorkerInterface
{
    public const NAME = 'scene-descriptions';

    public function __construct(
        private readonly PluginContext $context,
        private readonly SceneCatalog $catalog,
        private readonly SceneDescriptionGenerator $generator,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Generates original LLM descriptions for imported OStim scenes.';
    }

    public function pendingUnits(): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }
        return $this->catalog->pendingDescriptionCount($this->context);
    }

    public function run(WorkerLimits $limits): WorkerReport
    {
        if (!$this->isEnabled()) {
            return WorkerReport::idle(self::NAME, 'disabled');
        }

        $batch = $this->catalog->fetchPendingDescriptions($this->context, max(1, min(50, $limits->maxUnits)));
        if ($batch === []) {
            return (new WorkerReport(self::NAME))->finish(0);
        }

        $report = new WorkerReport(self::NAME);
        $attempted = 0;
        foreach ($batch as $row) {
            if ($limits->reached($attempted)) {
                break;
            }
            $attempted++;
            $sceneId = (string) ($row['scene_id'] ?? '');
            try {
                $res = $this->generator->generateOne($this->context, $sceneId, false, $row);
                if (!empty($res['skipped'])) {
                    $report->unitsSkipped++;
                } elseif (!empty($res['ok'])) {
                    $report->unitsDone++;
                } else {
                    $report->addFailure($sceneId, (string) ($res['error'] ?? 'generation_failed'));
                }
            } catch (Throwable $e) {
                $report->addFailure($sceneId, $e->getMessage());
            }
        }

        return $report->finish($this->catalog->pendingDescriptionCount($this->context));
    }

    private function isEnabled(): bool
    {
        try {
            return (bool) $this->context->setting('enabled')
                && (bool) $this->context->setting('background_scene_descriptions');
        } catch (Throwable) {
            return false;
        }
    }
}
