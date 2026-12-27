# CHIM-SharmatOStim (v0.1.0)

**CHIM 4 Tier 2 ShARMAT/OStim Bridge** — replaces ShARMAT Alpha's legacy action dispatch and OStim Standalone lifecycle layer using the official **CHIM 4 Plugin API `1.0.0`** and a standalone **`Skyrim.esm`-only ESL** plugin.

- Zero `AIAgent.esp` or `AIAgentFunctions` dependency.
- Zero edits to `/opt/chim` core PHP.
- **`CHIM_API.pex` is intentionally omitted** (`CHIM 4.0.0 BETA` ships it; never overwrite it).
- **Status:** v0.1.0 initial static release (`STATIC_PASS_RUNTIME_REQUIRED` — live Skyrim SE + CHIM 4 runtime smoke test pending).

## Features
- **14 CHIM 4 Actions:**
  - Intimate / OStim scenes: `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`
  - Affection: `Kiss`, `Hug`, `HoldHands`
  - Clothing & control: `RemoveClothes`, `PutOnClothes`, `StopScene`
  - Server-only refusal: `RefuseSex`
- **Native 17-Dimension Sentiment Gating:** Dynamically offers/hides actions based on the acting NPC's feelings toward the player (`Love`, `Affection`, `Desire`, `Trust`, and negative sentiment blocks `Distrust`, `Resentment`, `Fear`, `Hate`, `Contempt`), with configurable thresholds in the CHIM 4 Server Plugins UI.
- **Active Scene State & Mouth-Busy Locks:**
  - Hides incompatible `Start*` actions via `withoutActions()` while exposing `StopScene` during active scenes.
  - Injects a concise `sharmat_ostim_scene` prompt section only when the answering NPC is actively in a scene.
  - Manages `CHIM_API.SetAnimationBusy`, `SetMouthBusy` (per-actor oral/kissing detection), and `SetActorState("sharmat-ostim.in_scene", ...)`, clearing all stale locks on save reload.
- **4 Context Events (`plugin.sharmat-ostim.*`):** `scene_started`, `scene_changed`, `actor_orgasm` (with cooldown-gated `RequestTurn`), `scene_ended`.
- **15-Second Safe `CompleteRequest` Handling:** Returns immediately on scene launch or confirmation prompt; lifecycle updates flow asynchronously through OStim mod events.
- **Zero External Papyrus Framework Deps:** Fixed-size arrays (no `PapyrusUtil` or `StorageUtil` required).

## Requirements
- **Skyrim Special Edition** (`Skyrim.esm` is the sole hard master of `CHIM_SharmatOStim.esp`)
- **SKSE64**
- **CHIM 4.0.0 Beta** (`CHIM.esp`, Game API Level `1`, supplies `CHIM_API.pex`)
- **OStim Standalone** (`OStim.esp`, soft-checked at runtime via `Game.GetModByName("OStim.esp")`)

## Installation
### Mod Organizer 2 / Vortex (Recommended)
1. Download `Chim4SharmatOStim-v0.1.0.zip` from the latest GitHub Release.
2. Install as a regular mod and enable `CHIM_SharmatOStim.esp` (ESL-flagged, zero worldspace/cell edits).
3. Launch Skyrim with CHIM 4 — `chim.dll` automatically syncs `Data/CHIM/Plugins/sharmat-ostim/` to the CHIM 4 server.
4. Open CHIM 4's **Server Plugins** UI and enable **ShARMAT OStim Bridge**.

### Manual / Dev Link (CHIM 4 Server)
Run as `www-data` (never `root`):
```bash
php /opt/chim/bin/plugins.php link <path-to-sharmat-ostim>
php /opt/chim/bin/plugins.php enable sharmat-ostim
php /opt/chim/bin/plugins.php list
```

## Package Layout
```text
CHIM_SharmatOStim.esp
CHIM/Plugins/sharmat-ostim/     # CHIM 4 Plugin API 1.0.0 server plugin
Scripts/                        # Compiled Caprica PEX scripts (no CHIM_API.pex)
Source/Scripts/                 # PSC sources for this bridge only
README.md
BUILD_INFO.md
LICENSE
SHA256SUMS.txt
```

## Settings (CHIM 4 UI -> Server Plugins)
- **General:** `enabled` (default `true`), `require_player_confirmation` (default `false`)
- **Scene Events:** `enable_orgasm_turns` (default `true`), `orgasm_turn_cooldown_seconds` (default `20`)
- **Sentiment Thresholds:** `use_sentiments` (`true`), `allow_when_no_sentiment` (`false`), `min_affection_hug` (`15`), `min_affection_kiss` (`35`), `min_desire_sex` (`45`), `min_trust_anal` (`55`), `max_negative_block` (`60`)

## License
MIT — see [LICENSE](LICENSE).
