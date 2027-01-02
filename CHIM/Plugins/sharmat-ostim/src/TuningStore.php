<?php

/**
 * Central typed tuning store for sharmat-ostim gates, action toggles, prompt-injection
 * switches, arousal curves, witness/privacy rules, worker/bound thresholds, and turn
 * word caps (v0.10.0).
 *
 * Persists ONLY non-default overrides in globalStore() under "tuning_overrides" so
 * default improvements ship cleanly and resetting any key, category, or everything
 * immediately restores built-in values.
 *
 * Hard safety invariants (protected minors, personal hard_limits, asexual orientation
 * on sexual acts, and the negative sentiment ceiling) are NEVER bypassable via tuning.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class TuningStore
{
    public const STORE_KEY = 'tuning_overrides';

    /** @var array<string, bool|int> In-memory fallback when no globalStore is available. */
    private array $memory = [];

    /** @var array<string, bool|int>|null */
    private static ?array $defaultsCache = null;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Ordered logical categories for the Gates & Rules studio.
     *
     * @return list<array{id: string, label: string, description: string}>
     */
    public static function categories(): array
    {
        return [
            [
                'id' => 'action_toggles',
                'label' => 'Action Matrix',
                'description' => 'Enable or disable each of the 18 LLM-offered actions individually, plus Bold and Skooma threshold modifiers.',
            ],
            [
                'id' => 'injections',
                'label' => 'Prompt Injections',
                'description' => 'Toggle every individual prompt block on or off independently, plus OCum window and continuity thresholds.',
            ],
            [
                'id' => 'arousal_tuning',
                'label' => 'Arousal & Nudity',
                'description' => 'Tune arousal gains per act, Desire bonus multiplier, decay/reset points, cooldowns, tiers, courtship, and nudity floors.',
            ],
            [
                'id' => 'privacy_rules',
                'label' => 'Privacy & Witnesses',
                'description' => 'Tune bystander detection radius, opportunistic crowd cap, undressing witness checks, and creature filtering.',
            ],
            [
                'id' => 'worker_rules',
                'label' => 'Worker & Bound',
                'description' => 'Tune paid-worker affinity discount tiers, GiveFreeService / QuitProstitution unlock thresholds, and bound disposition cutoffs.',
            ],
            [
                'id' => 'turn_limits',
                'label' => 'Turn Word Caps',
                'description' => 'Maximum spoken word counts for proactive orgasm, position change, pillow talk, fertility, skooma bark, and failed-action turns.',
            ],
        ];
    }

    /**
     * Complete typed schema (77 knobs across 6 categories).
     *
     * @return array<string, array{
     *   category: string,
     *   label: string,
     *   description: string,
     *   type: 'bool'|'int',
     *   default: bool|int,
     *   min?: int,
     *   max?: int,
     *   unit?: string
     * }>
     */
    public static function schema(): array
    {
        $actionLabels = [
            'StartSex' => ['StartSex', 'Offer vaginal / general sex initiation action.'],
            'StartThreesome' => ['StartThreesome', 'Offer three-actor scene initiation action.'],
            'StartBlowJob' => ['StartBlowJob', 'Offer oral sex / blowjob initiation action.'],
            'StartAnalSex' => ['StartAnalSex', 'Offer trust-gated anal sex initiation action.'],
            'StartHandjob' => ['StartHandjob', 'Offer handjob initiation action.'],
            'StartTitfuck' => ['StartTitfuck', 'Offer boobjob / titfuck initiation action.'],
            'StartMassage' => ['StartMassage', 'Offer sensual massage initiation action.'],
            'Kiss' => ['Kiss', 'Offer standing kiss action.'],
            'Hug' => ['Hug', 'Offer standing hug action.'],
            'HoldHands' => ['HoldHands', 'Offer hand-holding affection action.'],
            'RemoveClothes' => ['RemoveClothes', 'Offer undressing action (respects privacy rules).'],
            'PutOnClothes' => ['PutOnClothes', 'Offer redressing action.'],
            'ShiftPosition' => ['ShiftPosition', 'Offer in-scene position shift direction action.'],
            'AdjustPace' => ['AdjustPace', 'Offer in-scene tempo adjustment action.'],
            'StopScene' => ['StopScene', 'Offer action to end an active OStim scene.'],
            'RefuseSex' => ['RefuseSex', 'Offer in-character refusal action without starting a scene.'],
            'GiveFreeService' => ['GiveFreeService', 'Offer one-session fee waiver action for affectionate workers.'],
            'QuitProstitution' => ['QuitProstitution', 'Offer permanent exit-from-paid-work action for devoted partners.'],
            'StartSelfMasturbation' => ['StartSelfMasturbation', 'Offer solo OStim scene initiation action.'],
            'DrinkBlood' => ['DrinkBlood', 'Offer vampire-only blood-feeding scene action.'],
            'AcceptSex' => ['AcceptSex', 'Offer explicit consent action for hotkey-started scenes.'],
            'WorshipMaster' => ['WorshipMaster', 'Offer bound kneeling devotion action.'],
            'AskForFreedom' => ['AskForFreedom', 'Offer bound ask-for-freedom action.'],
            'AcceptFreedom' => ['AcceptFreedom', 'Offer bound accept-freedom release action.'],
            'PoisonMasterFood' => ['PoisonMasterFood', 'Offer opt-in resentful bound food-poisoning trap action.'],
            'AgreeToGoTraining' => ['AgreeToGoTraining', 'Offer non-sexual FMR NG grown-child training send-off action.'],
        ];

        $schema = [];
        foreach ($actionLabels as $wire => [$lbl, $desc]) {
            $schema['enable_action_' . $wire] = [
                'category' => 'action_toggles',
                'label' => $lbl,
                'description' => $desc,
                'type' => 'bool',
                'default' => true,
            ];
        }

        // Action threshold modifiers
        $schema['bold_mode_discount_pct'] = [
            'category' => 'action_toggles',
            'label' => 'Bold Mode Threshold Discount',
            'description' => 'Percentage reduction applied to sentiment thresholds when Rapid Attraction (bold_mode) or per-NPC bold is active.',
            'type' => 'int',
            'default' => 50,
            'min' => 0,
            'max' => 90,
            'unit' => '%',
        ];
        $schema['skooma_l1_threshold_drop'] = [
            'category' => 'action_toggles',
            'label' => 'Skooma Stage 1 Threshold Drop',
            'description' => 'Points subtracted from Hug, Kiss, and Sex thresholds during Stage 1 euphoria.',
            'type' => 'int',
            'default' => 10,
            'min' => 0,
            'max' => 50,
            'unit' => 'pts',
        ];
        $schema['skooma_l2_threshold_drop'] = [
            'category' => 'action_toggles',
            'label' => 'Skooma Stage 2 Threshold Drop',
            'description' => 'Points subtracted from Hug, Kiss, and Sex thresholds during Stage 2 wired peak.',
            'type' => 'int',
            'default' => 20,
            'min' => 0,
            'max' => 60,
            'unit' => 'pts',
        ];
        $schema['skooma_l2_anal_drop'] = [
            'category' => 'action_toggles',
            'label' => 'Skooma Stage 2 Anal Trust Drop',
            'description' => 'Points subtracted from Anal Trust threshold during Stage 2 wired peak.',
            'type' => 'int',
            'default' => 10,
            'min' => 0,
            'max' => 50,
            'unit' => 'pts',
        ];

        // Prompt Injection Switches (16 keys)
        $injections = [
            'inject_scene_description' => ['In-Scene Description', 'Inject current OStim scene name, furniture, and synthesized description.'],
            'inject_mouth_busy' => ['Mouth Occupied Cue', 'Inject brief/muffled reaction cue when performing oral or kissing acts.'],
            'inject_ocum_finish' => ['OCum Finish Notice', 'Inject aftermath line after an optional OCum Ascended finish event.'],
            'inject_speak_style' => ['Speak Style & Demeanor', 'Inject NPC intimate voice, profanity level, style direction, and sex_prompt.'],
            'inject_kinks' => ['Unlocked Kinks', 'Inject sentiment-unlocked normal and secret kinks during active scenes.'],
            'inject_kink_matches' => ['Active Kink-to-Scene Match', 'Inject heightened reaction cue when the running animation hits an unlocked kink.'],
            'inject_continuity' => ['Lived History Continuity', 'Inject first-time or familiar-lover repeat scene cues and favorite acts.'],
            'inject_in_scene_fertility' => ['In-Scene Fertility Cue', 'Inject pregnancy trimester or ovulation notes during active scenes.'],
            'inject_afterglow' => ['Afterglow Pillow-Talk Banner', 'Inject post-scene afterglow context during the configured afterglow window.'],
            'inject_recent_refusal' => ['Recent Refusal Continuity', 'Inject reminder when the NPC recently refused an advance.'],
            'inject_arousal_state' => ['Arousal Warm-Up State', 'Inject physical warm-up descriptor once arousal crosses the warm tier.'],
            'inject_role_overlays' => ['Role Overlays (Worker / Bound)', 'Inject adult worker rates/motivations and bound dynamic disposition lines.'],
            'inject_married_affair' => ['Married Affair Cue', 'Inject discreet/guilty cue when a married NPC is intimate without their spouse.'],
            'inject_world_mood' => ['World Mode Mood Line', 'Inject Open Desire / Rapid Attraction world-level atmosphere line.'],
        ];
        foreach ($injections as $key => [$lbl, $desc]) {
            $schema[$key] = [
                'category' => 'injections',
                'label' => $lbl,
                'description' => $desc,
                'type' => 'bool',
                'default' => true,
            ];
        }
        $schema['ocum_window_seconds'] = [
            'category' => 'injections',
            'label' => 'OCum Notice TTL',
            'description' => 'How long an OCum finish notice stays injected after firing.',
            'type' => 'int',
            'default' => 120,
            'min' => 15,
            'max' => 600,
            'unit' => 'sec',
        ];
        $schema['continuity_repeat_min_scenes'] = [
            'category' => 'injections',
            'label' => 'Repeat Lover Scene Threshold',
            'description' => 'Minimum completed scenes together before the repeat-lovers continuity cue injects.',
            'type' => 'int',
            'default' => 3,
            'min' => 2,
            'max' => 20,
            'unit' => 'scenes',
        ];

        // Arousal Curve & Nudity (18 keys)
        $arousal = [
            'arousal_desire_bonus_pct' => ['Arousal → Desire Bonus', 'Percentage of session arousal (0–100) added to effective Desire.', 50, 0, 100, '%'],
            'arousal_gain_hug' => ['Gain: Hug / Hold Hands', 'Arousal added when Hug or HoldHands succeeds.', 10, 0, 50, 'pts'],
            'arousal_gain_kiss' => ['Gain: Kiss / Massage', 'Arousal added when Kiss or StartMassage succeeds.', 18, 0, 50, 'pts'],
            'arousal_gain_undress' => ['Gain: Remove Clothes', 'Arousal added when RemoveClothes succeeds.', 15, 0, 50, 'pts'],
            'arousal_gain_dialogue' => ['Gain: Warm Dialogue', 'Arousal added per rate-limited warm out-of-scene turn.', 4, 0, 30, 'pts'],
            'arousal_gain_naked' => ['Gain: Player Naked', 'Arousal added when an attracted NPC notices the player undressed.', 8, 0, 40, 'pts'],
            'arousal_gain_scene_change' => ['Gain: Position Change', 'Arousal added when an active OStim scene shifts positions.', 8, 0, 40, 'pts'],
            'arousal_scene_start_floor' => ['Scene Start Arousal Floor', 'Minimum arousal set when a participant enters an OStim scene.', 60, 0, 100, 'pts'],
            'arousal_orgasm_reset' => ['Post-Orgasm Reset Level', 'Arousal level set immediately after an actor orgasms.', 15, 0, 100, 'pts'],
            'arousal_refusal_penalty' => ['Refusal Arousal Penalty', 'Arousal subtracted when an NPC executes RefuseSex.', 25, 0, 100, 'pts'],
            'arousal_dialogue_cooldown_sec' => ['Dialogue Gain Cooldown', 'Minimum real seconds between warm-dialogue arousal gains.', 45, 0, 600, 'sec'],
            'arousal_naked_cooldown_sec' => ['Player-Naked Gain Cooldown', 'Minimum real seconds between player-naked arousal gains.', 120, 0, 600, 'sec'],
            'arousal_dialogue_min_warmth' => ['Dialogue Gain Min Warmth', 'Minimum Affection, Desire, or Love needed for warm-dialogue gain.', 30, 0, 100, 'pts'],
            'arousal_tier_warm' => ['Warm Tier Floor', 'Arousal threshold for injecting the warmed-up descriptor.', 30, 5, 90, 'pts'],
            'arousal_tier_flushed' => ['Flushed Tier Floor', 'Arousal threshold for injecting the flushed descriptor.', 55, 10, 95, 'pts'],
            'arousal_tier_eager' => ['Eager Tier Floor', 'Arousal threshold for injecting the deeply-aroused descriptor.', 80, 15, 100, 'pts'],
            'courtship_min_arousal' => ['Courtship Nudge Arousal Floor', 'Session arousal required to trigger the courtship initiative nudge.', 35, 0, 100, 'pts'],
            'naked_attracted_min_sentiment' => ['Player-Naked Attraction Floor', 'Minimum Desire/Affection/Love for an attracted reaction to player nudity.', 35, 0, 100, 'pts'],
        ];
        foreach ($arousal as $key => [$lbl, $desc, $def, $min, $max, $unit]) {
            $schema[$key] = [
                'category' => 'arousal_tuning',
                'label' => $lbl,
                'description' => $desc,
                'type' => 'int',
                'default' => $def,
                'min' => $min,
                'max' => $max,
                'unit' => $unit,
            ];
        }

        // Privacy & Witnesses (4 keys)
        $schema['witness_distance_max'] = [
            'category' => 'privacy_rules',
            'label' => 'Witness Detection Radius',
            'description' => 'Maximum game-unit distance for a nearby actor to count as a privacy witness.',
            'type' => 'int',
            'default' => 750,
            'min' => 100,
            'max' => 3000,
            'unit' => 'units',
        ];
        $schema['opportunistic_max_witnesses'] = [
            'category' => 'privacy_rules',
            'label' => 'Opportunistic Crowd Limit',
            'description' => 'Maximum witnesses an opportunistic NPC tolerates before blocking (blocks strictly above this count).',
            'type' => 'int',
            'default' => 2,
            'min' => 0,
            'max' => 10,
            'unit' => 'bystanders',
        ];
        $schema['witness_blocks_undress'] = [
            'category' => 'privacy_rules',
            'label' => 'Witnesses Block RemoveClothes',
            'description' => 'When enabled, discreet/over-limit witnesses block RemoveClothes as well as sexual acts.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['witness_ignore_creatures'] = [
            'category' => 'privacy_rules',
            'label' => 'Ignore Creatures As Witnesses',
            'description' => 'Exclude horses, dogs, and monsters from bystander privacy counts.',
            'type' => 'bool',
            'default' => true,
        ];

        // Worker & Bound Rules (11 keys)
        $worker = [
            'worker_discount_tier1_affection' => ['Discount Tier 1 Affection', 'Minimum Affection for the first worker fee discount tier.', 40, 0, 100, 'pts'],
            'worker_discount_tier1_pct' => ['Discount Tier 1 Percent', 'Percentage discount applied at Tier 1.', 10, 0, 90, '%'],
            'worker_discount_tier2_affection' => ['Discount Tier 2 Affection', 'Minimum Affection for the second worker fee discount tier.', 60, 0, 100, 'pts'],
            'worker_discount_tier2_pct' => ['Discount Tier 2 Percent', 'Percentage discount applied at Tier 2.', 20, 0, 90, '%'],
            'worker_discount_tier3_warmth' => ['Discount Tier 3 Warmth', 'Minimum max(Love, Affection) for the highest worker discount tier.', 80, 0, 100, 'pts'],
            'worker_discount_tier3_pct' => ['Discount Tier 3 Percent', 'Percentage discount applied at Tier 3.', 50, 0, 95, '%'],
            'worker_waive_min_warmth' => ['GiveFreeService Min Warmth', 'Minimum max(Love, Affection) required to offer a one-session fee waiver.', 65, 0, 100, 'pts'],
            'worker_quit_min_love' => ['QuitProstitution Min Love', 'Minimum Love required for a worker to offer leaving paid work.', 80, 0, 100, 'pts'],
            'worker_quit_min_affection' => ['QuitProstitution Min Affection', 'Minimum Affection required for a worker to offer leaving paid work.', 75, 0, 100, 'pts'],
            'bound_eager_min_love' => ['Bound Eager Disposition Love', 'Minimum max(Love, Affection) for eager bound climax/scene disposition.', 60, 0, 100, 'pts'],
            'bound_reluctant_min_neg' => ['Bound Reluctant Negative Floor', 'Minimum Resentment/Hate/Fear for reluctant bound disposition.', 50, 0, 100, 'pts'],
        ];
        foreach ($worker as $key => [$lbl, $desc, $def, $min, $max, $unit]) {
            $schema[$key] = [
                'category' => 'worker_rules',
                'label' => $lbl,
                'description' => $desc,
                'type' => 'int',
                'default' => $def,
                'min' => $min,
                'max' => $max,
                'unit' => $unit,
            ];
        }

        // Turn Word Caps (6 keys)
        $turns = [
            'max_words_orgasm' => ['Orgasm Reaction Max Words', 'Word cap for self and partner climax reaction turns.', 30, 8, 60, 'words'],
            'max_words_scene_change' => ['Position Change Max Words', 'Word cap for proactive OStim position-change reactions.', 24, 8, 60, 'words'],
            'max_words_scene_start' => ['Scene Start Max Words', 'Word cap for proactive OStim scene-start openers.', 24, 8, 60, 'words'],
            'max_words_mid_scene' => ['Mid-Scene Beat Max Words', 'Word cap for timed mid-scene excitement reaction beats.', 18, 8, 60, 'words'],
            'max_words_npc_invite' => ['NPC-to-NPC Invite Max Words', 'Word cap for autonomous NPC-to-NPC invite lines.', 26, 8, 60, 'words'],
            'max_words_pillow_talk' => ['Pillow Talk Max Words', 'Word cap for automatic post-scene pillow-talk openers.', 28, 8, 60, 'words'],
            'max_words_fertility' => ['Fertility Turn Max Words', 'Word cap for urgent labor, baby-stress, and loss reaction turns.', 30, 8, 60, 'words'],
            'max_words_skooma_bark' => ['Skooma Bark Max Words', 'Word cap for unprompted Skooma craving, owed, and stiffed barks.', 28, 8, 60, 'words'],
            'max_words_failed_action' => ['Failed Action Max Words', 'Word cap for in-character follow-ups when an action fails to start.', 30, 8, 60, 'words'],
        ];
        foreach ($turns as $key => [$lbl, $desc, $def, $min, $max, $unit]) {
            $schema[$key] = [
                'category' => 'turn_limits',
                'label' => $lbl,
                'description' => $desc,
                'type' => 'int',
                'default' => $def,
                'min' => $min,
                'max' => $max,
                'unit' => $unit,
            ];
        }

        // v1.0.0 live excitement, proactive scene beats, hotkey consent, NPC invites, bound & Sap collapse
        $schema['enable_excitement_sync'] = [
            'category' => 'arousal_tuning',
            'label' => 'Sync Live OStim / OSLA Excitement',
            'description' => 'Push arousal floors to OStim/OSLAroused and mirror live scene excitement back into ArousalTracker.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['sap_collapse_enabled'] = [
            'category' => 'arousal_tuning',
            'label' => 'Sleeping Tree Sap Collapse',
            'description' => 'Trigger collapse stupor on a second Sleeping Tree Sap dose (auto-rouses after sap_collapse_hours).',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['sap_collapse_hours'] = [
            'category' => 'arousal_tuning',
            'label' => 'Sap Collapse Duration',
            'description' => 'In-game hours before a collapsed Sleeping Tree Sap actor rouses automatically.',
            'type' => 'int',
            'default' => 2,
            'min' => 1,
            'max' => 24,
            'unit' => 'hrs',
        ];
        $schema['enable_scene_start_turns'] = [
            'category' => 'action_toggles',
            'label' => 'Proactive Scene Start Opener',
            'description' => 'Fire a short opening line when an OStim scene begins.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['enable_mid_scene_beats'] = [
            'category' => 'action_toggles',
            'label' => 'Timed Mid-Scene Reaction Beats',
            'description' => 'Fire excitement-scaled mid-scene reactions on scene_pulse ticks (skips mouth_busy actors).',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['mid_scene_beat_cooldown_sec'] = [
            'category' => 'action_toggles',
            'label' => 'Mid-Scene Beat Cooldown',
            'description' => 'Minimum real seconds between timed mid-scene reaction beats per NPC.',
            'type' => 'int',
            'default' => 35,
            'min' => 15,
            'max' => 180,
            'unit' => 'sec',
        ];
        $schema['require_hotkey_consent'] = [
            'category' => 'action_toggles',
            'label' => 'Hotkey Scene Consent Beat',
            'description' => 'When the player launches a scene directly via hotkey, prompt the NPC to AcceptSex or RefuseSex.',
            'type' => 'bool',
            'default' => false,
        ];
        $schema['enable_npc_invite_turns'] = [
            'category' => 'action_toggles',
            'label' => 'NPC-to-NPC Invite Turns',
            'description' => 'Respond to autonomous ostim_npc_invite events with a short inviting turn.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['inject_group_dynamics'] = [
            'category' => 'injections',
            'label' => 'Group Scene Perspective',
            'description' => 'Inject multi-partner awareness framing during 3+ actor OStim scenes.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['enable_bound_poison'] = [
            'category' => 'worker_rules',
            'label' => 'Allow Bound PoisonMasterFood',
            'description' => 'Opt-in roleplay toggle enabling PoisonMasterFood for severely resentful bound NPCs.',
            'type' => 'bool',
            'default' => false,
        ];
        $schema['bound_poison_min_neg'] = [
            'category' => 'worker_rules',
            'label' => 'Bound Poison Min Negative',
            'description' => 'Minimum Resentment/Hate/Fear required before PoisonMasterFood is offered.',
            'type' => 'int',
            'default' => 70,
            'min' => 40,
            'max' => 100,
            'unit' => 'pts',
        ];
        $schema['bound_freedom_min_trust'] = [
            'category' => 'worker_rules',
            'label' => 'Bound AskForFreedom Min Trust',
            'description' => 'Minimum Trust required for a bound NPC to peacefully ask for freedom.',
            'type' => 'int',
            'default' => 65,
            'min' => 20,
            'max' => 100,
            'unit' => 'pts',
        ];
        $schema['cbpc_ttl_seconds'] = [
            'category' => 'injections',
            'label' => 'CBPC Contact TTL',
            'description' => 'Seconds a recent CBPC touch/spank remains in NPC prompt context.',
            'type' => 'int',
            'default' => 45,
            'min' => 10,
            'max' => 300,
            'unit' => 's',
        ];
        $schema['cbpc_reaction_cooldown_sec'] = [
            'category' => 'turn_limits',
            'label' => 'CBPC Reaction Turn Cooldown',
            'description' => 'Minimum seconds between proactive spoken reactions to CBPC touch/spanking per NPC.',
            'type' => 'int',
            'default' => 15,
            'min' => 3,
            'max' => 120,
            'unit' => 's',
        ];
        $schema['cbpc_arousal_gain_sensitive'] = [
            'category' => 'arousal_tuning',
            'label' => 'CBPC Sensitive Touch Arousal Gain',
            'description' => 'Arousal points gained on welcomed sensitive-zone contact.',
            'type' => 'int',
            'default' => 6,
            'min' => 0,
            'max' => 30,
            'unit' => 'pts',
        ];
        $schema['ddi_enforce_chastity_gates'] = [
            'category' => 'action_toggles',
            'label' => 'DDI Chastity Action Gates',
            'description' => 'Block penetrating/titfuck OStim actions when a locked DDI chastity belt or bra is worn.',
            'type' => 'bool',
            'default' => true,
        ];
        $schema['acheron_defeat_ttl_sec'] = [
            'category' => 'worker_rules',
            'label' => 'Acheron Defeat Context TTL',
            'description' => 'Seconds a recent Acheron combat defeat stays active in NPC prompt context.',
            'type' => 'int',
            'default' => 3600,
            'min' => 300,
            'max' => 86400,
            'unit' => 's',
        ];

        return $schema;
    }

    /**
     * @return array<string, bool|int>
     */
    public static function defaults(): array
    {
        if (self::$defaultsCache !== null) {
            return self::$defaultsCache;
        }
        $out = [];
        foreach (self::schema() as $k => $meta) {
            $out[$k] = $meta['default'];
        }
        return self::$defaultsCache = $out;
    }

    /**
     * Reads only persisted non-default overrides.
     *
     * @return array<string, bool|int>
     */
    public function getOverrides(PluginContext $context): array
    {
        $raw = $this->readRaw($context);
        $schema = self::schema();
        $clean = [];
        foreach ($raw as $k => $v) {
            if (!isset($schema[$k])) {
                continue;
            }
            $norm = self::normalizeValue($schema[$k], $v);
            if ($norm !== $schema[$k]['default']) {
                $clean[$k] = $norm;
            }
        }
        return $clean;
    }

    /**
     * Returns defaults merged with persisted overrides.
     *
     * @return array<string, bool|int>
     */
    public function getAll(PluginContext $context): array
    {
        if ($this->cache !== null) {
            /** @var array<string, bool|int> $merged */
            $merged = $this->cache->memo($context, 'derived_global', 'tuning_all', fn (): array => array_merge(self::defaults(), $this->getOverrides($context)));
            return $merged;
        }
        return array_merge(self::defaults(), $this->getOverrides($context));
    }

    public function getBool(PluginContext $context, string $key, bool $fallback = true): bool
    {
        $all = $this->getAll($context);
        if (!array_key_exists($key, $all)) {
            return $fallback;
        }
        return (bool) $all[$key];
    }

    public function getInt(PluginContext $context, string $key, int $fallback = 0): int
    {
        $all = $this->getAll($context);
        if (!array_key_exists($key, $all)) {
            return $fallback;
        }
        return (int) $all[$key];
    }

    public function isActionEnabled(PluginContext $context, string $wireName): bool
    {
        $key = 'enable_action_' . $wireName;
        $schema = self::schema();
        if (!isset($schema[$key])) {
            return true;
        }
        return $this->getBool($context, $key, true);
    }

    /**
     * Validates, clamps, and persists updates (dropping entries equal to default).
     *
     * @param array<string, mixed> $updates
     * @return array<string, bool|int> The resulting persisted overrides map.
     */
    public function saveOverrides(PluginContext $context, array $updates): array
    {
        $schema = self::schema();
        $current = $this->getOverrides($context);
        foreach ($updates as $k => $v) {
            if (!is_string($k) || !isset($schema[$k])) {
                continue;
            }
            $norm = self::normalizeValue($schema[$k], $v);
            if ($norm === $schema[$k]['default']) {
                unset($current[$k]);
            } else {
                $current[$k] = $norm;
            }
        }
        $this->writeRaw($context, $current);
        return $current;
    }

    public function resetKey(PluginContext $context, string $key): void
    {
        $current = $this->getOverrides($context);
        if (array_key_exists($key, $current)) {
            unset($current[$key]);
            $this->writeRaw($context, $current);
        }
    }

    public function resetCategory(PluginContext $context, string $category): void
    {
        $schema = self::schema();
        $current = $this->getOverrides($context);
        $changed = false;
        foreach ($schema as $k => $meta) {
            if ($meta['category'] === $category && array_key_exists($k, $current)) {
                unset($current[$k]);
                $changed = true;
            }
        }
        if ($changed) {
            $this->writeRaw($context, $current);
        }
    }

    public function resetAll(PluginContext $context): void
    {
        $this->writeRaw($context, []);
    }

    /**
     * Returns UI-ready metadata rows with current value and customized flag.
     *
     * @return list<array<string, mixed>>
     */
    public function listForUi(PluginContext $context): array
    {
        $overrides = $this->getOverrides($context);
        $rows = [];
        foreach (self::schema() as $key => $meta) {
            $val = array_key_exists($key, $overrides) ? $overrides[$key] : $meta['default'];
            $row = [
                'key' => $key,
                'category' => $meta['category'],
                'label' => $meta['label'],
                'description' => $meta['description'],
                'type' => $meta['type'],
                'default' => $meta['default'],
                'value' => $val,
                'customized' => array_key_exists($key, $overrides),
            ];
            if ($meta['type'] === 'int') {
                $row['min'] = $meta['min'] ?? 0;
                $row['max'] = $meta['max'] ?? 100;
                $row['unit'] = $meta['unit'] ?? '';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param array{type: 'bool'|'int', default: bool|int, min?: int, max?: int} $meta
     */
    private static function normalizeValue(array $meta, mixed $value): bool|int
    {
        if ($meta['type'] === 'bool') {
            if (is_bool($value)) {
                return $value;
            }
            if (is_string($value)) {
                $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                return $parsed ?? (bool) $meta['default'];
            }
            if (is_numeric($value)) {
                return ((int) $value) !== 0;
            }
            return (bool) $meta['default'];
        }

        if (!is_numeric($value)) {
            return (int) $meta['default'];
        }
        $n = (int) round((float) $value);
        $min = $meta['min'] ?? 0;
        $max = $meta['max'] ?? 10000;
        return max($min, min($max, $n));
    }

    /**
     * @return array<string, mixed>
     */
    private function readRaw(PluginContext $context): array
    {
        try {
            $stored = $this->cache !== null
                ? $this->cache->globalGet($context, self::STORE_KEY)
                : $context->globalStore()->get(self::STORE_KEY);
            if (is_array($stored)) {
                $this->memory = $stored;
                return $stored;
            }
        } catch (Throwable) {
            // In-memory fallback when no globalStore is available.
        }
        return $this->memory;
    }

    /**
     * @param array<string, bool|int> $overrides
     */
    private function writeRaw(PluginContext $context, array $overrides): void
    {
        $this->memory = $overrides;
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($context, self::STORE_KEY, $overrides);
            } else {
                $context->globalStore()->set(self::STORE_KEY, $overrides);
            }
        } catch (Throwable) {
            // Ignore when no globalStore is available.
        }
    }
}
