<?php

/**
 * Native CHIM 4 background worker that gradually generates intimacy profiles
 * for managed adult NPCs lacking one, with failure backoff so broken LLM calls
 * never thrash the supervisor.
 */
declare(strict_types=1);

namespace SharmatOStim\Workers;

use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Workers\WorkerInterface;
use Chim\Workers\WorkerLimits;
use Chim\Workers\WorkerReport;
use Closure;
use SharmatOStim\IntimacyProfileGenerator;
use SharmatOStim\IntimacyProfileStore;
use SharmatOStim\RequestCache;
use SharmatOStim\SentimentGate;
use Throwable;

final class ProfileBackfillWorker implements WorkerInterface
{
    public const NAME = 'profile-backfill';
    public const BACKOFF_KEY = 'profile_worker_backoff';
    public const BACKOFF_SECONDS = 3600;

    /** @var Closure(PluginContext): list<array{character_id: int, name: string}> */
    private Closure $npcLister;

    /**
     * @param (callable(PluginContext): list<array{character_id: int, name: string}>)|null $npcLister
     */
    public function __construct(
        private readonly PluginContext $context,
        private readonly IntimacyProfileStore $profileStore,
        private readonly IntimacyProfileGenerator $generator,
        private readonly ?RequestCache $cache = null,
        ?callable $npcLister = null,
    ) {
        if ($npcLister !== null) {
            $this->npcLister = Closure::fromCallable($npcLister);
        } else {
            $this->npcLister = static function (PluginContext $ctx): array {
                try {
                    $rows = $ctx->core()->npcs()->list('', 200, 0);
                    $out = [];
                    foreach (is_array($rows) ? $rows : [] as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $cid = (int) ($r['characterId'] ?? ($r['character_id'] ?? ($r['id'] ?? 0)));
                        $nm = trim((string) ($r['name'] ?? ($r['npc_name'] ?? '')));
                        if ($cid > 0 && $nm !== '') {
                            $out[] = ['character_id' => $cid, 'name' => $nm];
                        }
                    }
                    return $out;
                } catch (Throwable) {
                    return [];
                }
            };
        }
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Backfills intimacy profiles for managed adult NPCs lacking one.';
    }

    public function pendingUnits(): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }
        return count($this->findPending(time()));
    }

    public function run(WorkerLimits $limits): WorkerReport
    {
        if (!$this->isEnabled()) {
            return WorkerReport::idle(self::NAME, 'disabled');
        }

        $now = time();
        $pending = $this->findPending($now);
        if ($pending === []) {
            return (new WorkerReport(self::NAME))->finish(0);
        }

        $report = new WorkerReport(self::NAME);
        $backoff = $this->readBackoff();
        $backoffDirty = false;
        $attempted = 0;

        foreach ($pending as $npc) {
            if ($limits->reached($attempted)) {
                break;
            }
            $attempted++;
            $cid = (int) $npc['character_id'];
            try {
                $res = $this->generator->generate($this->context, $cid, force: false, nowUnix: $now);
                $status = (string) ($res['status'] ?? '');
                if (!empty($res['ok'])) {
                    if ($status === 'exists' || $status === 'protected_user') {
                        $report->unitsSkipped++;
                    } else {
                        $report->unitsDone++;
                        if (isset($backoff[(string) $cid])) {
                            unset($backoff[(string) $cid]);
                            $backoffDirty = true;
                        }
                    }
                } elseif ($status === 'blocked_minor') {
                    $report->unitsSkipped++;
                    $backoff[(string) $cid] = $now + self::BACKOFF_SECONDS;
                    $backoffDirty = true;
                } else {
                    $report->addFailure("npc:{$cid}", (string) ($res['error'] ?? ($status !== '' ? $status : 'failed')));
                    $backoff[(string) $cid] = $now + self::BACKOFF_SECONDS;
                    $backoffDirty = true;
                }
            } catch (Throwable $e) {
                $report->addFailure("npc:{$cid}", $e->getMessage());
                $backoff[(string) $cid] = $now + self::BACKOFF_SECONDS;
                $backoffDirty = true;
            }
        }

        if ($backoffDirty) {
            $this->writeBackoff($backoff);
        }

        $remaining = max(0, count($pending) - $attempted);
        return $report->finish($remaining);
    }

    private function isEnabled(): bool
    {
        try {
            return (bool) $this->context->setting('enabled')
                && (bool) $this->context->setting('intimacy_profiles_enabled')
                && (bool) $this->context->setting('background_auto_profiling');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array{character_id: int, name: string}>
     */
    private function findPending(int $now): array
    {
        $backoff = $this->readBackoff();
        $out = [];
        foreach (($this->npcLister)($this->context) as $npc) {
            $cid = (int) ($npc['character_id'] ?? 0);
            $name = (string) ($npc['name'] ?? '');
            if ($cid <= 0 || SentimentGate::isProtectedMinorName($name)) {
                continue;
            }
            if ((int) ($backoff[(string) $cid] ?? 0) > $now) {
                continue;
            }
            if ($this->profileStore->get($this->context, $cid) !== null) {
                continue;
            }
            $out[] = ['character_id' => $cid, 'name' => $name];
        }
        return $out;
    }

    /**
     * @return array<string, int>
     */
    private function readBackoff(): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->globalGet($this->context, self::BACKOFF_KEY, [])
                : $this->context->globalStore()->get(self::BACKOFF_KEY, []);
            return is_array($raw) ? $raw : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, int> $backoff
     */
    private function writeBackoff(array $backoff): void
    {
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($this->context, self::BACKOFF_KEY, $backoff);
            } else {
                $this->context->globalStore()->set(self::BACKOFF_KEY, $backoff);
            }
        } catch (Throwable) {
            // ignore
        }
    }
}
