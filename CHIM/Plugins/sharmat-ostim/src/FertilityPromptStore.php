<?php

/**
 * Stores customizable Fertility Mode prompt templates in globalStore().
 *
 * Placeholders supported (case-insensitive):
 *   {npc}, {player}, {father}, {mother}, {progress}, {recovery_day},
 *   {cause}, {health}, {killer}, {children}
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class FertilityPromptStore
{
    public const STORE_KEY = 'fertility_prompts';

    /** @var array<string, string> */
    private const DEFAULTS = [
        // Pregnancy & recovery stages
        'tri1' => '{npc} is in her first trimester ({progress}% pregnant){father_clause}. Subtle fatigue, occasional nausea, and mood shifts are natural, though normal travel and intimacy remain possible.',
        'tri2' => '{npc} is visibly pregnant in her second trimester ({progress}%){father_clause}. She can feel the baby moving and is mindful of strain and comfort.',
        'tri3' => '{npc} is heavily pregnant in her third trimester ({progress}%){father_clause}. Moving takes more effort, and she is protective of her unborn child.',
        'fullterm' => '{npc} is at full term ({progress}%){father_clause} and could go into labor at any time. Birth is imminent and dominates her thoughts.',
        'recovery' => '{npc} is in postpartum recovery (day {recovery_day}) after giving birth. She is still sore and resting, with a newborn on her mind.',

        // Cycle phases (follicular is intentionally omitted as the neutral baseline)
        'cycle_menses' => '{npc} is currently menstruating and may feel cramps, lower energy, or mild irritability.',
        'cycle_ovulation' => '{npc} is ovulating (peak fertility). Her desire runs noticeably warmer and she knows conception is possible right now.',
        'cycle_pms' => '{npc} is in her luteal/PMS phase; patience may run a little thinner and emotions sit closer to the surface.',

        // Recent events (time-windowed)
        'event_conception' => 'Recent event: {npc} recently conceived a child{father_clause}. Keep reactions grounded in her personality and feelings toward the father.',
        'event_labor' => 'Recent event: {npc} just went into labor and gave birth. Pain, relief, exhaustion, and emotion over the newborn are immediate.',
        'event_stress' => 'Recent event: {npc}\'s baby is under stress ({cause}; health {health}%). She is worried and wants to get clear of the hazard.',
        'event_relief' => 'Recent event: {npc}\'s baby is out of immediate danger ({cause}). She feels relieved.',
        'event_damage' => 'Recent event: {npc}\'s baby was hurt ({cause}; health {health}%). Fear and urgency outweigh ordinary small talk.',
        'event_loss' => 'Recent event: {npc} suffered a heartbreaking loss ({cause}). Grief and shock linger heavily; do not shrug it off casually.',
        'event_tragedy' => 'Grim news: {cause}. React according to your closeness to those involved without repeating the same lament every reply.',

        // Optional FMR NG lineage context
        'family_parent' => 'Family: {npc} is a parent of {children}.',
        'family_grown_child' => 'Family: {npc} is the grown child of {mother} and {father}.',
    ];

    /** @var array<string, string> Fallback in-memory mirror for tests when no store is persisted. */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * @return array<string, string>
     */
    public function getAll(PluginContext $context): array
    {
        if ($this->cache !== null) {
            /** @var array<string, string> $all */
            $all = $this->cache->memo($context, 'derived_global', 'fertility_prompts_all', fn (): array => $this->loadAll($context));
            return $all;
        }
        return $this->loadAll($context);
    }

    /**
     * @return array<string, string>
     */
    private function loadAll(PluginContext $context): array
    {
        $saved = $this->readOverrides($context);
        $merged = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $defaultText) {
            if (isset($saved[$key]) && is_string($saved[$key]) && trim($saved[$key]) !== '') {
                $merged[$key] = trim($saved[$key]);
            }
        }
        return $merged;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, string>
     */
    public function save(PluginContext $context, array $overrides): array
    {
        $clean = [];
        foreach (self::DEFAULTS as $key => $defaultText) {
            if (!array_key_exists($key, $overrides)) {
                continue;
            }
            $val = is_string($overrides[$key]) ? trim($overrides[$key]) : '';
            if ($val !== '' && $val !== $defaultText) {
                $clean[$key] = strlen($val) <= 2000 ? $val : mb_strcut($val, 0, 2000, 'UTF-8');
            }
        }

        $this->memory = $clean;
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($context, self::STORE_KEY, $clean);
            } else {
                $context->globalStore()->set(self::STORE_KEY, $clean);
            }
        } catch (Throwable) {
            // No store available.
        }

        return $this->getAll($context);
    }

    /**
     * @return array<string, string>
     */
    public function reset(PluginContext $context): array
    {
        $this->memory = [];
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($context, self::STORE_KEY, []);
            } else {
                $context->globalStore()->set(self::STORE_KEY, []);
            }
        } catch (Throwable) {
            // No store available.
        }
        return self::DEFAULTS;
    }

    /**
     * Renders placeholders case-insensitively.
     *
     * @param array<string, string|int> $vars
     */
    public static function render(string $template, array $vars): string
    {
        $father = trim((string) ($vars['father'] ?? ''));
        $vars['father_clause'] = $father !== '' ? " (father: {$father})" : '';

        $rendered = preg_replace_callback(
            '/\{([a-z_]+)\}/i',
            static function (array $m) use ($vars): string {
                $key = strtolower($m[1]);
                return array_key_exists($key, $vars) ? (string) $vars[$key] : $m[0];
            },
            $template,
        );

        return trim(preg_replace('/\s+/', ' ', (string) ($rendered ?? $template)) ?? $template);
    }

    /**
     * @return array<string, string>
     */
    private function readOverrides(PluginContext $context): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->globalGet($context, self::STORE_KEY, [])
                : $context->globalStore()->get(self::STORE_KEY, []);
            return is_array($raw) ? $raw : [];
        } catch (Throwable) {
            return $this->memory;
        }
    }
}
