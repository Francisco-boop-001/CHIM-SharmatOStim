# ShARMAT/OStim, Fertility & Skooma for CHIM 4

*Living intimacy simulation, sentiment gates, uploadable OStim scene DB, per-NPC sexual personalities & kinks with LLM auto-generation, Fertility Mode Reloaded integration, Skooma & substances with native TTS voice FX, and noticeably fewer stale locks.*

Brings ShARMAT Alpha's full vision to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`.

## What it adds

- **17 actions (16 offered + internal `SkoomaFx`):** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, in-scene **`ShiftPosition`** & **`AdjustPace`**, `StopScene`, server-only `RefuseSex`, and internal background `SkoomaFx`.
- **Skooma & Substances (`Skooma & Substances` tab):** Detects `consume_item` and core `consume` receipts by canonical FormID (`Skyrim.esm` Skooma / Moon Sugar / Sleeping Tree Sap, `Dawnguard.esm` Redwater Skooma) with name & custom-term fallback (ignoring empty bottles/satchels). Tracks **Stage 1 Euphoric**, **Stage 2 Wired**, **Stage 3 Withdrawal**, **Sleeping Tree Sap dreamy haze**, 72-hour rolling dose addiction & detox timers, **formal bottle-handover bargain tracker** (`paid_upfront` / `in_scene_owed` / `owed` / `settled` / `stiffed` with `items_transferred` detection & refusal lock), **in-world Papyrus idles & tracked `SpeedMult` boost** (`SkoomaFx`, restored cleanly on sober/detox/save-load), **rate-limited unprompted craving barks & demand callouts**, **native CHIM 4 ffmpeg TTS voice FX**, player-high awareness, and 9 editable prompts. Survives save reloads; clears on death/resurrection or `playthrough.started`.
- **20 Editable Speak Styles & 4-Beat Climax Cries (`Speak Styles` manager + `climax_style`):** Includes `passionate`, `tender`, `teasing`, **`bratty`**, `dominant`, `submissive`, `shy`, `rough`, `stoic`, `playful`, `poetic`, `clinical`, **`aggressor`**, **`desperate`**, **`primal`**, **`worshipful`**, **`filthy`**, **`slutty`** (*Shameless*), **`intimate`**, and **`reluctant`** — plus custom styles. Every style drives its own **in-scene voice**, **own climax cry**, **partner/player climax reaction**, and **pillow talk / afterglow**, layered with `profanity_level`, per-NPC `climax_style`, and `bound_climax_*`.
- **Lived intimacy memory & Afterglow:** Tracks shared history, favorite acts, recent refusals, and a post-scene pillow-talk window that survives save reloads.
- **Uploadable OStim scene database (`OStim Scenes` tab):** Per-plugin PostgreSQL schema (`migrations/0001_create_scenes.sql`) with chunked folder/file uploads and 55+ action synthesizer templates.
- **Fertility Mode Reloaded + FMR NG bridge (`Fertility & Pregnancy` tab):** Listens for all 15 FMR/FMR NG ModEvents, preserves `father_name`, persists across save reloads, optionally reads `FMRNG_Lineage.json`, and exposes editable prompt templates.

## Install

Install the MO2 ZIP and enable `CHIM_SharmatOStim.esp`; CHIM 4 syncs `CHIM/Plugins/sharmat-ostim/` automatically and keeps your existing `plugin_sharmat_ostim.scenes` rows untouched. Do not add `CHIM_API.pex` — CHIM 4 ships its own copy.

## Status

Offline-tested `v0.7.0`. No third-party scene prose or drug prompts are bundled. Live Skyrim SE + CHIM 4 verification is still ahead.
