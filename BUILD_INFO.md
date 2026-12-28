# Build Info — ShARMAT/OStim & Fertility for CHIM 4 (v0.4.0)

- **Build Date:** 2026-12-28
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** a681bdb3452fcdfca86bfb87471c721c9bcb1f4d9e66c03ea9dfef9e2fca448e
- **Server Plugin Validation:** php -l (0 errors across 18 plugin files + test runner), plugins.php pack (0 warnings, 22 files, 305394 bytes), 175/175 unit tests passed
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Web UI Pages:** OStim, Profiles & Fertility (web/index.php, 3 tabs) + native NPC Editor tab Intimacy (web/npc.php) + web/api.php
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v0.4.0 (Caprica 0.3.0-workspace, 0 errors / 0 warnings in 375 ms, verify_pex_bytecode.py PASSED: 0 CAST <array> None, 23/23 ModEvents, 10/10 context event types / 11 SendContextEvent call sites, 0 AIAgent* code refs)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc (owned by CHIM 4.0.0 Beta); no third-party scene prose bundled
- **Status:** Offline-tested v0.4.0 release (live Skyrim SE + CHIM 4 verification still ahead)
