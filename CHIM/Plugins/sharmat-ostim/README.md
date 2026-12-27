# ShARMAT OStim Bridge (`sharmat-ostim`, CHIM 4 Plugin API `1.0.0`)

Tier 2 replacement for ShARMAT Alpha's action dispatch and OStim Standalone lifecycle layer on **CHIM 4.0.0 Beta**.
Requires **no** `AIAgent.esp` and **no** edits to `/opt/chim`.

## Components
- **Server plugin:** `CHIM/Plugins/sharmat-ostim/` (auto-synced to the CHIM 4 server by `chim.dll` when installed in MO2/Vortex).
- **Game bridge (Skyrim.esm-only ESL):** `CHIM_SharmatOStim.esp` + `CHIM_SharmatOStim.pex`, `CHIM_SharmatOStimQuest.pex`, `CHIM_SharmatOStimPlayerAlias.pex`.
- **Never ships `CHIM_API.pex` or `CHIM_API.psc`** (provided by `CHIM 4.0.0 BETA`).

## Actions (14)
- **Game-backed (`CHIM_SharmatOStim.OnChimAction`):** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `StopScene`
- **Server-only:** `RefuseSex`

## Context Events (4)
- `plugin.sharmat-ostim.scene_started`
- `plugin.sharmat-ostim.scene_changed`
- `plugin.sharmat-ostim.actor_orgasm`
- `plugin.sharmat-ostim.scene_ended`

## Settings (CHIM 4 UI -> Server Plugins)
- **General:** `enabled`, `require_player_confirmation`
- **Scene Events:** `enable_orgasm_turns`, `orgasm_turn_cooldown_seconds`
- **Sentiment Thresholds:** `use_sentiments`, `allow_when_no_sentiment`, `min_affection_hug`, `min_affection_kiss`, `min_desire_sex`, `min_trust_anal`, `max_negative_block`

## Install
### MO2 / Vortex (Recommended)
1. Install `Chim4SharmatOStim-v0.1.0.zip` and enable `CHIM_SharmatOStim.esp`.
2. Launch Skyrim with CHIM 4 — `chim.dll` automatically syncs `Data/CHIM/Plugins/sharmat-ostim/` to the CHIM 4 server.
3. Enable **ShARMAT OStim Bridge** in CHIM 4's Server Plugins UI.

### Manual / Dev Link (WSL Server)
If linking the server plugin manually instead of relying on mod-folder sync, run as `www-data` (never `root`):
```bash
php /opt/chim/bin/plugins.php link <path-to-sharmat-ostim>
php /opt/chim/bin/plugins.php enable sharmat-ostim
php /opt/chim/bin/plugins.php list
```
