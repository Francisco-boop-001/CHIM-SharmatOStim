# Build Info — ShARMAT/OStim, Fertility & Skooma for CHIM 4 (v1.0.3)

- **Build Date:** 2026-12-29
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** 98e1c3498ffd15accc83b9e56b2ccfa7e50896c09982fbdd4012cf9392c7c751
- **Server Plugin Validation:** php -l (0 errors across 26 plugin files + test runner), node --check on web/index.php & web/npc.php embedded JS, plugins.php pack (0 warnings, 31 files, 1104797 bytes), 545/545 unit tests passed (incl. all 13 event_types verified against CHIM 4.0.3 EventTypeDefinition + strict roles, persisted FertilityLineageReader probe cache, and v1.0.3 PrismaUI UI contract tests)
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Cover Image:** `assets/cover.png` (960×540 PNG, wired into `plugin.json` `"image"` for CHIM 4's Server Plugins card and embedded in README)
- **Web UI Pages:** PrismaUI-first CHIM 4 native obsidian/amber/gold redesign (v1.0.3) with `PrismaUI` / `Standard` scale toggle, live-first tab order (`NPC Profiles` default), auto-sized inline NPC editor (no double scrollbars), and full 7-tab feature set across web/index.php + web/npc.php + web/api.php
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v1.0.2 (Caprica 0.3.0-workspace, 0 errors / 0 warnings in 715 ms, verify_pex_bytecode.py v1.0.2 PASSED: 0 CAST <array> None, 26/26 ModEvents, 13/13 context event types / 14 SendContextEvent call sites, 0 AIAgent* code refs; CSV participants/mouth_busy_names + cached-first HandleThreadEnd teardown + IsValidParticipant)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc, OSLArousedNative.psc (compile-only soft binding stub); no third-party scene prose or drug prompts bundled
- **Status:** Offline-tested & browser-inspected v1.0.3 community playtest release (live Skyrim SE + CHIM 4.0.3 / PrismaUI verification ahead)
