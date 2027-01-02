# CHIM — ShARMAT/OStim, Fertility & Skooma

*Living intimacy simulation, sentiment gates, in-scene direction, uploadable scene database, per-NPC sexual personalities & kinks with LLM auto-generation, Fertility Mode Reloaded integration, Skooma & substances with native TTS voice FX, and noticeably fewer stale locks.*

![A candlelit Nordic inn chamber at dusk: on an oak table sit two pewter goblets, a glowing ruby-violet glass skooma bottle, an open leather journal with a crimson ribbon, and a wax seal; beside the hearth, a bearded Nord rests his hand gently on the knee of a dark-haired companion with her fur-trimmed shawl slipped off her shoulders as they share a quiet glance beneath a small framed portrait of a deadpan emo llama.](CHIM/Plugins/sharmat-ostim/assets/cover.png)

Brings ShARMAT Alpha's full vision over to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`.

**Release: [v1.1.0 — offline-tested, open for community playtesting](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v1.1.0).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v1.1.0/Chim4SharmatOStim-v1.1.0.zip). Static checks, Caprica bytecode verification, hot-path benchmarks, and **615 unit tests** pass.

*This is an independent CHIM 4 rebuild without `AIAgent.esp` or core PHP edits. Because it has been thoroughly verified offline but still needs real Skyrim SE mileage, playtesters are very welcome — if you try `v1.1.0` in game, please open an issue with your `chim.log` lines and what worked or felt off.*

## What is new in v1.1.0

- **Extreme Hot-Path Optimization (`27×` / `12×` faster simulated Postgres, `0` sync writes):**
  - Shared per-request write-through `RequestCache` with a 1-query `keys('')` negative-miss index (`storeKeys` / `saveStoreKeys`, live Postgres `0.46 ms` / `1.01 ms`) and monotonic `$mutationVersion`.
  - O(1) lazy `TurnEvaluationCache` shared across all 28 action checks, `filterContextSections()`, and all 4 prompt sections — auto-invalidated on any write.
  - **Zero** synchronous DB writes during `dialogue.context.sections` (`SkoomaTracker::recordClock(..., persist: false)`, `FertilityLineageReader::resolvePath(..., persist: false)`, and deferred player-naked arousal gains flushed in `onDialogueReplyCompleted()`).
  - Lazy prompt template loading (skips `SkoomaPromptStore` / `FertilityPromptStore` reads when no actor state applies) and bulk `IN (...)` pre-fetching in `SceneCatalog::upsertBatch()`.
  - Measured via `tools/bench-hot-path.php --assert-optimized` (`v1.0.5` → `v1.1.0`):
    - **Out-of-scene:** `213 → 8` reads (`-96.2%`), `2 → 0` writes, `325.5 ms → 12.0 ms` sim Postgres, `2.72 ms → 0.35 ms` PHP p95 (`439 → 49` setting reads).
    - **In-scene:** `113 → 10` reads (`-91.2%`), `2 → 0` writes, `175.5 ms → 15.0 ms` sim Postgres, `2.12 ms → 0.21 ms` PHP p95.
- **CBPC Touch / Grab / Spanking Reactions (zero `JContainers`):**
  - Listens to `CBPCPlayerCollisionWithFemaleEvent`, `CBPCPlayerCollisionWithMaleEvent`, `CBPCPlayerGenitalCollisionWithFemaleEvent`, and `CBPCPlayerGenitalCollisionWithMaleEvent` (auto-enabled on VR, opt-in on flatscreen via `cbpc_flatscreen_allow`).
  - Zone mapping, spank motion gating, DDI chastity blocking, sentiment-classified reaction tones (`affectionate`, `flustered`, `startled`, `hostile`, `blocked`), cooldowns, and optional short reaction turns.
- **Devious Devices (`DDI`) + Acheron Defeat Soft-Hooks:**
  - Soft-bound via `Game.GetModByName` / `Game.GetFormFromFile` (compile-only stubs `Acheron.*` and `zadLibs.*` are **never** shipped; `CHIM_SharmatOStim.esp` stays `487 B` `Skyrim.esm`-only ESL).
  - 21-device `zadLibs` keyword scan, chastity action gates (`StartSex`, `StartAnalSex`, `StartThreesome`, `StartSelfMasturbation`, `StartTitfuck`), optional gag `SetMouthBusy`, and unique-adult Acheron defeat tracking with optional `acheron_auto_bind`.
