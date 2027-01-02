<?php

/**
 * Central editable prompt & action-description registry for sharmat-ostim (v0.9.0).
 *
 * Stores ONLY user-customized overrides in globalStore() under "prompt_overrides" so
 * default improvements ship cleanly and resetting any key (or category) restores the
 * built-in wording immediately. Organizes every previously hardcoded prompt, turn
 * instruction, profanity cue, privacy/nudity/worker line, AI profile generator system
 * prompt, and LLM action description into 8 logical categories.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class PromptRegistry
{
    public const STORE_KEY = 'prompt_overrides';

    /** @var array<string, string> In-memory fallback when no globalStore is available. */
    private array $memory = [];

    /** @var array<string, array{category: string, label: string, description: string, placeholders: list<string>, default: string, max_len: int}>|null */
    private static ?array $catalogCache = null;

    /** @var array<string, string>|null */
    private static ?array $defaultsCache = null;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Ordered logical categories for the Prompt Studio UI.
     *
     * @return list<array{id: string, label: string, description: string}>
     */
    public static function categories(): array
    {
        return [
            ['id' => 'in_scene', 'label' => 'In-Scene & Lifecycle', 'description' => 'Active scene cues, mouth-busy, OCum finish, continuity, position changes, pillow talk, and failed action reactions.'],
            ['id' => 'out_of_scene', 'label' => 'Arousal & Courtship', 'description' => 'Afterglow, recent refusals, warm-up arousal states, courtship initiative nudges, and world mood lines.'],
            ['id' => 'privacy', 'label' => 'Privacy & Witnesses', 'description' => 'How discreet, opportunistic, and exhibitionist NPCs react when others are nearby.'],
            ['id' => 'nudity', 'label' => 'Nudity Awareness', 'description' => 'Reactions when the player or NPC is undressed outside an active scene.'],
            ['id' => 'worker', 'label' => 'Paid Worker & Ledger', 'description' => 'Live fee status lines for unpaid, partial, paid, and waived worker sessions.'],
            ['id' => 'turns', 'label' => 'Climax, Barks & Urgent', 'description' => 'Fallback climax instructions, profanity tone cues, Skooma craving barks, and Fertility urgent turns.'],
            ['id' => 'actions', 'label' => 'Action Descriptions', 'description' => 'The exact tool descriptions sent to the LLM — tune when and how NPCs choose each action.'],
            ['id' => 'physical', 'label' => 'CBPC, DDI & Defeat', 'description' => 'Physical touch/spanking reactions, Devious Devices awareness, and Acheron defeat roleplay cues.'],
            ['id' => 'generator', 'label' => 'AI Profile & Scene Gen', 'description' => 'System prompts used when generating NPC intimacy profiles and OStim scene descriptions.'],
        ];
    }

    /**
     * Complete catalog of all editable registry keys with exact defaults matching v0.8.0.
     *
     * @return array<string, array{category: string, label: string, description: string, placeholders: list<string>, default: string, max_len: int}>
     */
    public static function catalog(): array
    {
        if (self::$catalogCache !== null) {
            return self::$catalogCache;
        }
        $genDefault = <<<TXT
You are a character designer for an adult Skyrim roleplay simulation.
Given an NPC's canon/bio details, produce a psychologically believable, distinct intimacy profile as ONE JSON object with NO markdown and NO extra commentary.

Allowed speak_style IDs (pick the sharpest, most distinct match for this character):
{styles}

Other allowed enums:
- profanity_level: {profanity_levels}
- orientation: {orientations}
- relationship_pref: {rel_prefs}
- spousal_status: {spousal_statuses}
- privacy_preference: {privacy_prefs}

Required JSON keys:
{
  "speak_style": "...",
  "speak_style_notes": "1 short sentence on vocal cadence/tone during intimacy",
  "climax_style": "1 short vivid sentence describing this NPC's unmistakable signature climax cry/reaction",
  "profanity_level": "...",
  "orientation": "...",
  "relationship_pref": "...",
  "spousal_status": "...",
  "privacy_preference": "...",
  "afterglow_style": "1 short sentence on how they behave right after intimacy ends",
  "sex_prompt": "2-3 crisp, grounded sentences describing their distinct personality, tempo, emotional style, and boundaries during intimate scenes",
  "normal_kinks": ["2 to 4 lowercase preferences fitting their personality"],
  "normal_kinks_threshold": 35,
  "secret_kinks": ["1 to 3 deeper hidden desires they only share with high trust"],
  "secret_kinks_threshold": 75,
  "hard_limits": ["0 to 2 enforceable limits from: no_anal, no_oral, no_threesome, no_rough, no_public, no_degradation"],
  "is_bold": false
}

Ground every detail in the character's personality, background, occupation, and pride. Do NOT make every character identical, overly eager, or submissive.

Selected Tone Level ({intensity_level}/4 — {intensity_label}):
{intensity_guidance}
TXT;

        return self::$catalogCache = [
            // ---- IN-SCENE & LIFECYCLE ----
            'scene_mouth_busy' => [
                'category' => 'in_scene',
                'label' => 'Mouth Occupied Cue',
                'description' => 'Injected when the NPC is actively performing an oral or kissing animation.',
                'placeholders' => [],
                'default' => 'Your mouth is currently occupied by an oral or kissing act; keep reactions brief or muffled.',
                'max_len' => 600,
            ],
            'scene_ocum_finish' => [
                'category' => 'in_scene',
                'label' => 'OCum Finish Notice',
                'description' => 'Injected after an optional OCum Ascended fluid/finish event during an active scene.',
                'placeholders' => ['orgasmer', 'area_clause', 'target_clause'],
                'default' => 'Recent finish (OCum): {orgasmer} just finished{area_clause}{target_clause}. React naturally to the physical aftermath.',
                'max_len' => 600,
            ],
            'scene_kink_match' => [
                'category' => 'in_scene',
                'label' => 'Active Kink Match Cue',
                'description' => 'Injected when the running OStim scene matches one of the NPC\'s unlocked kinks.',
                'placeholders' => ['kinks'],
                'default' => 'This exact scene hits your preference for: {kinks} — let that heighten your reaction naturally.',
                'max_len' => 600,
            ],
            'scene_continuity_first' => [
                'category' => 'in_scene',
                'label' => 'First Time Together',
                'description' => 'Continuity cue during the pair\'s very first intimate scene in this playthrough.',
                'placeholders' => [],
                'default' => 'Continuity: This is your first intimate scene together in this playthrough.',
                'max_len' => 600,
            ],
            'scene_continuity_repeat' => [
                'category' => 'in_scene',
                'label' => 'Familiar Lovers Continuity',
                'description' => 'Continuity cue when the NPC has shared 3 or more scenes with the player.',
                'placeholders' => ['count', 'favorites'],
                'default' => 'Continuity: You have been intimate {count} times before{favorites}.',
                'max_len' => 600,
            ],
            'scene_married_affair' => [
                'category' => 'in_scene',
                'label' => 'Married / Affair Overlay',
                'description' => 'Injected when a married NPC is intimate with someone other than their spouse.',
                'placeholders' => ['spouses'],
                'default' => 'Relationship note: You are married to {spouses} — let guilt, secrecy, defiance, or boldness color this moment.',
                'max_len' => 600,
            ],
            'scene_fertility_fullterm' => [
                'category' => 'in_scene',
                'label' => 'In-Scene Full-Term Pregnancy',
                'description' => 'Physical continuity note when pregnancy progress is 91%+.',
                'placeholders' => [],
                'default' => 'Physical note: You are full term; be extremely gentle and mindful of the baby.',
                'max_len' => 600,
            ],
            'scene_fertility_pregnant' => [
                'category' => 'in_scene',
                'label' => 'In-Scene Visibly Pregnant',
                'description' => 'Physical continuity note when pregnancy progress is 34–90%.',
                'placeholders' => ['progress'],
                'default' => 'Physical note: You are visibly pregnant ({progress}%); be mindful of your belly and comfort.',
                'max_len' => 600,
            ],
            'scene_fertility_ovulating' => [
                'category' => 'in_scene',
                'label' => 'In-Scene Ovulating',
                'description' => 'Physical note when the NPC is ovulating during an intimate scene.',
                'placeholders' => [],
                'default' => 'Physical note: You are ovulating — heightened arousal and awareness that conception is possible.',
                'max_len' => 600,
            ],
            'scene_change_turn' => [
                'category' => 'in_scene',
                'label' => 'Position Change Turn Instruction',
                'description' => 'Proactive short turn instruction fired on OStim scene_changed (when mouth is free).',
                'placeholders' => ['scene'],
                'default' => 'The position just shifted to: {scene}. React briefly in the moment (one short line, no narration).',
                'max_len' => 800,
            ],
            'scene_pillow_talk_turn' => [
                'category' => 'in_scene',
                'label' => 'Auto Pillow Talk Instruction',
                'description' => 'Proactive opener instruction fired right after scene_ended.',
                'placeholders' => ['scene'],
                'default' => 'You just finished being intimate ({scene}). Share one natural, breathless pillow-talk line right after the scene ends.',
                'max_len' => 800,
            ],
            'action_failed_followup' => [
                'category' => 'in_scene',
                'label' => 'Failed Action Follow-Up',
                'description' => 'Short line instruction when a game-side action fails to launch.',
                'placeholders' => ['action', 'reason'],
                'default' => 'Your attempted {action} action could not be completed ({reason}). React briefly in character to the interruption without inventing a scene that did not start.',
                'max_len' => 800,
            ],

            // ---- OUT OF SCENE: AROUSAL, COURTSHIP & AFTERGLOW ----
            'afterglow_banner' => [
                'category' => 'out_of_scene',
                'label' => 'Afterglow Memory Banner',
                'description' => 'Injected during the post-scene afterglow window (layered with speak style pillow_talk_prompt).',
                'placeholders' => ['scene', 'climax_clause'],
                'default' => 'Afterglow: You just finished being intimate ({scene}){climax_clause}',
                'max_len' => 600,
            ],
            'recent_refusal' => [
                'category' => 'out_of_scene',
                'label' => 'Recent Refusal Continuity',
                'description' => 'Keeps the NPC consistent right after turning down an advance.',
                'placeholders' => ['reason'],
                'default' => 'Recent refusal: You recently turned down an intimate advance ({reason}). Stay consistent unless the mood genuinely shifts.',
                'max_len' => 600,
            ],
            'arousal_state' => [
                'category' => 'out_of_scene',
                'label' => 'Arousal State Line',
                'description' => 'Physical state line injected once rolling arousal reaches 30+.',
                'placeholders' => ['level_text', 'arousal'],
                'default' => 'Physical state: You feel {level_text} (arousal {arousal}/100).',
                'max_len' => 600,
            ],
            'arousal_desc_warm' => [
                'category' => 'out_of_scene',
                'label' => 'Arousal Label (30–54)',
                'description' => 'Short descriptor inserted into {level_text} when mildly warmed up.',
                'placeholders' => [],
                'default' => 'warmed up and receptive',
                'max_len' => 200,
            ],
            'arousal_desc_flushed' => [
                'category' => 'out_of_scene',
                'label' => 'Arousal Label (55–79)',
                'description' => 'Short descriptor inserted into {level_text} when moderately aroused.',
                'placeholders' => [],
                'default' => 'flushed and visibly aroused',
                'max_len' => 200,
            ],
            'arousal_desc_eager' => [
                'category' => 'out_of_scene',
                'label' => 'Arousal Label (80–100)',
                'description' => 'Short descriptor inserted into {level_text} when deeply aroused.',
                'placeholders' => [],
                'default' => 'deeply aroused and eager',
                'max_len' => 200,
            ],
            'courtship_initiative' => [
                'category' => 'out_of_scene',
                'label' => 'Courtship & Initiative Nudge',
                'description' => 'Encourages attracted, unblocked NPCs to flirt or take the first move.',
                'placeholders' => [],
                'default' => 'Initiative: If the moment feels right, do not always wait to be asked — flirt openly, lean closer, or make the first move in your own voice.',
                'max_len' => 600,
            ],
            'world_open_mode' => [
                'category' => 'out_of_scene',
                'label' => 'World Mood — Open Desire',
                'description' => 'Injected when Enable Open Desire Mode is turned on.',
                'placeholders' => [],
                'default' => 'World mood: Open desire mode is active — attraction flows freely between consenting adults, though personal taste and boundaries still apply.',
                'max_len' => 600,
            ],
            'world_bold_mode' => [
                'category' => 'out_of_scene',
                'label' => 'World Mood — Rapid Attraction',
                'description' => 'Injected when Enable Rapid Attraction Mode is turned on.',
                'placeholders' => [],
                'default' => 'World mood: Attraction moves quickly — flirtation and intimacy require less formal courtship, though dislike or hard limits still refuse.',
                'max_len' => 600,
            ],

            // ---- PRIVACY & WITNESSES ----
            'privacy_discreet' => [
                'category' => 'privacy',
                'label' => 'Discreet — Witnesses Present',
                'description' => 'Used when a discreet NPC has 1+ living adult bystanders nearby.',
                'placeholders' => ['names'],
                'default' => 'Privacy: {names} nearby — wait until you are alone before stripping or getting intimate.',
                'max_len' => 600,
            ],
            'privacy_opportunistic_low' => [
                'category' => 'privacy',
                'label' => 'Opportunistic — 1–2 Witnesses',
                'description' => 'Used when an opportunistic NPC senses a small risk of being caught.',
                'placeholders' => ['names'],
                'default' => 'Privacy: {names} nearby — the risk of being caught adds quiet tension; keep voices low.',
                'max_len' => 600,
            ],
            'privacy_opportunistic_crowd' => [
                'category' => 'privacy',
                'label' => 'Opportunistic — 3+ Crowd',
                'description' => 'Used when too many bystanders are around for an opportunistic NPC.',
                'placeholders' => ['names'],
                'default' => 'Privacy: Too many people nearby ({names}) — find somewhere quieter before getting intimate.',
                'max_len' => 600,
            ],
            'privacy_exhibitionist' => [
                'category' => 'privacy',
                'label' => 'Exhibitionist — Witnesses Present',
                'description' => 'Used when an exhibitionist NPC has bystanders nearby.',
                'placeholders' => ['names'],
                'default' => 'Privacy: {names} nearby — the possibility of being seen excites you.',
                'max_len' => 600,
            ],

            // ---- NUDITY AWARENESS ----
            'npc_undressed_self' => [
                'category' => 'nudity',
                'label' => 'NPC Undressed Outside Scene',
                'description' => 'Injected when the NPC themselves is tracked as undressed outside an OStim scene.',
                'placeholders' => [],
                'default' => 'State: You are currently undressed outside a scene — let your posture, voice, and attitude reflect it.',
                'max_len' => 600,
            ],
            'player_naked_attracted' => [
                'category' => 'nudity',
                'label' => 'Player Naked — Attracted / Bold',
                'description' => 'NPC reaction when attracted, bold, or in Open Desire Mode.',
                'placeholders' => [],
                'default' => 'Notice: The player is naked in front of you. React with genuine heat, teasing, or appreciation in character.',
                'max_len' => 600,
            ],
            'player_naked_worker' => [
                'category' => 'nudity',
                'label' => 'Player Naked — Paid Worker',
                'description' => 'NPC reaction for adult worker profiles.',
                'placeholders' => [],
                'default' => 'Notice: The player is naked in front of you. React with professional poise — flirtatiously noting your terms if unpaid.',
                'max_len' => 600,
            ],
            'player_naked_hostile' => [
                'category' => 'nudity',
                'label' => 'Player Naked — Hostile / Negative',
                'description' => 'NPC reaction when negative sentiment meets or exceeds max_negative_block.',
                'placeholders' => [],
                'default' => 'Notice: The player is standing naked in front of you. React with sharp disgust, offense, or hostility.',
                'max_len' => 600,
            ],
            'player_naked_neutral' => [
                'category' => 'nudity',
                'label' => 'Player Naked — Neutral / Modest',
                'description' => 'NPC reaction when neither attracted, hostile, nor a worker.',
                'placeholders' => [],
                'default' => 'Notice: The player is naked in front of you. React naturally with surprise, embarrassment, dry amusement, or disapproval.',
                'max_len' => 600,
            ],

            // ---- PAID WORKER & LEDGER ----
            'worker_unpaid' => [
                'category' => 'worker',
                'label' => 'Worker Status — Unpaid',
                'description' => 'Injected when a paid worker has not yet been paid for this session.',
                'placeholders' => ['type', 'price', 'discount'],
                'default' => 'Role: Adult {type} — UNPAID (rate: {price}g{discount}). You expect payment upfront unless you genuinely waive your fee.',
                'max_len' => 600,
            ],
            'worker_partial' => [
                'category' => 'worker',
                'label' => 'Worker Status — Partial Payment',
                'description' => 'Injected when the player handed over less than the effective price.',
                'placeholders' => ['type', 'paid', 'remaining', 'price', 'discount'],
                'default' => 'Role: Adult {type} — PARTIAL PAYMENT ({paid}g paid, {remaining}g still owed out of {price}g{discount}). Hold off on sex until the rest is paid.',
                'max_len' => 600,
            ],
            'worker_paid' => [
                'category' => 'worker',
                'label' => 'Worker Status — Paid In Full',
                'description' => 'Injected once the full effective fee has been handed over.',
                'placeholders' => ['type', 'paid'],
                'default' => 'Role: Adult {type} — PAID IN FULL ({paid}g received). You are ready to proceed whenever they are.',
                'max_len' => 600,
            ],
            'worker_waived' => [
                'category' => 'worker',
                'label' => 'Worker Status — Waived Fee',
                'description' => 'Injected after GiveFreeService waives the session fee out of fondness.',
                'placeholders' => ['type'],
                'default' => 'Role: Adult {type} — you waived your fee out of fondness for this session.',
                'max_len' => 600,
            ],

            // ---- CLIMAX, BARKS & URGENT TURNS ----
            'climax_self_fallback' => [
                'category' => 'turns',
                'label' => 'Self Climax Fallback Cue',
                'description' => 'Used only if a speak style lacks its own climax_prompt.',
                'placeholders' => [],
                'default' => 'Give a brief, natural, in-character climax reaction.',
                'max_len' => 600,
            ],
            'climax_partner_fallback' => [
                'category' => 'turns',
                'label' => 'Partner Climax Fallback Cue',
                'description' => 'Used only if a speak style lacks its own partner_climax_prompt.',
                'placeholders' => [],
                'default' => 'React breathlessly in character as your partner climaxes.',
                'max_len' => 600,
            ],
            'profanity_clean' => [
                'category' => 'turns',
                'label' => 'Profanity Cue — Clean',
                'description' => 'Appended to climax turns when NPC profanity_level is clean.',
                'placeholders' => [],
                'default' => 'Keep language clean without profanity.',
                'max_len' => 300,
            ],
            'profanity_mild' => [
                'category' => 'turns',
                'label' => 'Profanity Cue — Mild',
                'description' => 'Appended to climax turns when NPC profanity_level is mild.',
                'placeholders' => [],
                'default' => 'Light earthy phrasing only; minimal profanity.',
                'max_len' => 300,
            ],
            'profanity_moderate' => [
                'category' => 'turns',
                'label' => 'Profanity Cue — Moderate',
                'description' => 'Appended to climax turns when NPC profanity_level is moderate.',
                'placeholders' => [],
                'default' => 'Natural adult tone; moderate profanity if it fits.',
                'max_len' => 300,
            ],
            'profanity_explicit' => [
                'category' => 'turns',
                'label' => 'Profanity Cue — Explicit',
                'description' => 'Appended to climax turns when NPC profanity_level is explicit.',
                'placeholders' => [],
                'default' => 'Do not hold back explicit language or profanity.',
                'max_len' => 300,
            ],
            'skooma_owed_bark' => [
                'category' => 'turns',
                'label' => 'Skooma Owed Demand Bark',
                'description' => 'Unprompted bark fired when an unpaid Stage 3 bargain scene ends.',
                'placeholders' => [],
                'default' => 'You just went through with an intimate scene during skooma withdrawal expecting skooma in return and have not been paid yet. Demand the bottle right now.',
                'max_len' => 800,
            ],
            'skooma_stiffed_bark' => [
                'category' => 'turns',
                'label' => 'Skooma Stiffed Callout Bark',
                'description' => 'Unprompted bark fired when the player never pays after 2 turns or 2 game hours.',
                'placeholders' => [],
                'default' => 'You went through with an intimate scene during skooma withdrawal expecting skooma, and the player never paid you. Call them out sharply and refuse further bargains until paid upfront.',
                'max_len' => 800,
            ],
            'skooma_player_high_craving' => [
                'category' => 'turns',
                'label' => 'Skooma Player-High Craving Line',
                'description' => 'Extra line for Stage 3 addicts who see the player is visibly high.',
                'placeholders' => [],
                'default' => 'Seeing them high sharpens your own craving — you cannot help eyeing whether they have a spare bottle.',
                'max_len' => 600,
            ],
            'fertility_turn_labor' => [
                'category' => 'turns',
                'label' => 'Fertility Turn — Labor',
                'description' => 'Urgent dialogue turn instruction when an NPC goes into labor.',
                'placeholders' => [],
                'default' => 'Express the immediate pain, urgency, and emotion of going into labor right now.',
                'max_len' => 600,
            ],
            'fertility_turn_stress' => [
                'category' => 'turns',
                'label' => 'Fertility Turn — Baby Danger',
                'description' => 'Urgent dialogue turn instruction on baby stress/damage events.',
                'placeholders' => [],
                'default' => 'Express genuine fear and urgency for your unborn or infant child in danger.',
                'max_len' => 600,
            ],
            'fertility_turn_loss' => [
                'category' => 'turns',
                'label' => 'Fertility Turn — Loss / Grief',
                'description' => 'Urgent dialogue turn instruction on miscarriage or infant loss.',
                'placeholders' => [],
                'default' => 'Express sincere grief and shock over the loss in character.',
                'max_len' => 600,
            ],

            // ---- LLM ACTION DESCRIPTIONS ----
            'action_desc_StartSex' => ['category' => 'actions', 'label' => 'StartSex', 'description' => 'When NPCs propose vaginal/main OStim sex.', 'placeholders' => [], 'default' => 'Initiate consensual intimacy / sex in OStim with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_StartThreesome' => ['category' => 'actions', 'label' => 'StartThreesome', 'description' => 'When NPCs propose a 3-actor OStim scene.', 'placeholders' => [], 'default' => 'Initiate a consensual threesome scene in OStim with two nearby partners (player and/or NPCs).', 'max_len' => 500],
            'action_desc_StartBlowJob' => ['category' => 'actions', 'label' => 'StartBlowJob', 'description' => 'When NPCs propose oral sex.', 'placeholders' => [], 'default' => 'Initiate an oral sex / blowjob scene in OStim with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_StartAnalSex' => ['category' => 'actions', 'label' => 'StartAnalSex', 'description' => 'When NPCs propose anal sex.', 'placeholders' => [], 'default' => 'Initiate an anal sex scene in OStim with a deeply trusted partner.', 'max_len' => 500],
            'action_desc_StartHandjob' => ['category' => 'actions', 'label' => 'StartHandjob', 'description' => 'When NPCs propose a handjob.', 'placeholders' => [], 'default' => 'Initiate a handjob scene in OStim with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_StartTitfuck' => ['category' => 'actions', 'label' => 'StartTitfuck', 'description' => 'When NPCs propose a boobjob/titfuck.', 'placeholders' => [], 'default' => 'Initiate a boobjob / titfuck scene in OStim with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_StartMassage' => ['category' => 'actions', 'label' => 'StartMassage', 'description' => 'When NPCs propose a sensual massage.', 'placeholders' => [], 'default' => 'Initiate a sensual non-penetrative massage scene in OStim.', 'max_len' => 500],
            'action_desc_Kiss' => ['category' => 'actions', 'label' => 'Kiss', 'description' => 'When NPCs share a standing kiss.', 'placeholders' => [], 'default' => 'Share a brief standing kiss with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_Hug' => ['category' => 'actions', 'label' => 'Hug', 'description' => 'When NPCs share a hug.', 'placeholders' => [], 'default' => 'Share a warm standing hug with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_HoldHands' => ['category' => 'actions', 'label' => 'HoldHands', 'description' => 'When NPCs hold hands.', 'placeholders' => [], 'default' => 'Hold hands affectionately with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_RemoveClothes' => ['category' => 'actions', 'label' => 'RemoveClothes', 'description' => 'When NPCs undress outside a scene.', 'placeholders' => [], 'default' => 'Remove worn clothing (safely tracked so it can be put back on later).', 'max_len' => 500],
            'action_desc_PutOnClothes' => ['category' => 'actions', 'label' => 'PutOnClothes', 'description' => 'When NPCs redress tracked removed clothing.', 'placeholders' => [], 'default' => 'Put back on clothing that was previously removed.', 'max_len' => 500],
            'action_desc_ShiftPosition' => ['category' => 'actions', 'label' => 'ShiftPosition', 'description' => 'When NPCs change positions mid-scene.', 'placeholders' => [], 'default' => 'Transition the active OStim scene to a different position or act you want right now.', 'max_len' => 500],
            'action_desc_AdjustPace' => ['category' => 'actions', 'label' => 'AdjustPace', 'description' => 'When NPCs speed up or slow down mid-scene.', 'placeholders' => [], 'default' => 'Change the tempo of the active OStim scene (slower or faster).', 'max_len' => 500],
            'action_desc_StopScene' => ['category' => 'actions', 'label' => 'StopScene', 'description' => 'When NPCs end an active OStim scene.', 'placeholders' => [], 'default' => 'End the active OStim scene you are currently participating in.', 'max_len' => 500],
            'action_desc_RefuseSex' => ['category' => 'actions', 'label' => 'RefuseSex', 'description' => 'When NPCs decline an intimate advance.', 'placeholders' => [], 'default' => 'Decline an intimate or sexual advance in character without starting a scene.', 'max_len' => 500],
            'action_desc_GiveFreeService' => ['category' => 'actions', 'label' => 'GiveFreeService', 'description' => 'When paid worker NPCs waive their fee out of fondness.', 'placeholders' => [], 'default' => 'Waive your usual fee once out of genuine fondness or affection so you can be intimate without charging gold.', 'max_len' => 500],
            'action_desc_QuitProstitution' => ['category' => 'actions', 'label' => 'QuitProstitution', 'description' => 'When paid worker NPCs leave paid work behind for love.', 'placeholders' => [], 'default' => 'Leave paid work behind for good because you truly love and trust the player.', 'max_len' => 500],
            'action_desc_StartSelfMasturbation' => ['category' => 'actions', 'label' => 'StartSelfMasturbation', 'description' => 'When an NPC initiates a solo OStim scene.', 'placeholders' => [], 'default' => 'Start a solo intimate scene in OStim by yourself.', 'max_len' => 500],
            'action_desc_DrinkBlood' => ['category' => 'actions', 'label' => 'DrinkBlood', 'description' => 'Vampire-only intimate blood-feeding scene.', 'placeholders' => [], 'default' => 'Initiate an intimate vampire blood-feeding scene in OStim with the player or a nearby partner.', 'max_len' => 500],
            'action_desc_AcceptSex' => ['category' => 'actions', 'label' => 'AcceptSex', 'description' => 'Explicit consent decision for player-hotkey-started scenes.', 'placeholders' => [], 'default' => 'Explicitly accept and consent to the intimate scene.', 'max_len' => 500],
            'action_desc_WorshipMaster' => ['category' => 'actions', 'label' => 'WorshipMaster', 'description' => 'Bound NPC kneeling devotion action.', 'placeholders' => [], 'default' => 'Kneel and offer quiet devotion or submission to your master.', 'max_len' => 500],
            'action_desc_AskForFreedom' => ['category' => 'actions', 'label' => 'AskForFreedom', 'description' => 'Bound NPC asking to be released.', 'placeholders' => [], 'default' => 'Ask honestly to be freed from your bond.', 'max_len' => 500],
            'action_desc_AcceptFreedom' => ['category' => 'actions', 'label' => 'AcceptFreedom', 'description' => 'Bound NPC accepting release into independence.', 'placeholders' => [], 'default' => 'Accept your freedom and step out of the bound dynamic.', 'max_len' => 500],
            'action_desc_PoisonMasterFood' => ['category' => 'actions', 'label' => 'PoisonMasterFood', 'description' => 'High-resentment bound NPC opt-in sabotage trap.', 'placeholders' => [], 'default' => 'Secretly prepare a poisoned meal trap out of deep resentment (opt-in roleplay event).', 'max_len' => 500],
            'action_desc_AgreeToGoTraining' => ['category' => 'actions', 'label' => 'AgreeToGoTraining', 'description' => 'Non-sexual FMR NG grown-child training send-off.', 'placeholders' => [], 'default' => 'Agree it is time to leave home and train in a trade (only when training came up in conversation).', 'max_len' => 500],

            // ---- v1.0.0 PROACTIVE BEATS, NPC INVITES, GROUP, BOUND & FMR TRAINING ----
            'scene_start_turn' => ['category' => 'in_scene', 'label' => 'Scene Start Opener', 'description' => 'Short opening line fired when an OStim scene begins.', 'placeholders' => ['scene'], 'default' => 'An intimate scene just began ({scene}). React briefly in the moment — natural, grounded, and in character.', 'max_len' => 600],
            'scene_hotkey_consent_turn' => ['category' => 'in_scene', 'label' => 'Hotkey Consent Decision', 'description' => 'Prompted when the player launches an OStim scene directly by hotkey.', 'placeholders' => ['scene'], 'default' => 'The player just pulled you into an intimate scene ({scene}). Decide right now whether you want it (use AcceptSex) or decline (use RefuseSex), and react in character.', 'max_len' => 600],
            'scene_mid_beat_low' => ['category' => 'in_scene', 'label' => 'Mid-Scene Beat (Low Excitement)', 'description' => 'Timed mid-scene reaction when excitement is under 40%.', 'placeholders' => ['scene', 'excitement'], 'default' => 'You are partway through {scene} (excitement {excitement}%). Give a brief, unhurried breathy line or quiet reaction.', 'max_len' => 600],
            'scene_mid_beat_mid' => ['category' => 'in_scene', 'label' => 'Mid-Scene Beat (Mid Excitement)', 'description' => 'Timed mid-scene reaction when excitement is 40%–74%.', 'placeholders' => ['scene', 'excitement'], 'default' => 'The pace is building in {scene} (excitement {excitement}%). Let out a short, natural gasp or heated remark.', 'max_len' => 600],
            'scene_mid_beat_high' => ['category' => 'in_scene', 'label' => 'Mid-Scene Beat (High Excitement)', 'description' => 'Timed mid-scene reaction when excitement is 75% or higher.', 'placeholders' => ['scene', 'excitement'], 'default' => 'You are close to the edge in {scene} (excitement {excitement}%). Give one raw, breathless line.', 'max_len' => 600],
            'scene_npc_invite_turn' => ['category' => 'turns', 'label' => 'NPC-to-NPC Invite Line', 'description' => 'Short line when an NPC initiates an autonomous OStim invite with another NPC.', 'placeholders' => ['partner'], 'default' => 'You just approached {partner} for an intimate moment. Say one brief, natural inviting line.', 'max_len' => 600],
            'scene_group_dynamic' => ['category' => 'in_scene', 'label' => 'Group Scene Perspective', 'description' => 'Injected during 3+ actor scenes to remind NPCs of every participant.', 'placeholders' => ['partners', 'count'], 'default' => 'Group dynamic: {count} participants are involved ({partners}). Stay aware of everyone in the scene, your feelings toward each partner, and who is watching or touching you.', 'max_len' => 600],
            'bound_freedom_requested' => ['category' => 'out_of_scene', 'label' => 'Freedom Requested Note', 'description' => 'Injected while a bound NPC is waiting to hear whether they are freed.', 'placeholders' => [], 'default' => 'Bound dynamic note: You recently asked for your freedom and are waiting for an answer.', 'max_len' => 500],
            'bound_poison_armed' => ['category' => 'out_of_scene', 'label' => 'Poison Trap Armed Note', 'description' => 'Injected while a resentful bound NPC has armed a food-poison trap.', 'placeholders' => ['poison'], 'default' => 'Bound dynamic note: You secretly armed a poison trap ({poison}) out of resentment; act guarded and do not give yourself away.', 'max_len' => 500],
            'fmr_training_agreed' => ['category' => 'out_of_scene', 'label' => 'FMR Training Agreed Note', 'description' => 'Injected after an FMR NG child agrees to leave for trade training.', 'placeholders' => ['trade'], 'default' => 'Family note: You already agreed to leave home for trade training{trade}.', 'max_len' => 400],

            // ---- AI PROFILE GENERATOR ----
            'profile_generator_system' => [
                'category' => 'generator',
                'label' => 'Profile Generator System Prompt',
                'description' => 'System prompt fed to the LLM when auto-generating NPC intimacy profiles. Keep the JSON keys intact so parsing succeeds.',
                'placeholders' => ['styles', 'profanity_levels', 'orientations', 'rel_prefs', 'spousal_statuses', 'privacy_prefs', 'intensity_level', 'intensity_label', 'intensity_guidance'],
                'default' => $genDefault,
                'max_len' => 6000,
            ],
            'profile_gen_level_1' => [
                'category' => 'generator',
                'label' => 'Generator Level 1 — Tame / Romantic',
                'description' => 'Tone instructions injected when Profile Generator Intensity is set to 1 (tame).',
                'placeholders' => [],
                'default' => 'Write in a romantic, emotionally grounded, tender register. Prefer profanity_level "clean" or "mild". Keep sex_prompt, climax_style, and afterglow_style affectionate and suggestive without graphic or crude wording. Choose softer, connection-driven preferences and realistic boundaries.',
                'max_len' => 1200,
            ],
            'profile_gen_level_2' => [
                'category' => 'generator',
                'label' => 'Generator Level 2 — Sensual / Natural',
                'description' => 'Tone instructions injected when Profile Generator Intensity is set to 2 (sensual).',
                'placeholders' => [],
                'default' => 'Write with natural, grounded adult passion and chemistry. Prefer profanity_level "mild" or "moderate". Make sex_prompt, climax_style, and afterglow_style evocative and sensual with realistic kinks and believable emotional nuance, without gratuitous crudeness.',
                'max_len' => 1200,
            ],
            'profile_gen_level_3' => [
                'category' => 'generator',
                'label' => 'Generator Level 3 — Bold / Explicit',
                'description' => 'Tone instructions injected when Profile Generator Intensity is set to 3 (explicit).',
                'placeholders' => [],
                'default' => 'Write with direct, candid, vividly explicit adult passion. Prefer profanity_level "moderate" or "explicit". Use uninhibited physical detail, sharper kinks, and unabashedly explicit sex_prompt and climax_style true to the character\'s voice and pride.',
                'max_len' => 1200,
            ],
            'profile_gen_level_4' => [
                'category' => 'generator',
                'label' => 'Generator Level 4 — Deeply Vulgar / Raw',
                'description' => 'Tone instructions injected when Profile Generator Intensity is set to 4 (vulgar).',
                'placeholders' => [],
                'default' => 'Write with raw, filthy, unapologetically crude, visceral adult intensity. Favor profanity_level "explicit", unfiltered dirty-talk cadence, intense or taboo kinks, and unrestrained sex_prompt and climax_style — while keeping the NPC\'s distinct psychology, pride, and adult consent boundaries intact.',
                'max_len' => 1200,
            ],
            // ---- physical (CBPC, DDI, Acheron) ----
            'cbpc_contact_affectionate' => [
                'category' => 'physical',
                'label' => 'CBPC Touch — Affectionate',
                'description' => 'Injected when a warm/trusted partner touches or holds an NPC.',
                'placeholders' => ['action', 'zone'],
                'default' => 'The player just made warm physical contact ({action} on your {zone}). Respond naturally with closeness or playful warmth matching your personality.',
                'max_len' => 600,
            ],
            'cbpc_contact_flustered' => [
                'category' => 'physical',
                'label' => 'CBPC Touch — Flustered',
                'description' => 'Injected when a sensitive zone is touched with moderate warmth.',
                'placeholders' => ['action', 'zone'],
                'default' => 'The player unexpectedly made contact ({action}) on your {zone}. React with flustered tension — caught off guard, wavering between boldness and modesty.',
                'max_len' => 600,
            ],
            'cbpc_contact_startled' => [
                'category' => 'physical',
                'label' => 'CBPC Touch — Startled',
                'description' => 'Injected when an NPC is touched or spanked without enough warmth.',
                'placeholders' => ['action', 'zone'],
                'default' => 'The player suddenly made uninvited contact ({action}) on your {zone}. React startled and assert your personal boundary in character.',
                'max_len' => 600,
            ],
            'cbpc_contact_hostile' => [
                'category' => 'physical',
                'label' => 'CBPC Touch — Hostile',
                'description' => 'Injected when an NPC with high negative sentiment is touched.',
                'placeholders' => ['action', 'zone'],
                'default' => 'The player dared to make contact ({action}) on your {zone} despite your hostility toward them. React sharply and angrily.',
                'max_len' => 600,
            ],
            'cbpc_contact_blocked' => [
                'category' => 'physical',
                'label' => 'CBPC Touch — Chastity Blocked',
                'description' => 'Injected when contact is physically blocked by a locked DDI device.',
                'placeholders' => ['action', 'zone', 'blocked_by'],
                'default' => 'The player tried a {action} on your {zone}, but your locked {blocked_by} stopped them cold. React to the teasing barrier.',
                'max_len' => 600,
            ],
            'cbpc_reaction_turn' => [
                'category' => 'physical',
                'label' => 'CBPC Reactive Bark Instruction',
                'description' => 'Short turn instruction sent when CBPC reaction turns are enabled.',
                'placeholders' => ['action', 'zone', 'tone'],
                'default' => 'React briefly right now in character to the player\'s {action} on your {zone} (tone: {tone}). Keep it crisp and immediate.',
                'max_len' => 600,
            ],
            'ddi_chastity_worn' => [
                'category' => 'physical',
                'label' => 'DDI Chastity Worn',
                'description' => 'Injected when an NPC wears a locked chastity belt or bra.',
                'placeholders' => ['items'],
                'default' => 'You are currently wearing a locked {items}, which physically prevents intimate access there until unlocked.',
                'max_len' => 600,
            ],
            'ddi_gag_worn' => [
                'category' => 'physical',
                'label' => 'DDI Gag Worn',
                'description' => 'Injected when an NPC is wearing a Devious Devices gag.',
                'placeholders' => [],
                'default' => 'You are wearing a locked gag right now — your speech is muffled, strained, or reduced to clipped murmurs.',
                'max_len' => 600,
            ],
            'ddi_restraints_worn' => [
                'category' => 'physical',
                'label' => 'DDI Restraints Worn',
                'description' => 'Injected when cuffs, armbinders, yokes, or shackles are worn.',
                'placeholders' => ['items'],
                'default' => 'You are physically restrained by: {items}. Keep your posture and movement grounded in those limits.',
                'max_len' => 600,
            ],
            'ddi_blindfold_worn' => [
                'category' => 'physical',
                'label' => 'DDI Blindfold / Hood Worn',
                'description' => 'Injected when an NPC cannot see due to a blindfold or hood.',
                'placeholders' => [],
                'default' => 'Your vision is blocked by a locked blindfold or hood — rely on sound, breath, and touch alone.',
                'max_len' => 600,
            ],
            'ddi_plugs_worn' => [
                'category' => 'physical',
                'label' => 'DDI Plugs / Clamps Worn',
                'description' => 'Injected when plugs or clamps are worn.',
                'placeholders' => ['items'],
                'default' => 'Beneath your clothing you are wearing: {items}, leaving you constantly aware of every shift and step.',
                'max_len' => 600,
            ],
            'ddi_collar_worn' => [
                'category' => 'physical',
                'label' => 'DDI Collar Worn',
                'description' => 'Injected when an NPC wears a locked DDI collar.',
                'placeholders' => [],
                'default' => 'You wear a locked collar around your throat, a visible reminder of claim or restraint.',
                'max_len' => 600,
            ],
            'acheron_defeated' => [
                'category' => 'physical',
                'label' => 'Acheron Defeated State',
                'description' => 'Injected after an NPC is defeated by the player via Acheron.',
                'placeholders' => ['bound_clause'],
                'default' => 'You were recently defeated in combat by the player and know you are at their mercy{bound_clause}. Stay proud, bitter, wary, or bargaining as fits your character.',
                'max_len' => 600,
            ],
            // ---- scene description generator ----
            'scene_desc_generator_system' => [
                'category' => 'generator',
                'label' => 'Scene Description Generator System Prompt',
                'description' => 'System prompt used by the batch AI scene description generator and worker.',
                'placeholders' => ['intensity_level', 'intensity_label', 'intensity_guidance'],
                'default' => "You write concise, grounded 1-2 sentence animation descriptions for Skyrim OStim scenes.\nAlways write in present tense and refer to participants strictly as {actor0}, {actor1}, etc.\nFocus on concrete physical pose, orientation, furniture, and rhythm.\nDo NOT output markdown, quotes, commentary, or extra labels.\n\nSelected Tone Level ({intensity_level}/4 — {intensity_label}):\n{intensity_guidance}",
                'max_len' => 1500,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultsMap(): array
    {
        if (self::$defaultsCache !== null) {
            return self::$defaultsCache;
        }
        $out = [];
        foreach (self::catalog() as $k => $meta) {
            $out[$k] = $meta['default'];
        }
        return self::$defaultsCache = $out;
    }

    /**
     * @return array<string, string>
     */
    public function getOverrides(PluginContext $context): array
    {
        try {
            $raw = $this->cache !== null
                ? $this->cache->globalGet($context, self::STORE_KEY, [])
                : $context->globalStore()->get(self::STORE_KEY, []);
            if (is_array($raw)) {
                $out = [];
                foreach ($raw as $k => $v) {
                    if (is_string($k) && is_string($v) && trim($v) !== '') {
                        $out[$k] = $v;
                    }
                }
                $this->memory = $out;
                return $out;
            }
        } catch (Throwable) {
            // Fall back to in-memory mirror.
        }
        return $this->memory;
    }

    /**
     * @return array<string, string>
     */
    public function getAll(PluginContext $context): array
    {
        if ($this->cache !== null) {
            /** @var array<string, string> $merged */
            $merged = $this->cache->memo($context, 'derived_global', 'prompt_registry_all', function () use ($context): array {
                $out = self::defaultsMap();
                foreach ($this->getOverrides($context) as $k => $v) {
                    if (isset($out[$k]) && trim($v) !== '') {
                        $out[$k] = $v;
                    }
                }
                return $out;
            });
            return $merged;
        }
        $out = self::defaultsMap();
        foreach ($this->getOverrides($context) as $k => $v) {
            if (isset($out[$k]) && trim($v) !== '') {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public function get(PluginContext $context, string $key): string
    {
        $all = $this->getAll($context);
        return $all[$key] ?? '';
    }

    /**
     * @param array<string, scalar> $vars
     */
    public function render(PluginContext $context, string $key, array $vars = []): string
    {
        $tpl = $this->get($context, $key);
        if ($tpl === '' || $vars === []) {
            return $tpl;
        }
        $replace = [];
        foreach ($vars as $k => $v) {
            $replace['{' . $k . '}'] = (string) $v;
        }
        return strtr($tpl, $replace);
    }

    /**
     * Saves one or more prompt overrides. Empty strings or values matching the built-in
     * default cleanly remove the override so defaults remain tidy.
     *
     * @param array<string, mixed> $updates
     * @return array<string, string> Resulting non-default overrides map.
     */
    public function saveOverrides(PluginContext $context, array $updates): array
    {
        $catalog = self::catalog();
        $overrides = $this->getOverrides($context);

        foreach ($updates as $key => $val) {
            if (!is_string($key) || !isset($catalog[$key]) || !is_string($val)) {
                continue;
            }
            $maxLen = $catalog[$key]['max_len'];
            $clean = trim(str_replace(["\r\n", "\r"], "\n", $val));
            if (strlen($clean) > $maxLen) {
                $clean = mb_strcut($clean, 0, $maxLen, 'UTF-8');
            }
            $defClean = trim(str_replace(["\r\n", "\r"], "\n", $catalog[$key]['default']));
            if ($clean === '' || $clean === $defClean) {
                unset($overrides[$key]);
            } else {
                $overrides[$key] = $clean;
            }
        }

        $this->writeOverrides($context, $overrides);
        return $overrides;
    }

    public function resetKey(PluginContext $context, string $key): void
    {
        $overrides = $this->getOverrides($context);
        if (array_key_exists($key, $overrides)) {
            unset($overrides[$key]);
            $this->writeOverrides($context, $overrides);
        }
    }

    public function resetCategory(PluginContext $context, string $category): void
    {
        $catalog = self::catalog();
        $overrides = $this->getOverrides($context);
        $changed = false;
        foreach ($catalog as $key => $meta) {
            if ($meta['category'] === $category && array_key_exists($key, $overrides)) {
                unset($overrides[$key]);
                $changed = true;
            }
        }
        if ($changed) {
            $this->writeOverrides($context, $overrides);
        }
    }

    public function resetAll(PluginContext $context): void
    {
        $this->writeOverrides($context, []);
    }

    /**
     * Returns flat UI-ready entries for all PromptRegistry keys.
     *
     * @return list<array{key: string, store: string, category: string, label: string, description: string, placeholders: list<string>, value: string, default: string, customized: bool}>
     */
    public function listForUi(PluginContext $context): array
    {
        $overrides = $this->getOverrides($context);
        $items = [];
        foreach (self::catalog() as $key => $meta) {
            $custom = isset($overrides[$key]);
            $items[] = [
                'key' => $key,
                'store' => 'registry',
                'category' => $meta['category'],
                'label' => $meta['label'],
                'description' => $meta['description'],
                'placeholders' => $meta['placeholders'],
                'value' => $custom ? $overrides[$key] : $meta['default'],
                'default' => $meta['default'],
                'customized' => $custom,
            ];
        }
        return $items;
    }

    /**
     * @param array<string, string> $overrides
     */
    private function writeOverrides(PluginContext $context, array $overrides): void
    {
        $this->memory = $overrides;
        try {
            if ($this->cache !== null) {
                $this->cache->globalSet($context, self::STORE_KEY, $overrides);
            } else {
                $context->globalStore()->set(self::STORE_KEY, $overrides);
            }
        } catch (Throwable) {
            // No globalStore available in minimal unit tests.
        }
    }
}
