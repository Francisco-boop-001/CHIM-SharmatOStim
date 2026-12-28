# CHIM — ShARMAT/OStim & Fertility

*Consensual OStim scenes, sentiment gates, an uploadable scene database, Fertility Mode Reloaded integration, and noticeably fewer stale locks.*

Skyrim already lets your companions remember dragons, dungeons, and that one bandit who definitely had it coming. Now CHIM 4 NPCs can also initiate, refuse, or end OStim Standalone scenes based on how they actually feel about you, know which position and act they are in, and carry Fertility Mode Reloaded / FMR NG cycle, pregnancy, birth, loss, and lineage continuity across in-game weeks — without `AIAgent.esp` or edits to `/opt/chim`.

**Release: [v0.3.0 — offline-tested](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v0.3.0).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v0.3.0/Chim4SharmatOStim-v0.3.0.zip). Adds full Fertility Mode Reloaded + FMR NG integration, customizable fertility prompts, and optional `FMRNG_Lineage.json` reading inside the **OStim & Fertility** page. Static checks, bytecode verification, and 137 unit tests pass; live Skyrim verification of `v0.3.0` is still ahead.

## Install

1. Download **Chim4SharmatOStim-v0.3.0.zip** from the release above and install it as one mod in MO2 or Vortex (replacing `v0.2.x` or `v0.1.x` if already installed).
2. Enable `CHIM_SharmatOStim.esp`. It is ESL-flagged, requires only `Skyrim.esm`, and makes zero worldspace or cell edits.
3. Launch Skyrim with CHIM 4. `chim.dll` syncs the bundled `CHIM/Plugins/sharmat-ostim/` folder to your server automatically. Your existing `plugin_sharmat_ostim.scenes` rows remain untouched on upgrade.
4. Open CHIM 4's **Server Plugins** page, enable **ShARMAT OStim Bridge** if not already enabled, and click **Open** to reach **OStim & Fertility**.

Do **not** drop `CHIM_API.pex` into this mod. It is intentionally omitted so you never overwrite the copy CHIM 4 already ships.

No third-party scene prose is bundled in this repository or release ZIP.

## What changed in v0.3.0

- **Fertility Mode Reloaded + FMR NG bridge (Papyrus + PHP):**
  - Registers all 15 FMR and FMR NG ModEvents in `CHIM_SharmatOStimQuest.psc` (`FMR_ImmersiveEffectsUpdate`, `FMR_ActorStatus`, `FertilityModeConception`, `FertilityModeImpregnate`, `FertilityModeLabor`, `FMPlusLabor`, `FertilityModeAbort`, `FMR_BabyStress`, `FMR_BabyRelief`, `FMR_BabyDamage`, `FMR_BabyDeath`, `FMR_BabyMiscarriage`, `FMR_BabyStatus`, `FMR_MotherDeath`, `FMR_BabyTragedy`) with fixed-size dedup buckets and 30s turn cooldowns.
  - Emits 6 new context events: `fertility_status`, `fertility_conception`, `fertility_labor`, `fertility_baby_stress`, `fertility_baby_loss`, and `fertility_tragedy`.
  - Preserves `father_name` across `FMR_ImmersiveEffectsUpdate` trimester ticks, persists pregnancy state across `save.loaded` (clears only on `playthrough.started`), keeps `follicular` baseline silent, and lingers loss/tragedy reactions 4× longer than routine events.
  - Handles rate-limited `RequestTurn` reactions for labor, critical baby danger (`health_pct < 30`), miscarriage, and infant loss.
- **Optional FMR NG dynasty lineage (`FMRNG_Lineage.json`):** Silently inert when absent; reads parent/heir and grown-child relationships when present or pointed to via **Lineage File Path**.
- **2-tab `OStim & Fertility` Web UI + REST routes:**
  - **OStim Scenes** tab (now highlights **Upload File (.json / .zip / .csv)** as the primary button beside **Import Folder (OStim `scenes/`)**).
  - **Fertility & Pregnancy** tab: live tracked-NPC table, FMR NG lineage status, and editable prompt templates with **Save Prompts** / **Reset to Defaults**.
  - Added REST routes under `/api/v1/plugin/sharmat-ostim/`: `GET fertility/state`, `GET fertility/prompts`, `POST fertility/prompts`.

## Earlier features included

- **14 CHIM 4 actions** (`StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `StopScene`, `RefuseSex`) gated by CHIM 4's 17-dimension Sentiments.
- **Uploadable OStim scene database** (`migrations/0001_create_scenes.sql`) with 55+ action synthesizer templates, chunked browser upload, and exact `ordered_actor_names` substitution.
- **OStim lifecycle fixes (`v0.1.1`)** including zero `CAST <array> None` under Caprica, `ostim_start` registration with `_threadStartEmitted` deduplication, and seeded thread rosters.

## Settings

Configured in CHIM 4's **Server Plugins** UI:

- **General:** `enabled` (`true`), `require_player_confirmation` (`false`)
- **Scene Events:** `enable_orgasm_turns` (`true`), `orgasm_turn_cooldown_seconds` (`20`)
- **Sentiment Thresholds:** `use_sentiments` (`true`), `allow_when_no_sentiment` (`false`), `min_affection_hug` (`15`), `min_affection_kiss` (`35`), `min_desire_sex` (`45`), `min_trust_anal` (`55`), `max_negative_block` (`60`)
- **Fertility Mode:** `fertility_enabled` (`true`), `fertility_cycle_prompts` (`true`), `fertility_event_window_seconds` (`1800`), `fertility_turn_reactions` (`true`), `fertility_turn_cooldown_seconds` (`30`), `fertility_family_enabled` (`true`), `fertility_tragedy_enabled` (`true`), `fertility_lineage_path` (`""`)

## Requirements

- Skyrim Special Edition (`Skyrim.esm` is the only hard master of `CHIM_SharmatOStim.esp`)
- SKSE64
- CHIM 4.0.0 Beta (`CHIM.esp`, Game API Level `1`)
- OStim Standalone (`OStim.esp`, soft runtime check)
- Optional: Fertility Mode Reloaded or FMR NG (`Fertility Mode.esm`, soft ModEvent listener — completely inert if not installed)

## Verification status

Offline checks passed: Caprica compile (`0` errors, `0` warnings), bytecode gate (`0` `CAST <array> None`, `23/23` ModEvents, `10/10` context event types, `11` `SendContextEvent` call sites, `0` `AIAgent` code references), `php -l` (all 13 plugin files + test runner), `plugins.php pack` (`warnings: []`, 17 files, 201,170 bytes), `137/137` PHP unit tests, and package hygiene/privacy audit.

Live Skyrim SE + `Fertility Mode.esm` + CHIM 4 verification is still ahead.

## License

MIT — see [LICENSE](LICENSE).