- **Native CHIM 4 Background Workers & AI Scene Descriptions:**
  - Registers two scheduled `Chim\Workers\WorkerInterface` workers in `plugin.json`: **`profile-backfill`** (`300 s`, with 1-hour failure backoff and minor skipping) and **`scene-descriptions`** (`600 s`).
  - `SceneDescriptionGenerator` generates original `{actor0}..{actor4}` descriptions respecting the 4-level `profile_gen_intensity` tone selector and protecting `custom` scenes unless forced (persisted with `source='llm_generated'`).
  - New **Workers & Physical** tab (8th tab) with Wake / Run Small Batch (3) controls and live CBPC / DDI / Acheron state inspector + Clear actions, plus per-row **AI Describe** and **Generate 5 Missing Descriptions** buttons in **OStim Scenes**.
- **Solo NPC / Skyrim `1.5.97` + `OStim v7-5-0-3` Hardening (rolled in from local `v1.0.5`):**
  - Replaced `OActorUtil.CreateArray` with `OActorUtil.ToArray(...)` in `ReadSlotActors` & `CompactActors` with non-null guards (fixes `actor_state_refused` / `needs a character with the role initiator` on solo scenes).
- **Totals in `v1.1.0`:** **28 actions**, **16/16 context event types** (`17` `SendContextEvent` call sites), **32 ModEvents**, **2 background workers**, **105 typed tuning knobs**, **9 prompt categories**, **8-tab Web UI**. No ESP changes from `v0.1.0`.

## What is new in v1.0.4

- **Fixes Silent Proactive Scene Turns (`startTurn()` Contract):**
  - Removed `'rechat' => false` from all **6** `GameService::SHORT` `startTurn()` calls (`dispatchCravingBark`, `onScenePulse`, `maybeDispatchSceneStartTurn`, `maybeDispatchSceneChangeTurn`, `maybeDispatchPillowTalkTurn`, and `web/api.php` `test_bark`), which CHIM 4's `HostGameService::startTurn()` strictly rejects with `InvalidArgumentException`.
  - Clamped all `startTurn()` `max_words` caps to CHIM 4's limit (`60`, previously `120` in 3 spots) and added warning logs on caught `startTurn()` failures instead of silently swallowing them.
- **Moves Resolved-Actor Lifecycle Work to `game.event.recorded`:**
  - `onGameEventReceived()` now only mirrors fast `active_scenes` state before CHIM resolves `rid` → `character_id` + `name`.
  - All resolved-actor logic (proactive turns, `SyncExcitement`, arousal, intimacy memory, worker settlement, Skooma bargains, Fertility tracking, and `npc.action`/`player.action` physical facts) now runs once in `onGameEventRecorded()`, eliminating empty `nonPlayerEntries()` and `player.action` double-execution.
- **CSV Parsing, Internal Action Guard & Dual-Event Dedup (Updated `.pex`):**
  - Switched remaining `is_array()` checks on `participants` and `mouth_busy_names` in `SharmatOStimPlugin.php` and `IntimacyMemory.php` to `SceneStateTracker::parseCsvOrArray()` / `extractLowerList()`.
  - Exempted internal `SyncExcitement` from failed-action NPC speech follow-ups in `onActionCompleted()`, coordinated `scene_started` + `scene_changed` cooldowns, and added 5-second per-thread `scene_ended` dedup in `SceneStateTracker`.
  - Updated `CHIM_SharmatOStimQuest.psc` with mid-save-safe `_threadLastEndedAt[8]` dedup + pre-latent flag clearing in `HandleThreadEnd()` (stops duplicate `scene_ended` from `ostim_thread_end` + `ostim_end`) and early `Return` in `HandleSceneChanged()` after `EmitSceneStarted()`.
- **Hardened Unit Tests (`559/559` PASS):**
  - `FakeGameService` now enforces CHIM 4's real `HostGameService` `startTurn()` / `runAction()` contract, with 14 new `v1.0.4` regression tests covering raw `rid`-only → resolved two-stage delivery, CSV `mouth_busy_names` skipping, duplicate `scene_ended` suppression, and `SyncExcitement` guarding.
