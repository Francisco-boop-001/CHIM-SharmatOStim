# Build Info — ShARMAT/OStim, Fertility & Skooma for CHIM 4 (v1.0.1)

- **Build Date:** 2026-12-29
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** 8c0a3e9c135646e9f96d983cfca6de9cd1b9a0c1029e3644f95d34cef2059a00
- **Server Plugin Validation:** php -l (0 errors across 26 plugin files + test runner), node --check on web/index.php & web/npc.php embedded JS, plugins.php pack (0 warnings, 31 files, 1079616 bytes), 504/504 unit tests passed
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Cover Image:** `assets/cover.png` (960×540 PNG, wired into `plugin.json` `"image"` for CHIM 4's Server Plugins card and embedded in README)
- **Web UI Pages:** OStim, Profiles, Fertility, Skooma, Prompts, Gates & History (web/index.php, 7 tabs incl. History log viewer, Gates & Rules Studio with live Core Settings sync & Gate Simulator, Prompts & Tuning Studio, Speak Styles manager, Sap Collapse/Rouse controls, and inline Generator Model + Tone Level (1–4) pickers) + native NPC Editor tab Intimacy (web/npc.php + climax_style + is_vampire + bound_owner_climax + Arousal strip + Service Ledger strip + Generator Model + Tone Level (1–4) pickers + Skooma bargain badge) + web/api.php
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v1.0.0 (Caprica 0.3.0-workspace, 0 errors / 0 warnings in 416 ms, verify_pex_bytecode.py v1.0.0 PASSED: 0 CAST <array> None, 26/26 ModEvents, 13/13 context event types / 14 SendContextEvent call sites, 0 AIAgent* code refs)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc, OSLArousedNative.psc (compile-only soft binding stub); no third-party scene prose or drug prompts bundled
- **Status:** Offline-tested v1.0.1 community playtest release (live Skyrim SE + CHIM 4 verification ahead)
