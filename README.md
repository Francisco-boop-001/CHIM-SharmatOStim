# CHIM — ShARMAT/OStim

*Consensual OStim scenes, sentiment gates, an uploadable scene database, and noticeably fewer stale locks.*

Skyrim already lets your companions remember dragons, dungeons, and that one bandit who definitely had it coming. Now CHIM 4 NPCs can also initiate, refuse, or end OStim Standalone scenes based on how they actually feel about you — and actually know which position and act they are in at any given moment — without dragging legacy `AIAgent.esp` into a CHIM 4 setup or editing `/opt/chim`.

**Release: [v0.2.0 — offline-tested](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v0.2.0).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v0.2.0/Chim4SharmatOStim-v0.2.0.zip). Adds the per-plugin PostgreSQL OStim scene database, prompt and orgasm-turn enrichment, REST routes, and the built-in **OStim Scenes** upload/edit page. Static checks and 110 unit tests pass; live Skyrim verification of `v0.2.0` is still ahead.

## Install

1. Download **Chim4SharmatOStim-v0.2.0.zip** from the release above and install it as one mod in MO2 or Vortex (replacing `v0.1.x` if already installed).
2. Enable `CHIM_SharmatOStim.esp`. It is ESL-flagged, requires only `Skyrim.esm`, and makes zero worldspace or cell edits.
3. Launch Skyrim with CHIM 4. `chim.dll` syncs the bundled `CHIM/Plugins/sharmat-ostim/` folder to your server automatically and runs `migrations/0001_create_scenes.sql` inside the plugin's own PostgreSQL schema.
4. Open CHIM 4's **Server Plugins** page, enable **ShARMAT OStim Bridge** if it is not already enabled, and click **Open** to reach **OStim Scenes**.
5. Upload scenes directly from the **OStim Scenes** page:
   - Click **Import OStim `scenes` Folder** to point at any animation pack's `SKSE\Plugins\OStim\scenes` folder (parsed and streamed locally in 250-scene chunks, so PHP upload limits never get in the way).
   - Or click **Upload JSON / Bundle / ZIP / CSV** to load a `sharmat-ostim-scenes-v1` export bundle, a raw OStim scene JSON, a key-value prose map (`scene_defaults.json` format), a `.csv`, or a `.zip` pack.
   - Custom edits you make in the UI are kept untouched on future imports unless you check **Overwrite existing custom edits**.

Do **not** drop `CHIM_API.pex` into this mod. It is intentionally omitted so you never overwrite the copy CHIM 4 already ships.

No third-party scene prose is bundled in this repository or release ZIP.

If you prefer linking the server plugin by hand instead of relying on mod-folder sync, run as `www-data` (never `root`):

```bash
php /opt/chim/bin/plugins.php link <path-to-sharmat-ostim>
php /opt/chim/bin/plugins.php enable sharmat-ostim
php /opt/chim/bin/plugins.php list
```

## What changed in v0.2.0

- **Per-plugin OStim scene database (`migrations/0001_create_scenes.sql`):** Stores scene ID, display name, modpack, furniture, actor count, actions, tags, actor posture metadata, description (`{actor0}`..`{actor4}`), and source in `plugin_sharmat_ostim.scenes`.
- **Automatic description synthesizer:** Converts raw OStim scene JSON (`actions`, `tags`, `actors`, `furniture`) into plain-language descriptions across 55+ OStim action types and 20+ positions, with case-insensitive lookup and exact OStim slot ordering (`ordered_actor_names`).
- **Prompt & orgasm enrichment:** Active scene prompt lines and `actor_orgasm` turn situations now pull the resolved scene description with real participant names when present, falling back gracefully when a scene ID is not in the database yet.
- **Built-in `OStim Scenes` Web UI + REST routes:** Search, filter by modpack/source, edit with live `{actor0}`/`{actor1}`/`{actor2}` preview, delete, export JSON backups, and upload more animation packs anytime. REST routes registered under `/api/v1/plugin/sharmat-ostim/`: `GET scenes`, `POST scenes/import`, `POST scenes/upsert`, and `DELETE scenes/{scene_id}`.

Previous fix (`v0.1.1`, included): resolved the Caprica `CAST <arrayTemp> None` temp-slot bug causing `actors=0, roles=1` `SendContextEvent` refusals, registered `ostim_start` with `_threadStartEmitted` deduplication, seeded thread rosters from `LaunchOrShiftOStim`, added `OThread.GetActor(tid, 0..4)` fallback, and preferred `strArg` on `ostim_actor_orgasm`.