- **No ESP changes from `v0.1.0`.**

## What is new in v1.0.3

- **PrismaUI-First CHIM 4 Native UI/UX Redesign (`web/index.php` & `web/npc.php`):**
  - Switched both plugin pages to CHIM 4's exact native obsidian / warm-amber / antique-gold Palette A (`--chim-bg`, `--chim-surface-1..3`, `--chim-border`, `--chim-text`, `--chim-gold`, `--chim-accent`) and opted plugin buttons out of `buttons.css` `!important` overrides via `chim-btn`.
  - Removed the redundant outer `max-width: 1240px` frame and duplicate header so CHIM 4's `page-shell.css` owns the layout cleanly across both desktop browsers and Skyrim's PrismaUI overlay.
  - Added a persisted **`Standard | PrismaUI`** segmented scale toggle (`localStorage['sharmat_ostim_ui_scale']`, default `PrismaUI`: `16px` body, `44px` controls, `38px` row actions, `21–22px` checkboxes, `24px` range sliders) synced across `web/index.php` and the inline NPC editor iframe.
  - Reordered tabs live-first (**`NPC Profiles`** default → **`Skooma & Substances`** → **`Fertility & Pregnancy`** → **`History`** → **`Prompts & Tuning`** → **`Gates & Rules`** → **`OStim Scenes`**, lazy-loaded).
  - Replaced the fixed `780px` iframe with a `scrolling="no"` rAF-throttled `ResizeObserver` auto-sizer (eliminating double scrollbars and `ResizeObserver` loop warnings), widened search inputs, and prevented checkbox label wrapping at narrow widths.
- **No ESP or Papyrus changes from `v1.0.2`.**

## What is new in v1.0.2

- **Full CHIM 4.0.3 Event Schema & Strict `roles` Compatibility:**
  - Verified all 13 `event_types` directly against CHIM 4.0.3's `EventTypeDefinition::fromPlugin()` and strict `roles` checks:
    - Declared `hotkey_started`, `npc_only`, `excitement_avg`, `participants`, and `mouth_busy_names` as scalar fields (`string`/`boolean`/`integer`) on `scene_started`, `scene_changed`, and `scene_pulse`, and switched Papyrus serialization from disallowed JSON arrays to comma-separated strings (`BuildParticipantsCsv`, `BuildMouthBusyCsv`).
    - Tightened `roles` to guaranteed roles only (`["initiator"]` for scene lifecycle/pulse, `["actor"]` for `actor_orgasm`/`ocum_event`, `["mother"]` for `fertility_tragedy`, `["initiator", "partner"]` for `npc_invite`) so solo/Estrus, 2-actor, and 3–4 actor scenes are never refused (extra roles in `characters_present` are still accepted and stored).
- **`scene_ended` Teardown Hardening (Updated `.pex`):**
  - Added `IsValidParticipant(Actor)` checks in `CountValidActors()`/`CompactActors()`, updated `HandleThreadEnd()` to prefer cached `ReadSlotActors(slot)` before live teardown lookup, and initialized `EmitOCumEvent()` arrays inline (`Caprica` 0 errors / 0 warnings, `verify_pex_bytecode.py v1.0.2` passed).
- **`dialogue.context.sections` Latency Fix:**
  - Persisted `FertilityLineageReader`'s probe cache in `globalStore()` (600 s TTL + in-memory JSON cache) and deduped `SkoomaTracker::recordClock()` per request, eliminating the ~250–365 ms cross-NTFS `glob()` spike on every dialogue turn (`254.07 ms` → `0.007 ms` on cache hit).
- **No ESP changes from `v0.1.0`.**

## What is new in v1.0.1

- **4-Level AI Personality Generator Tone Selector:**
  - Brings back ShARMAT's 4-tier personality tone control when generating or regenerating NPC intimacy profiles (`sex_prompt`, kinks, `profanity_level`, `climax_style`, and `afterglow_style`):
    1. **`1 — Tame / Romantic`** (`tame`)
    2. **`2 — Sensual / Natural`** (`sensual`, default)
    3. **`3 — Bold / Explicit`** (`explicit`)
    4. **`4 — Deeply Vulgar / Raw`** (`vulgar`)
  - Available in **Settings** (`profile_gen_intensity`), each NPC's **Intimacy** tab, and the **NPC Profiles** tab (live-synced via `SETTINGS_API` and passed to both single-NPC **AI Gen** and **Batch Generate Missing**).
  - Forwarded through the REST API (`POST npcs/{character_id}/generate` & `web/api.php?action=npc_generate`), with all 4 tone prompt templates editable inside **Prompts & Tuning → AI Profile Generator** (`profile_gen_level_1`..`profile_gen_level_4`).
  - Custom `profile_generator_system` overrides that omit `{intensity_guidance}` still append the active level's guidance automatically.
