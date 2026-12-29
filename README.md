# CHIM — ShARMAT/OStim, Fertility & Skooma

*Living intimacy simulation, sentiment gates, in-scene direction, uploadable scene database, per-NPC sexual personalities & kinks with LLM auto-generation, Fertility Mode Reloaded integration, Skooma & substances with native TTS voice FX, and noticeably fewer stale locks.*

Brings ShARMAT Alpha's full vision over to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`.

**Release: [v0.5.1 — offline-tested](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v0.5.1).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v0.5.1/Chim4SharmatOStim-v0.5.1.zip). Static checks, Caprica bytecode verification, and **223 unit tests** pass; live Skyrim verification of `v0.5.1` is still ahead.

## What is new in v0.5.1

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
- **16 actions & 10 context event types:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `ShiftPosition`, `AdjustPace`, `StopScene`, `RefuseSex`.

## Install / upgrade

1. Download **Chim4SharmatOStim-v0.5.1.zip** from the release above and install it as one mod in MO2 or Vortex (replacing `v0.5.0` / `v0.4.x` / `v0.3.x` / `v0.2.x` / `v0.1.x`).
2. Keep `CHIM_SharmatOStim.esp` enabled (unchanged, `Skyrim.esm` sole master).
3. Launch Skyrim — `chim.dll` auto-syncs `CHIM/Plugins/sharmat-ostim/` (`0.5.1`). Your existing `7,217` OStim scenes, Fertility state, and Intimacy Profiles stay intact.
4. Open **Server Plugins → ShARMAT OStim Bridge → Open** (**OStim, Profiles, Fertility & Skooma**) and check the new **Skooma & Substances** tab.

Do **not** add `CHIM_API.pex` — CHIM 4 ships its own copy. No third-party scene prose or drug prompts are bundled.

## Verification status

Offline checks passed: `php -l` (all 20 plugin PHP files + test runner), `node --check` on embedded JS in `web/index.php` and `web/npc.php`, `plugins.php pack` (`warnings: []`, 24 files, 387,329 bytes), `223/223` PHP unit tests, unchanged `v0.4.0` Caprica-verified Papyrus scripts (`0` errors, `0` warnings, `verify_pex_bytecode.py` PASSED), unchanged `CHIM_SharmatOStim.esp`, and package hygiene/privacy audit.

Live Skyrim SE + CHIM 4 verification is still ahead.

## License

MIT — see [LICENSE](LICENSE).
