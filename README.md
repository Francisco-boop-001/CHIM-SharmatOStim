# CHIM — ShARMAT/OStim

*Consensual OStim scenes, sentiment gates, and noticeably fewer stale locks.*

Skyrim already lets your companions remember dragons, dungeons, and that one bandit who definitely had it coming. Now CHIM 4 NPCs can also initiate, refuse, or end OStim Standalone scenes based on how they actually feel about you — without dragging legacy `AIAgent.esp` into a CHIM 4 setup or editing `/opt/chim`.

**Release: [v0.1.1 — offline-tested](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/tag/v0.1.1).** [Download the MO2 ZIP](https://github.com/Francisco-boop-001/CHIM-SharmatOStim/releases/download/v0.1.1/Chim4SharmatOStim-v0.1.1.zip). Fixes the OStim lifecycle events (`scene_started` / `scene_changed` / `scene_ended`) and the `actors=0, roles=1` `SendContextEvent` refusal found in the first live playtest. Static checks and bytecode verification are green; live Skyrim verification of `v0.1.1` is still ahead.

## What changed in v0.1.1

- Fixed a Caprica `CAST <arrayTemp> None` temp-slot bug that nulled `Actor[]` arguments passed to `CHIM_API.SendContextEvent` (verified 0 array-to-`None` casts across all 3 compiled `.pas` dumps).
- Registered `ostim_start` (with `_threadStartEmitted` deduplication) so player thread `0` emits `scene_started` once even when `ostim_thread_start` does not fire.
- Seeded `_threadIds` / `_threadActors` directly from `CHIM_SharmatOStim.LaunchOrShiftOStim()` on both launch and in-place warp, added `OThread.GetActor(tid, 0..4)` indexed fallback in `ResolveActors()`, and guarded `OJSON` calls on `{`.
- Updated `OnOStimActorOrgasm()` to prefer `strArg` as `sceneId`, use `OActorUtil.ToArray(...)` for `evActors`, fall back to `Game.GetPlayer()` on thread `0`, and verify matching `actors`/`roles` lengths before calling `SendContextEvent`.
- Added a mid-save upgrade guard for `_threadStartEmitted.Length != 8` when loading a `v0.1.0` save on `v0.1.1`.

## Install

1. Download **Chim4SharmatOStim-v0.1.1.zip** from the release above and install it as one mod in MO2 or Vortex (replacing `v0.1.0` if already installed).
2. Enable `CHIM_SharmatOStim.esp`. It is ESL-flagged, requires only `Skyrim.esm`, and makes zero worldspace or cell edits.
3. Launch Skyrim with CHIM 4. `chim.dll` syncs the bundled `CHIM/Plugins/sharmat-ostim/` folder to your server automatically.
4. Open CHIM 4's **Server Plugins** page and enable **ShARMAT OStim Bridge**.

Do **not** drop `CHIM_API.pex` into this mod. It is intentionally omitted so you never overwrite the copy CHIM 4 already ships.

If you prefer linking the server plugin by hand instead of relying on mod-folder sync, run as `www-data` (never `root`):

```bash
php /opt/chim/bin/plugins.php link <path-to-sharmat-ostim>
php /opt/chim/bin/plugins.php enable sharmat-ostim
php /opt/chim/bin/plugins.php list
```

## How it behaves

- **14 CHIM 4 actions.**
  - Intimate scenes: `StartSex`, `StartThreesome`, `StartBlowJob`, `StartAnalSex`, `StartHandjob`, `StartTitfuck`, `StartMassage`
  - Affection: `Kiss`, `Hug`, `HoldHands`
  - Clothing and control: `RemoveClothes`, `PutOnClothes`, `StopScene`
  - Refusal (server-only): `RefuseSex`
- **Sentiment gates before enthusiasm.** Reads CHIM 4's 17-dimension Sentiments toward the player (`Love`, `Affection`, `Desire`, `Trust`) and blocks intimate offers when `Distrust`, `Resentment`, `Fear`, `Hate`, or `Contempt` pass your ceiling. Someone who wants you gets offered scenes; someone who cannot stand you keeps `RefuseSex`. Protected minor actors are hard-blocked on both server and game sides.
- **No chatting with a mouth full.** While an NPC is in an active OStim scene, `Start*` actions and `RefuseSex` stay hidden and `StopScene` takes their place. Oral and kissing acts flip `CHIM_API.SetMouthBusy` per actor, and the `sharmat_ostim_scene` prompt note only appears during an active scene — ordinary tavern chatter stays untouched.
- **Chaste means chaste.** `Hug`, `Kiss`, and `HoldHands` stick to their exact OStim affection scenes and fail closed instead of falling back to a random sex animation.
- **No hanging on CHIM's 15-second clock.** `OnChimAction` calls `CHIM_API.CompleteRequest` right after handing off to OStim (or queueing player confirmation). Lifecycle updates come back asynchronously as `plugin.sharmat-ostim.scene_started`, `scene_changed`, `actor_orgasm` (with cooldown-limited turns), and `scene_ended`.
- **Stale locks get cleaned up.** Active thread rosters are stashed in fixed-size arrays (no `PapyrusUtil` or `StorageUtil` required), so `ostim_end` still unlocks participants if OStim tore the thread down first, and every save load wipes leftover busy flags and `sharmat-ostim.in_scene` state.

## What this does not yet do

Deferred from ShARMAT Alpha for now:

- Slave and prostitution mechanics (`CollectPayment`, `QuitProstitution`, `WorshipMaster`, `AskForFreedom`, `AcceptFreedom`, `PoisonMasterFood`)
- `WhiskeyDick` and `DrunkPhysics`
- `SyncArousal` / OSLAroused mirroring
- CBPC / HIGGS VR touch physics
- Fertility Mode and Devious Devices hooks
- Importing legacy `nsfw_npc_data` (`sex_prompt` / `nsfw_kinks`) rows

If you want one of those in CHIM 4, it needs its own port rather than silently hitching a ride here.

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
CHIM/Plugins/sharmat-ostim/     # CHIM 4 Plugin API 1.0.0 server half
Scripts/                        # Compiled PEX scripts (no CHIM_API.pex)
Source/Scripts/                 # PSC source for these 3 scripts only
README.md
BUILD_INFO.md
LICENSE
SHA256SUMS.txt
```

## Compatibility and limits

Offline checks passed: PHP lint, CHIM's `plugins.php pack` validation (zero warnings), 75 unit tests, Mutagen readback plus an independent raw struct check on `CHIM_SharmatOStim.esp`, and Caprica Papyrus compilation (zero errors, zero warnings, zero `AIAgent*` references).

What offline checks do **not** prove: Skyrim animation selection in a live load order, OStim NPC-only bed placement, `SetMouthBusy` timing during real dialogue, `RequestTurn` climax pacing, and save-reload lock recovery. Test on a disposable save before trusting it with a long campaign.

## License

MIT — see [LICENSE](LICENSE).