- **No ESP or Papyrus changes from `v1.0.0`.**

## What is new in v1.0.0

- **Live OSLAroused / OStim Excitement Sync (`SyncExcitement` + 15s `scene_pulse`):**
  - Pushes warm-up arousal floors into OStim (and optionally `OSLAroused.esp` `0x806` via soft binding — no hard dependency, `OSLArousedNative.psc` stub not shipped), stashes and restores original excitement multipliers on scene end/save reload.
  - Quest `OnUpdate()` emits a 15-second `plugin.sharmat-ostim.scene_pulse` heartbeat while threads run (auto-cleaning stale locks when `!OThread.IsRunning`), feeding live `excitement_avg` back into `ArousalTracker`.
- **Proactive Scene Beats & Optional Hotkey Consent (`AcceptSex`):**
  - Fires a short opening line on `scene_started`, excitement-scaled timed mid-scene reactions on `scene_pulse` (respecting cooldowns and skipping `mouth_busy` actors), and optional `AcceptSex`/`RefuseSex` prompts when the player starts a scene directly via OStim hotkey.
- **Autonomous NPC-to-NPC Invites, Solo, Vampire & Group Framing:**
  - Listens for `ostim_npc_invite` (emits `plugin.sharmat-ostim.npc_invite` and requests a brief inviting line).
  - Adds **`StartSelfMasturbation`** (solo OStim scene) and vampire-only **`DrinkBlood`** (preserves initiator order), plus group perspective framing for 3+ actor scenes.
- **Bound-Role Actions & Owner Climax Cue:**
  - Adds **`WorshipMaster`** (`IdlePrayCrouched`), **`AskForFreedom`**, **`AcceptFreedom`** (clears `is_bound`), opt-in high-resentment **`PoisonMasterFood`** (disabled by default; fires `SHARMAT_ArmSlavePoison`), and per-NPC **`bound_owner_climax`** distinct from `partner_climax_prompt`.
- **Searchable History Log (new 7th tab: `History`):**
  - Save-persistent 500-entry ring buffer (`HistoryLog`) with keyword, event-kind, and actor filtering, pagination, JSON export, and clear.
- **Sleeping Tree Sap Collapse & Rousing:**
  - Second Sap dose triggers collapse stupor (`PushActorAway` + `IdleSleepNod` + animation lock + `skooma_sap_collapsed` prompt), auto-rouses after `sap_collapse_hours` (default `2` in-game hours), and adds manual **Sap Collapse / Rouse** controls in the Skooma tab.
- **FMR NG Grown-Child Training (`AgreeToGoTraining`):**
  - Strictly non-sexual send-off action offered only to trainable children (`trainingStatus` `0` or `3`) in `FMRNG_Lineage.json`; fires `FMRNG_ChildAgreeTraining` and hides once agreed.
- **Totals in `v1.0.0`:** **28 actions** (26 offered + 2 internal), **13 context event types** (`14` `SendContextEvent` call sites), **26 ModEvent listeners**, **100 typed tuning knobs** in `Gates & Rules`, **7-tab Web UI**. No ESP changes from `v0.1.0`.

## What is new in v0.10.0

