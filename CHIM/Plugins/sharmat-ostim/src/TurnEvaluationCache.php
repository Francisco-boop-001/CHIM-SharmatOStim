<?php

/**
 * O(1)-memory lazy turn snapshot shared across all action descriptions,
 * filterContextSections(), and promptSection callbacks of ONE dialogue turn.
 *
 * Automatically resets whenever the turn key (context + playthrough + npc + gamets + name)
 * changes so memory stays strictly bounded and stale values never cross turns.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\PluginContext;

final class TurnEvaluationCache
{
    private string $activeKey = '';

    /** @var array<string, mixed> */
    private array $values = [];

    /** @var array<string, bool> */
    private array $present = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Activates (or reuses) the snapshot for the current turn payload.
     */
    public function bind(PluginContext $context, ContextSectionsPayload $payload): void
    {
        $key = spl_object_id($context)
            . '|' . ($this->cache !== null ? $this->cache->version() : 0)
            . '|' . $payload->playthroughId
            . '|' . (string) ($payload->npcCharacterId ?? 0)
            . '|' . $payload->gamets
            . '|' . strtolower(trim((string) ($payload->npcName ?? '')));
        if ($key !== $this->activeKey) {
            $this->activeKey = $key;
            $this->values = [];
            $this->present = [];
        }
    }

    /**
     * Returns a lazily computed slot for the active turn.
     *
     * @param callable(): mixed $loader
     */
    public function get(PluginContext $context, ContextSectionsPayload $payload, string $slot, callable $loader): mixed
    {
        $this->bind($context, $payload);
        if (isset($this->present[$slot])) {
            return $this->values[$slot];
        }
        $val = $loader();
        $this->present[$slot] = true;
        $this->values[$slot] = $val;
        return $val;
    }

    /**
     * Drops one slot or resets the active turn snapshot completely.
     */
    public function invalidate(?string $slot = null): void
    {
        if ($slot === null) {
            $this->activeKey = '';
            $this->values = [];
            $this->present = [];
            return;
        }
        unset($this->present[$slot], $this->values[$slot]);
    }
}
