# Build Info — ShARMAT/OStim, Fertility & Skooma for CHIM 4 (v1.0.4)

- **Build Date:** 2027-01-01
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** 551e0594627d2d59e6fcc45a2cc3cf8bb15d8e910cfe2ea40da2c88880b41963
- **Server Plugin Validation:** php -l (0 errors across 26 plugin files + test runner), node --check on web/index.php & web/npc.php embedded JS, plugins.php pack (0 warnings, 31 files, 1109375 bytes), 559/559 unit tests passed (strict FakeGameService matching HostGameService rules, two-stage game.event.received -> game.event.recorded lifecycle, CSV participants/mouth_busy_names parsing, scene_ended dedup, SyncExcitement action guard, and web/api.php test_bark fix)
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Cover Image:** `assets/cover.png` (960×540 PNG, wired into `plugin.json` `"image"` for CHIM 4's Server Plugins card and embedded in README)
- **Web UI Pages:** PrismaUI-first CHIM 4 native obsidian/amber/gold redesign (v1.0.3+) with `PrismaUI` / `Standard` scale toggle, live-first tab order (`NPC Profiles` default), auto-sized inline NPC editor (no double scrollbars), and full 7-tab feature set across web/index.php + web/npc.php + web/api.php
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v1.0.4 (Caprica 0.3.0-workspace, 0 errors / 0 warnings in 768 ms, verify_pex_bytecode.py v1.0.4 PASSED: 0 CAST <array> None, 26/26 ModEvents, 13/13 context event types / 14 SendContextEvent call sites, 0 AIAgent* code refs; adds mid-save-safe `_threadLastEndedAt` dedup before latent teardown calls and early Return in `HandleSceneChanged` after `EmitSceneStarted`)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc, OSLArousedNative.psc (compile-only soft binding stub); no third-party scene prose or drug prompts bundled
- **Status:** Offline-tested v1.0.4 local package (live Skyrim SE + CHIM 4.0.3 / PrismaUI verification ahead; not yet pushed to GitHub)