- **Gates & Rules Studio (new 6th tab: `Gates & Rules`):**
  - Adds `TuningStore` (`globalStore()` overrides only, **77 typed knobs across 6 categories**: `Action Matrix`, `Prompt Injections`, `Arousal & Nudity`, `Privacy & Witnesses`, `Worker & Bound`, and `Turn Word Caps`) with strict min/max clamping, search, `Modified only` filter, per-item/section/all reset, and full preset JSON export/import (now bundling `tuning_overrides` alongside prompts, styles, and tag banks).
  - **Action Matrix & Gate Modifiers:** Toggle each of the 18 LLM-offered actions on or off independently, plus tune `bold_mode_discount_pct`, `skooma_l1_threshold_drop`, `skooma_l2_threshold_drop`, and `skooma_l2_anal_drop`.
  - **Prompt Injection Switches:** Turn every prompt block on or off individually (`scene_description`, `mouth_busy`, `ocum_finish`, `speak_style`, `kinks`, `kink_matches`, `continuity`, `in_scene_fertility`, `afterglow`, `recent_refusal`, `arousal_state`, `role_overlays`, `married_affair`, `world_mood`) plus OCum TTL and repeat-lover scene threshold.
  - **Live Core Settings Sync:** Read and PATCH CHIM's main `plugin.json` settings directly inside `Gates & Rules` without switching tabs.
  - **Interactive Gate Simulator:** Six quick presets (`Shy Stranger`, `Warm Friend`, `Devoted Lover`, `Unpaid Worker`, `Skooma Stage 2`, `Crowded Tavern`) backed by `SentimentGate::explain()`, showing exact `ALLOWED`/`BLOCKED` reasons and effective thresholds for all 18 actions plus active injection switches.
  - **Hard safety invariants remain non-bypassable:** protected minors, personal `hard_limits`, `asexual` orientation on sexual acts, and `max_negative_block`.
- **No ESP or Papyrus changes from `v0.8.0`.**
- **Bug fixes caught by tests:**
  - `RemoveClothes` now respects `witness_blocks_undress=false` properly instead of falling through to the sexual-category witness check.
  - Clamped `max_words_orgasm`, `max_words_fertility`, and `max_words_failed_action` to CHIM 4's API limit (`60` words).

## What is new in v0.9.0

- **Complete Prompts & Tuning Studio (new 5th tab: `Prompts & Tuning`):**
  - Centralizes **50+ previously hardcoded prompts**, turn instructions, profanity cues, privacy/nudity/worker lines, the **AI Profile Generator system prompt**, and **all 18 LLM action descriptions** into `PromptRegistry` (`globalStore()` overrides — empty or default text restores built-ins cleanly).
  - Clean two-pane studio uniting **10 logical categories** (`In-Scene & Lifecycle`, `Arousal & Courtship`, `Privacy & Witnesses`, `Nudity Awareness`, `Paid Worker & Ledger`, `Climax, Barks & Urgent`, `Action Descriptions`, `AI Profile Generator`, `Fertility & Pregnancy`, and `Skooma & Substances`) plus a quick jump to **Speak Styles (20 × 4)**.
  - Includes cross-category search, `Modified only` filter, clickable placeholder chips (inserts at cursor), live sample-value preview, per-card/category/all reset, and **Export / Import Preset JSON** bundles (covering prompts, Fertility, Skooma, match terms, speak styles, and tag banks).
- **Bug fix:** Ensures `StartSex`…`StopScene` all receive `ArousalTracker` and `WorkerLedger` inside `ActionCatalog::all()` (in `v0.8.0` only the last 4 actions received those collaborators).
- **No ESP or Papyrus changes from `v0.8.0`.**

## What is new in v0.8.0

