# CHIM — ShARMAT/OStim & Fertility

*Living intimacy simulation, sentiment gates, in-scene direction, uploadable scene database, per-NPC sexual personalities & kinks with LLM auto-generation, Fertility Mode Reloaded integration, and noticeably fewer stale locks.*

Brings ShARMAT Alpha's full vision over to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`.

**Release: [v0.4.0 — offline-tested](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v0.4.0).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v0.4.0/Chim4SharmatOStim-v0.4.0.zip). Static checks, Caprica bytecode verification, and **175 unit tests** pass; live Skyrim verification of `v0.4.0` is still ahead.

## What is new in v0.4.0

- **Per-NPC Intimacy Profiles (native `Intimacy` NPC Editor tab + `NPC Profiles` console tab):**
  - Stored directly inside CHIM 4's per-NPC plugin data (`$context->npcData()`).
  - Speak Style (11 styles + notes), Profanity Level (`clean` / `mild` / `moderate` / `explicit`), Sexual Orientation (`straight` / `gay` / `bisexual` / `pansexual` / `asexual`), Relationship Preference, Spousal Status & Spouse Names, Privacy Preference, Afterglow Style, and Sex Prompt.
  - **Two-tier sentiment-gated kinks:** **Normal Kinks** unlock at configurable `Desire`/`Affection`; **Secret Kinks** stay locked until high `Trust`. Live kink-to-scene matching detects when the running animation hits a preference and cues natural enthusiasm.
  - **Enforceable Hard Limits:** Tokens like `no_anal`, `no_oral`, `no_threesome`, `no_sex`, `no_massage` hard-block matching `Start*` actions regardless of world mode or sentiments.
  - **Lifestyle & Dynamic Toggles:** `Bold / Rapid Attraction`, `Adult Worker / Courtesan` (type, gold rate, motivation, service notes), and `Bound / Devoted Dynamic` (sentiment-driven attitude adapting between Eager, Neutral, and Reluctant based on `Love`/`Affection` vs `Resentment`/`Fear`).
  - **Global Quick-Add Kink Tag Banks:** Customizable chip banks shared across every NPC editor and suggested to the LLM generator.
- **LLM Auto-Generation:**
  - On-demand **Generate with AI** button inside each NPC's **Intimacy** tab.
  - **Batch Generate Missing** button with live progress bar inside **NPC Profiles**.
  - Deferred **"Auto Generate Profiles On Meeting"** (`dialogue.reply.completed`) using CHIM 4's `llm_connector` setting (never blocks dialogue, skips minors and manual `User Input` profiles, 10-minute retry backoff on failures).
- **Lived Intimacy Memory & Post-Scene Afterglow:** Tracks scene count (first time vs familiar lovers), climax count, recurring favorite acts, recent refusals, and a configurable post-scene **Afterglow** pillow-talk window — persisting across `save.loaded` and clearing only on `playthrough.started`.
- **In-Scene Direction (`ShiftPosition` & `AdjustPace`):** Two new actions visible only during an active OStim scene (`OThread.NavigateTo` + `OThread.SetSpeed`) so NPCs can guide transitions and tempo instead of staying passive passengers.
- **World Modes:** Optional **Open Desire Mode** and **Rapid Attraction Mode** (while ALWAYS honoring `max_negative_block`, personal `hard_limits`, `asexual` orientation, and protected minors).
- **Fertility harmonization:** Active scenes automatically note Trimester 2/3/Full Term physical comfort and Ovulation peak fertility.

## Also included

- **Uploadable OStim scene database (`OStim Scenes` tab, `migrations/0001_create_scenes.sql`):** Chunked browser upload for whole OStim `scenes` folders, `sharmat-ostim-scenes-v1` bundles, raw OStim JSON, `scene_defaults.json` prose maps, CSV, or ZIP. Existing rows survive upgrades untouched.
- **Fertility Mode Reloaded + FMR NG bridge (`Fertility & Pregnancy` tab):** All 15 FMR/FMR NG ModEvents, save-persistent tracking, optional `FMRNG_Lineage.json` reader, and 17 editable prompt templates.
- **16 actions & 10 context event types:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `ShiftPosition`, `AdjustPace`, `StopScene`, `RefuseSex`.

## Install / upgrade

1. Download **Chim4SharmatOStim-v0.4.0.zip** from the release above and install it as one mod in MO2 or Vortex (replacing `v0.3.x` / `v0.2.x` / `v0.1.x`).
2. Keep `CHIM_SharmatOStim.esp` enabled (unchanged, `Skyrim.esm` sole master).
3. Launch Skyrim — `chim.dll` auto-syncs `CHIM/Plugins/sharmat-ostim/` (`0.4.0`). Your existing `7,217` OStim scenes and Fertility state stay intact.
4. Open **Server Plugins → ShARMAT OStim Bridge → Open** (**OStim, Profiles & Fertility**) or open any NPC inside CHIM's **NPC Editor** and click the new **Intimacy** tab.

Do **not** add `CHIM_API.pex` — CHIM 4 ships its own copy. No third-party scene prose is bundled.

## Verification status

Offline checks passed: Caprica compile (`0` errors, `0` warnings, `375 ms`), bytecode gate (`0` `CAST <array> None`, `23/23` ModEvents, `10/10` context event types / `11` `SendContextEvent` call sites, `0` `AIAgent` code refs), `php -l` (all 18 plugin files + test runner), `plugins.php pack` (`warnings: []`, 22 files, 305,394 bytes), `175/175` PHP unit tests, and package hygiene/privacy audit.

Live Skyrim SE + CHIM 4 verification is still ahead.

## License

MIT — see [LICENSE](LICENSE).
