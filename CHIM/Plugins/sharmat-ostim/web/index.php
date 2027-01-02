<?php

/**
 * CHIM 4 embedded management UI for ShARMAT OStim & Fertility Mode Reloaded.
 * Rendered inside CHIM's page shell ("frame": "shell") at /ui/plugin/sharmat-ostim/web/index.php.
 */
declare(strict_types=1);

$apiUrl = htmlspecialchars($web->baseUrl . 'api.php', ENT_QUOTES, 'UTF-8');
$settingsApiRaw = preg_replace('#/plugin/[^/]+/?$#', '/plugins/' . rawurlencode($web->pluginId) . '/settings?for=web', rtrim($web->apiBase, '/'));
$settingsApiUrl = htmlspecialchars(is_string($settingsApiRaw) ? $settingsApiRaw : '', ENT_QUOTES, 'UTF-8');
?>
<div id="sharmat-scenes-app" class="so-app" data-scale="prisma" data-api="<?= $apiUrl ?>" data-settings-api="<?= $settingsApiUrl ?>">
  <style>
    #sharmat-scenes-app {
      --so-bg: var(--chim-bg, #171717);
      --so-s1: var(--chim-surface-1, #232323);
      --so-s2: var(--chim-surface-2, #2b2b2b);
      --so-s3: var(--chim-surface-3, #1d1d1d);
      --so-border: var(--chim-border, #404040);
      --so-border-soft: var(--chim-border-soft, #343434);
      --so-line-strong: var(--chim-line-strong, #4a4a4a);
      --so-text: var(--chim-text, #f5f1e8);
      --so-muted: var(--chim-text-muted, #aaa69e);
      --so-gold: var(--chim-gold, #ddb574);
      --so-accent: var(--chim-accent, #f27c11);
      --so-accent-bright: var(--chim-accent-bright, #ff9738);
      --so-sel-bg: var(--chim-btn-selected-bg, #3a2d23);
      --so-sel-text: var(--chim-btn-selected-text, #ffb067);
      --so-pri-bg: var(--chim-btn-primary-bg, #2f714b);
      --so-pri-hover: var(--chim-btn-primary-bg-hover, #37825a);
      --so-pri-border: var(--chim-btn-primary-border, #4c996b);
      --so-sec-bg: var(--chim-btn-bg, #3b3b3b);
      --so-sec-hover: var(--chim-btn-bg-hover, #464646);
      --so-sec-border: var(--chim-btn-border, #565656);
      --so-dng-bg: var(--chim-btn-danger-bg, #8f3939);
      --so-dng-hover: var(--chim-btn-danger-bg-hover, #a04242);
      --so-dng-border: var(--chim-btn-danger-border, #bd5858);
      --so-ok: #8fe3b4;
      --so-err: #ffb3b3;
      --so-font-title: var(--chim-font-title, 'MagicCards', Georgia, serif);
      --so-font-body: var(--chim-font-body, 'Segoe UI', system-ui, -apple-system, sans-serif);
      --so-font-mono: var(--chim-font-mono, ui-monospace, SFMono-Regular, Menlo, Consolas, monospace);

      /* Default PrismaUI scale for Skyrim overlay readability */
      --so-fs-body: 1rem;
      --so-fs-label: 0.9rem;
      --so-fs-head: 1.28rem;
      --so-fs-stat: 1.65rem;
      --so-ctrl-h: 44px;
      --so-ctrl-sm-h: 38px;
      --so-pad-card: 18px 20px;
      --so-gap: 12px;
      --so-check-sz: 21px;

      font-family: var(--so-font-body);
      font-size: var(--so-fs-body);
      line-height: 1.45;
      color: var(--so-text);
      width: 100%;
      margin: 0;
      padding: 4px 0 32px;
      box-sizing: border-box;
    }
    #sharmat-scenes-app[data-scale="standard"] {
      --so-fs-body: 0.94rem;
      --so-fs-label: 0.84rem;
      --so-fs-head: 1.12rem;
      --so-fs-stat: 1.4rem;
      --so-ctrl-h: 38px;
      --so-ctrl-sm-h: 32px;
      --so-pad-card: 14px 16px;
      --so-gap: 10px;
      --so-check-sz: 17px;
    }
    #sharmat-scenes-app * { box-sizing: border-box; }
    #sharmat-scenes-app code {
      font-family: var(--so-font-mono);
      font-size: 0.88em;
      color: var(--so-gold);
      background: var(--so-bg);
      padding: 1px 6px;
      border-radius: 4px;
      border: 1px solid var(--so-border-soft);
    }
    .so-topbar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 10px 14px;
      margin-bottom: 16px;
      padding-bottom: 12px;
      border-bottom: 1px solid var(--so-border);
    }
    .so-tabs { display: flex; flex-wrap: wrap; gap: 8px; flex: 1 1 auto; }
    #sharmat-scenes-app .so-tab {
      display: inline-flex;
      align-items: center;
      min-height: var(--so-ctrl-h);
      padding: 8px 16px;
      border-radius: 8px;
      border: 1px solid var(--so-border);
      background: var(--so-s1);
      color: var(--so-text);
      font-family: var(--so-font-body);
      font-size: var(--so-fs-body);
      font-weight: 600;
      cursor: pointer;
      white-space: nowrap;
      transition: background-color 160ms cubic-bezier(0.22, 1, 0.36, 1), border-color 160ms cubic-bezier(0.22, 1, 0.36, 1), color 160ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    #sharmat-scenes-app .so-tab:hover { background: var(--so-s2); border-color: var(--so-line-strong); color: #fff; }
    #sharmat-scenes-app .so-tab.active {
      background: var(--so-sel-bg);
      border-color: var(--so-accent);
      color: var(--so-sel-text);
    }
    .so-scale-seg {
      display: inline-flex;
      border: 1px solid var(--so-border);
      border-radius: 8px;
      background: var(--so-bg);
      padding: 3px;
      gap: 3px;
      flex-shrink: 0;
    }
    #sharmat-scenes-app .so-scale-btn {
      min-height: calc(var(--so-ctrl-h) - 8px);
      padding: 4px 12px;
      border: 1px solid transparent;
      border-radius: 6px;
      background: transparent;
      color: var(--so-muted);
      font-family: var(--so-font-body);
      font-size: var(--so-fs-label);
      font-weight: 600;
      cursor: pointer;
      transition: background-color 160ms cubic-bezier(0.22, 1, 0.36, 1), border-color 160ms cubic-bezier(0.22, 1, 0.36, 1), color 160ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    #sharmat-scenes-app .so-scale-btn:hover { color: var(--so-text); background: var(--so-s1); }
    #sharmat-scenes-app .so-scale-btn.active {
      background: var(--so-sel-bg);
      border-color: var(--so-accent);
      color: var(--so-sel-text);
    }
    .so-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
    .so-panel { display: none; }
    .so-panel.active { display: block; }
    .so-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--so-gap); margin-bottom: 16px; }
    .so-stat {
      background: var(--so-s1);
      border: 1px solid var(--so-border);
      border-radius: 10px;
      padding: 12px 16px;
    }
    .so-stat-val { font-size: var(--so-fs-stat); font-weight: 700; color: var(--so-gold); font-variant-numeric: tabular-nums; line-height: 1.15; }
    .so-stat-lbl { font-size: var(--so-fs-label); color: var(--so-muted); margin-top: 3px; }
    .so-card {
      background: var(--so-s1);
      border: 1px solid var(--so-border);
      border-radius: 10px;
      padding: var(--so-pad-card);
      margin-bottom: 16px;
    }
    .so-card h3 {
      margin: 0 0 10px;
      font-family: var(--so-font-title);
      font-size: var(--so-fs-head);
      font-weight: normal;
      word-spacing: 0.14em;
      color: var(--so-gold);
    }
    .so-card h4 { margin: 16px 0 8px; font-size: var(--so-fs-body); font-weight: 700; color: var(--so-gold); }
    .so-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .so-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
    .so-field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 12px; }
    .so-field label { font-size: var(--so-fs-label); color: var(--so-muted); font-weight: 600; }
    .so-inline-lbl { font-size: var(--so-fs-label); color: var(--so-muted); white-space: nowrap; font-weight: 600; }
    #sharmat-scenes-app .so-input,
    #sharmat-scenes-app .so-select,
    #sharmat-scenes-app .so-textarea {
      background: var(--so-bg);
      border: 1px solid var(--so-line-strong);
      color: var(--so-text);
      border-radius: 7px;
      padding: 8px 12px;
      min-height: var(--so-ctrl-h);
      font-size: var(--so-fs-body);
      font-family: var(--so-font-body);
      width: 100%;
    }
    #sharmat-scenes-app .so-input:focus-visible,
    #sharmat-scenes-app .so-select:focus-visible,
    #sharmat-scenes-app .so-textarea:focus-visible {
      outline: 2px solid var(--so-accent-bright);
      outline-offset: 1px;
      border-color: var(--so-accent);
    }
    #sharmat-scenes-app .so-textarea { min-height: 92px; resize: vertical; line-height: 1.45; }
    #sharmat-scenes-app .so-textarea-sm { min-height: 68px; }
    #sharmat-scenes-app .so-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      min-height: var(--so-ctrl-h);
      padding: 8px 16px;
      border-radius: 7px;
      border: 1px solid var(--so-sec-border);
      background: var(--so-sec-bg);
      color: var(--so-text);
      font-family: var(--so-font-body);
      font-size: var(--so-fs-body);
      font-weight: 600;
      line-height: 1.2;
      cursor: pointer;
      text-decoration: none;
      white-space: nowrap;
      transition: background-color 160ms cubic-bezier(0.22, 1, 0.36, 1), border-color 160ms cubic-bezier(0.22, 1, 0.36, 1), color 160ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    #sharmat-scenes-app .so-btn:hover:not(:disabled) { background: var(--so-sec-hover); border-color: var(--so-gold); color: #fff; }
    #sharmat-scenes-app .so-btn:disabled { opacity: 0.45; cursor: not-allowed; }
    #sharmat-scenes-app .so-btn-primary { background: var(--so-pri-bg); border-color: var(--so-pri-border); color: #fff; }
    #sharmat-scenes-app .so-btn-primary:hover:not(:disabled) { background: var(--so-pri-hover); border-color: #6ab989; }
    #sharmat-scenes-app .so-btn-accent { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
    #sharmat-scenes-app .so-btn-accent:hover:not(:disabled) { background: #4a3728; border-color: var(--so-accent-bright); color: #ffd1a3; }
    #sharmat-scenes-app .so-btn-danger { background: var(--so-dng-bg); border-color: var(--so-dng-border); color: #fff; }
    #sharmat-scenes-app .so-btn-danger:hover:not(:disabled) { background: var(--so-dng-hover); }
    #sharmat-scenes-app .so-btn-sm { min-height: var(--so-ctrl-sm-h); padding: 6px 12px; font-size: var(--so-fs-label); }
    .so-file-hidden { display: none; }
    .so-note { font-size: var(--so-fs-label); color: var(--so-muted); margin-top: 8px; line-height: 1.5; }
    .so-check { display: inline-flex; align-items: center; gap: 9px; font-size: var(--so-fs-label); color: var(--so-text); cursor: pointer; min-height: var(--so-ctrl-sm-h); white-space: nowrap; }
    .so-check input[type="checkbox"] { width: var(--so-check-sz); height: var(--so-check-sz); accent-color: var(--so-accent); cursor: pointer; flex-shrink: 0; }
    .so-progress-wrap {
      margin-top: 12px;
      background: var(--so-bg);
      border: 1px solid var(--so-border);
      border-radius: 7px;
      height: 12px;
      overflow: hidden;
      display: none;
    }
    .so-progress-bar { height: 100%; width: 0%; background: var(--so-accent); transition: width 160ms ease-out; }
    .so-status { margin-top: 8px; font-size: var(--so-fs-label); color: var(--so-gold); min-height: 1.2em; }
    .so-status.ok { color: var(--so-ok); }
    .so-status.err { color: var(--so-err); }
    .so-preview {
      background: var(--so-bg);
      border: 1px dashed var(--so-line-strong);
      border-radius: 7px;
      padding: 10px 14px;
      font-size: var(--so-fs-label);
      color: var(--so-text);
      margin-bottom: 12px;
      line-height: 1.5;
    }
    .so-table-wrap { overflow-x: auto; border: 1px solid var(--so-border-soft); border-radius: 8px; }
    table.so-table { width: 100%; border-collapse: collapse; font-size: var(--so-fs-body); }
    table.so-table th, table.so-table td {
      border-bottom: 1px solid var(--so-border-soft);
      padding: 11px 12px;
      text-align: left;
      vertical-align: middle;
    }
    table.so-table th {
      color: var(--so-accent);
      font-weight: 700;
      font-size: var(--so-fs-label);
      background: var(--so-bg);
      border-bottom: 2px solid rgba(242, 124, 17, 0.45);
      position: sticky;
      top: 0;
      z-index: 1;
    }
    table.so-table tbody tr:hover { background: rgba(255, 255, 255, 0.025); }
    .so-id { font-family: var(--so-font-mono); font-size: 0.86em; color: var(--so-gold); word-break: break-all; }
    .so-badge {
      display: inline-block;
      padding: 3px 9px;
      border-radius: 999px;
      font-size: var(--so-fs-label);
      font-weight: 600;
      line-height: 1.25;
      background: var(--so-s2);
      color: var(--so-text);
      border: 1px solid var(--so-border);
      white-space: nowrap;
    }
    .so-badge.custom { background: #1e3b2b; border-color: #3f7d59; color: #9be8c1; }
    .so-badge.imported_map { background: #3a2d23; border-color: #9e6b35; color: #ffd49c; }
    .so-badge.merged { background: #26323c; border-color: #4b6d8a; color: #b7d7f4; }
    .so-badge.pregnant { background: #462637; border-color: #8c4a6b; color: #ffd0e6; }
    .so-badge.recovery { background: #1f3938; border-color: #417d7a; color: #a8f0e8; }
    .so-badge.cycle { background: #42351b; border-color: #8c7036; color: #ffe7a3; }
    .so-badge.sk-1 { background: #1e3b2b; border-color: #3f7d59; color: #9be8c1; }
    .so-badge.sk-2 { background: #462637; border-color: #8c4a6b; color: #ffd0e6; }
    .so-badge.sk-3 { background: #4a2020; border-color: #9e4343; color: #ffc2c2; }
    .so-badge.sk-haze { background: #352745; border-color: #775599; color: #dfc9ff; }
    .so-badge.blocked { background: #4a2020; border-color: #9e4343; color: #ffc4ce; }
    .so-desc { max-width: 560px; color: var(--so-text); line-height: 1.45; }
    .so-pager { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-top: 14px; font-size: var(--so-fs-label); color: var(--so-muted); font-variant-numeric: tabular-nums; }
    .so-empty { color: var(--so-muted); padding: 14px 12px; }
    .so-err-txt { color: var(--so-err); }
    .so-editor-bar {
      display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px;
      padding: 12px 18px; background: var(--so-bg); border-bottom: 1px solid var(--so-border);
    }
    .so-editor-bar strong { color: var(--so-gold); font-size: var(--so-fs-head); font-family: var(--so-font-title); font-weight: normal; }
    .so-editor-frame { display: block; width: 100%; min-height: 420px; border: 0; background: var(--so-bg); overflow: hidden; }
    @media (prefers-reduced-motion: reduce) {
      #sharmat-scenes-app .so-tab,
      #sharmat-scenes-app .so-scale-btn,
      #sharmat-scenes-app .so-btn,
      .so-progress-bar { transition: none; }
    }
  </style>

  <div class="so-topbar">
    <nav class="so-tabs" role="tablist" aria-label="ShARMAT OStim sections">
      <button type="button" class="so-tab active chim-btn" data-tab="profiles">NPC Profiles</button>
      <button type="button" class="so-tab chim-btn" data-tab="skooma">Skooma &amp; Substances</button>
      <button type="button" class="so-tab chim-btn" data-tab="fertility">Fertility &amp; Pregnancy</button>
      <button type="button" class="so-tab chim-btn" data-tab="history">History</button>
      <button type="button" class="so-tab chim-btn" data-tab="prompts">Prompts &amp; Tuning</button>
      <button type="button" class="so-tab chim-btn" data-tab="gates">Gates &amp; Rules</button>
      <button type="button" class="so-tab chim-btn" data-tab="integrations">Workers &amp; Physical</button>
      <button type="button" class="so-tab chim-btn" data-tab="scenes">OStim Scenes</button>
    </nav>
    <div class="so-scale-seg" role="group" aria-label="UI display size">
      <button type="button" class="so-scale-btn chim-btn" data-scale-pick="standard" title="Compact desktop density">Standard</button>
      <button type="button" class="so-scale-btn active chim-btn" data-scale-pick="prisma" title="Larger text &amp; hit targets for PrismaUI in-game overlay">PrismaUI</button>
    </div>
  </div>

  <!-- ==================== TAB: OSTIM SCENES ==================== -->
  <div id="so-panel-scenes" class="so-panel">
    <div class="so-head">
      <span class="so-note" style="margin:0;">Import animation-pack JSON/CSV/ZIP scene bundles or edit individual descriptions.</span>
      <div class="so-row">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="so-gen-batch-btn">Generate 5 Missing Descriptions</button>
        <a class="so-btn chim-btn" href="<?= $apiUrl ?>?action=export" download="sharmat-ostim-scenes-export.json">Export Scenes JSON</a>
      </div>
    </div>
    <div class="so-stats">
      <div class="so-stat"><div class="so-stat-val" id="so-stat-total">—</div><div class="so-stat-lbl">Total Scenes</div></div>
      <div class="so-stat"><div class="so-stat-val" id="so-stat-custom">—</div><div class="so-stat-lbl">Custom Edits</div></div>
      <div class="so-stat"><div class="so-stat-val" id="so-stat-map">—</div><div class="so-stat-lbl">Imported Prose</div></div>
      <div class="so-stat"><div class="so-stat-val" id="so-stat-ostim">—</div><div class="so-stat-lbl">OStim JSON / Merged</div></div>
      <div class="so-stat"><div class="so-stat-val" id="so-stat-packs">—</div><div class="so-stat-lbl">Modpacks</div></div>
    </div>

    <div class="so-card">
      <h3>Import / Upload More Scenes</h3>
      <div class="so-row">
        <label class="so-btn so-btn-primary">
          Upload File (.json / .zip / .csv)
          <input id="so-file-input" class="so-file-hidden" type="file" accept=".json,.zip,.csv" multiple>
        </label>
        <label class="so-btn">
          Import Folder (OStim <code>scenes/</code>)
          <input id="so-folder-input" class="so-file-hidden" type="file" webkitdirectory multiple>
        </label>
        <label class="so-check">
          <input id="so-overwrite" type="checkbox">
          Overwrite existing custom edits
        </label>
      </div>
      <div class="so-progress-wrap" id="so-progress-wrap"><div class="so-progress-bar" id="so-progress-bar"></div></div>
      <div class="so-status" id="so-import-status"></div>
      <p class="so-note">
        Use <strong>Upload File</strong> for a <code>.json</code> bundle (including large merged files and <code>scene_defaults.json</code> maps), <code>.zip</code>, or <code>.csv</code>. Use <strong>Import Folder</strong> when pointing directly at an animation pack's <code>SKSE\Plugins\OStim\scenes</code> directory. JSON is chunked locally in 250-scene batches, bypassing PHP's upload size limit.
      </p>
    </div>

    <div class="so-card">
      <h3 id="so-form-heading">Add / Edit Scene</h3>
      <div class="so-grid-2">
        <div class="so-field">
          <label for="so-edit-id">Scene ID *</label>
          <input id="so-edit-id" class="so-input" type="text" placeholder="e.g. OStim2PMissionaryMF">
        </div>
        <div class="so-field">
          <label for="so-edit-name">Display Name</label>
          <input id="so-edit-name" class="so-input" type="text" placeholder="e.g. Missionary">
        </div>
        <div class="so-field">
          <label for="so-edit-modpack">Modpack</label>
          <input id="so-edit-modpack" class="so-input" type="text" placeholder="e.g. OStim">
        </div>
        <div class="so-field">
          <label for="so-edit-furniture">Furniture</label>
          <input id="so-edit-furniture" class="so-input" type="text" placeholder="e.g. bed, chair, table (optional)">
        </div>
      </div>
      <div class="so-field">
        <label for="so-edit-desc">Description (supports <code>{actor0}</code>, <code>{actor1}</code>, <code>{actor2}</code>)</label>
        <textarea id="so-edit-desc" class="so-textarea" placeholder="{actor0} and {actor1} are ..."></textarea>
      </div>
      <div class="so-preview" id="so-edit-preview">Preview will appear here using sample names: Hawke, Twilla, Rikke.</div>
      <div class="so-row">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="so-save-btn">Save Scene</button>
        <button type="button" class="so-btn chim-btn" id="so-clear-btn">Clear Form</button>
        <span class="so-status" id="so-form-status" style="margin-top:0;"></span>
      </div>
    </div>

    <div class="so-card">
      <h3>Existing Scenes</h3>
      <div class="so-row" style="margin-bottom: 12px;">
        <input id="so-search" class="so-input" style="flex:1; min-width:220px;" type="text" placeholder="Search by scene ID, name, or description...">
        <select id="so-filter-modpack" class="so-select" style="width:auto; min-width:160px;"><option value="">All Modpacks</option></select>
        <select id="so-filter-source" class="so-select" style="width:auto; min-width:150px;">
          <option value="">All Sources</option>
          <option value="custom">Custom</option>
          <option value="imported_map">Imported Prose</option>
          <option value="merged">Merged</option>
          <option value="imported_ostim">OStim JSON</option>
          <option value="imported_csv">CSV</option>
        </select>
        <button type="button" class="so-btn chim-btn" id="so-filter-reset">Clear Filters</button>
      </div>
      <div class="so-table-wrap">
        <table class="so-table">
          <thead>
            <tr>
              <th style="width:240px;">Scene ID</th>
              <th style="width:140px;">Name / Pack</th>
              <th style="width:110px;">Source</th>
              <th>Description</th>
              <th style="width:120px;">Actions</th>
            </tr>
          </thead>
          <tbody id="so-tbody">
            <tr><td colspan="5" style="color:var(--so-muted);">Loading scenes...</td></tr>
          </tbody>
        </table>
      </div>
      <div class="so-pager">
        <span id="so-pager-info">—</span>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-sm chim-btn" id="so-prev">Prev</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" id="so-next">Next</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ==================== TAB: NPC PROFILES (DEFAULT) ==================== -->
  <div id="so-panel-profiles" class="so-panel active">
    <div class="so-stats">
      <div class="so-stat"><div class="so-stat-val" id="np-stat-listed">—</div><div class="so-stat-lbl">Listed NPCs</div></div>
      <div class="so-stat"><div class="so-stat-val" id="np-stat-cfg">—</div><div class="so-stat-lbl">Configured</div></div>
      <div class="so-stat"><div class="so-stat-val" id="np-stat-ai">—</div><div class="so-stat-lbl">AI Generated</div></div>
      <div class="so-stat"><div class="so-stat-val" id="np-stat-user">—</div><div class="so-stat-lbl">User Input</div></div>
      <div class="so-stat"><div class="so-stat-val" id="np-stat-miss">—</div><div class="so-stat-lbl">Missing Profile</div></div>
    </div>

    <div class="so-card">
      <div class="so-head" style="margin-bottom:10px;">
        <h3 style="margin:0;">Per-NPC Intimacy Profiles</h3>
        <div class="so-row">
          <label for="so-gen-model" class="so-inline-lbl">Generator Model</label>
          <select id="so-gen-model" class="so-select" style="width:auto; min-width:210px; max-width:300px;" title="Profile Generator Model">
            <option value="0">Global Default</option>
          </select>
          <label for="so-gen-intensity" class="so-inline-lbl">Tone Level</label>
          <select id="so-gen-intensity" class="so-select" style="width:auto; min-width:210px; max-width:260px;" title="AI Personality Prompt Intensity (Levels 1–4)">
            <option value="tame">1 — Tame / Romantic</option>
            <option value="sensual" selected>2 — Sensual / Natural</option>
            <option value="explicit">3 — Bold / Explicit</option>
            <option value="vulgar">4 — Deeply Vulgar / Raw</option>
          </select>
          <button type="button" class="so-btn so-btn-accent chim-btn" id="np-batch-btn">Batch Generate Missing</button>
          <button type="button" class="so-btn chim-btn" id="np-refresh-btn">Refresh</button>
        </div>
      </div>
      <div class="so-row" style="margin-bottom:10px;">
        <input id="np-search" class="so-input" style="flex:1; min-width:220px;" type="text" placeholder="Search CHIM NPCs by name...">
        <select id="np-filter" class="so-select" style="width:auto; min-width:160px;">
          <option value="all">All NPCs</option>
          <option value="configured">Configured Only</option>
          <option value="ai">AI Generated</option>
          <option value="user">User Input</option>
          <option value="missing">Missing Profile</option>
        </select>
      </div>
      <div class="so-progress-wrap" id="np-progress-wrap"><div class="so-progress-bar" id="np-progress-bar"></div></div>
      <div class="so-status" id="np-status"></div>
      <div class="so-table-wrap" style="margin-top:8px;">
        <table class="so-table">
          <thead>
            <tr>
              <th>NPC</th>
              <th style="width:130px;">Source</th>
              <th style="width:140px;">Speak Style</th>
              <th style="width:120px;">Orientation</th>
              <th style="width:150px;">Kinks / Roles</th>
              <th style="width:160px;">Actions</th>
            </tr>
          </thead>
          <tbody id="np-tbody">
            <tr><td colspan="6" style="color:var(--so-muted);">Open this tab to load NPC profiles.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="so-card" id="np-editor-card" style="display:none; padding:0; overflow:hidden;">
      <div class="so-editor-bar">
        <strong id="np-editor-title">Editing NPC</strong>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="np-editor-close">Close Editor</button>
      </div>
      <iframe id="np-editor-frame" class="so-editor-frame" scrolling="no" title="NPC Intimacy Profile Editor"></iframe>
    </div>

    <div class="so-card">
      <h3>Global Quick-Add Kink Tag Banks</h3>
      <p class="so-note" style="margin-top:0;">Comma-separated chips shown on every NPC's <strong>Intimacy</strong> tab and suggested to the LLM generator.</p>
      <div class="so-field">
        <label for="np-bank-normal">Normal Kink Chips</label>
        <input id="np-bank-normal" class="so-input" type="text">
      </div>
      <div class="so-field">
        <label for="np-bank-secret">Secret Kink Chips</label>
        <input id="np-bank-secret" class="so-input" type="text">
      </div>
      <div class="so-row">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="np-bank-save">Save Tag Banks</button>
        <span class="so-status" id="np-bank-status" style="margin-top:0;"></span>
      </div>
    </div>

    <div class="so-card">
      <div class="so-head" style="margin-bottom:8px;">
        <div>
          <h3 style="margin:0;">Speak Styles &amp; Climax Cries (20 Built-In + Custom)</h3>
          <p class="so-note" style="margin:2px 0 0;">Each style drives 4 beats: <strong>in-scene voice</strong>, <strong>own climax cry</strong>, <strong>partner climax reaction</strong> (including when the player climaxes), and <strong>pillow talk</strong>. Edit any built-in style or add your own custom styles.</p>
        </div>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-sm chim-btn" id="ss-new-btn">+ New Custom Style</button>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" id="ss-reset-all-btn">Reset All</button>
        </div>
      </div>
      <div id="ss-pills" class="so-row" style="gap:6px; margin-bottom:12px;"></div>
      <div class="so-grid-2">
        <div class="so-field">
          <label for="ss-id">Style ID (lowercase slug)</label>
          <input id="ss-id" class="so-input" type="text" placeholder="e.g. bratty or gothic_noble">
        </div>
        <div class="so-field">
          <label for="ss-label">Display Label</label>
          <input id="ss-label" class="so-input" type="text" placeholder="e.g. Bratty">
        </div>
      </div>
      <div class="so-field">
        <label for="ss-desc">Short Description (shown to the LLM profile generator)</label>
        <input id="ss-desc" class="so-input" type="text" placeholder="1-line summary of this personality">
      </div>
      <div class="so-field">
        <label for="ss-scene">In-Scene Voice</label>
        <textarea id="ss-scene" class="so-textarea so-textarea-sm"></textarea>
      </div>
      <div class="so-field">
        <label for="ss-climax">Own Climax Cry</label>
        <textarea id="ss-climax" class="so-textarea so-textarea-sm"></textarea>
      </div>
      <div class="so-field">
        <label for="ss-partner">Partner Climax Reaction (when partner / player climaxes)</label>
        <textarea id="ss-partner" class="so-textarea so-textarea-sm"></textarea>
      </div>
      <div class="so-field">
        <label for="ss-pillow">Pillow Talk / Afterglow</label>
        <textarea id="ss-pillow" class="so-textarea so-textarea-sm"></textarea>
      </div>
      <div class="so-row">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="ss-save-btn">Save Style</button>
        <button type="button" class="so-btn so-btn-danger chim-btn" id="ss-del-btn">Reset / Delete</button>
        <span class="so-status" id="ss-status" style="margin-top:0;"></span>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 3: FERTILITY & PREGNANCY ==================== -->
  <div id="so-panel-fertility" class="so-panel">
    <div class="so-card">
      <div class="so-head" style="margin-bottom:10px;">
        <div>
          <h3 style="margin:0;">Tracked NPCs (Save Timeline)</h3>
          <p class="so-note" style="margin:2px 0 0;">Updated automatically from Fertility Mode Reloaded (<code>FMR_ImmersiveEffectsUpdate</code>, conception, labor) and FMR NG events. Persists across save reloads.</p>
        </div>
        <button type="button" class="so-btn chim-btn" id="fert-refresh-btn">Refresh</button>
      </div>
      <div class="so-table-wrap">
        <table class="so-table">
          <thead>
            <tr>
              <th style="width:180px;">NPC</th>
              <th style="width:140px;">Stage</th>
              <th style="width:160px;">Detail</th>
              <th style="width:160px;">Father</th>
              <th>Recent Events</th>
            </tr>
          </thead>
          <tbody id="fert-tbody">
            <tr><td colspan="5" style="color:var(--so-muted);">No fertility events received in this save yet.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="so-card">
      <h3>FMR NG Dynasty Lineage (<code>FMRNG_Lineage.json</code>)</h3>
      <div id="fert-lineage-box" class="so-note" style="margin:0;">Checking...</div>
    </div>

    <div class="so-card">
      <h3>Prompt Templates</h3>
      <p class="so-note" style="margin-top:0;">
        Placeholders: <code>{npc}</code>, <code>{player}</code>, <code>{father}</code>, <code>{father_clause}</code>, <code>{mother}</code>, <code>{progress}</code>, <code>{recovery_day}</code>, <code>{cause}</code>, <code>{health}</code>, <code>{children}</code>. Leave any field blank to fall back to the built-in default.
      </p>
      <div id="fert-prompts-form"></div>
      <div class="so-row" style="margin-top:12px;">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="fert-save-btn">Save Prompts</button>
        <button type="button" class="so-btn so-btn-danger chim-btn" id="fert-reset-btn">Reset to Defaults</button>
        <span class="so-status" id="fert-prompt-status" style="margin-top:0;"></span>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 4: SKOOMA & SUBSTANCES ==================== -->
  <div id="so-panel-skooma" class="so-panel">
    <div class="so-stats">
      <div class="so-stat"><div class="so-stat-val" id="sk-stat-active">0</div><div class="so-stat-lbl">Active Highs</div></div>
      <div class="so-stat"><div class="so-stat-val" id="sk-stat-l2">0</div><div class="so-stat-lbl">Wired (L2)</div></div>
      <div class="so-stat"><div class="so-stat-val" id="sk-stat-l3">0</div><div class="so-stat-lbl">Withdrawal (L3)</div></div>
      <div class="so-stat"><div class="so-stat-val" id="sk-stat-addicted">0</div><div class="so-stat-lbl">Addicted</div></div>
    </div>

    <div class="so-card">
      <div class="so-head" style="margin-bottom:8px;">
        <div>
          <h3 style="margin:0;">Active &amp; Tracked Actors (Save Timeline)</h3>
          <p class="so-note" style="margin:2px 0 0;">Updated automatically from <code>consume_item</code> and core <code>consume</code> receipts. Applies CHIM 4 native ffmpeg TTS voice FX (tempo / pitch / wobble) on active turns.</p>
        </div>
        <button type="button" class="so-btn chim-btn" id="sk-refresh-btn">Refresh</button>
      </div>
      <div class="so-row" style="margin-bottom:10px;">
        <input id="sk-test-name" class="so-input" type="text" placeholder="NPC name (or leave blank for Player)" style="max-width:240px;">
        <select id="sk-test-target" class="so-select" style="max-width:130px;">
          <option value="player">Player</option>
          <option value="npc">NPC</option>
        </select>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-l1">Dose L1</button>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-l2">Dose L2 (Wired)</button>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-l3">Trigger Withdrawal</button>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-sap">Sleeping Tree Sap</button>
        <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" id="sk-test-sober">Sober</button>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-collapse">Sap Collapse</button>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="sk-test-rouse">Rouse</button>
      </div>
      <div class="so-status" id="sk-action-status" style="margin-bottom:8px;"></div>
      <div class="so-table-wrap">
        <table class="so-table">
          <thead>
            <tr>
              <th>Actor</th>
              <th>Stage</th>
              <th>Substance</th>
              <th>Left</th>
              <th>Doses</th>
              <th>Bargain</th>
              <th>TTS FX</th>
              <th>Quick Actions</th>
            </tr>
          </thead>
          <tbody id="sk-tbody">
            <tr><td colspan="8" style="color:var(--so-muted);">No active Skooma or substance states in this save yet.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="so-card">
      <h3>Skooma Prompt Templates &amp; Custom Match Terms</h3>
      <p class="so-note" style="margin-top:0;">Placeholders: <code>{{substance}}</code>, <code>{{hours_left}}</code>. Leave any field blank to fall back to the built-in original default.</p>
      <div id="sk-prompts-form"></div>
      <div class="so-field" style="margin-top:10px;">
        <label for="sk-match-terms">Custom Match Terms (comma- or newline-separated, lowercase substrings)</label>
        <textarea id="sk-match-terms" class="so-textarea so-textarea-sm"></textarea>
      </div>
      <div class="so-row" style="margin-top:12px;">
        <button type="button" class="so-btn so-btn-primary chim-btn" id="sk-save-prompts-btn">Save Skooma Prompts</button>
        <button type="button" class="so-btn so-btn-danger chim-btn" id="sk-reset-prompts-btn">Reset to Defaults</button>
        <span class="so-status" id="sk-prompt-status" style="margin-top:0;"></span>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 5: PROMPTS & TUNING STUDIO ==================== -->
  <div id="so-panel-prompts" class="so-panel">
    <style>
      .pr-studio { display: grid; grid-template-columns: 270px minmax(0, 1fr); gap: 16px; align-items: start; }
      @media (max-width: 900px) { .pr-studio { grid-template-columns: 1fr; } }
      .pr-nav { background: var(--so-s1); border: 1px solid var(--so-border); border-radius: 10px; padding: 10px; display: flex; flex-direction: column; gap: 5px; position: sticky; top: 10px; }
      #sharmat-scenes-app .pr-cat-btn {
        display: flex; justify-content: space-between; align-items: center; gap: 8px; width: 100%;
        min-height: var(--so-ctrl-h); text-align: left; background: transparent; border: 1px solid transparent; color: var(--so-text);
        border-radius: 7px; padding: 8px 12px; font-family: var(--so-font-body); font-size: var(--so-fs-label); font-weight: 600; cursor: pointer;
        transition: background-color 160ms cubic-bezier(0.22, 1, 0.36, 1), border-color 160ms cubic-bezier(0.22, 1, 0.36, 1), color 160ms cubic-bezier(0.22, 1, 0.36, 1);
      }
      #sharmat-scenes-app .pr-cat-btn:hover { background: var(--so-s2); border-color: var(--so-border); }
      #sharmat-scenes-app .pr-cat-btn.active { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
      .pr-cat-count { font-size: var(--so-fs-label); color: var(--so-muted); white-space: nowrap; font-variant-numeric: tabular-nums; }
      .pr-cat-count.mod { color: var(--so-ok); font-weight: 700; }
      .pr-card { background: var(--so-s1); border: 1px solid var(--so-border); border-radius: 10px; padding: var(--so-pad-card); margin-bottom: 12px; }
      .pr-card.is-custom { border-color: #4c996b; }
      .pr-card-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
      .pr-card-title { font-size: var(--so-fs-body); font-weight: 700; color: var(--so-gold); }
      .pr-key { font-family: var(--so-font-mono); font-size: 0.84em; color: var(--so-muted); }
      .pr-desc { font-size: var(--so-fs-label); color: var(--so-muted); margin: 0 0 10px; line-height: 1.45; }
      .pr-chips { display: flex; flex-wrap: wrap; gap: 7px; margin-bottom: 10px; }
      #sharmat-scenes-app .pr-chip {
        min-height: 34px; background: var(--so-s3); border: 1px solid var(--so-line-strong); color: var(--so-gold); border-radius: 999px;
        padding: 4px 12px; font-size: var(--so-fs-label); font-family: var(--so-font-mono); cursor: pointer;
        transition: background-color 160ms ease-out, border-color 160ms ease-out, color 160ms ease-out;
      }
      #sharmat-scenes-app .pr-chip:hover { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
      .pr-preview { margin-top: 10px; background: var(--so-bg); border: 1px dashed var(--so-line-strong); border-radius: 7px; padding: 10px 12px; font-size: var(--so-fs-label); color: var(--so-text); display: none; white-space: pre-wrap; line-height: 1.45; }
    </style>

    <div class="so-card">
      <div class="so-row" style="justify-content:space-between;">
        <div class="so-row" style="flex:1;">
          <input id="pr-search" class="so-input" type="search" placeholder="Search prompts or keys..." style="flex:1 1 260px; min-width:220px; max-width:420px;">
          <label class="so-check"><input type="checkbox" id="pr-mod-only"> Modified only</label>
        </div>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-primary so-btn-sm chim-btn" id="pr-save-cat-btn">Save Category</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" id="pr-reset-cat-btn">Reset Category</button>
          <a class="so-btn so-btn-sm" href="<?= $apiUrl ?>?action=export_customizations" download="sharmat-ostim-customizations.json">Export Preset JSON</a>
          <label class="so-btn so-btn-sm">
            Import Preset JSON
            <input type="file" id="pr-import-file" class="so-file-hidden" accept=".json,application/json">
          </label>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" id="pr-reset-all-btn">Reset All</button>
        </div>
      </div>
      <div class="so-status" id="pr-status"></div>
    </div>

    <div class="pr-studio">
      <nav class="pr-nav" id="pr-cat-nav">
        <div style="color:var(--so-muted);font-size:var(--so-fs-label);padding:8px;">Loading categories...</div>
      </nav>
      <div>
        <div id="pr-cat-header" class="so-card" style="padding:10px 14px;margin-bottom:10px;">
          <strong id="pr-cat-title" style="color:var(--so-gold);">Prompts &amp; Tuning</strong>
          <div id="pr-cat-desc" style="font-size:var(--so-fs-label);color:var(--so-muted);margin-top:2px;">Select a category on the left to inspect and edit every prompt, action description, and turn cue.</div>
        </div>
        <div id="pr-list"></div>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 6: GATES & RULES STUDIO ==================== -->
  <div id="so-panel-gates" class="so-panel">
    <style>
      .gt-note {
        background: var(--so-sel-bg); border: 1px solid #9e6b35; border-radius: 10px; padding: 12px 16px;
        font-size: var(--so-fs-label); color: var(--so-text); margin-bottom: 14px; line-height: 1.5;
      }
      .gt-note strong { color: var(--so-sel-text); }
      .gt-row {
        display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px;
        background: var(--so-s1); border: 1px solid var(--so-border); border-radius: 10px; padding: 14px 16px; margin-bottom: 10px;
      }
      .gt-row.is-custom { border-color: #4c996b; }
      .gt-meta { flex: 1 1 280px; min-width: 0; }
      .gt-ctrl { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
      .gt-num { width: 106px !important; text-align: right; font-variant-numeric: tabular-nums; }
      .gt-unit { font-size: var(--so-fs-label); color: var(--so-muted); min-width: 52px; }
      .gt-switch { display: inline-flex; align-items: center; gap: 10px; font-size: var(--so-fs-label); font-weight: 600; color: var(--so-text); cursor: pointer; min-height: var(--so-ctrl-sm-h); }
      .gt-switch input[type="checkbox"] { width: var(--so-check-sz); height: var(--so-check-sz); accent-color: var(--so-accent); cursor: pointer; }
      .gt-group-title { font-size: var(--so-fs-label); text-transform: none; color: var(--so-gold); margin: 16px 0 8px; font-weight: 700; border-bottom: 1px solid var(--so-border-soft); padding-bottom: 4px; }
      .gt-sim-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 10px; margin-bottom: 12px; }
      .gt-sim-res { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 10px; margin-top: 12px; }
      .gt-sim-card { background: var(--so-bg); border: 1px solid var(--so-border); border-radius: 9px; padding: 12px 14px; }
      .gt-sim-card.allow { border-color: #4c996b; }
      .gt-sim-card.block { border-color: #bd5858; }
      .gt-sim-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 4px; }
      .gt-sim-reason { font-size: var(--so-fs-label); color: var(--so-muted); line-height: 1.4; }
      .gt-eff-bar { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 12px; }
      .gt-pill { background: var(--so-s3); border: 1px solid var(--so-line-strong); border-radius: 999px; padding: 5px 12px; font-size: var(--so-fs-label); color: var(--so-text); font-variant-numeric: tabular-nums; }
      .gt-pill.on { border-color: #4c996b; color: var(--so-ok); }
      .gt-pill.off { border-color: #bd5858; color: var(--so-err); }
    </style>

    <div class="gt-note">
      <strong>Safety invariants are always enforced:</strong> protected minor exclusions, personal NPC <code>hard_limits</code>, <code>asexual</code> orientation on sexual acts, and the negative sentiment ceiling (<code>max_negative_block</code>) cannot be bypassed by any rule below.
    </div>

    <div class="so-card">
      <div class="so-row" style="justify-content:space-between;">
        <div class="so-row" style="flex:1;">
          <input id="gt-search" class="so-input" type="search" placeholder="Search rules or keys..." style="flex:1 1 260px; min-width:220px; max-width:420px;">
          <label class="so-check"><input type="checkbox" id="gt-mod-only"> Modified only</label>
        </div>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-primary so-btn-sm chim-btn" id="gt-save-cat-btn">Save Section</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" id="gt-reset-cat-btn">Reset Section</button>
          <a class="so-btn so-btn-sm" href="<?= $apiUrl ?>?action=export_customizations" download="sharmat-ostim-customizations.json">Export Preset JSON</a>
          <label class="so-btn so-btn-sm">
            Import Preset JSON
            <input type="file" id="gt-import-file" class="so-file-hidden" accept=".json,application/json">
          </label>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" id="gt-reset-all-btn">Reset All Rules</button>
        </div>
      </div>
      <div class="so-status" id="gt-status"></div>
    </div>

    <div class="pr-studio">
      <nav class="pr-nav" id="gt-cat-nav">
        <div style="color:var(--so-muted);font-size:var(--so-fs-label);padding:8px;">Loading rules...</div>
      </nav>
      <div>
        <div class="so-card" style="padding:10px 14px;margin-bottom:10px;">
          <strong id="gt-cat-title" style="color:var(--so-gold);">Gates &amp; Rules</strong>
          <div id="gt-cat-desc" style="font-size:var(--so-fs-label);color:var(--so-muted);margin-top:2px;">Control core CHIM settings, action toggles, prompt injections, arousal curves, privacy rules, worker discounts, turn caps, and simulate gates live.</div>
        </div>
        <div id="gt-content"></div>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 7: SEARCHABLE HISTORY LOG ==================== -->
  <div id="so-panel-history" class="so-panel">
    <div class="so-stats">
      <div class="so-stat"><div class="so-stat-val" id="hs-stat-total">—</div><div class="so-stat-lbl">Logged Events</div></div>
      <div class="so-stat"><div class="so-stat-val" id="hs-stat-starts">—</div><div class="so-stat-lbl">Scenes Started</div></div>
      <div class="so-stat"><div class="so-stat-val" id="hs-stat-orgasms">—</div><div class="so-stat-lbl">Climaxes</div></div>
      <div class="so-stat"><div class="so-stat-val" id="hs-stat-invites">—</div><div class="so-stat-lbl">NPC Invites</div></div>
    </div>
    <div class="so-card">
      <div class="so-row" style="margin-bottom:10px;justify-content:space-between;">
        <div class="so-row" style="flex:1;">
          <input id="hs-search" class="so-input" type="search" placeholder="Search scenes, actors, or summaries..." style="max-width:280px;">
          <select id="hs-kind" class="so-select" style="width:auto;min-width:160px;">
            <option value="">All Event Kinds</option>
            <option value="scene_started">scene_started</option>
            <option value="scene_changed">scene_changed</option>
            <option value="scene_ended">scene_ended</option>
            <option value="actor_orgasm">actor_orgasm</option>
            <option value="ocum_event">ocum_event</option>
            <option value="npc_invite">npc_invite</option>
            <option value="bound_worship">bound_worship</option>
            <option value="bound_freedom_requested">bound_freedom_requested</option>
            <option value="bound_freed">bound_freed</option>
            <option value="bound_poison">bound_poison</option>
            <option value="fmr_training">fmr_training</option>
          </select>
          <input id="hs-actor" class="so-input" type="text" placeholder="Filter actor..." style="max-width:160px;">
          <button type="button" class="so-btn so-btn-sm chim-btn" id="hs-refresh-btn">Refresh</button>
        </div>
        <div class="so-row">
          <a class="so-btn so-btn-sm" href="<?= $apiUrl ?>?action=history_export" download="sharmat-ostim-history.json">Export JSON</a>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" id="hs-clear-btn">Clear Log</button>
        </div>
      </div>
      <div class="so-status" id="hs-status"></div>
      <div class="so-table-wrap">
        <table class="so-table">
          <thead><tr><th style="width:155px;">Time</th><th style="width:140px;">Kind</th><th style="width:180px;">Actors</th><th style="width:170px;">Scene</th><th>Summary</th></tr></thead>
          <tbody id="hs-tbody"><tr><td colspan="5" style="color:var(--so-muted);">Open this tab to load history...</td></tr></tbody>
        </table>
      </div>
      <div class="so-pager">
        <span id="hs-pager-info">—</span>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-sm chim-btn" id="hs-prev">Prev</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" id="hs-next">Next</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 8: WORKERS & PHYSICAL INTEGRATIONS (v1.1.0) ==================== -->
  <div id="so-panel-integrations" class="so-panel">
    <div class="so-card">
      <div class="so-head" style="margin-bottom:10px;">
        <h3 style="margin:0;">Background Workers (CHIM 4 Supervisor)</h3>
        <button type="button" class="so-btn so-btn-sm chim-btn" id="wk-refresh-btn">Refresh</button>
      </div>
      <div class="so-note">Scheduled workers run in bounded batches when enabled in Plugin Settings. Use Wake to request an immediate supervisor pass or Run Batch (3) to execute right here.</div>
      <div class="so-status" id="wk-status"></div>
      <div id="wk-list" style="display:grid;gap:10px;margin-top:10px;">
        <div style="color:var(--so-muted);">Open this tab to load worker status...</div>
      </div>
    </div>

    <div class="so-card">
      <div class="so-head" style="margin-bottom:10px;">
        <h3 style="margin:0;">Physical Integrations (CBPC / Devious Devices / Acheron)</h3>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-sm chim-btn" id="ph-refresh-btn">Refresh</button>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-ph-clear="contacts">Clear Contacts</button>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-ph-clear="defeats">Clear Defeats</button>
          <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-ph-clear="all">Clear All</button>
        </div>
      </div>
      <div class="so-status" id="ph-status"></div>
      <div id="ph-toggles" class="so-row" style="gap:8px;margin-bottom:10px;"></div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
        <div>
          <h4 style="margin:0 0 6px;">Active CBPC Contacts</h4>
          <div id="ph-contacts" class="so-note" style="margin:0;">—</div>
        </div>
        <div>
          <h4 style="margin:0 0 6px;">Worn Devious Devices</h4>
          <div id="ph-devices" class="so-note" style="margin:0;">—</div>
        </div>
        <div>
          <h4 style="margin:0 0 6px;">Recent Acheron Defeats</h4>
          <div id="ph-defeats" class="so-note" style="margin:0;">—</div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(() => {
  const root = document.getElementById('sharmat-scenes-app');
  if (!root) return;
  const API = root.dataset.api;
  const SETTINGS_API = root.dataset.settingsApi || '';
  const state = {
    page: 1, pages: 1, perPage: 40, items: [],
    scenesLoaded: false, fertLoaded: false, profilesLoaded: false, skoomaLoaded: false, promptsLoaded: false, gatesLoaded: false, historyLoaded: false, integrationsLoaded: false, genModelLoaded: false,
    npcItems: [], promptCats: [], promptItems: [], activePromptCat: 'in_scene',
    tuningCats: [], tuningItems: [], coreSections: [], coreConnectors: {}, activeGateCat: 'core_settings',
    historyPage: 1, historyPages: 1,
  };
  const $ = (id) => document.getElementById(id);
  const SCALE_KEY = 'sharmat_ostim_ui_scale';

  function applyScale(scale) {
    const s = scale === 'standard' ? 'standard' : 'prisma';
    root.dataset.scale = s;
    root.querySelectorAll('[data-scale-pick]').forEach((b) => b.classList.toggle('active', b.dataset.scalePick === s));
    try { localStorage.setItem(SCALE_KEY, s); } catch (_) {}
    const fr = $('np-editor-frame');
    if (fr && fr.contentWindow) {
      try { fr.contentWindow.postMessage({ type: 'sharmat-ui-scale', scale: s }, '*'); } catch (_) {}
    }
  }
  root.querySelectorAll('[data-scale-pick]').forEach((btn) => {
    btn.addEventListener('click', () => applyScale(btn.dataset.scalePick));
  });
  let initScale = 'prisma';
  try { const saved = localStorage.getItem(SCALE_KEY); if (saved === 'standard' || saved === 'prisma') initScale = saved; } catch (_) {}
  applyScale(initScale);
  window.addEventListener('storage', (e) => {
    if (e.key === SCALE_KEY && (e.newValue === 'standard' || e.newValue === 'prisma')) applyScale(e.newValue);
  });

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  function setStatus(id, msg, kind = '') {
    const el = $(id);
    el.textContent = msg;
    el.className = 'so-status' + (kind ? ' ' + kind : '');
  }

  // Auto-size inline NPC editor iframe (rAF-scheduled, no fixed 780px / double scrollbar / RO loop)
  let npFrameObserver = null;
  let npResizeRaf = 0;
  function syncNpcFrameHeight() {
    if (npResizeRaf) cancelAnimationFrame(npResizeRaf);
    npResizeRaf = requestAnimationFrame(() => {
      npResizeRaf = 0;
      const fr = $('np-editor-frame');
      if (!fr) return;
      try {
        const doc = fr.contentDocument;
        if (!doc || !doc.body) return;
        const target = doc.getElementById('so-npc-tab') || doc.body;
        const h = Math.max(420, Math.ceil(Math.max(doc.documentElement.scrollHeight, doc.body.scrollHeight, target.scrollHeight)) + 16);
        if (Math.abs((fr.offsetHeight || 0) - h) > 4) {
          fr.style.height = h + 'px';
        }
      } catch (_) {}
    });
  }
  window.addEventListener('message', (e) => {
    if (e.data && e.data.type === 'sharmat-npc-resize') {
      syncNpcFrameHeight();
    }
  });
  $('np-editor-frame').addEventListener('load', () => {
    try {
      const doc = $('np-editor-frame').contentDocument;
      if (npFrameObserver) npFrameObserver.disconnect();
      if (doc) {
        if (doc.documentElement) doc.documentElement.style.overflow = 'hidden';
        if (doc.body) doc.body.style.overflow = 'hidden';
      }
      if (typeof ResizeObserver !== 'undefined' && doc) {
        const target = doc.getElementById('so-npc-tab') || doc.body;
        npFrameObserver = new ResizeObserver(() => syncNpcFrameHeight());
        npFrameObserver.observe(target);
      }
      if ($('np-editor-frame').contentWindow) {
        $('np-editor-frame').contentWindow.postMessage({ type: 'sharmat-ui-scale', scale: root.dataset.scale || 'prisma' }, '*');
      }
      syncNpcFrameHeight();
    } catch (_) {}
  });

  // ---- Tabs ----
  document.querySelectorAll('.so-tab').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.tab;
      document.querySelectorAll('.so-tab').forEach((b) => b.classList.toggle('active', b === btn));
      document.querySelectorAll('.so-panel').forEach((p) => p.classList.toggle('active', p.id === 'so-panel-' + target));
      if (target === 'scenes' && !state.scenesLoaded) {
        loadList(1);
      } else if (target === 'fertility' && !state.fertLoaded) {
        loadFertility();
      } else if (target === 'profiles' && !state.profilesLoaded) {
        loadGenModelChoices();
        loadNpcProfiles();
        loadTagBanks();
        loadSpeakStyles();
      } else if (target === 'skooma' && !state.skoomaLoaded) {
        loadSkooma();
      } else if (target === 'prompts' && !state.promptsLoaded) {
        loadPromptsStudio();
      } else if (target === 'gates' && !state.gatesLoaded) {
        loadGatesStudio();
      } else if (target === 'history' && !state.historyLoaded) {
        loadHistory(1);
      } else if (target === 'integrations' && !state.integrationsLoaded) {
        loadIntegrations();
      }
    });
  });

  // ---- OStim Scenes ----
  function setProgress(pct, show = true) {
    $('so-progress-wrap').style.display = show ? 'block' : 'none';
    $('so-progress-bar').style.width = Math.max(0, Math.min(100, pct)) + '%';
  }

  function renderPreview() {
    const txt = $('so-edit-desc').value.trim();
    if (!txt) {
      $('so-edit-preview').textContent = 'Preview will appear here using sample names: Hawke, Twilla, Rikke.';
      return;
    }
    const sample = ['Hawke', 'Twilla', 'Rikke', 'Lydia', 'Serana'];
    const out = txt.replace(/\{actor(\d+)\}/gi, (_, i) => sample[Number(i)] || ('partner ' + (Number(i) + 1)));
    $('so-edit-preview').textContent = 'Preview: ' + out;
  }

  function updateStats(stats) {
    if (!stats) return;
    const bs = stats.by_source || {};
    $('so-stat-total').textContent = String(stats.total ?? 0);
    $('so-stat-custom').textContent = String(bs.custom ?? 0);
    $('so-stat-map').textContent = String((bs.imported_map ?? 0) + (bs.imported_csv ?? 0));
    $('so-stat-ostim').textContent = String((bs.imported_ostim ?? 0) + (bs.merged ?? 0));
    const packs = Array.isArray(stats.modpacks) ? stats.modpacks : [];
    $('so-stat-packs').textContent = String(packs.length);

    const sel = $('so-filter-modpack');
    const cur = sel.value;
    sel.innerHTML = '<option value="">All Modpacks</option>' + packs.map((p) => `<option value="${esc(p)}">${esc(p)}</option>`).join('');
    if (packs.includes(cur)) sel.value = cur;
  }

  async function loadList(page = state.page) {
    state.scenesLoaded = true;
    state.page = page;
    const params = new URLSearchParams({
      action: 'list',
      q: $('so-search').value.trim(),
      modpack: $('so-filter-modpack').value,
      source: $('so-filter-source').value,
      page: String(state.page),
      per_page: String(state.perPage),
    });
    const res = await fetch(`${API}?${params.toString()}`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) {
      $('so-tbody').innerHTML = `<tr><td colspan="5" style="color:var(--so-err);">${esc(data.error || 'Failed to load scenes.')}</td></tr>`;
      return;
    }
    state.items = data.items || [];
    state.pages = data.pages || 1;
    updateStats(data.stats);

    if (state.items.length === 0) {
      $('so-tbody').innerHTML = '<tr><td colspan="5" style="color:var(--so-muted);">No scenes match the current filter. Upload a JSON bundle or import an OStim folder above.</td></tr>';
    } else {
      $('so-tbody').innerHTML = state.items.map((row, idx) => {
        const sub = [row.name, row.modpack, row.furniture ? 'on ' + row.furniture : ''].filter(Boolean).join(' · ');
        return `<tr>
          <td><span class="so-id">${esc(row.scene_id)}</span></td>
          <td>${esc(sub || '—')}</td>
          <td><span class="so-badge ${esc(row.source)}">${esc(row.source)}</span></td>
          <td class="so-desc">${esc(row.description)}</td>
          <td>
            <div class="so-row" style="gap:6px;">
              <button type="button" class="so-btn so-btn-sm chim-btn" data-edit="${idx}">Edit</button>
              <button type="button" class="so-btn so-btn-sm chim-btn" data-ai-desc="${esc(row.scene_id)}">AI Describe</button>
              <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-del="${esc(row.scene_id)}">Delete</button>
            </div>
          </td>
        </tr>`;
      }).join('');
    }
    $('so-pager-info').textContent = `Page ${data.page} of ${state.pages} (${data.total} scenes)`;
    $('so-prev').disabled = data.page <= 1;
    $('so-next').disabled = data.page >= state.pages;
  }

  function extractRecordsFromParsedJson(parsed, filenameHint) {
    if (Array.isArray(parsed?.scenes)) return parsed.scenes;
    if (Array.isArray(parsed)) return parsed;
    if (parsed && typeof parsed === 'object') {
      if (Array.isArray(parsed.actors) || Array.isArray(parsed.speeds) || Array.isArray(parsed.navigations)) {
        const stem = filenameHint.replace(/\.json$/i, '');
        const sceneId = String(parsed.scene_id || parsed.id || stem || parsed.name || '').trim();
        if (!sceneId) return [];
        return [{
          scene_id: sceneId,
          name: parsed.name || '',
          modpack: parsed.modpack || '',
          furniture: parsed.furniture || '',
          actor_count: Array.isArray(parsed.actors) ? parsed.actors.length : 0,
          actions: Array.isArray(parsed.actions) ? parsed.actions.map((a) => ({
            type: a?.type || '',
            actor: a?.actor ?? 0,
            ...(a?.target !== undefined ? { target: a.target } : {}),
            ...(a?.performer !== undefined ? { performer: a.performer } : {}),
          })) : [],
          tags: Array.isArray(parsed.tags) ? parsed.tags : [],
          actors: Array.isArray(parsed.actors) ? parsed.actors.map((a) => ({
            ...(a?.intendedSex ? { intendedSex: a.intendedSex } : {}),
            ...(Array.isArray(a?.tags) ? { tags: a.tags } : {}),
          })) : [],
          description: '',
          source: 'imported_ostim',
        }];
      }
      const vals = Object.values(parsed);
      if (vals.length > 0 && vals.every((v) => typeof v === 'string')) {
        return Object.entries(parsed)
          .filter(([k, v]) => k.trim() && v.trim())
          .map(([k, v]) => ({ scene_id: k.trim(), description: v.trim(), source: 'imported_map' }));
      }
    }
    return [];
  }

  async function streamBatches(records, label) {
    const chunkSize = 250;
    const overwrite = $('so-overwrite').checked;
    let inserted = 0, updated = 0, skipped = 0;
    setProgress(0, true);
    for (let i = 0; i < records.length; i += chunkSize) {
      const chunk = records.slice(i, i + chunkSize);
      const res = await fetch(`${API}?action=import_batch`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ scenes: chunk, overwrite_custom: overwrite }),
      });
      const data = await res.json();
      if (!data.ok) {
        setStatus('so-import-status', `${label} failed at batch ${Math.floor(i / chunkSize) + 1}: ${data.error || 'error'}`, 'err');
        return;
      }
      inserted += data.inserted || 0;
      updated += data.updated || 0;
      skipped += data.skipped || 0;
      const done = Math.min(records.length, i + chunk.length);
      setProgress((done / records.length) * 100, true);
      setStatus('so-import-status', `${label}: ${done}/${records.length} processed (inserted ${inserted}, updated ${updated}, skipped ${skipped})...`);
    }
    setProgress(100, true);
    setStatus('so-import-status', `Done — ${inserted} inserted, ${updated} updated, ${skipped} skipped.`, 'ok');
    await loadList(1);
  }

  $('so-folder-input').addEventListener('change', async (e) => {
    const files = Array.from(e.target.files || []).filter((f) => f.name.toLowerCase().endsWith('.json'));
    e.target.value = '';
    if (!files.length) return;
    setStatus('so-import-status', `Reading ${files.length} JSON files from folder...`);
    const records = [];
    for (let i = 0; i < files.length; i++) {
      try {
        const text = await files[i].text();
        const parsed = JSON.parse(text);
        records.push(...extractRecordsFromParsedJson(parsed, files[i].name));
      } catch (_) {}
      if (i % 100 === 0) setStatus('so-import-status', `Parsed ${i + 1}/${files.length} files (${records.length} scenes)...`);
    }
    if (!records.length) {
      setStatus('so-import-status', 'No valid OStim scenes found in selected folder.', 'err');
      return;
    }
    await streamBatches(records, 'Importing folder');
  });

  $('so-file-input').addEventListener('change', async (e) => {
    const files = Array.from(e.target.files || []);
    e.target.value = '';
    if (!files.length) return;
    const jsonRecords = [];
    for (const file of files) {
      const lower = file.name.toLowerCase();
      if (lower.endsWith('.json')) {
        try {
          setStatus('so-import-status', `Reading ${file.name}...`);
          const parsed = JSON.parse(await file.text());
          jsonRecords.push(...extractRecordsFromParsedJson(parsed, file.name));
        } catch (err) {
          setStatus('so-import-status', `Could not parse ${file.name}: ${err.message}`, 'err');
          return;
        }
      } else {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('overwrite_custom', $('so-overwrite').checked ? '1' : '0');
        setStatus('so-import-status', `Uploading ${file.name}...`);
        const res = await fetch(`${API}?action=upload`, { method: 'POST', credentials: 'same-origin', body: fd });
        const data = await res.json();
        if (!data.ok) {
          setStatus('so-import-status', `Upload failed for ${file.name}: ${data.error || 'error'}`, 'err');
          return;
        }
        setStatus('so-import-status', `Uploaded ${file.name}: ${data.inserted} inserted, ${data.updated} updated, ${data.skipped} skipped.`, 'ok');
        await loadList(1);
      }
    }
    if (jsonRecords.length) {
      await streamBatches(jsonRecords, 'Importing JSON');
    }
  });

  $('so-edit-desc').addEventListener('input', renderPreview);
  $('so-clear-btn').addEventListener('click', () => {
    ['so-edit-id','so-edit-name','so-edit-modpack','so-edit-furniture','so-edit-desc'].forEach((id) => { $(id).value = ''; });
    $('so-form-heading').textContent = 'Add / Edit Scene';
    setStatus('so-form-status', '');
    renderPreview();
  });

  $('so-save-btn').addEventListener('click', async () => {
    const payload = {
      scene_id: $('so-edit-id').value.trim(),
      name: $('so-edit-name').value.trim(),
      modpack: $('so-edit-modpack').value.trim(),
      furniture: $('so-edit-furniture').value.trim(),
      description: $('so-edit-desc').value.trim(),
      source: 'custom',
    };
    if (!payload.scene_id) {
      setStatus('so-form-status', 'Scene ID is required.', 'err');
      return;
    }
    const res = await fetch(`${API}?action=upsert`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!data.ok) {
      setStatus('so-form-status', data.error || 'Save failed.', 'err');
      return;
    }
    setStatus('so-form-status', `Saved ${payload.scene_id}.`, 'ok');
    updateStats(data.stats);
    await loadList(state.page);
  });

  $('so-tbody').addEventListener('click', async (e) => {
    const editBtn = e.target.closest('[data-edit]');
    if (editBtn) {
      const row = state.items[Number(editBtn.dataset.edit)];
      if (!row) return;
      $('so-edit-id').value = row.scene_id || '';
      $('so-edit-name').value = row.name || '';
      $('so-edit-modpack').value = row.modpack || '';
      $('so-edit-furniture').value = row.furniture || '';
      $('so-edit-desc').value = row.description || '';
      $('so-form-heading').textContent = 'Editing: ' + row.scene_id;
      renderPreview();
      $('so-edit-desc').scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    const aiBtn = e.target.closest('[data-ai-desc]');
    if (aiBtn) {
      const sid = aiBtn.dataset.aiDesc;
      aiBtn.disabled = true;
      aiBtn.textContent = '...';
      try {
        const res = await fetch(`${API}?action=scene_generate`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ scene_id: sid, force: true }),
        });
        const data = await res.json();
        if (data.ok) {
          await loadList(state.page);
          setStatus('so-form-status', `AI described ${sid}.`, 'ok');
        } else {
          setStatus('so-form-status', data.error || 'AI description failed.', 'err');
        }
      } catch (err) {
        setStatus('so-form-status', String(err.message || err), 'err');
      } finally {
        aiBtn.disabled = false;
        aiBtn.textContent = 'AI Describe';
      }
      return;
    }
    const delBtn = e.target.closest('[data-del]');
    if (delBtn) {
      const sid = delBtn.dataset.del;
      if (!confirm(`Delete scene "${sid}"?`)) return;
      const res = await fetch(`${API}?action=delete`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ scene_id: sid }),
      });
      const data = await res.json();
      if (data.ok) {
        updateStats(data.stats);
        await loadList(state.page);
      } else {
        setStatus('so-form-status', data.error || 'Delete failed.', 'err');
      }
    }
  });

  let searchTimer = null;
  $('so-search').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadList(1), 220);
  });
  $('so-filter-modpack').addEventListener('change', () => loadList(1));
  $('so-filter-source').addEventListener('change', () => loadList(1));
  $('so-filter-reset').addEventListener('click', () => {
    $('so-search').value = '';
    $('so-filter-modpack').value = '';
    $('so-filter-source').value = '';
    loadList(1);
  });
  $('so-prev').addEventListener('click', () => loadList(Math.max(1, state.page - 1)));
  $('so-next').addEventListener('click', () => loadList(Math.min(state.pages, state.page + 1)));

  // ---- NPC Profiles ----
  const splitTags = (s) => String(s || '').split(',').map((x) => x.trim().toLowerCase()).filter(Boolean);

  async function loadGenModelChoices() {
    if (!SETTINGS_API || state.genModelLoaded) return;
    state.genModelLoaded = true;
    try {
      const res = await fetch(SETTINGS_API, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok) return;
      const sel = $('so-gen-model');
      const rows = (data.connectors && Array.isArray(data.connectors.llm)) ? data.connectors.llm : [];
      let savedVal = 0;
      let savedIntensity = null;
      for (const sec of (data.sections || [])) {
        for (const s of (sec.settings || [])) {
          if (s.key === 'profile_llm_connector') savedVal = Number(s.value || 0);
          if (s.key === 'profile_gen_intensity' && s.value) savedIntensity = String(s.value);
        }
      }
      sel.innerHTML = '<option value="0">Global Default</option>'
        + rows.map((r) => `<option value="${Number(r.id)}">${esc(r.label || ('#' + r.id))}</option>`).join('');
      sel.value = String(savedVal);
      if (savedIntensity) $('so-gen-intensity').value = savedIntensity;
    } catch (_) { /* ignore */ }
  }

  $('so-gen-intensity').addEventListener('change', async (e) => {
    if (!SETTINGS_API) return;
    const val = e.target.value || 'sensual';
    const label = e.target.options[e.target.selectedIndex]?.text || val;
    setStatus('np-status', 'Saving generator tone level...');
    try {
      const res = await fetch(SETTINGS_API, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Chim-Request': 'plugins' },
        body: JSON.stringify({ profile_gen_intensity: val }),
      });
      const data = await res.json();
      if (!res.ok) {
        setStatus('np-status', data.error || 'Could not save generator tone level.', 'err');
        return;
      }
      setStatus('np-status', `Generator tone level set to ${label}.`, 'ok');
    } catch (err) {
      setStatus('np-status', 'Could not save generator tone level: ' + (err.message || err), 'err');
    }
  });

  $('so-gen-model').addEventListener('change', async (e) => {
    if (!SETTINGS_API) return;
    const val = Number(e.target.value || 0);
    setStatus('np-status', 'Saving generator model...');
    try {
      const res = await fetch(SETTINGS_API, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Chim-Request': 'plugins' },
        body: JSON.stringify({ profile_llm_connector: val === 0 ? null : val }),
      });
      const data = await res.json();
      if (!res.ok) {
        setStatus('np-status', data.error || 'Could not save generator model.', 'err');
        return;
      }
      setStatus('np-status', val === 0 ? 'Generator model set to Global Default.' : 'Generator model updated.', 'ok');
    } catch (err) {
      setStatus('np-status', 'Could not save generator model: ' + (err.message || err), 'err');
    }
  });

  async function loadTagBanks() {
    const res = await fetch(`${API}?action=kink_tags_get`, { credentials: 'same-origin' });
    const data = await res.json();
    if (data.ok && data.tag_banks) {
      $('np-bank-normal').value = (data.tag_banks.normal || []).join(', ');
      $('np-bank-secret').value = (data.tag_banks.secret || []).join(', ');
    }
  }

  async function loadNpcProfiles() {
    state.profilesLoaded = true;
    const params = new URLSearchParams({
      action: 'npc_list',
      q: $('np-search').value.trim(),
      filter: $('np-filter').value,
      limit: '200',
    });
    const res = await fetch(`${API}?${params.toString()}`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) {
      $('np-tbody').innerHTML = `<tr><td colspan="6" style="color:var(--so-err);">${esc(data.error || 'Failed to load NPCs.')}</td></tr>`;
      return;
    }
    state.npcItems = data.items || [];
    const st = data.stats || {};
    $('np-stat-listed').textContent = String(st.listed ?? 0);
    $('np-stat-cfg').textContent = String(st.configured ?? 0);
    $('np-stat-ai').textContent = String(st.ai ?? 0);
    $('np-stat-user').textContent = String(st.user ?? 0);
    $('np-stat-miss').textContent = String(st.missing ?? 0);

    if (!state.npcItems.length) {
      $('np-tbody').innerHTML = '<tr><td colspan="6" style="color:var(--so-muted);">No NPCs match the current filter.</td></tr>';
      return;
    }
    $('np-tbody').innerHTML = state.npcItems.map((n) => {
      const srcBadge = n.source === 'ai' ? '<span class="so-badge imported_map">AI Generated</span>'
        : n.source === 'user' ? '<span class="so-badge custom">User Input</span>'
        : '<span class="so-badge">Missing</span>';
      const roles = [
        n.normal_kink_count || n.secret_kink_count ? `${n.normal_kink_count}/${n.secret_kink_count} kinks` : '',
        n.is_bold ? 'Bold' : '',
        n.is_worker ? 'Worker' : '',
        n.is_bound ? 'Bound' : '',
      ].filter(Boolean).join(' · ');
      return `<tr>
        <td>${esc(n.name)}</td>
        <td>${srcBadge}</td>
        <td>${esc(n.speak_style || '—')}</td>
        <td>${esc(n.orientation || '—')}</td>
        <td>${esc(roles || '—')}</td>
        <td>
          <div class="so-row" style="gap:6px;">
            <button type="button" class="so-btn so-btn-sm chim-btn" data-np-edit="${n.character_id}" data-np-name="${esc(n.name)}">Edit</button>
            <button type="button" class="so-btn so-btn-sm chim-btn" data-np-gen="${n.character_id}" data-np-name="${esc(n.name)}">AI Gen</button>
          </div>
        </td>
      </tr>`;
    }).join('');
  }

  $('np-refresh-btn').addEventListener('click', loadNpcProfiles);
  let npTimer = null;
  $('np-search').addEventListener('input', () => { clearTimeout(npTimer); npTimer = setTimeout(loadNpcProfiles, 220); });
  $('np-filter').addEventListener('change', loadNpcProfiles);
  $('np-editor-close').addEventListener('click', () => { $('np-editor-card').style.display = 'none'; loadNpcProfiles(); });

  $('np-tbody').addEventListener('click', async (e) => {
    const editBtn = e.target.closest('[data-np-edit]');
    if (editBtn) {
      const cid = editBtn.dataset.npEdit;
      const base = API.replace(/api\.php$/, 'npc.php');
      $('np-editor-title').textContent = `Intimacy Profile — ${editBtn.dataset.npName}`;
      $('np-editor-frame').src = `${base}?character_id=${encodeURIComponent(cid)}&chim_embed=1`;
      $('np-editor-card').style.display = 'block';
      $('np-editor-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    const genBtn = e.target.closest('[data-np-gen]');
    if (genBtn) {
      const cid = Number(genBtn.dataset.npGen);
      const intensitySel = $('so-gen-intensity');
      const intensity = intensitySel.value || 'sensual';
      const intensityLabel = intensitySel.options[intensitySel.selectedIndex]?.text || intensity;
      setStatus('np-status', `Generating profile for ${genBtn.dataset.npName} (${intensityLabel})...`);
      const res = await fetch(`${API}?action=npc_generate`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ character_id: cid, force: true, intensity }),
      });
      const data = await res.json();
      setStatus('np-status', data.ok ? `Generated AI profile for ${genBtn.dataset.npName} (${intensityLabel}).` : `${genBtn.dataset.npName}: ${data.error || data.status}`, data.ok ? 'ok' : 'err');
      loadNpcProfiles();
    }
  });

  $('np-batch-btn').addEventListener('click', async () => {
    const missing = state.npcItems.filter((n) => !n.has_profile);
    if (!missing.length) {
      setStatus('np-status', 'No missing profiles in the current list.', 'ok');
      return;
    }
    const intensitySel = $('so-gen-intensity');
    const intensity = intensitySel.value || 'sensual';
    const intensityLabel = intensitySel.options[intensitySel.selectedIndex]?.text || intensity;
    if (!confirm(`Generate AI intimacy profiles at ${intensityLabel} for ${missing.length} NPC(s) without one? (Minors and manual profiles are always skipped.)`)) return;
    $('np-progress-wrap').style.display = 'block';
    let ok = 0, skipped = 0, failed = 0;
    for (let i = 0; i < missing.length; i++) {
      const npc = missing[i];
      $('np-progress-bar').style.width = (((i + 1) / missing.length) * 100) + '%';
      setStatus('np-status', `Generating ${i + 1}/${missing.length} (${intensityLabel}): ${npc.name}...`);
      const res = await fetch(`${API}?action=npc_generate`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ character_id: npc.character_id, force: false, intensity }),
      });
      const data = await res.json();
      if (data.status === 'generated') ok++;
      else if (data.status === 'blocked_minor' || data.status === 'exists' || data.status === 'protected_user') skipped++;
      else failed++;
    }
    setStatus('np-status', `Batch done — ${ok} generated, ${skipped} skipped, ${failed} failed.`, failed === 0 ? 'ok' : 'err');
    await loadNpcProfiles();
  });

  $('np-bank-save').addEventListener('click', async () => {
    const res = await fetch(`${API}?action=kink_tags_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        normal: splitTags($('np-bank-normal').value),
        secret: splitTags($('np-bank-secret').value),
      }),
    });
    const data = await res.json();
    setStatus('np-bank-status', data.ok ? 'Global kink tag banks saved.' : (data.error || 'Save failed.'), data.ok ? 'ok' : 'err');
  });

  // ---- Speak Styles & Climax Cries ----
  let speakStylesCache = [];
  let activeStyleId = '';

  function fillSpeakStyleForm(s) {
    activeStyleId = s ? (s.id || '') : '';
    $('ss-id').value = s ? (s.id || '') : '';
    $('ss-label').value = s ? (s.label || '') : '';
    $('ss-desc').value = s ? (s.description || '') : '';
    $('ss-scene').value = s ? (s.scene_prompt || '') : '';
    $('ss-climax').value = s ? (s.climax_prompt || '') : '';
    $('ss-partner').value = s ? (s.partner_climax_prompt || '') : '';
    $('ss-pillow').value = s ? (s.pillow_talk_prompt || '') : '';
    $('ss-id').readOnly = !!(s && s.builtin);
    renderSpeakStylePills();
  }

  function renderSpeakStylePills() {
    $('ss-pills').innerHTML = speakStylesCache.map((s) => {
      const act = s.id === activeStyleId;
      const cls = act ? 'so-btn so-btn-sm so-btn-accent chim-btn' : 'so-btn so-btn-sm chim-btn';
      const star = s.builtin ? '' : ' *';
      return `<button type="button" class="${cls}" data-ss-pick="${esc(s.id)}">${esc(s.label || s.id)}${star}</button>`;
    }).join('');
  }

  async function loadSpeakStyles(selectId = '') {
    const res = await fetch(`${API}?action=speak_styles_list`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok || !Array.isArray(data.styles)) return;
    speakStylesCache = data.styles;
    const target = speakStylesCache.find((s) => s.id === (selectId || activeStyleId)) || speakStylesCache[0] || null;
    fillSpeakStyleForm(target);
  }

  $('ss-pills').addEventListener('click', (e) => {
    const btn = e.target.closest('button[data-ss-pick]');
    if (!btn) return;
    const found = speakStylesCache.find((s) => s.id === btn.dataset.ssPick);
    if (found) fillSpeakStyleForm(found);
  });

  $('ss-new-btn').addEventListener('click', () => {
    fillSpeakStyleForm(null);
    $('ss-id').readOnly = false;
    $('ss-id').focus();
    setStatus('ss-status', 'Creating a new custom speak style — fill in ID and beats, then click Save Style.');
  });

  $('ss-save-btn').addEventListener('click', async () => {
    const body = {
      id: $('ss-id').value.trim().toLowerCase(),
      label: $('ss-label').value.trim(),
      description: $('ss-desc').value.trim(),
      scene_prompt: $('ss-scene').value.trim(),
      climax_prompt: $('ss-climax').value.trim(),
      partner_climax_prompt: $('ss-partner').value.trim(),
      pillow_talk_prompt: $('ss-pillow').value.trim(),
    };
    const res = await fetch(`${API}?action=speak_style_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const data = await res.json();
    if (!data.ok) {
      setStatus('ss-status', data.error || 'Save failed.', 'err');
      return;
    }
    speakStylesCache = data.styles || speakStylesCache;
    fillSpeakStyleForm(data.style || body);
    setStatus('ss-status', `Saved style "${(data.style && data.style.label) || body.id}".`, 'ok');
  });

  $('ss-del-btn').addEventListener('click', async () => {
    const id = $('ss-id').value.trim().toLowerCase();
    if (!id) return;
    if (!confirm(`Reset built-in override or delete custom style "${id}"?`)) return;
    const res = await fetch(`${API}?action=speak_style_delete`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id }),
    });
    const data = await res.json();
    if (data.ok) {
      speakStylesCache = data.styles || [];
      const next = speakStylesCache.find((s) => s.id === id) || speakStylesCache[0] || null;
      fillSpeakStyleForm(next);
      setStatus('ss-status', data.deleted ? `Reset/deleted "${id}".` : `"${id}" is already at its built-in default.`, 'ok');
    } else {
      setStatus('ss-status', data.error || 'Failed.', 'err');
    }
  });

  $('ss-reset-all-btn').addEventListener('click', async () => {
    if (!confirm('Reset ALL speak styles back to the 20 built-in defaults (removes custom styles)?')) return;
    const res = await fetch(`${API}?action=speak_styles_reset`, { method: 'POST', credentials: 'same-origin' });
    const data = await res.json();
    if (data.ok) {
      speakStylesCache = data.styles || [];
      fillSpeakStyleForm(speakStylesCache[0] || null);
      setStatus('ss-status', 'Reset all speak styles to built-in defaults.', 'ok');
    }
  });

  // ---- Fertility & Pregnancy ----
  const PROMPT_GROUPS = [
    {
      title: 'Pregnancy & Recovery Stages',
      fields: [
        ['tri1', 'First Trimester (1–33%)'],
        ['tri2', 'Second Trimester (34–66%)'],
        ['tri3', 'Third Trimester (67–90%)'],
        ['fullterm', 'Full Term (91–100% / Overdue)'],
        ['recovery', 'Postpartum Recovery (days 1–15)'],
      ],
    },
    {
      title: 'Cycle Phases (Follicular is neutral baseline)',
      fields: [
        ['cycle_menses', 'Menstruation'],
        ['cycle_ovulation', 'Ovulation (Fertile Peak)'],
        ['cycle_pms', 'Luteal / PMS'],
      ],
    },
    {
      title: 'Events',
      fields: [
        ['event_conception', 'Conception'],
        ['event_labor', 'Labor & Birth'],
        ['event_stress', 'Baby Stress'],
        ['event_relief', 'Baby Relief'],
        ['event_damage', 'Baby Injury / Danger'],
        ['event_loss', 'Miscarriage / Baby Loss'],
        ['event_tragedy', 'Witness Tragedy / Mother Death'],
      ],
    },
    {
      title: 'Family Lineage (Optional FMR NG)',
      fields: [
        ['family_parent', 'Parent Of Recorded Children'],
        ['family_grown_child', 'Grown Child Returning As NPC'],
      ],
    },
  ];

  function renderPromptFields(prompts) {
    $('fert-prompts-form').innerHTML = PROMPT_GROUPS.map((grp) => `
      <h4>${esc(grp.title)}</h4>
      ${grp.fields.map(([key, lbl]) => `
        <div class="so-field">
          <label for="fp-${esc(key)}">${esc(lbl)} <span class="so-id">(${esc(key)})</span></label>
          <textarea id="fp-${esc(key)}" data-prompt-key="${esc(key)}" class="so-textarea so-textarea-sm">${esc(prompts[key] || '')}</textarea>
        </div>
      `).join('')}
    `).join('');
  }

  async function loadFertility() {
    state.fertLoaded = true;
    const [stRes, prRes] = await Promise.all([
      fetch(`${API}?action=fertility_state`, { credentials: 'same-origin' }),
      fetch(`${API}?action=fertility_prompts`, { credentials: 'same-origin' }),
    ]);
    const stData = await stRes.json();
    const prData = await prRes.json();

    if (stData.ok) {
      const actors = stData.actors || [];
      if (!actors.length) {
        $('fert-tbody').innerHTML = '<tr><td colspan="5" style="color:var(--so-muted);">No fertility events received in this save yet.</td></tr>';
      } else {
        $('fert-tbody').innerHTML = actors.map((a) => {
          const detail = a.stage === 'pregnant' ? `${a.progress}%`
            : a.stage === 'recovery' ? `Day ${a.recovery_day}`
            : a.stage === 'cycle' ? (a.cycle_phase || 'baseline')
            : '—';
          const evs = (a.recent_events || []).slice(-3).reverse().map((ev) => `${ev.kind}${ev.cause ? ' (' + ev.cause + ')' : ''}`).join(', ');
          return `<tr>
            <td>${esc(a.name)}</td>
            <td><span class="so-badge ${esc(a.stage)}">${esc(a.stage)}</span></td>
            <td>${esc(detail)}</td>
            <td>${esc(a.father_name || '—')}</td>
            <td class="so-desc">${esc(evs || '—')}</td>
          </tr>`;
        }).join('');
      }
      const lin = stData.lineage || {};
      $('fert-lineage-box').textContent = lin.found
        ? `Detected ${lin.path} — ${lin.child_count} recorded child(ren), royal mode: ${lin.royal_mode ? 'on' : 'off'}.`
        : 'Not detected — silently inactive until FMRNG_Lineage.json exists (or set Lineage File Path in plugin settings).';
    }

    if (prData.ok) {
      renderPromptFields(prData.prompts || {});
    }
  }

  $('fert-refresh-btn').addEventListener('click', loadFertility);
  $('fert-save-btn').addEventListener('click', async () => {
    const body = {};
    document.querySelectorAll('[data-prompt-key]').forEach((el) => {
      body[el.dataset.promptKey] = el.value;
    });
    const res = await fetch(`${API}?action=fertility_prompts`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const data = await res.json();
    if (data.ok) {
      renderPromptFields(data.prompts || {});
      setStatus('fert-prompt-status', 'Fertility prompt templates saved.', 'ok');
    } else {
      setStatus('fert-prompt-status', data.error || 'Save failed.', 'err');
    }
  });
  $('fert-reset-btn').addEventListener('click', async () => {
    if (!confirm('Reset all fertility prompt templates back to defaults?')) return;
    const res = await fetch(`${API}?action=fertility_prompts_reset`, { method: 'POST', credentials: 'same-origin' });
    const data = await res.json();
    if (data.ok) {
      renderPromptFields(data.prompts || {});
      setStatus('fert-prompt-status', 'Reset to built-in defaults.', 'ok');
    }
  });

  // ---- Skooma & Substances ----
  const SK_PROMPT_FIELDS = [
    ['skooma_stage_1', 'Stage 1 — Euphoric Rush'],
    ['skooma_stage_2', 'Stage 2 — Wired / Peaking'],
    ['skooma_stage_3', 'Stage 3 — Withdrawal / Craving'],
    ['skooma_sap_haze', 'Sleeping Tree Sap — Dreamy Haze'],
    ['skooma_addiction_bargain', 'Stage 3 — Addiction Bargain (opt-in setting)'],
    ['skooma_bargain_paid_upfront', 'Bargain — Paid Upfront (Skooma Handed Over)'],
    ['skooma_bargain_owed', 'Bargain — Owed After Scene (Demand Payment)'],
    ['skooma_bargain_stiffed', 'Bargain — Stiffed / Betrayed (Blocks New Bargains)'],
    ['skooma_player_high', 'Player Awareness — NPC Notices Player High'],
  ];

  function skTtsSummary(a, fxOn, tempo) {
    if (!fxOn || !a.stage) return '—';
    if (a.sap_haze && a.stage === 1) return '0.90x · -0.4st · wob 0.25';
    const t = Number(tempo?.[a.stage] ?? 1).toFixed(2);
    if (a.stage === 1) return `${t}x · +0.4st`;
    if (a.stage === 2) return `${t}x · +0.8st · wob 0.12`;
    if (a.stage === 3) return `${t}x · -0.5st · wob 0.28`;
    return '—';
  }

  function renderSkoomaActors(actors, fxOn, tempo) {
    const active = actors.filter((a) => a.stage >= 1).length;
    const l2 = actors.filter((a) => a.stage === 2).length;
    const l3 = actors.filter((a) => a.stage === 3).length;
    const add = actors.filter((a) => a.addicted).length;
    $('sk-stat-active').textContent = String(active);
    $('sk-stat-l2').textContent = String(l2);
    $('sk-stat-l3').textContent = String(l3);
    $('sk-stat-addicted').textContent = String(add);

    if (!actors.length) {
      $('sk-tbody').innerHTML = '<tr><td colspan="8" style="color:var(--so-muted);">No active Skooma or substance states in this save yet.</td></tr>';
      return;
    }
    $('sk-tbody').innerHTML = actors.map((a) => {
      const bCls = a.sap_haze && a.stage === 1 ? 'sk-haze' : ('sk-' + a.stage);
      const payloadBase = JSON.stringify({ is_player: !!a.is_player, character_id: a.character_id || 0, name: a.name || '' });
      const bg = a.bargain_status || 'none';
      const bgBadge = bg === 'stiffed' ? '<span class="so-badge sk-3">stiffed</span>'
        : bg === 'owed' || bg === 'in_scene_owed' ? `<span class="so-badge sk-2">${esc(bg)}</span>`
        : bg === 'paid_upfront' || bg === 'settled' ? `<span class="so-badge sk-1">${esc(bg)}</span>`
        : '<span style="color:var(--so-muted);">—</span>';
      const npcExtras = (!a.is_player && a.character_id > 0)
        ? `<button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="give_bottle" data-sk-actor='${esc(payloadBase)}' title="Simulate handing over a Skooma bottle">Bottle</button>
           <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="test_idle" data-sk-actor='${esc(payloadBase)}' title="Trigger stage idle & SpeedMult in-game">FX</button>
           <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="test_bark" data-sk-actor='${esc(payloadBase)}' title="Trigger short withdrawal craving bark">Bark</button>`
        : '';
      return `<tr>
        <td>${esc(a.is_player ? (a.name || 'Player') + ' (Player)' : (a.name || 'NPC #' + a.character_id))}</td>
        <td><span class="so-badge ${bCls}">L${esc(a.stage)} ${esc(a.stage_label)}</span>${a.addicted ? ' <span class="so-badge sk-3">addicted</span>' : ''}</td>
        <td>${esc(a.substance_label || a.substance)}</td>
        <td>${esc(a.hours_left ?? 0)}h</td>
        <td>${esc(a.doses_72h ?? 0)}</td>
        <td>${bgBadge}</td>
        <td style="font-size:var(--so-fs-label);color:var(--so-text);">${esc(skTtsSummary(a, fxOn, tempo))}</td>
        <td>
          <div class="so-row" style="gap:4px;">
            <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="set_stage" data-sk-stage="1" data-sk-sub="skooma" data-sk-actor='${esc(payloadBase)}'>L1</button>
            <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="set_stage" data-sk-stage="2" data-sk-sub="redwater_skooma" data-sk-actor='${esc(payloadBase)}'>L2</button>
            <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="set_stage" data-sk-stage="3" data-sk-sub="skooma" data-sk-actor='${esc(payloadBase)}'>L3</button>
            <button type="button" class="so-btn so-btn-sm chim-btn" data-sk-op="set_stage" data-sk-stage="1" data-sk-sub="sleeping_tree_sap" data-sk-actor='${esc(payloadBase)}'>Sap</button>
            ${npcExtras}
            <button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-sk-op="sober" data-sk-actor='${esc(payloadBase)}'>Sober</button>
          </div>
        </td>
      </tr>`;
    }).join('');
  }

  function renderSkoomaPrompts(prompts, terms) {
    $('sk-prompts-form').innerHTML = SK_PROMPT_FIELDS.map(([key, lbl]) => `
      <div class="so-field">
        <label for="skp-${esc(key)}">${esc(lbl)} <span class="so-id">(${esc(key)})</span></label>
        <textarea id="skp-${esc(key)}" data-sk-prompt-key="${esc(key)}" class="so-textarea so-textarea-sm">${esc(prompts[key] || '')}</textarea>
      </div>
    `).join('');
    $('sk-match-terms').value = (terms || []).join(', ');
  }

  async function skSendActorAction(body) {
    const res = await fetch(`${API}?action=skooma_actor_action`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const data = await res.json();
    if (!data.ok) {
      setStatus('sk-action-status', data.error || 'Action failed.', 'err');
      return;
    }
    setStatus('sk-action-status', 'Updated substance state.', 'ok');
    loadSkoomaStateOnly();
  }

  async function loadSkoomaStateOnly() {
    const stRes = await fetch(`${API}?action=skooma_state`, { credentials: 'same-origin' });
    const stData = await stRes.json();
    if (stData.ok) {
      renderSkoomaActors(stData.actors || [], !!stData.tts_fx_enabled, stData.tempo || {});
    }
  }

  async function loadSkooma() {
    state.skoomaLoaded = true;
    const [stRes, prRes] = await Promise.all([
      fetch(`${API}?action=skooma_state`, { credentials: 'same-origin' }),
      fetch(`${API}?action=skooma_prompts`, { credentials: 'same-origin' }),
    ]);
    const stData = await stRes.json();
    const prData = await prRes.json();
    if (stData.ok) renderSkoomaActors(stData.actors || [], !!stData.tts_fx_enabled, stData.tempo || {});
    if (prData.ok) renderSkoomaPrompts(prData.prompts || {}, prData.match_terms || []);
  }

  $('sk-refresh-btn').addEventListener('click', loadSkooma);
  $('sk-tbody').addEventListener('click', (e) => {
    const btn = e.target.closest('button[data-sk-op]');
    if (!btn) return;
    const actor = JSON.parse(btn.dataset.skActor || '{}');
    const op = btn.dataset.skOp;
    skSendActorAction(op === 'set_stage'
      ? { op: 'set_stage', stage: Number(btn.dataset.skStage || 0), substance: btn.dataset.skSub || 'skooma', ...actor }
      : { op, ...actor });
  });

  function skTestBody(stage, substance, op = 'set_stage') {
    const isPlayer = $('sk-test-target').value === 'player';
    const name = $('sk-test-name').value.trim();
    return { op, is_player: isPlayer, name: isPlayer ? 'Player' : name, stage, substance };
  }
  $('sk-test-l1').addEventListener('click', () => skSendActorAction(skTestBody(1, 'skooma')));
  $('sk-test-l2').addEventListener('click', () => skSendActorAction(skTestBody(2, 'redwater_skooma')));
  $('sk-test-l3').addEventListener('click', () => skSendActorAction(skTestBody(3, 'skooma')));
  $('sk-test-sap').addEventListener('click', () => skSendActorAction(skTestBody(1, 'sleeping_tree_sap')));
  $('sk-test-sober').addEventListener('click', () => skSendActorAction(skTestBody(0, 'skooma', 'sober')));
  $('sk-test-collapse').addEventListener('click', () => skSendActorAction(skTestBody(1, 'sleeping_tree_sap', 'sap_collapse')));
  $('sk-test-rouse').addEventListener('click', () => skSendActorAction(skTestBody(1, 'sleeping_tree_sap', 'sap_rouse')));

  $('sk-save-prompts-btn').addEventListener('click', async () => {
    const prompts = {};
    document.querySelectorAll('[data-sk-prompt-key]').forEach((el) => { prompts[el.dataset.skPromptKey] = el.value; });
    const match_terms = $('sk-match-terms').value.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
    const res = await fetch(`${API}?action=skooma_prompts_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ prompts, match_terms }),
    });
    const data = await res.json();
    if (data.ok) {
      renderSkoomaPrompts(data.prompts || {}, data.match_terms || []);
      setStatus('sk-prompt-status', 'Skooma prompts & match terms saved.', 'ok');
    } else {
      setStatus('sk-prompt-status', data.error || 'Save failed.', 'err');
    }
  });
  $('sk-reset-prompts-btn').addEventListener('click', async () => {
    if (!confirm('Reset all Skooma prompts & match terms to defaults?')) return;
    const res = await fetch(`${API}?action=skooma_prompts_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ reset: true }),
    });
    const data = await res.json();
    if (data.ok) {
      renderSkoomaPrompts(data.prompts || {}, data.match_terms || []);
      setStatus('sk-prompt-status', 'Reset to built-in defaults.', 'ok');
    }
  });

  // ---- Prompts & Tuning Studio (v0.9.0) ----
  const PR_SAMPLES = {
    orgasmer: 'Hawke', area_clause: ' (thighs)', target_clause: ' with Twilla',
    kinks: 'praise, gentle biting', count: '4', favorites: ' (familiar favorites: kiss, missionary)',
    spouses: 'Lydia', progress: '68', scene: 'Missionary embrace on bed', action: 'StartSex',
    reason: 'too tired right now', climax_clause: ' and you reached climax.',
    level_text: 'flushed and visibly aroused', arousal: '64', names: 'Uthgerd, Lydia',
    type: 'courtesan', price: '100', paid: '40', remaining: '60', discount: ' (discounted from 120g)',
    npc: 'Twilla', player: 'Hawke', father: 'Hawke', mother: 'Twilla', recovery_day: '2',
    cause: 'cold weather', health: '75', substance: 'Skooma', hours_left: '4.5', item: 'skooma',
  };

  function prRenderSample(text, store) {
    return String(text || '').replace(/\{\{?([a-z_]+)\}?\}/gi, (m, k) => (k in PR_SAMPLES ? PR_SAMPLES[k] : m));
  }

  async function loadPromptsStudio() {
    setStatus('pr-status', 'Loading prompt catalog...');
    const res = await fetch(`${API}?action=prompts_catalog`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) { setStatus('pr-status', data.error || 'Could not load prompts.', 'err'); return; }
    state.promptsLoaded = true;
    state.promptCats = Array.isArray(data.categories) ? data.categories : [];
    state.promptItems = Array.isArray(data.items) ? data.items : [];
    if (state.promptCats.length && !state.promptCats.some((c) => c.id === state.activePromptCat)) {
      state.activePromptCat = state.promptCats[0].id;
    }
    renderPromptNav();
    renderPromptList();
    const totalMod = state.promptItems.filter((it) => it.customized).length;
    setStatus('pr-status', `${state.promptItems.length} editable prompts loaded (${totalMod} customized).`, 'ok');
  }

  function renderPromptNav() {
    const nav = $('pr-cat-nav');
    const html = state.promptCats.map((c) => {
      const catItems = state.promptItems.filter((it) => it.category === c.id);
      const modCount = catItems.filter((it) => it.customized).length;
      const badge = modCount > 0 ? `${modCount}/${catItems.length}` : `${catItems.length}`;
      return `<button type="button" class="pr-cat-btn ${c.id === state.activePromptCat ? 'active' : ''} chim-btn" data-pr-cat="${esc(c.id)}">`
        + `<span>${esc(c.label)}</span>`
        + `<span class="pr-cat-count ${modCount > 0 ? 'mod' : ''}">${esc(badge)}</span>`
        + `</button>`;
    }).join('');
    nav.innerHTML = html + `<div style="border-top:1px solid var(--so-border-soft);margin-top:6px;padding-top:6px;">`
      + `<button type="button" class="pr-cat-btn chim-btn" id="pr-jump-styles"><span>Speak Styles (20 × 4)</span><span class="pr-cat-count">→</span></button>`
      + `</div>`;
    nav.querySelectorAll('[data-pr-cat]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.activePromptCat = btn.dataset.prCat;
        renderPromptNav();
        renderPromptList();
      });
    });
    const jump = $('pr-jump-styles');
    if (jump) {
      jump.addEventListener('click', () => {
        const tabBtn = document.querySelector('.so-tab[data-tab="profiles"]');
        if (tabBtn) tabBtn.click();
      });
    }
  }

  function renderPromptList() {
    const q = ($('pr-search').value || '').trim().toLowerCase();
    const modOnly = $('pr-mod-only').checked;
    const cat = state.promptCats.find((c) => c.id === state.activePromptCat);
    $('pr-cat-title').textContent = q ? `Search results for "${q}"` : (cat ? cat.label : 'Prompts');
    $('pr-cat-desc').textContent = q ? 'Filtering across all categories.' : (cat ? cat.description : '');

    const filtered = state.promptItems.filter((it) => {
      if (modOnly && !it.customized) return false;
      if (q) {
        return it.key.toLowerCase().includes(q)
          || it.label.toLowerCase().includes(q)
          || (it.description || '').toLowerCase().includes(q)
          || (it.value || '').toLowerCase().includes(q);
      }
      return it.category === state.activePromptCat;
    });

    if (!filtered.length) {
      $('pr-list').innerHTML = '<div class="so-card" style="color:var(--so-muted);">No matching prompts.</div>';
      return;
    }

    $('pr-list').innerHTML = filtered.map((it) => {
      const wrap = it.store === 'registry' ? ['{', '}'] : ['{{', '}}'];
      const chips = (it.placeholders || []).map((p) =>
        `<button type="button" class="pr-chip chim-btn" data-pr-insert="${esc(wrap[0] + p + wrap[1])}" data-pr-key="${esc(it.key)}">${esc(wrap[0] + p + wrap[1])}</button>`
      ).join('');
      const rows = it.key === 'profile_generator_system' ? 14 : 3;
      return `<div class="pr-card ${it.customized ? 'is-custom' : ''}" data-pr-card="${esc(it.key)}" data-pr-store="${esc(it.store)}">`
        + `<div class="pr-card-head">`
        + `<div><span class="pr-card-title">${esc(it.label)}</span> <span class="pr-key">${esc(it.key)}</span></div>`
        + `<div class="so-row">${it.customized ? '<span class="so-badge custom">Customized</span>' : '<span class="so-badge">Default</span>'}</div>`
        + `</div>`
        + `<p class="pr-desc">${esc(it.description || '')}</p>`
        + (chips ? `<div class="pr-chips">${chips}</div>` : '')
        + `<textarea class="so-textarea" rows="${rows}" data-pr-ta="${esc(it.key)}" data-pr-store="${esc(it.store)}">${esc(it.value)}</textarea>`
        + `<div class="so-row" style="margin-top:8px;">`
        + `<button type="button" class="so-btn so-btn-primary so-btn-sm chim-btn" data-pr-save="${esc(it.key)}" data-pr-store="${esc(it.store)}">Save</button>`
        + `<button type="button" class="so-btn so-btn-sm chim-btn" data-pr-prev="${esc(it.key)}" data-pr-store="${esc(it.store)}">Preview</button>`
        + `<button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-pr-reset="${esc(it.key)}" data-pr-store="${esc(it.store)}">Reset</button>`
        + `</div>`
        + `<div class="pr-preview" data-pr-prevbox="${esc(it.key)}"></div>`
        + `</div>`;
    }).join('');
  }

  $('pr-search').addEventListener('input', renderPromptList);
  $('pr-mod-only').addEventListener('change', renderPromptList);

  $('pr-list').addEventListener('click', async (e) => {
    const ins = e.target.closest('[data-pr-insert]');
    if (ins) {
      const ta = $('pr-list').querySelector(`[data-pr-ta="${CSS.escape(ins.dataset.prKey)}"]`);
      if (ta) {
        const start = ta.selectionStart || ta.value.length;
        const end = ta.selectionEnd || ta.value.length;
        const tok = ins.dataset.prInsert;
        ta.value = ta.value.slice(0, start) + tok + ta.value.slice(end);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = start + tok.length;
      }
      return;
    }
    const prevBtn = e.target.closest('[data-pr-prev]');
    if (prevBtn) {
      const k = prevBtn.dataset.prPrev;
      const ta = $('pr-list').querySelector(`[data-pr-ta="${CSS.escape(k)}"]`);
      const box = $('pr-list').querySelector(`[data-pr-prevbox="${CSS.escape(k)}"]`);
      if (ta && box) {
        const showing = box.style.display === 'block';
        box.style.display = showing ? 'none' : 'block';
        if (!showing) box.textContent = prRenderSample(ta.value, prevBtn.dataset.prStore);
      }
      return;
    }
    const saveBtn = e.target.closest('[data-pr-save]');
    if (saveBtn) {
      const k = saveBtn.dataset.prSave;
      const store = saveBtn.dataset.prStore;
      const ta = $('pr-list').querySelector(`[data-pr-ta="${CSS.escape(k)}"]`);
      const res = await fetch(`${API}?action=prompts_save`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ store, key: k, value: ta ? ta.value : '' }),
      });
      const data = await res.json();
      if (data.ok) { await loadPromptsStudio(); setStatus('pr-status', `Saved "${k}".`, 'ok'); }
      else setStatus('pr-status', data.error || 'Save failed.', 'err');
      return;
    }
    const resetBtn = e.target.closest('[data-pr-reset]');
    if (resetBtn) {
      const k = resetBtn.dataset.prReset;
      const store = resetBtn.dataset.prStore;
      const res = await fetch(`${API}?action=prompts_reset`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ scope: 'key', store, key: k }),
      });
      const data = await res.json();
      if (data.ok) { await loadPromptsStudio(); setStatus('pr-status', `Reset "${k}" to default.`, 'ok'); }
      else setStatus('pr-status', data.error || 'Reset failed.', 'err');
    }
  });

  $('pr-save-cat-btn').addEventListener('click', async () => {
    const updates = [];
    $('pr-list').querySelectorAll('[data-pr-ta]').forEach((ta) => {
      updates.push({ store: ta.dataset.prStore, key: ta.dataset.prTa, value: ta.value });
    });
    if (!updates.length) return;
    const res = await fetch(`${API}?action=prompts_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ updates }),
    });
    const data = await res.json();
    if (data.ok) { await loadPromptsStudio(); setStatus('pr-status', `Saved ${data.saved} prompt(s).`, 'ok'); }
    else setStatus('pr-status', data.error || 'Save failed.', 'err');
  });

  $('pr-reset-cat-btn').addEventListener('click', async () => {
    if (!confirm('Reset all prompts in this category to defaults?')) return;
    const res = await fetch(`${API}?action=prompts_reset`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope: 'category', category: state.activePromptCat }),
    });
    const data = await res.json();
    if (data.ok) { await loadPromptsStudio(); setStatus('pr-status', 'Category reset to defaults.', 'ok'); }
  });

  $('pr-reset-all-btn').addEventListener('click', async () => {
    if (!confirm('Reset EVERY prompt across all categories (including Fertility & Skooma) to defaults?')) return;
    const res = await fetch(`${API}?action=prompts_reset`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope: 'all' }),
    });
    const data = await res.json();
    if (data.ok) { await loadPromptsStudio(); setStatus('pr-status', 'All prompts reset to defaults.', 'ok'); }
  });

  $('pr-import-file').addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    e.target.value = '';
    if (!file) return;
    try {
      const text = await file.text();
      const parsed = JSON.parse(text);
      const res = await fetch(`${API}?action=import_customizations`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(parsed),
      });
      const data = await res.json();
      if (data.ok) {
        await loadPromptsStudio();
        const imp = data.imported || {};
        setStatus('pr-status', `Imported preset: ${imp.prompts || 0} prompts, ${imp.tuning || 0} rules, ${imp.fertility || 0} fertility, ${imp.skooma || 0} skooma, ${imp.styles || 0} styles.`, 'ok');
      } else {
        setStatus('pr-status', data.error || 'Import failed.', 'err');
      }
    } catch (err) {
      setStatus('pr-status', 'Could not parse preset JSON: ' + (err.message || err), 'err');
    }
  });

  // ---- Gates & Rules Studio (v0.10.0) ----
  async function loadCoreSettingsLive() {
    if (!SETTINGS_API) { state.coreSections = []; return; }
    try {
      const res = await fetch(SETTINGS_API, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const data = await res.json();
      state.coreSections = Array.isArray(data.sections) ? data.sections : [];
      state.coreConnectors = data.connectors || {};
    } catch (_) {
      state.coreSections = [];
    }
  }

  async function loadGatesStudio() {
    setStatus('gt-status', 'Loading gates, rules, and core settings...');
    const [tunRes] = await Promise.all([
      fetch(`${API}?action=tuning_catalog`, { credentials: 'same-origin' }),
      loadCoreSettingsLive(),
    ]);
    const tunData = await tunRes.json();
    if (!tunData.ok) {
      setStatus('gt-status', tunData.error || 'Could not load tuning rules.', 'err');
      return;
    }
    state.gatesLoaded = true;
    state.tuningCats = Array.isArray(tunData.categories) ? tunData.categories : [];
    state.tuningItems = Array.isArray(tunData.items) ? tunData.items : [];
    renderGateNav();
    renderGateContent();
    const modTotal = state.tuningItems.filter((it) => it.customized).length;
    setStatus('gt-status', `${state.tuningItems.length} tuning rules loaded (${modTotal} customized) + live core settings synced.`, 'ok');
  }

  function renderGateNav() {
    const nav = $('gt-cat-nav');
    const coreCount = state.coreSections.reduce((sum, s) => sum + ((s.settings || []).length), 0);
    const items = [];
    items.push(
      `<button type="button" class="pr-cat-btn ${state.activeGateCat === 'core_settings' ? 'active' : ''} chim-btn" data-gt-cat="core_settings">`
      + `<span>Core Settings (Live)</span>`
      + `<span class="pr-cat-count">${coreCount || '—'}</span></button>`
    );
    for (const c of state.tuningCats) {
      const catItems = state.tuningItems.filter((it) => it.category === c.id);
      const modCount = catItems.filter((it) => it.customized).length;
      const badge = modCount > 0 ? `${modCount}/${catItems.length}` : `${catItems.length}`;
      items.push(
        `<button type="button" class="pr-cat-btn ${state.activeGateCat === c.id ? 'active' : ''} chim-btn" data-gt-cat="${esc(c.id)}">`
        + `<span>${esc(c.label)}</span>`
        + `<span class="pr-cat-count ${modCount > 0 ? 'mod' : ''}">${esc(badge)}</span></button>`
      );
    }
    items.push(
      `<div style="border-top:1px solid var(--so-border-soft);margin-top:6px;padding-top:6px;">`
      + `<button type="button" class="pr-cat-btn ${state.activeGateCat === 'simulator' ? 'active' : ''} chim-btn" data-gt-cat="simulator">`
      + `<span>Gate Simulator</span><span class="pr-cat-count mod">Test</span></button>`
      + `</div>`
    );
    nav.innerHTML = items.join('');
    nav.querySelectorAll('[data-gt-cat]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.activeGateCat = btn.dataset.gtCat;
        renderGateNav();
        renderGateContent();
      });
    });
  }

  function renderCoreSettingsPane(container, q) {
    $('gt-cat-title').textContent = 'Core Settings (Live Sync)';
    $('gt-cat-desc').textContent = 'Directly reads and updates CHIM\'s main plugin settings for sharmat-ostim without leaving this page.';
    if (!state.coreSections.length) {
      container.innerHTML = '<div class="so-card" style="color:var(--so-muted);">Live settings endpoint unavailable in this view. Use CHIM\'s plugin Settings panel to edit core switches.</div>';
      return;
    }
    const llmRows = Array.isArray(state.coreConnectors.llm) ? state.coreConnectors.llm : [];
    const html = [];
    for (const sec of state.coreSections) {
      const settings = (sec.settings || []).filter((s) => {
        if (!q) return true;
        return (s.key || '').toLowerCase().includes(q)
          || (s.label || '').toLowerCase().includes(q)
          || (s.description || '').toLowerCase().includes(q);
      });
      if (!settings.length) continue;
      html.push(`<div class="gt-group-title">${esc(sec.label || sec.id || 'Settings')}</div>`);
      for (const s of settings) {
        let ctrl = '';
        if (s.type === 'boolean') {
          ctrl = `<label class="gt-switch"><input type="checkbox" data-core-key="${esc(s.key)}" data-core-type="boolean" ${s.value ? 'checked' : ''}><span>${s.value ? 'Enabled' : 'Off'}</span></label>`;
        } else if (s.type === 'integer' || s.type === 'number') {
          const step = s.type === 'number' ? (s.step ?? '0.05') : '1';
          ctrl = `<input type="number" class="so-input gt-num" data-core-key="${esc(s.key)}" data-core-type="${esc(s.type)}" value="${esc(s.value ?? s.default ?? 0)}" min="${esc(s.min ?? '')}" max="${esc(s.max ?? '')}" step="${esc(step)}">`;
        } else if (s.type === 'llm_connector') {
          const curVal = Number(s.value || 0);
          ctrl = `<select class="so-select" style="width:auto;min-width:190px;" data-core-key="${esc(s.key)}" data-core-type="llm_connector">`
            + `<option value="0" ${curVal === 0 ? 'selected' : ''}>Global Default</option>`
            + llmRows.map((r) => `<option value="${Number(r.id)}" ${Number(r.id) === curVal ? 'selected' : ''}>${esc(r.label || ('#' + r.id))}</option>`).join('')
            + `</select>`;
        } else {
          ctrl = `<input type="text" class="so-input" style="min-width:210px;" data-core-key="${esc(s.key)}" data-core-type="string" value="${esc(s.value ?? '')}">`;
        }
        html.push(
          `<div class="gt-row"><div class="gt-meta">`
          + `<div><span class="pr-card-title">${esc(s.label || s.key)}</span> <span class="pr-key">${esc(s.key)}</span></div>`
          + (s.description ? `<p class="pr-desc" style="margin:2px 0 0;">${esc(s.description)}</p>` : '')
          + `</div><div class="gt-ctrl">${ctrl}</div></div>`
        );
      }
    }
    container.innerHTML = html.join('') || '<div class="so-card" style="color:var(--so-muted);">No core settings match your search.</div>';
    container.querySelectorAll('input[type="checkbox"][data-core-key]').forEach((cb) => {
      cb.addEventListener('change', () => {
        const sp = cb.parentElement.querySelector('span');
        if (sp) sp.textContent = cb.checked ? 'Enabled' : 'Off';
      });
    });
  }

  function renderSimulatorPane(container) {
    $('gt-cat-title').textContent = 'Interactive Gate Simulator';
    $('gt-cat-desc').textContent = 'Test how your active core settings and tuning rules evaluate all 18 actions for any NPC scenario — without changing game state.';
    container.innerHTML = `
      <div class="so-card">
        <div class="so-row" style="margin-bottom:10px;">
          <span style="font-size:var(--so-fs-label);color:var(--so-muted);">Presets:</span>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="stranger">Shy Stranger</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="friend">Warm Friend</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="lover">Devoted Lover</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="worker">Unpaid Worker</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="skooma">Skooma Stage 2</button>
          <button type="button" class="so-btn so-btn-sm chim-btn" data-sim-preset="crowd">Crowded Tavern</button>
        </div>
        <div class="gt-sim-grid">
          <div class="so-field"><label>Actor Name</label><input id="sim-name" class="so-input" value="Lydia"></div>
          <div class="so-field"><label>Love (0–100)</label><input id="sim-love" class="so-input" type="number" min="0" max="100" value="30"></div>
          <div class="so-field"><label>Affection (0–100)</label><input id="sim-aff" class="so-input" type="number" min="0" max="100" value="40"></div>
          <div class="so-field"><label>Desire (0–100)</label><input id="sim-des" class="so-input" type="number" min="0" max="100" value="35"></div>
          <div class="so-field"><label>Trust (0–100)</label><input id="sim-tru" class="so-input" type="number" min="0" max="100" value="50"></div>
          <div class="so-field"><label>Max Negative (0–100)</label><input id="sim-neg" class="so-input" type="number" min="0" max="100" value="5"></div>
          <div class="so-field"><label>Session Arousal</label><input id="sim-aro" class="so-input" type="number" min="0" max="100" value="20"></div>
          <div class="so-field"><label>Witnesses Nearby</label><input id="sim-wit" class="so-input" type="number" min="0" max="20" value="0"></div>
          <div class="so-field"><label>Skooma Stage</label><select id="sim-sko" class="so-select"><option value="0">0 — Sober</option><option value="1">1 — Rush</option><option value="2">2 — Wired Peak</option><option value="3">3 — Withdrawal</option></select></div>
          <div class="so-field"><label>Orientation</label><select id="sim-ori" class="so-select"><option value="bisexual">Bisexual</option><option value="straight">Straight</option><option value="gay">Gay</option><option value="asexual">Asexual</option></select></div>
          <div class="so-field"><label>Privacy Pref</label><select id="sim-priv" class="so-select"><option value="discreet">Discreet</option><option value="opportunistic">Opportunistic</option><option value="exhibitionist">Exhibitionist</option></select></div>
          <div class="so-field"><label>Hard Limits (CSV)</label><input id="sim-lim" class="so-input" placeholder="e.g. no_anal, no_oral"></div>
        </div>
        <div class="so-row" style="gap:14px;margin-bottom:10px;">
          <label class="so-check"><input type="checkbox" id="sim-scene"> In active OStim scene</label>
          <label class="so-check"><input type="checkbox" id="sim-bold"> NPC is Bold</label>
          <label class="so-check"><input type="checkbox" id="sim-worker"> Adult Worker</label>
          <label class="so-check"><input type="checkbox" id="sim-paid"> Worker Paid / Waived</label>
          <label class="so-check"><input type="checkbox" id="sim-stiff"> Bargain Stiffed</label>
          <button type="button" class="so-btn so-btn-primary so-btn-sm chim-btn" id="sim-run-btn">Simulate Gates</button>
        </div>
        <div id="sim-out"><div style="color:var(--so-muted);font-size:var(--so-fs-label);">Click <strong>Simulate Gates</strong> or pick a preset to inspect all 18 actions.</div></div>
      </div>
    `;

    const presets = {
      stranger: { name: 'Uthgerd', love: 0, aff: 5, des: 5, tru: 10, neg: 10, aro: 0, wit: 0, sko: 0, ori: 'straight', priv: 'discreet', lim: '', scene: false, bold: false, worker: false, paid: false, stiff: false },
      friend: { name: 'Ysolda', love: 25, aff: 45, des: 30, tru: 50, neg: 0, aro: 35, wit: 0, sko: 0, ori: 'bisexual', priv: 'discreet', lim: 'no_anal', scene: false, bold: false, worker: false, paid: false, stiff: false },
      lover: { name: 'Lydia', love: 90, aff: 85, des: 80, tru: 90, neg: 0, aro: 70, wit: 0, sko: 0, ori: 'bisexual', priv: 'discreet', lim: '', scene: false, bold: false, worker: false, paid: false, stiff: false },
      worker: { name: 'Camilla', love: 20, aff: 50, des: 25, tru: 35, neg: 0, aro: 15, wit: 0, sko: 0, ori: 'bisexual', priv: 'discreet', lim: '', scene: false, bold: false, worker: true, paid: false, stiff: false },
      skooma: { name: 'Vex', love: 5, aff: 15, des: 20, tru: 20, neg: 5, aro: 30, wit: 0, sko: 2, ori: 'bisexual', priv: 'opportunistic', lim: '', scene: false, bold: true, worker: false, paid: false, stiff: false },
      crowd: { name: 'Carlotta', love: 80, aff: 80, des: 80, tru: 80, neg: 0, aro: 60, wit: 3, sko: 0, ori: 'bisexual', priv: 'opportunistic', lim: '', scene: false, bold: false, worker: false, paid: false, stiff: false },
    };

    const runSim = async () => {
      const lims = $('sim-lim').value.split(',').map((s) => s.trim()).filter(Boolean);
      const body = {
        actor_name: $('sim-name').value.trim() || 'Test NPC',
        in_scene: $('sim-scene').checked,
        arousal: Number($('sim-aro').value || 0),
        witnesses: Number($('sim-wit').value || 0),
        skooma_stage: Number($('sim-sko').value || 0),
        bargain_blocked: $('sim-stiff').checked,
        worker_paid: $('sim-paid').checked,
        vector: {
          Love: Number($('sim-love').value || 0),
          Affection: Number($('sim-aff').value || 0),
          Desire: Number($('sim-des').value || 0),
          Trust: Number($('sim-tru').value || 0),
          Distrust: Number($('sim-neg').value || 0),
          Resentment: 0, Fear: 0, Hate: 0, Contempt: 0,
        },
        profile: {
          orientation: $('sim-ori').value,
          privacy_preference: $('sim-priv').value,
          is_bold: $('sim-bold').checked,
          is_worker: $('sim-worker').checked,
          hard_limits: lims,
        },
      };
      const res = await fetch(`${API}?action=gate_simulate`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });
      const data = await res.json();
      if (!data.ok) { $('sim-out').innerHTML = `<div style="color:var(--so-err);">${esc(data.error || 'Simulation failed.')}</div>`; return; }
      const eff = data.effective || {};
      const effBar = `<div class="gt-eff-bar">`
        + `<span class="gt-pill">Min Hug: ${eff.min_hug ?? '—'}</span>`
        + `<span class="gt-pill">Min Kiss: ${eff.min_kiss ?? '—'}</span>`
        + `<span class="gt-pill">Min Sex: ${eff.min_sex ?? '—'}</span>`
        + `<span class="gt-pill">Min Anal Trust: ${eff.min_anal ?? '—'}</span>`
        + `<span class="gt-pill">Eff Desire: ${eff.effective_desire ?? '—'} (+${eff.arousal_bonus ?? 0} arousal)</span>`
        + `<span class="gt-pill">Max Negative: ${eff.max_negative ?? 0}</span>`
        + `</div>`;
      const cards = (data.results || []).map((r) =>
        `<div class="gt-sim-card ${r.allowed ? 'allow' : 'block'}">`
        + `<div class="gt-sim-head"><strong style="font-size:var(--so-fs-body);color:var(--so-text);">${esc(r.action)}</strong>`
        + `<span class="so-badge ${r.allowed ? 'custom' : 'blocked'}">${r.allowed ? 'ALLOWED' : 'BLOCKED'}</span></div>`
        + `<div class="gt-sim-reason">${esc(r.reason)}</div></div>`
      ).join('');
      const injPills = (data.injections || []).map((inj) =>
        `<span class="gt-pill ${inj.enabled ? 'on' : 'off'}">${inj.enabled ? 'ON' : 'OFF'}: ${esc(inj.label)}</span>`
      ).join('');
      $('sim-out').innerHTML = effBar
        + `<div class="gt-sim-res">${cards}</div>`
        + (injPills ? `<div class="gt-group-title" style="margin-top:14px;">Prompt Injection Switches</div><div class="gt-eff-bar">${injPills}</div>` : '');
    };

    $('sim-run-btn').addEventListener('click', runSim);
    container.querySelectorAll('[data-sim-preset]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const p = presets[btn.dataset.simPreset];
        if (!p) return;
        $('sim-name').value = p.name; $('sim-love').value = p.love; $('sim-aff').value = p.aff;
        $('sim-des').value = p.des; $('sim-tru').value = p.tru; $('sim-neg').value = p.neg;
        $('sim-aro').value = p.aro; $('sim-wit').value = p.wit; $('sim-sko').value = String(p.sko);
        $('sim-ori').value = p.ori; $('sim-priv').value = p.priv; $('sim-lim').value = p.lim;
        $('sim-scene').checked = p.scene; $('sim-bold').checked = p.bold;
        $('sim-worker').checked = p.worker; $('sim-paid').checked = p.paid; $('sim-stiff').checked = p.stiff;
        runSim();
      });
    });
    runSim();
  }

  function renderGateContent() {
    const container = $('gt-content');
    const q = ($('gt-search').value || '').trim().toLowerCase();
    const modOnly = $('gt-mod-only').checked;

    $('gt-save-cat-btn').style.display = state.activeGateCat === 'simulator' ? 'none' : '';
    $('gt-reset-cat-btn').style.display = (state.activeGateCat === 'simulator' || state.activeGateCat === 'core_settings') ? 'none' : '';

    if (state.activeGateCat === 'simulator' && !q) {
      renderSimulatorPane(container);
      return;
    }
    if (state.activeGateCat === 'core_settings' && !q) {
      renderCoreSettingsPane(container, '');
      return;
    }

    const cat = state.tuningCats.find((c) => c.id === state.activeGateCat);
    $('gt-cat-title').textContent = q ? `Search results for "${q}"` : (cat ? cat.label : 'Rules');
    $('gt-cat-desc').textContent = q ? 'Filtering across all tuning rules.' : (cat ? cat.description : '');

    const filtered = state.tuningItems.filter((it) => {
      if (modOnly && !it.customized) return false;
      if (q) {
        return it.key.toLowerCase().includes(q)
          || it.label.toLowerCase().includes(q)
          || (it.description || '').toLowerCase().includes(q);
      }
      return it.category === state.activeGateCat;
    });

    if (!filtered.length) {
      container.innerHTML = '<div class="so-card" style="color:var(--so-muted);">No matching tuning rules.</div>';
      return;
    }

    container.innerHTML = filtered.map((it) => {
      const badge = it.customized ? '<span class="so-badge custom">Modified</span>' : '<span class="so-badge">Default</span>';
      const ctrl = it.type === 'bool'
        ? `<label class="gt-switch"><input type="checkbox" data-gt-key="${esc(it.key)}" data-gt-type="bool" ${it.value ? 'checked' : ''}><span>${it.value ? 'Enabled' : 'Disabled'}</span></label>`
        : `<input type="number" class="so-input gt-num" data-gt-key="${esc(it.key)}" data-gt-type="int" value="${esc(it.value)}" min="${esc(it.min)}" max="${esc(it.max)}" step="1">`
          + `<span class="gt-unit">${esc(it.unit || '')}</span>`;
      const defTxt = it.type === 'bool' ? (it.default ? 'on' : 'off') : `${it.default}${it.unit ? ' ' + it.unit : ''} (${it.min}–${it.max})`;
      return `<div class="gt-row ${it.customized ? 'is-custom' : ''}">`
        + `<div class="gt-meta">`
        + `<div><span class="pr-card-title">${esc(it.label)}</span> <span class="pr-key">${esc(it.key)}</span> ${badge}</div>`
        + `<p class="pr-desc" style="margin:2px 0 0;">${esc(it.description)} <span style="color:var(--so-muted);">Default: ${esc(defTxt)}.</span></p>`
        + `</div>`
        + `<div class="gt-ctrl">${ctrl}`
        + (it.customized ? `<button type="button" class="so-btn so-btn-danger so-btn-sm chim-btn" data-gt-reset="${esc(it.key)}">Reset</button>` : '')
        + `</div></div>`;
    }).join('');

    container.querySelectorAll('input[type="checkbox"][data-gt-key]').forEach((cb) => {
      cb.addEventListener('change', () => {
        const sp = cb.parentElement.querySelector('span');
        if (sp) sp.textContent = cb.checked ? 'Enabled' : 'Disabled';
      });
    });
  }

  $('gt-search').addEventListener('input', renderGateContent);
  $('gt-mod-only').addEventListener('change', renderGateContent);

  $('gt-content').addEventListener('click', async (e) => {
    const rb = e.target.closest('[data-gt-reset]');
    if (!rb) return;
    const k = rb.dataset.gtReset;
    const res = await fetch(`${API}?action=tuning_reset`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope: 'key', key: k }),
    });
    const data = await res.json();
    if (data.ok) { await loadGatesStudio(); setStatus('gt-status', `Reset "${k}" to default.`, 'ok'); }
    else setStatus('gt-status', data.error || 'Reset failed.', 'err');
  });

  $('gt-save-cat-btn').addEventListener('click', async () => {
    const container = $('gt-content');
    if (state.activeGateCat === 'core_settings' && !($('gt-search').value || '').trim()) {
      if (!SETTINGS_API) { setStatus('gt-status', 'Settings API unavailable.', 'err'); return; }
      const patch = {};
      container.querySelectorAll('[data-core-key]').forEach((el) => {
        const k = el.dataset.coreKey;
        const t = el.dataset.coreType;
        if (t === 'boolean') patch[k] = !!el.checked;
        else if (t === 'integer') patch[k] = Number.parseInt(el.value, 10);
        else if (t === 'number') patch[k] = Number.parseFloat(el.value);
        else if (t === 'llm_connector') { const v = Number.parseInt(el.value, 10); patch[k] = v === 0 ? null : v; }
        else patch[k] = el.value;
      });
      setStatus('gt-status', 'Saving core settings...');
      try {
        const res = await fetch(SETTINGS_API, {
          method: 'PATCH', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Chim-Request': 'plugins' },
          body: JSON.stringify(patch),
        });
        const data = await res.json();
        if (!res.ok) { setStatus('gt-status', data.error || 'Could not save core settings.', 'err'); return; }
        await loadCoreSettingsLive();
        renderGateContent();
        setStatus('gt-status', `Saved ${Object.keys(patch).length} core setting(s) live.`, 'ok');
      } catch (err) {
        setStatus('gt-status', 'Save failed: ' + (err.message || err), 'err');
      }
      return;
    }

    const updates = {};
    container.querySelectorAll('[data-gt-key]').forEach((el) => {
      updates[el.dataset.gtKey] = el.dataset.gtType === 'bool' ? !!el.checked : Number.parseInt(el.value, 10);
    });
    if (!Object.keys(updates).length) return;
    const res = await fetch(`${API}?action=tuning_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ updates }),
    });
    const data = await res.json();
    if (data.ok) { await loadGatesStudio(); setStatus('gt-status', `Saved ${Object.keys(updates).length} rule(s).`, 'ok'); }
    else setStatus('gt-status', data.error || 'Save failed.', 'err');
  });

  $('gt-reset-cat-btn').addEventListener('click', async () => {
    if (!confirm('Reset all rules in this category to defaults?')) return;
    const res = await fetch(`${API}?action=tuning_reset`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope: 'category', category: state.activeGateCat }),
    });
    const data = await res.json();
    if (data.ok) { await loadGatesStudio(); setStatus('gt-status', 'Section reset to defaults.', 'ok'); }
  });

  $('gt-reset-all-btn').addEventListener('click', async () => {
    if (!confirm('Reset EVERY tuning rule across all 6 categories to defaults?')) return;
    const res = await fetch(`${API}?action=tuning_reset`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scope: 'all' }),
    });
    const data = await res.json();
    if (data.ok) { await loadGatesStudio(); setStatus('gt-status', 'All tuning rules reset to defaults.', 'ok'); }
  });

  $('gt-import-file').addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    e.target.value = '';
    if (!file) return;
    try {
      const parsed = JSON.parse(await file.text());
      const res = await fetch(`${API}?action=import_customizations`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(parsed),
      });
      const data = await res.json();
      if (data.ok) {
        await loadGatesStudio();
        const imp = data.imported || {};
        setStatus('gt-status', `Imported preset: ${imp.tuning || 0} rules, ${imp.prompts || 0} prompts, ${imp.fertility || 0} fertility, ${imp.skooma || 0} skooma, ${imp.styles || 0} styles.`, 'ok');
      } else {
        setStatus('gt-status', data.error || 'Import failed.', 'err');
      }
    } catch (err) {
      setStatus('gt-status', 'Could not parse preset JSON: ' + (err.message || err), 'err');
    }
  });

  // ---- History Log Tab (v1.0.0) ----
  async function loadHistory(page = state.historyPage) {
    state.historyLoaded = true;
    state.historyPage = page;
    const params = new URLSearchParams({
      action: 'history_list',
      q: ($('hs-search').value || '').trim(),
      kind: ($('hs-kind').value || '').trim(),
      actor: ($('hs-actor').value || '').trim(),
      page: String(page),
      per_page: '40',
    });
    const res = await fetch(`${API}?${params.toString()}`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) {
      setStatus('hs-status', data.error || 'Could not load history.', 'err');
      return;
    }
    state.historyPages = data.pages || 1;
    const st = data.stats || {};
    const bk = st.by_kind || {};
    $('hs-stat-total').textContent = String(st.total ?? 0);
    $('hs-stat-starts').textContent = String(bk.scene_started ?? 0);
    $('hs-stat-orgasms').textContent = String(bk.actor_orgasm ?? 0);
    $('hs-stat-invites').textContent = String(bk.npc_invite ?? 0);
    const items = Array.isArray(data.items) ? data.items : [];
    if (!items.length) {
      $('hs-tbody').innerHTML = '<tr><td colspan="5" style="color:var(--so-muted);">No logged events match your filter yet.</td></tr>';
    } else {
      $('hs-tbody').innerHTML = items.map((r) => {
        const dt = r.at ? new Date(r.at * 1000).toLocaleString() : '—';
        const actors = Array.isArray(r.actors) ? r.actors.join(', ') : '';
        const sc = r.scene_name || r.scene_id || '—';
        return `<tr>`
          + `<td style="white-space:nowrap;font-size:var(--so-fs-label);color:var(--so-muted);">${esc(dt)}</td>`
          + `<td><span class="so-badge">${esc(r.kind || 'event')}</span>${r.npc_only ? ' <span class="so-badge imported_map">NPC</span>' : ''}</td>`
          + `<td>${esc(actors || '—')}</td>`
          + `<td>${esc(sc)}</td>`
          + `<td class="so-desc">${esc(r.summary || '')}</td>`
          + `</tr>`;
      }).join('');
    }
    $('hs-pager-info').textContent = `Page ${data.page} of ${state.historyPages} (${data.total} entries)`;
    $('hs-prev').disabled = data.page <= 1;
    $('hs-next').disabled = data.page >= state.historyPages;
    setStatus('hs-status', '');
  }
  $('hs-refresh-btn').addEventListener('click', () => loadHistory(1));
  $('hs-search').addEventListener('input', () => loadHistory(1));
  $('hs-kind').addEventListener('change', () => loadHistory(1));
  $('hs-actor').addEventListener('input', () => loadHistory(1));
  $('hs-prev').addEventListener('click', () => { if (state.historyPage > 1) loadHistory(state.historyPage - 1); });
  $('hs-next').addEventListener('click', () => { if (state.historyPage < state.historyPages) loadHistory(state.historyPage + 1); });
  $('hs-clear-btn').addEventListener('click', async () => {
    if (!confirm('Clear the entire saved history log for this playthrough?')) return;
    const res = await fetch(`${API}?action=history_clear`, { method: 'POST', credentials: 'same-origin' });
    const data = await res.json();
    if (data.ok) { loadHistory(1); setStatus('hs-status', 'History log cleared.', 'ok'); }
  });

  // ---- Workers & Physical Integrations (v1.1.0) ----
  const genBatchBtn = $('so-gen-batch-btn');
  if (genBatchBtn) {
    genBatchBtn.addEventListener('click', async () => {
      genBatchBtn.disabled = true;
      setStatus('so-form-status', 'Generating up to 5 missing scene descriptions...', '');
      try {
        const res = await fetch(`${API}?action=scene_generate`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ limit: 5 }),
        });
        const data = await res.json();
        if (data.ok) {
          setStatus('so-form-status', `Generated ${data.done ?? 0}, failed ${data.failed ?? 0}, remaining ${data.remaining ?? 0}.`, 'ok');
          await loadList(state.page);
        } else {
          setStatus('so-form-status', data.error || 'Batch generation failed.', 'err');
        }
      } catch (err) {
        setStatus('so-form-status', String(err.message || err), 'err');
      } finally {
        genBatchBtn.disabled = false;
      }
    });
  }

  async function loadIntegrations() {
    state.integrationsLoaded = true;
    await Promise.all([loadWorkersStatus(), loadPhysicalState()]);
  }

  async function loadWorkersStatus() {
    const res = await fetch(`${API}?action=workers_status`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) {
      setStatus('wk-status', data.error || 'Failed to load workers.', 'err');
      return;
    }
    const list = Array.isArray(data.workers) ? data.workers : [];
    $('wk-list').innerHTML = list.map((w) => `
      <div class="so-row" style="justify-content:space-between;border:1px solid var(--so-border,#333);border-radius:8px;padding:10px 12px;">
        <div>
          <strong>${esc(w.name)}</strong>
          <span class="so-badge ${w.enabled ? 'custom' : ''}" style="margin-left:6px;">${w.enabled ? 'enabled' : 'disabled'}</span>
          <span class="so-badge" style="margin-left:6px;">pending: ${esc(w.pending_units ?? 0)}</span>
          <div class="so-note" style="margin:4px 0 0;">${esc(w.description || '')}</div>
        </div>
        <div class="so-row" style="gap:6px;">
          <button type="button" class="so-btn so-btn-sm chim-btn" data-wk-wake="${esc(w.name)}">Wake Worker</button>
          <button type="button" class="so-btn so-btn-primary so-btn-sm chim-btn" data-wk-run="${esc(w.name)}">Run Small Batch (3)</button>
        </div>
      </div>
    `).join('');
  }

  async function loadPhysicalState() {
    const res = await fetch(`${API}?action=physical_state`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) {
      setStatus('ph-status', data.error || 'Failed to load physical state.', 'err');
      return;
    }
    const t = data.toggles || {};
    $('ph-toggles').innerHTML = [
      ['CBPC', t.cbpc_enabled],
      ['CBPC Flatscreen', t.cbpc_flatscreen_allow],
      ['Devious Devices', t.ddi_enabled],
      ['Acheron', t.acheron_enabled],
    ].map(([lbl, on]) => `<span class="so-badge ${on ? 'custom' : ''}">${esc(lbl)}: ${on ? 'on' : 'off'}</span>`).join('');

    const contacts = Object.values(data.contacts || {});
    $('ph-contacts').innerHTML = contacts.length
      ? contacts.map((c) => `<div><strong>${esc(c.name || ('#' + c.character_id))}</strong>: ${esc(c.action)} on ${esc(c.zone)}${c.blocked_by ? ' (blocked: ' + esc(c.blocked_by) + ')' : ''}</div>`).join('')
      : 'None active.';

    const devices = Object.values(data.devices || {});
    $('ph-devices').innerHTML = devices.length
      ? devices.map((d) => `<div><strong>${esc(d.name || ('#' + d.character_id))}</strong>: ${esc((d.devices || []).join(', ') || 'none')}</div>`).join('')
      : 'No worn devices tracked.';

    const defeats = Object.values(data.defeats || {});
    $('ph-defeats').innerHTML = defeats.length
      ? defeats.map((d) => `<div><strong>${esc(d.name || ('#' + d.character_id))}</strong>${d.auto_bound ? ' (bound)' : ''}</div>`).join('')
      : 'No active defeats.';
  }

  $('wk-refresh-btn').addEventListener('click', loadWorkersStatus);
  $('ph-refresh-btn').addEventListener('click', loadPhysicalState);
  $('wk-list').addEventListener('click', async (e) => {
    const wakeBtn = e.target.closest('[data-wk-wake]');
    if (wakeBtn) {
      const name = wakeBtn.dataset.wkWake;
      const res = await fetch(`${API}?action=worker_wake`, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name }),
      });
      const data = await res.json();
      setStatus('wk-status', data.ok ? `Wake signal sent to ${name} (woken=${data.woken}).` : (data.error || 'Wake failed.'), data.ok ? 'ok' : 'err');
      return;
    }
    const runBtn = e.target.closest('[data-wk-run]');
    if (runBtn) {
      const name = runBtn.dataset.wkRun;
      runBtn.disabled = true;
      setStatus('wk-status', `Running bounded batch (3) for ${name}...`, '');
      try {
        const res = await fetch(`${API}?action=worker_run`, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ name, max_units: 3 }),
        });
        const data = await res.json();
        if (data.ok && data.report) {
          const r = data.report;
          setStatus('wk-status', `${name}: status=${r.status}, done=${r.units_done ?? 0}, skipped=${r.units_skipped ?? 0}, failed=${r.units_failed ?? 0}, pending=${r.units_pending ?? 0}.`, 'ok');
          await loadWorkersStatus();
        } else {
          setStatus('wk-status', data.error || 'Run failed.', 'err');
        }
      } finally {
        runBtn.disabled = false;
      }
    }
  });
  document.querySelectorAll('[data-ph-clear]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const target = btn.dataset.phClear;
      const res = await fetch(`${API}?action=physical_clear`, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ target }),
      });
      const data = await res.json();
      setStatus('ph-status', data.ok ? `Cleared ${target}.` : (data.error || 'Clear failed.'), data.ok ? 'ok' : 'err');
      await loadPhysicalState();
    });
  });

  loadGenModelChoices();
  loadNpcProfiles();
  loadTagBanks();
  loadSpeakStyles();
})();
</script>