## How it behaves

- **14 CHIM 4 actions:** `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`, `Kiss`, `Hug`, `HoldHands`, `RemoveClothes`, `PutOnClothes`, `StopScene`, and server-only `RefuseSex`.
- **Sentiment gates before enthusiasm:** Reads CHIM 4's 17-dimension Sentiments toward the player (`Love`, `Affection`, `Desire`, `Trust`) and blocks intimate offers when `Distrust`, `Resentment`, `Fear`, `Hate`, or `Contempt` pass your ceiling. Protected minor actors are hard-blocked on both server and game sides.
- **No chatting with a mouth full:** While an NPC is in an active OStim scene, `Start*` actions and `RefuseSex` stay hidden and `StopScene` takes their place. Oral and kissing acts flip `CHIM_API.SetMouthBusy` per actor, and the `sharmat_ostim_scene` prompt note only appears during an active scene — ordinary tavern chatter stays untouched.
- **Chaste means chaste:** `Hug`, `Kiss`, and `HoldHands` stick to their exact OStim affection scenes and fail closed instead of falling back to a random sex animation.
- **No hanging on CHIM's 15-second clock:** `OnChimAction` calls `CHIM_API.CompleteRequest` right after handing off to OStim (or queueing player confirmation). Lifecycle updates come back asynchronously as `plugin.sharmat-ostim.scene_started`, `scene_changed`, `actor_orgasm`, and `scene_ended`.
- **Stale locks get cleaned up:** Active thread rosters are stashed in fixed-size arrays (no `PapyrusUtil` or `StorageUtil` required), and every save load wipes leftover busy flags and `sharmat-ostim.in_scene` state.

## What this does not yet do

Deferred from ShARMAT Alpha for now:

- Slave and prostitution mechanics (`CollectPayment`, `QuitProstitution`, `WorshipMaster`, `AskForFreedom`, `AcceptFreedom`, `PoisonMasterFood`)
- `WhiskeyDick` and `DrunkPhysics`
- `SyncArousal` / OSLAroused mirroring
- CBPC / HIGGS VR touch physics
- Fertility Mode and Devious Devices hooks
- Importing legacy `nsfw_npc_data` (`sex_prompt` / `nsfw_kinks`) rows

## Settings

Configured in CHIM 4's **Server Plugins** UI:

- **General:** `enabled` (`true`), `require_player_confirmation` (`false`)
- **Scene Events:** `enable_orgasm_turns` (`true`), `orgasm_turn_cooldown_seconds` (`20`)
- **Sentiment Thresholds:** `use_sentiments` (`true`), `allow_when_no_sentiment` (`false`), `min_affection_hug` (`15`), `min_affection_kiss` (`35`), `min_desire_sex` (`45`), `min_trust_anal` (`55`), `max_negative_block` (`60`)

## Requirements

- Skyrim Special Edition (`Skyrim.esm` is the only hard master of `CHIM_SharmatOStim.esp`)
- SKSE64
- CHIM 4.0.0 Beta (`CHIM.esp`, Game API Level `1`)
- OStim Standalone (`OStim.esp`, checked softly at runtime via `Game.GetModByName`)

## Package layout

```text
CHIM_SharmatOStim.esp
CHIM/Plugins/sharmat-ostim/     # CHIM 4 Plugin API 1.0.0 server half, migrations, web UI
Scripts/                        # Compiled PEX scripts (no CHIM_API.pex)
Source/Scripts/                 # PSC source for these 3 scripts only
README.md
BUILD_INFO.md
LICENSE
SHA256SUMS.txt
```

## Compatibility and limits

Offline checks passed: PHP lint (all 10 plugin files), CHIM's `plugins.php pack` validation (zero warnings), 110 unit tests, Mutagen readback plus an independent raw struct check on `CHIM_SharmatOStim.esp`, and Caprica Papyrus compilation (zero errors, zero warnings, zero `CAST <array> None`, zero `AIAgent*` code references).

What offline checks do **not** prove: live migration execution against PostgreSQL, browser rendering inside CHIM 4's shell, Skyrim animation selection in a live load order, `SetMouthBusy` timing during real dialogue, `RequestTurn` climax pacing, and save-reload lock recovery. Test on a disposable save before trusting it with a long campaign.

## License

MIT — see [LICENSE](LICENSE).