- **Proactive Scene Beats, Auto Pillow Talk & Optional OCum Integration:**
  - Fires rate-limited, short reaction turns on OStim `scene_changed` (using the scene DB summary, speak style, and profanity level; skips `mouth_busy` actors).
  - Fires automatic pillow-talk turns on `scene_ended` (uses speak style `pillow_talk_prompt` + personal `afterglow_style`; skipped if a Skooma `owed` demand bark already fired for that NPC).
  - Updated `CHIM_SharmatOStimQuest.psc` adds optional `ocum_play_cum_shoot_effect` and `ocum_applied_cum` listeners emitting `plugin.sharmat-ostim.ocum_event` (silent no-op if OCum isn't installed).
- **Session Warm-Up Arousal Curve (`ArousalTracker`), Courtship Nudges & Real Witness Privacy Enforcement:**
  - Rolling per-NPC arousal (`0..100`) warms up through fond conversation, hugs, kisses, massages, undressing, nudity exposure, and active scenes; decays gently by game hours (with save-rollback protection); drops on refusal; cools down after climax. Never bypasses protected minors, hard limits, asexual orientation, or negative-sentiment ceilings.
  - Dedicated courtship/initiative nudge encourages attracted NPCs to flirt or take the initiative instead of always waiting to be asked.
  - Real nearby-bystander checks enforce `discreet` (blocked with 1+ witnesses), `opportunistic` (blocked with 3+), and `exhibitionist` (never blocked) for sexual acts and `RemoveClothes`, skipping dead actors, creatures, and distant NPCs.
- **Formal Paid-Worker Gold Ledger (`WorkerLedger`), `GiveFreeService`, `QuitProstitution` & Native Nudity Awareness:**
  - Tracks gold `items_transferred` (`0000000F`) receipts with dedup across `game.event.received`/`recorded`, partial payments, affinity discounts (`-10%` / `-20%` / `-50%`), unpaid refusal gates, session settlement on `scene_ended`, and a live **Service Ledger** strip inside each worker NPC's **Intimacy** tab.
  - Adds two new server-only actions: **`GiveFreeService`** (waive fee out of fondness) and **`QuitProstitution`** (leave paid work behind when love and trust are high).
  - Reads CHIM 4's native player `naked` flag and `equipment_changed` events so NPCs react naturally when you or they are undressed outside a scene.

## What is new in v0.7.3

- **Updated cover artwork (`assets/cover.png`, `960×540`):** Subtle hand-placement refinement so the Nord man's hand rests gently on the woman's knee over her skirt beside her folded hands. Rest of the scene unchanged; zero PHP, ESP, or Papyrus changes from `v0.7.0`.

## What is new in v0.7.2

- **Updated cover artwork (`assets/cover.png`, `960×540`):** Subtle tasteful off-the-shoulder edit to the hearthside illustration (fur-trimmed shawl and outer sleeves slipped off the shoulders; modest bodice unchanged). No PHP, ESP, or Papyrus changes from `v0.7.0`.

## What is new in v0.7.1

- **Cover artwork (`assets/cover.png`, `960×540`):** Adds an original, SFW candlelit Nordic illustration matching the rest of the CHIM 4 bridge series, wired into `plugin.json` (`"image": "assets/cover.png"`) for CHIM 4's **Server Plugins** card and embedded at the top of the GitHub README. (No PHP, ESP, or Papyrus behavior changes from `v0.7.0`.)

## What is new in v0.7.0

- **20 Distinct, Unapologetic Speak Styles (`SpeakStyleStore` + editable UI manager):**
  - Keeps our original 11 (`passionate`, `tender`, `teasing`, `dominant`, `submissive`, `shy`, `rough`, `stoic`, `playful`, `poetic`, `clinical`) and adds 9 ShARMAT-parity personalities (**`bratty`**, `aggressor`, `desperate`, `primal`, `worshipful`, `filthy`, `slutty` / *Shameless*, `intimate`, `reluctant`) — 100% original writing.
  - Every style drives **4 distinct beats**: **in-scene voice**, **own climax cry**, **partner climax reaction**, and **pillow talk / afterglow**.
  - Create custom styles or override any built-in directly inside **NPC Profiles → Speak Styles & Climax Cries** (plus `GET/POST/DELETE speak-styles` REST routes).
- **Per-NPC `climax_style` & Player-Orgasm Partner Turns:**
  - Updated `CHIM_SharmatOStimQuest.psc` tags NPC climaxes as `"role":"self"` and fires a rate-limited **`"role":"partner"`** reaction turn when the **player** climaxes (`!IsMouthBusy` & `!IsInCombat`).
  - Optional **Personal Climax Signature** (`climax_style`) field in each NPC's **Intimacy** tab, also populated by the LLM profile generator (which now sees all 20 built-in + custom style descriptions).
  - `onTurnRequested()` layers style climax cry + `climax_style` + `bound_climax_*` (when Bound Dynamic) + `profanity_level` directly onto climax turns (`max_words: 30`).

## What is in v0.6.0

- **Formal Stage 3 Skooma Bargain & Bottle-Handover Tracker:**
  - Watches CHIM 4's `items_transferred` physical facts to detect when the player hands over Skooma, Redwater Skooma, or Moon Sugar.
  - Full state machine: **`paid_upfront`** → **`settled`** when the scene starts; or unpaid L3 scene **`in_scene_owed`** → **`owed`** at scene end (triggers an immediate demand bark) → **`stiffed`** after 2 unpaid dialogue turns or 2 in-game hours (triggers betrayal callout, blocks further bargains in `SentimentGate`, and lingers in memory until a bottle is actually handed over).
  - Adds **3 new editable bargain prompts** (9 total): `skooma_bargain_paid_upfront`, `skooma_bargain_owed`, and `skooma_bargain_stiffed`.
- **In-World Papyrus Skooma Physical Effects (`SkoomaFx`, zero ESP changes):**
  - Hidden internal action dispatched via CHIM 4's `GameService::runAction()` (never offered to the LLM; failed receipts never trigger error dialogue).
  - Plays stage-appropriate idles (`IdleCivilWarCheer` post-dose, `IdleLaugh`/`IdleApplaud2`/`IdleGetAttention` on L1, `IdleCiceroDance1..3`/`IdleCiceroAgitated` on L2, `IdleWipeBrow`/`IdleSleepNod`/`IdleWarmHands` on L3 withdrawal & Sleeping Tree Sap) — strictly skipped in OStim scenes, combat, dead, or `IsAnimationBusy`.
  - Applies a tracked `SpeedMult` boost on Stage 2 (`skooma_speed_boost`, default `+15%`) with `CarryWeight` refresh pulse, restored cleanly on sober/detox/death and on `OnGameLoadedReset()`.
- **Unprompted Stage 3 Craving Barks & Demand Callouts:**
  - Uses CHIM 4's native `GameService::startTurn()` (short, no Rechat, rate-limited by `skooma_bark_cooldown_seconds`, skipped in-scene).
- **Updated Web UI (`Skooma & Substances` tab + NPC `Intimacy` strip):**
  - Shows live **Bargain** badge and quick **Bottle**, **FX**, and **Bark** test buttons for NPCs right beside **L1 / L2 / L3 / Sap / Sober**.

## What is in v0.5.1

- **Profile Generator JSON truncation fix:** Raised `IntimacyProfileGenerator` `max_tokens` from `950` → `4096` (with one automatic retry at `6144` tokens and compact JSON nudge), stripped `<think>`/`<reasoning>` blocks and trailing commas in JSON extraction, and improved empty/truncated error hints. Fixes failures on thinking/reasoning connectors (e.g. DeepSeek thinking variants) that hit `finish_reason: length` before finishing JSON.
- **Inline `Generator Model` picker:** Surfaced the `profile_llm_connector` dropdown right inside both **NPC Profiles** and every NPC's **Intimacy** tab (saves immediately to plugin settings via CHIM 4's settings API; also still available in **Server Plugins → ShARMAT OStim Bridge → Settings → Intimacy Profiles**).
- **Fixed Skooma tab JS bug in `v0.5.0`:** Removed a duplicated Skooma JS block accidentally trapped inside the OStim scene filter reset handler.

