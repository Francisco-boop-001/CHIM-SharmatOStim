# ShARMAT/OStim for CHIM 4

*Consensual OStim scenes, sentiment gates, an uploadable scene database, and noticeably fewer stale locks.*

Brings ShARMAT Alpha's core action dispatch and OStim Standalone lifecycle over to **CHIM 4** using the official Plugin API `1.0.0` — no `AIAgent.esp`, no edits to `/opt/chim`, and no pretending the legacy bridge still works after an upgrade.

## What it adds

- **14 actions:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `StopScene`, and server-only `RefuseSex`.
- **Sentiment gates:** Reads CHIM 4's 17-dimension Sentiments toward the player before offering intimacy or affection. Enthusiasm matters; so do resentment, contempt, distrust, fear, and hate.
- **Scene database & Web UI (`OStim Scenes`):** Stores scene metadata and natural-language descriptions in the plugin's own PostgreSQL schema (`migrations/0001_create_scenes.sql`). When an NPC is in a tracked scene, the prompt receives the exact position and act with real actor names substituted for `{actor0}`..`{actor4}`. Upload more scenes anytime from **Server Plugins → ShARMAT OStim Bridge → Open** (accepts whole OStim `scenes` folders, `sharmat-ostim-scenes-v1` bundles, raw OStim JSON, `scene_defaults.json` prose maps, CSV, or ZIP).
- **Scene and mouth locks:** Hides `Start*` actions while an NPC is already in a scene, exposes `StopScene`, keeps the prompt section out of ordinary tavern chatter, and marks actors mouth-busy during oral or kissing acts so nobody gives a speech with their mouth full.
- **4 context events:** `plugin.sharmat-ostim.scene_started`, `scene_changed`, `actor_orgasm` (with cooldown-limited reactions), and `scene_ended`.
- **Load cleanup:** Clears stashed locks and `sharmat-ostim.in_scene` state on every save load.

## Install

Install the MO2 ZIP and enable `CHIM_SharmatOStim.esp`; CHIM 4 syncs `CHIM/Plugins/sharmat-ostim/` automatically and applies `migrations/0001_create_scenes.sql`. Do not add `CHIM_API.pex` — CHIM 4 ships its own copy.

If you link the server folder manually instead, run as `www-data` (never `root`):

```bash
php /opt/chim/bin/plugins.php link <path-to-sharmat-ostim>
php /opt/chim/bin/plugins.php enable sharmat-ostim
php /opt/chim/bin/plugins.php list
```

## Status

Offline-tested `v0.2.0` (adds the per-plugin PostgreSQL scene database, prompt/orgasm enrichment, REST routes, and `OStim Scenes` upload/edit UI). No third-party scene prose is bundled in this repository; upload your own OStim `scenes` folder, prose map, or export bundle from the plugin page. Live Skyrim verification is still ahead.
