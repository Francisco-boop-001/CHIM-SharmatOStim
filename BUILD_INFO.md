# Build Info — ShARMAT/OStim for CHIM 4 (v0.2.0)

- **Build Date:** 2026-12-28
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** 778feb583195bece502be088b9247038d095072901843383767622cab3406098
- **Server Plugin Validation:** php -l (0 errors across 10 plugin files + test runner), plugins.php pack (0 warnings, 14 files, 143014 bytes), 110/110 unit tests passed
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Web UI Page:** OStim Scenes (web/index.php, web/api.php, frame: shell)
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v0.1.1 PEX/PSC unchanged (Caprica 0.3.0-workspace, 0 errors / 0 warnings, 0 CAST <array> None, 4/4 SendContextEvent sites, 8/8 mod events, zero AIAgent* code refs)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc (owned by CHIM 4.0.0 Beta); no third-party scene prose bundled
- **Status:** Offline-tested v0.2.0 release (live Skyrim SE + CHIM 4 verification still ahead)