## What is in v0.5.0

- **Skooma & Substances (new 4th tab: `Skooma & Substances`, zero ESP or Papyrus changes):**
  - Detects consumption natively via CHIM 4's `game.event.received`, `game.event.recorded` (`consume_item`), and `core.action.completed` (`consume`), with automatic deduplication so one bottle never counts twice.
  - Canonical FormID classification first (`Skyrim.esm` Skooma `00057A7A`, Moon Sugar `000D8E3F`, Sleeping Tree Sap `000E3CB7`; `Dawnguard.esm` Redwater Skooma `0001391D`), plus case-insensitive name & custom match-term fallback. Rejects `Empty Skooma Bottle` and `Satchel of Moon Sugar`.
  - **3-stage progression & addiction treadmill:** **Stage 1 Euphoric** → **Stage 2 Wired / Peaking** → **Stage 3 Withdrawal / Craving** driven by in-game `gamets` clocks (with save-rollback guard). Redwater Skooma & Balmora Blue jump straight to Stage 2; Moon Sugar eases withdrawal back to Stage 1; Sleeping Tree Sap adds a dreamy **Haze** state. Configurable 72-hour addiction dose threshold, wear-off, peak, and detox hours.
  - **Native CHIM 4 ffmpeg TTS voice FX (`tts.text`):** Applies per-stage `tempo`, `pitch`, and `wobble` across every TTS driver (faster/wired on L2, slower/trembling on L3 withdrawal, dreamy drift on Sleeping Tree Sap), correlated cleanly per dialogue turn with zero bleed onto the next sober NPC.
  - **Intimacy integration with hard safety invariants:** Optional lowered sentiment thresholds during L1/L2 euphoria and opt-in Stage 3 addiction bargain (off by default). Protected minors, personal `hard_limits`, `asexual` orientation, and `max_negative_block` negative ceilings are **never** bypassed.
  - **Player-high awareness & live testing console:** NPCs notice when the player is visibly high (and Stage 3 addicts react with heightened craving). Includes quick **L1 / L2 / L3 / Sap / Sober** controls, a status strip inside each NPC's **Intimacy** tab, and 6 editable original prompt templates + custom match terms.
  - **Save hygiene:** Persists across `save.loaded`, clears cleanly on `died`/`resurrected`/`killed` and `playthrough.started`. (Basic alcohol drunkenness stays handled natively by CHIM 4 core's `DrunkState`.)

## Also included

- **Per-NPC Intimacy Profiles (native `Intimacy` NPC Editor tab + `NPC Profiles` tab):** Two-tier sentiment-gated Normal/Secret Kinks, enforceable Hard Limits, lifestyle/role toggles (`Bold`, `Adult Worker`, `Bound Dynamic`), global quick-add tag banks, on-demand/batch/deferred LLM auto-generation, lived intimacy memory, and post-scene **Afterglow**.
- **Uploadable OStim scene database (`OStim Scenes` tab, `migrations/0001_create_scenes.sql`):** Chunked browser upload for whole OStim `scenes` folders, bundles, raw OStim JSON, prose maps, CSV, or ZIP. Existing rows survive upgrades untouched.
- **Fertility Mode Reloaded + FMR NG bridge (`Fertility & Pregnancy` tab):** All 15 FMR/FMR NG ModEvents, save-persistent tracking, optional `FMRNG_Lineage.json` reader, and 17 editable prompt templates.
- **19 actions (18 offered + internal `SkoomaFx`) & 11 context event types:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `ShiftPosition`, `AdjustPace`, `StopScene`, `RefuseSex`, `GiveFreeService`, `QuitProstitution`, and internal `SkoomaFx`.

## Install / upgrade

1. Download **Chim4SharmatOStim-v1.0.4.zip** from the release above and install it as one mod in MO2 or Vortex (replacing earlier versions).
2. Keep `CHIM_SharmatOStim.esp` enabled (unchanged, `Skyrim.esm` sole master).
3. Launch Skyrim — `chim.dll` auto-syncs `CHIM/Plugins/sharmat-ostim/` (`1.0.4`). Your existing OStim scenes, Fertility state, Intimacy Profiles, Skooma state, and customization presets stay intact.
4. Open **Server Plugins → ShARMAT OStim Bridge → Open** to use the PrismaUI-first 7-tab interface (defaults to **NPC Profiles** and **`PrismaUI`** scale; toggle **`Standard`** anytime).

Do **not** add `CHIM_API.pex` — CHIM 4 ships its own copy. No third-party scene prose or drug prompts are bundled.

## Verification status

Offline checks passed for `v1.0.4`: `php -l` (`27/27` clean), `node --check` on embedded JS in `web/index.php` and `web/npc.php`, `plugins.php pack` (`warnings: []`, `31` files, `1,109,375` bytes, `folder_hash` `551e0594627d2d59e6fcc45a2cc3cf8bb15d8e910cfe2ea40da2c88880b41963`), **`559/559` PHP unit tests** (strict `HostGameService` validation + two-stage `received` → `recorded`), updated `v1.0.4` Papyrus `.pex` scripts (Caprica `0` errors / `0` warnings in `768 ms`, `verify_pex_bytecode.py v1.0.4` PASSED: `0` `CAST <array> None`, `26/26` ModEvents, `13/13` context event types / `14` `SendContextEvent` call sites, `0` `AIAgent*` refs), unchanged `CHIM_SharmatOStim.esp` (`v0.1.0`), and package hygiene/privacy audit (`SHA256SUMS.txt` `0` mismatches).

Live Skyrim SE + CHIM 4.0.3 / PrismaUI verification is still ahead.

## License

MIT — see [LICENSE](LICENSE).
