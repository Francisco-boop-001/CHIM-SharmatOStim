# ShARMAT/OStim for CHIM 4

*Consensual OStim scenes, sentiment gates, an uploadable scene database, Fertility Mode Reloaded integration, and noticeably fewer stale locks.*

Brings ShARMAT Alpha's core action dispatch, OStim Standalone lifecycle, and Fertility Mode Reloaded / FMR NG awareness over to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`, and no pretending the legacy bridge still works after an upgrade.

## What it adds

- **14 actions:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `StopScene`, and server-only `RefuseSex`.
- **Sentiment gates:** Reads CHIM 4's 17-dimension Sentiments toward the player before offering intimacy or affection. Enthusiasm matters; so do resentment, contempt, distrust, fear, and hate.
- **Scene database & Web UI (`OStim & Fertility`):** Stores scene metadata and descriptions in `plugin_sharmat_ostim.scenes` (`migrations/0001_create_scenes.sql`). Upload whole OStim `scenes` folders, `sharmat-ostim-scenes-v1` bundles, raw OStim JSON, `scene_defaults.json` prose maps, CSV, or ZIP directly from **Server Plugins → ShARMAT OStim Bridge → Open**.
- **Fertility Mode Reloaded + FMR NG bridge:** Listens for all 15 FMR / FMR NG ModEvents (`FMR_ImmersiveEffectsUpdate`, `FMR_ActorStatus`, `FertilityModeConception`, `FertilityModeImpregnate`, `FertilityModeLabor`, `FMPlusLabor`, `FertilityModeAbort`, `FMR_BabyStress`, `FMR_BabyRelief`, `FMR_BabyDamage`, `FMR_BabyDeath`, `FMR_BabyMiscarriage`, `FMR_BabyStatus`, `FMR_MotherDeath`, `FMR_BabyTragedy`), persists state across save reloads, optionally reads `FMRNG_Lineage.json`, and exposes editable prompt templates on the **Fertility & Pregnancy** tab.
- **Scene and mouth locks:** Hides `Start*` actions while an NPC is already in a scene, exposes `StopScene`, and marks actors mouth-busy during oral or kissing acts.
- **10 context events:** 4 OStim (`scene_started`, `scene_changed`, `actor_orgasm`, `scene_ended`) + 6 Fertility (`fertility_status`, `fertility_conception`, `fertility_labor`, `fertility_baby_stress`, `fertility_baby_loss`, `fertility_tragedy`).

## Install

Install the MO2 ZIP and enable `CHIM_SharmatOStim.esp`; CHIM 4 syncs `CHIM/Plugins/sharmat-ostim/` automatically and keeps your existing `plugin_sharmat_ostim.scenes` rows untouched on upgrade. Do not add `CHIM_API.pex` — CHIM 4 ships its own copy.

## Status

Offline-tested `v0.3.0`. No third-party scene prose is bundled in this repository. Live Skyrim SE + `Fertility Mode.esm` + CHIM 4 verification is still ahead.
