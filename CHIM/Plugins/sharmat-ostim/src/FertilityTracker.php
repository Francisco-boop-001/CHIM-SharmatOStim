<?php

/**
 * Save-timeline tracker for Fertility Mode Reloaded (current) + FMR NG events.
 *
 * Stored in saveStore() and cleared ONLY on playthrough.started — NEVER on save.loaded,
 * because CHIM 4 scopes saveStore() to the save timeline and pregnancy persists across loads.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class FertilityTracker
{
    public const ACTORS_KEY = 'fertility_actors';
    public const TURN_TIMESTAMPS_KEY = 'fertility_turn_timestamps';
    public const RECENT_TRAGEDY_KEY = 'fertility_recent_tragedy';
    public const TRAINING_AGREED_KEY = 'fmr_training_agreed';

    /** @var array<string, array<string, mixed>> */
    private array $memoryTrainingAgreed = [];

    /** @var array<string, array<string, mixed>> */
    private array $memoryActors = [];

    /** @var array<string, int> */
    private array $memoryTurnTimes = [];

    /** @var array<string, mixed>|null */
    private ?array $memoryTragedy = null;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordConception(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        if ($name === '') {
            return;
        }

        $father = self::cleanString($payload['father_name'] ?? '', 120);
        $actors = $this->readActors($context);
        $key = self::actorKey($name);
        $state = $actors[$key] ?? self::blankState($charId, $name);

        if ($charId > 0) {
            $state['character_id'] = $charId;
        }
        $state['name'] = $name;
        if ($state['stage'] !== 'pregnant') {
            $state['stage'] = 'pregnant';
            $state['progress'] = max(1, (int) $state['progress']);
        }
        if ($father !== '') {
            $state['father_name'] = $father;
        }
        $state['cycle_phase'] = '';
        $state['recovery_day'] = 0;
        $state['recent_events'] = self::appendEvent($state['recent_events'] ?? [], [
            'kind' => 'conception',
            'cause' => $father,
            'health_pct' => 100,
            'at' => $now,
        ]);
        $state['updated_at'] = $now;

        $actors[$key] = $state;
        $this->writeActors($context, $actors);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordStatus(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        if ($name === '') {
            return;
        }

        $stage = strtolower(trim((string) ($payload['stage'] ?? 'cleared')));
        $progress = max(0, min(100, (int) ($payload['progress'] ?? 0)));
        $recoveryDay = max(0, min(30, (int) ($payload['recovery_day'] ?? 0)));
        $cyclePhase = strtolower(trim((string) ($payload['cycle_phase'] ?? '')));
        $father = self::cleanString($payload['father_name'] ?? '', 120);

        $actors = $this->readActors($context);
        $key = self::actorKey($name);
        $state = $actors[$key] ?? self::blankState($charId, $name);

        if ($charId > 0) {
            $state['character_id'] = $charId;
        }
        $state['name'] = $name;

        if ($stage === 'cleared') {
            $state['stage'] = 'cleared';
            $state['progress'] = 0;
            $state['recovery_day'] = 0;
            $state['cycle_phase'] = '';
            $state['father_name'] = '';
        } elseif ($stage === 'pregnant') {
            $state['stage'] = 'pregnant';
            $state['progress'] = max(1, $progress);
            $state['recovery_day'] = 0;
            $state['cycle_phase'] = '';
            if ($father !== '') {
                $state['father_name'] = $father;
            }
        } elseif ($stage === 'recovery') {
            $state['stage'] = 'recovery';
            $state['progress'] = 0;
            $state['recovery_day'] = max(1, $recoveryDay);
            $state['cycle_phase'] = '';
        } elseif ($stage === 'cycle') {
            $state['stage'] = 'cycle';
            $state['progress'] = 0;
            $state['recovery_day'] = 0;
            $state['cycle_phase'] = $cyclePhase;
            $state['father_name'] = '';
        }
        $state['updated_at'] = $now;

        $actors[$key] = $state;
        $this->writeActors($context, $actors);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordLabor(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        if ($name === '') {
            return;
        }

        $actors = $this->readActors($context);
        $key = self::actorKey($name);
        $state = $actors[$key] ?? self::blankState($charId, $name);

        if ($charId > 0) {
            $state['character_id'] = $charId;
        }
        $state['name'] = $name;
        $state['stage'] = 'recovery';
        $state['progress'] = 0;
        $state['recovery_day'] = 1;
        $state['cycle_phase'] = '';
        $state['recent_events'] = self::appendEvent($state['recent_events'] ?? [], [
            'kind' => 'labor',
            'cause' => '',
            'health_pct' => 100,
            'at' => $now,
        ]);
        $state['updated_at'] = $now;

        $actors[$key] = $state;
        $this->writeActors($context, $actors);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordBabyStress(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        if ($name === '') {
            return;
        }

        $kind = strtolower(trim((string) ($payload['event_kind'] ?? 'stress')));
        $cause = self::cleanString($payload['cause'] ?? '', 120);
        $health = max(0, min(100, (int) ($payload['health_pct'] ?? 100)));

        $actors = $this->readActors($context);
        $key = self::actorKey($name);
        $state = $actors[$key] ?? self::blankState($charId, $name);
        if ($charId > 0) {
            $state['character_id'] = $charId;
        }
        $state['name'] = $name;
        $state['recent_events'] = self::appendEvent($state['recent_events'] ?? [], [
            'kind' => in_array($kind, ['stress', 'relief', 'damage', 'status'], true) ? $kind : 'stress',
            'cause' => $cause,
            'health_pct' => $health,
            'at' => $now,
        ]);
        $state['updated_at'] = $now;

        $actors[$key] = $state;
        $this->writeActors($context, $actors);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordBabyLoss(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        if ($name === '') {
            return;
        }

        $eventKind = self::cleanString($payload['event_kind'] ?? 'loss', 40);
        $cause = self::cleanString($payload['cause'] ?? $eventKind, 120);

        $actors = $this->readActors($context);
        $key = self::actorKey($name);
        $state = $actors[$key] ?? self::blankState($charId, $name);
        if ($charId > 0) {
            $state['character_id'] = $charId;
        }
        $state['name'] = $name;
        $state['stage'] = 'cleared';
        $state['progress'] = 0;
        $state['recovery_day'] = 0;
        $state['cycle_phase'] = '';
        $state['father_name'] = '';
        $state['recent_events'] = self::appendEvent($state['recent_events'] ?? [], [
            'kind' => 'loss',
            'cause' => $cause !== '' ? $cause : $eventKind,
            'health_pct' => 0,
            'at' => $now,
        ]);
        $state['updated_at'] = $now;

        $actors[$key] = $state;
        $this->writeActors($context, $actors);

        $this->writeTragedy($context, [
            'summary' => "{$name} lost her unborn or infant child ({$cause})",
            'mother' => $name,
            'killer' => '',
            'at' => $now,
        ]);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function recordTragedy(PluginContext $context, array $event, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        [$charId, $name] = self::extractMother($event, $payload);
        $eventKind = self::cleanString($payload['event_kind'] ?? 'tragedy', 40);
        $kind = self::cleanString($payload['kind'] ?? '', 80);
        $killer = self::cleanString($payload['killer_name'] ?? '', 120);

        $summary = $eventKind === 'mother_death'
            ? "{$name} died while " . ($kind === 'pregnant' ? 'pregnant' : 'caring for her baby')
            : "{$name} suffered a tragedy involving her child" . ($kind !== '' ? " ({$kind})" : '') . ($killer !== '' ? " caused by {$killer}" : '');

        if ($name !== '') {
            $actors = $this->readActors($context);
            $key = self::actorKey($name);
            $state = $actors[$key] ?? self::blankState($charId, $name);
            if ($charId > 0) {
                $state['character_id'] = $charId;
            }
            $state['name'] = $name;
            if ($eventKind === 'mother_death') {
                $state['stage'] = 'cleared';
                $state['progress'] = 0;
            }
            $state['recent_events'] = self::appendEvent($state['recent_events'] ?? [], [
                'kind' => 'tragedy',
                'cause' => $summary,
                'health_pct' => 0,
                'at' => $now,
            ]);
            $state['updated_at'] = $now;
            $actors[$key] = $state;
            $this->writeActors($context, $actors);
        }

        $this->writeTragedy($context, [
            'summary' => $summary,
            'mother' => $name,
            'killer' => $killer,
            'at' => $now,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActorState(PluginContext $context, ?int $characterId, ?string $actorName): ?array
    {
        $actors = $this->readActors($context);
        $needleName = $actorName !== null ? self::actorKey($actorName) : '';

        if ($needleName !== '' && isset($actors[$needleName]) && is_array($actors[$needleName])) {
            return $actors[$needleName];
        }
        if ($characterId !== null && $characterId > 0) {
            foreach ($actors as $state) {
                if (is_array($state) && (int) ($state['character_id'] ?? 0) === $characterId) {
                    return $state;
                }
            }
        }
        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActors(PluginContext $context): array
    {
        $actors = array_values(array_filter($this->readActors($context), 'is_array'));
        usort($actors, static fn (array $a, array $b): int => strcmp(strtolower((string) ($a['name'] ?? '')), strtolower((string) ($b['name'] ?? ''))));
        return $actors;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recentTragedy(PluginContext $context): ?array
    {
        try {
            $raw = $this->saveGet($context, self::RECENT_TRAGEDY_KEY, null);
            return is_array($raw) ? $raw : null;
        } catch (Throwable) {
            return $this->memoryTragedy;
        }
    }

    public function canTriggerTurn(PluginContext $context, int $characterId, int $cooldownSeconds, int $nowUnix = 0): bool
    {
        if ($cooldownSeconds <= 0) {
            return true;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readTurnTimes($context);
        $last = $times[(string) $characterId] ?? 0;
        return ($now - $last) >= $cooldownSeconds;
    }

    public function markTurn(PluginContext $context, int $characterId, int $nowUnix = 0): void
    {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $times = $this->readTurnTimes($context);
        $times[(string) $characterId] = $now;
        $this->memoryTurnTimes = $times;
        try {
            $this->saveSet($context, self::TURN_TIMESTAMPS_KEY, $times);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memoryActors = [];
        $this->memoryTurnTimes = [];
        $this->memoryTragedy = null;
        $this->memoryTrainingAgreed = [];
        try {
            $this->saveSet($context, self::ACTORS_KEY, []);
            $this->saveSet($context, self::TURN_TIMESTAMPS_KEY, []);
            $this->saveSet($context, self::RECENT_TRAGEDY_KEY, null);
            $this->saveSet($context, self::TRAINING_AGREED_KEY, []);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * Records that a trainable FMR NG child agreed to leave home for training.
     */
    public function markTrainingAgreed(PluginContext $context, int $characterId, string $name, string $trade = '', int $nowUnix = 0): void
    {
        $name = trim($name);
        if ($name === '' && $characterId <= 0) {
            return;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $map = $this->readTrainingAgreed($context);
        $key = $name !== '' ? self::actorKey($name) : 'id_' . $characterId;
        $map[$key] = [
            'character_id' => $characterId,
            'name' => $name,
            'trade' => self::cleanString($trade, 120),
            'at' => $now,
        ];
        $this->memoryTrainingAgreed = $map;
        try {
            $this->saveSet($context, self::TRAINING_AGREED_KEY, $map);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getTrainingAgreed(PluginContext $context, ?int $characterId, ?string $name): ?array
    {
        $map = $this->readTrainingAgreed($context);
        $needle = $name !== null ? self::actorKey($name) : '';
        if ($needle !== '' && isset($map[$needle]) && is_array($map[$needle])) {
            return $map[$needle];
        }
        if ($characterId !== null && $characterId > 0) {
            foreach ($map as $rec) {
                if (is_array($rec) && (int) ($rec['character_id'] ?? 0) === $characterId) {
                    return $rec;
                }
            }
        }
        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readTrainingAgreed(PluginContext $context): array
    {
        try {
            $raw = $this->saveGet($context, self::TRAINING_AGREED_KEY, []);
            if (is_array($raw)) {
                $this->memoryTrainingAgreed = $raw;
                return $raw;
            }
        } catch (Throwable) {
            // fallback
        }
        return $this->memoryTrainingAgreed;
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     * @return array{0: int, 1: string}
     */
    private static function extractMother(array $event, array $payload): array
    {
        $charId = 0;
        $name = '';
        $present = is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [];
        foreach ($present as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $role = strtolower((string) ($entry['role'] ?? ''));
            if ($role === 'mother' || $name === '') {
                $charId = is_int($entry['character_id'] ?? null) ? $entry['character_id'] : $charId;
                $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : $name;
                if ($role === 'mother' && $name !== '') {
                    break;
                }
            }
        }
        if ($name === '' && is_string($payload['mother_name'] ?? null)) {
            $name = trim($payload['mother_name']);
        }
        return [$charId, $name];
    }

    /**
     * @return array<string, mixed>
     */
    private static function blankState(int $charId, string $name): array
    {
        return [
            'character_id' => $charId,
            'name' => $name,
            'stage' => 'cleared',
            'progress' => 0,
            'recovery_day' => 0,
            'cycle_phase' => '',
            'father_name' => '',
            'recent_events' => [],
            'updated_at' => 0,
        ];
    }

    /**
     * Keeps the newest 6 recent fertility events per actor.
     *
     * @param mixed $existing
     * @param array<string, mixed> $event
     * @return list<array<string, mixed>>
     */
    private static function appendEvent(mixed $existing, array $event): array
    {
        $list = is_array($existing) ? array_values(array_filter($existing, 'is_array')) : [];
        $list[] = $event;
        if (count($list) > 6) {
            $list = array_slice($list, -6);
        }
        return $list;
    }

    private static function actorKey(string $name): string
    {
        return strtolower(trim($name));
    }

    private static function cleanString(mixed $val, int $maxBytes): string
    {
        if (!is_string($val)) {
            return '';
        }
        $trimmed = trim($val);
        return strlen($trimmed) <= $maxBytes ? $trimmed : mb_strcut($trimmed, 0, $maxBytes, 'UTF-8');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readActors(PluginContext $context): array
    {
        try {
            $raw = $this->saveGet($context, self::ACTORS_KEY, []);
            return is_array($raw) ? $raw : [];
        } catch (Throwable) {
            return $this->memoryActors;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $actors
     */
    private function writeActors(PluginContext $context, array $actors): void
    {
        $this->memoryActors = $actors;
        try {
            $this->saveSet($context, self::ACTORS_KEY, $actors);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @param array<string, mixed> $tragedy
     */
    private function writeTragedy(PluginContext $context, array $tragedy): void
    {
        $this->memoryTragedy = $tragedy;
        try {
            $this->saveSet($context, self::RECENT_TRAGEDY_KEY, $tragedy);
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, int>
     */
    private function readTurnTimes(PluginContext $context): array
    {
        try {
            $raw = $this->saveGet($context, self::TURN_TIMESTAMPS_KEY, []);
            if (!is_array($raw)) {
                return [];
            }
            $out = [];
            foreach ($raw as $k => $v) {
                if (is_numeric($v)) {
                    $out[(string) $k] = (int) $v;
                }
            }
            return $out;
        } catch (Throwable) {
            return $this->memoryTurnTimes;
        }
    }

    private function saveGet(PluginContext $context, string $key, mixed $default = null): mixed
    {
        return $this->cache !== null
            ? $this->cache->saveGet($context, $key, $default)
            : $context->saveStore()->get($key, $default);
    }

    private function saveSet(PluginContext $context, string $key, mixed $value): void
    {
        if ($this->cache !== null) {
            $this->cache->saveSet($context, $key, $value);
        } else {
            $context->saveStore()->set($key, $value);
        }
    }
}
