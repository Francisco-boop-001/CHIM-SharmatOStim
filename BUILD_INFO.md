# Build Info — ShARMAT/OStim, Fertility & Skooma for CHIM 4 (v0.7.2)

- **Build Date:** 2026-12-28
- **Repository:** https://github.com/Francisco-boop-001/CHIM-SharmatOStim
- **Plugin ID:** sharmat-ostim (CHIM 4 Plugin API ^1.0.0, Game API Level 1)
- **Mod-Folder Sync Path:** CHIM/Plugins/sharmat-ostim/
- **Server Plugin folder_hash:** f5ee39803b3e735dbd1b292b23934f76801825c075f06056109f83f8698e31ce
- **Server Plugin Validation:** php -l (0 errors across 22 files), node --check on web/index.php & web/npc.php embedded JS, plugins.php pack (0 warnings, 25 files, 467741 bytes), 288/288 unit tests passed
- **Database Migration:** migrations/0001_create_scenes.sql (+ .down.sql), validated by PluginMigrator::problemsIn()
- **Cover Image:** `assets/cover.png` (960×540 PNG, wired into `plugin.json` `"image"` for CHIM 4's Server Plugins card and embedded in README)
- **Web UI Pages:** OStim, Profiles, Fertility & Skooma (web/index.php, 4 tabs + Speak Styles manager + inline Generator Model picker + Skooma bargain/FX/bark controls) + native NPC Editor tab Intimacy (web/npc.php + climax_style + Generator Model picker + Skooma bargain badge) + web/api.php
- **ESL Plugin:** CHIM_SharmatOStim.esp (487 bytes, SHA-256: 35343BA13D810BF41E13A57B1E4272779A27EBF0E8ED919C06579903739E09DC, unchanged from v0.1.0)
  - Masters: Skyrim.esm (sole master)
  - Flags: 0x00000200 (ESL), FormVersion: 44, HEDR: 1.70
  - Records: 1 QUST (0x01000800), 0 WRLD/CELL/NAVM/LAND
  - Verified with Mutagen 0.52.0 overlay readback and independent raw struct parser
- **Papyrus Scripts:** v0.7.0 (Caprica 0.3.0-workspace, 0 errors / 0 warnings in 423 ms, verify_pex_bytecode.py v0.7.0 PASSED: 0 CAST <array> None, 23/23 ModEvents, 10/10 context event types / 11 SendContextEvent call sites, 0 AIAgent* code refs)
- **Omitted Intentionally:** CHIM_API.pex, CHIM_API.psc (owned by CHIM 4.0.0 Beta); no third-party scene prose or drug prompts bundled
- **Status:** Offline-tested v0.7.2 release (live Skyrim SE + CHIM 4 verification still ahead)
