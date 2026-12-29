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
<div id="sharmat-scenes-app" class="so-app" data-api="<?= $apiUrl ?>" data-settings-api="<?= $settingsApiUrl ?>">
  <style>
    .so-app {
      font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      color: #e6e8f0;
      max-width: 1240px;
      margin: 0 auto;
      padding: 18px 20px 36px;
      box-sizing: border-box;
    }
    .so-app * { box-sizing: border-box; }
    .so-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 14px; }
    .so-title { margin: 0; font-size: 1.45rem; font-weight: 650; color: #f4f5fa; }
    .so-sub { margin: 4px 0 0; font-size: 0.9rem; color: #9ea6bd; }
    .so-tabs { display: flex; gap: 8px; margin-bottom: 16px; border-bottom: 1px solid #2b3248; padding-bottom: 10px; }
    .so-tab {
      padding: 8px 16px;
      border-radius: 7px;
      border: 1px solid #2f3854;
      background: #171b27;
      color: #aab3cb;
      font-size: 0.9rem;
      font-weight: 600;
      cursor: pointer;
    }
    .so-tab:hover { background: #22283a; color: #e8ecf6; }
    .so-tab.active { background: #4a63d8; border-color: #5b74e8; color: #fff; }
    .so-panel { display: none; }
    .so-panel.active { display: block; }
    .so-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 16px; }
    .so-stat {
      background: #1a1f2e;
      border: 1px solid #2b3248;
      border-radius: 8px;
      padding: 10px 12px;
    }
    .so-stat-val { font-size: 1.35rem; font-weight: 700; color: #f4f5fa; }
    .so-stat-lbl { font-size: 0.78rem; color: #959eb8; margin-top: 2px; }
    .so-card {
      background: #171b27;
      border: 1px solid #2b3248;
      border-radius: 10px;
      padding: 14px 16px;
      margin-bottom: 16px;
    }
    .so-card h3 { margin: 0 0 10px; font-size: 1rem; color: #f0f2f8; }
    .so-card h4 { margin: 14px 0 8px; font-size: 0.88rem; color: #c7d1ec; text-transform: uppercase; letter-spacing: 0.04em; }
    .so-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .so-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
    .so-field { display: flex; flex-direction: column; gap: 4px; margin-bottom: 10px; }
    .so-field label { font-size: 0.8rem; color: #aab2c8; }
    .so-input, .so-select, .so-textarea {
      background: #10141f;
      border: 1px solid #303852;
      color: #edf0f7;
      border-radius: 6px;
      padding: 7px 10px;
      font-size: 0.88rem;
      font-family: inherit;
      width: 100%;
    }
    .so-textarea { min-height: 70px; resize: vertical; }
    .so-textarea-sm { min-height: 50px; }
    .so-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 7px 13px;
      border-radius: 6px;
      border: 1px solid #3b4668;
      background: #232a3e;
      color: #eef1f8;
      font-size: 0.86rem;
      font-weight: 500;
      cursor: pointer;
      text-decoration: none;
    }
    .so-btn:hover { background: #2d3650; }
    .so-btn-primary { background: #4a63d8; border-color: #5b74e8; color: #fff; }
    .so-btn-primary:hover { background: #5a73e6; }
    .so-btn-danger { background: #4a2029; border-color: #7a2f3d; color: #ffd4dc; }
    .so-btn-danger:hover { background: #5e2733; }
    .so-btn-sm { padding: 4px 8px; font-size: 0.78rem; }
    .so-file-hidden { display: none; }
    .so-note { font-size: 0.8rem; color: #959eb8; margin-top: 8px; line-height: 1.45; }
    .so-check { display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; color: #c7cee0; }
    .so-progress-wrap {
      margin-top: 10px;
      background: #10141f;
      border: 1px solid #2b3248;
      border-radius: 6px;
      height: 10px;
      overflow: hidden;
      display: none;
    }
    .so-progress-bar { height: 100%; width: 0%; background: #4a63d8; transition: width 0.15s ease; }
    .so-status { margin-top: 8px; font-size: 0.84rem; color: #b9c2d8; min-height: 1.1em; }
    .so-status.ok { color: #7ce3a2; }
    .so-status.err { color: #ff9ba9; }
    .so-preview {
      background: #10141f;
      border: 1px dashed #323c59;
      border-radius: 6px;
      padding: 8px 10px;
      font-size: 0.84rem;
      color: #c8d0e6;
      margin-bottom: 10px;
    }
    .so-table-wrap { overflow-x: auto; }
    table.so-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
    table.so-table th, table.so-table td {
      border-bottom: 1px solid #252c40;
      padding: 8px 10px;
      text-align: left;
      vertical-align: top;
    }
    table.so-table th { color: #9ea8c3; font-weight: 600; background: #141824; position: sticky; top: 0; }
    .so-id { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.8rem; color: #a7c0ff; word-break: break-all; }
    .so-badge {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 0.72rem;
      font-weight: 600;
      background: #262e45;
      color: #c7d1ec;
      white-space: nowrap;
    }
    .so-badge.custom { background: #264838; color: #9be8c1; }
    .so-badge.imported_map { background: #3e2e5c; color: #d9c1ff; }
    .so-badge.merged { background: #28425c; color: #a7d5ff; }
    .so-badge.pregnant { background: #593550; color: #ffcae8; }
    .so-badge.recovery { background: #284c4c; color: #a8f0e8; }
    .so-badge.cycle { background: #494127; color: #ffe7a3; }
    .so-badge.sk-1 { background: #2c4a3e; color: #9af0c8; }
    .so-badge.sk-2 { background: #5a2b5e; color: #f6b8ff; }
    .so-badge.sk-3 { background: #5d2b2b; color: #ffb3b3; }
    .so-badge.sk-haze { background: #3b2d5c; color: #cfb8ff; }
    .so-desc { max-width: 520px; color: #dde2ee; line-height: 1.4; }
    .so-pager { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; font-size: 0.84rem; color: #a5aec4; }
  </style>

  <div class="so-head">
    <div>
      <h2 class="so-title">ShARMAT OStim, Profiles, Fertility &amp; Skooma</h2>
      <p class="so-sub">Manage OStim scene descriptions, per-NPC sexual personalities &amp; kinks, Fertility Mode Reloaded / FMR NG, and Skooma &amp; substance states.</p>
    </div>
    <div class="so-row">
      <a class="so-btn" href="<?= $apiUrl ?>?action=export" download="sharmat-ostim-scenes-export.json">Export Scenes JSON</a>
    </div>
  </div>

  <div class="so-tabs">
    <button type="button" class="so-tab active" data-tab="scenes">OStim Scenes</button>
    <button type="button" class="so-tab" data-tab="profiles">NPC Profiles</button>
    <button type="button" class="so-tab" data-tab="fertility">Fertility &amp; Pregnancy</button>
    <button type="button" class="so-tab" data-tab="skooma">Skooma &amp; Substances</button>
    <button type="button" class="so-tab" data-tab="prompts">Prompts &amp; Tuning</button>
  </div>

  <!-- ==================== TAB 1: OSTIM SCENES ==================== -->
  <div id="so-panel-scenes" class="so-panel active">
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
        <button type="button" class="so-btn so-btn-primary" id="so-save-btn">Save Scene</button>
        <button type="button" class="so-btn" id="so-clear-btn">Clear Form</button>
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
        <button type="button" class="so-btn" id="so-filter-reset">Clear Filters</button>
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
            <tr><td colspan="5" style="color:#959eb8;">Loading scenes...</td></tr>
          </tbody>
        </table>
      </div>
      <div class="so-pager">
        <span id="so-pager-info">—</span>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-sm" id="so-prev">Prev</button>
          <button type="button" class="so-btn so-btn-sm" id="so-next">Next</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 2: NPC PROFILES ==================== -->
  <div id="so-panel-profiles" class="so-panel">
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
          <label for="so-gen-model" style="font-size:0.8rem; color:#aab2c8; white-space:nowrap;">Generator Model</label>
          <select id="so-gen-model" class="so-select" style="width:auto; max-width:300px;" title="Profile Generator Model">
            <option value="0">Global Default</option>
          </select>
          <button type="button" class="so-btn so-btn-primary" id="np-batch-btn">Batch Generate Missing</button>
          <button type="button" class="so-btn" id="np-refresh-btn">Refresh</button>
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
            <tr><td colspan="6" style="color:#959eb8;">Open this tab to load NPC profiles.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="so-card" id="np-editor-card" style="display:none; padding:0; overflow:hidden;">
      <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 14px; background:#141824; border-bottom:1px solid #2b3248;">
        <strong id="np-editor-title">Editing NPC</strong>
        <button type="button" class="so-btn so-btn-sm" id="np-editor-close">Close Editor</button>
      </div>
      <iframe id="np-editor-frame" style="width:100%; height:780px; border:0; background:#111520;"></iframe>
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
        <button type="button" class="so-btn so-btn-primary" id="np-bank-save">Save Tag Banks</button>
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
          <button type="button" class="so-btn so-btn-sm" id="ss-new-btn">+ New Custom Style</button>
          <button type="button" class="so-btn so-btn-danger so-btn-sm" id="ss-reset-all-btn">Reset All</button>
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
        <button type="button" class="so-btn so-btn-primary" id="ss-save-btn">Save Style</button>
        <button type="button" class="so-btn so-btn-danger" id="ss-del-btn">Reset / Delete</button>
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
        <button type="button" class="so-btn" id="fert-refresh-btn">Refresh</button>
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
            <tr><td colspan="5" style="color:#959eb8;">No fertility events received in this save yet.</td></tr>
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
        <button type="button" class="so-btn so-btn-primary" id="fert-save-btn">Save Prompts</button>
        <button type="button" class="so-btn so-btn-danger" id="fert-reset-btn">Reset to Defaults</button>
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
        <button type="button" class="so-btn" id="sk-refresh-btn">Refresh</button>
      </div>
      <div class="so-row" style="margin-bottom:10px;">
        <input id="sk-test-name" class="so-input" type="text" placeholder="NPC name (or leave blank for Player)" style="max-width:240px;">
        <select id="sk-test-target" class="so-select" style="max-width:130px;">
          <option value="player">Player</option>
          <option value="npc">NPC</option>
        </select>
        <button type="button" class="so-btn so-btn-sm" id="sk-test-l1">Dose L1</button>
        <button type="button" class="so-btn so-btn-sm" id="sk-test-l2">Dose L2 (Wired)</button>
        <button type="button" class="so-btn so-btn-sm" id="sk-test-l3">Trigger Withdrawal</button>
        <button type="button" class="so-btn so-btn-sm" id="sk-test-sap">Sleeping Tree Sap</button>
        <button type="button" class="so-btn so-btn-danger so-btn-sm" id="sk-test-sober">Sober</button>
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
            <tr><td colspan="8" style="color:#959eb8;">No active Skooma or substance states in this save yet.</td></tr>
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
        <button type="button" class="so-btn so-btn-primary" id="sk-save-prompts-btn">Save Skooma Prompts</button>
        <button type="button" class="so-btn so-btn-danger" id="sk-reset-prompts-btn">Reset to Defaults</button>
        <span class="so-status" id="sk-prompt-status" style="margin-top:0;"></span>
      </div>
    </div>
  </div>

  <!-- ==================== TAB 5: PROMPTS & TUNING STUDIO ==================== -->
  <div id="so-panel-prompts" class="so-panel">
    <style>
      .pr-studio { display: grid; grid-template-columns: 235px minmax(0, 1fr); gap: 14px; align-items: start; }
      @media (max-width: 820px) { .pr-studio { grid-template-columns: 1fr; } }
      .pr-nav { background: #141824; border: 1px solid #2b3248; border-radius: 10px; padding: 8px; display: flex; flex-direction: column; gap: 4px; position: sticky; top: 10px; }
      .pr-cat-btn {
        display: flex; justify-content: space-between; align-items: center; gap: 8px; width: 100%;
        text-align: left; background: transparent; border: 1px solid transparent; color: #c9d1e6;
        border-radius: 7px; padding: 8px 10px; font-size: 0.84rem; cursor: pointer;
      }
      .pr-cat-btn:hover { background: #1d2336; }
      .pr-cat-btn.active { background: #263156; border-color: #4a63d8; color: #fff; font-weight: 600; }
      .pr-cat-count { font-size: 0.72rem; color: #95a0be; white-space: nowrap; }
      .pr-cat-count.mod { color: #7ce3a2; font-weight: 600; }
      .pr-card { background: #141824; border: 1px solid #2b3248; border-radius: 9px; padding: 12px 14px; margin-bottom: 10px; }
      .pr-card.is-custom { border-color: #3a6b52; }
      .pr-card-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 4px; }
      .pr-card-title { font-size: 0.92rem; font-weight: 600; color: #f0f3fc; }
      .pr-key { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.75rem; color: #8fb0ff; }
      .pr-desc { font-size: 0.8rem; color: #9aa4be; margin: 0 0 8px; }
      .pr-chips { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 8px; }
      .pr-chip {
        background: #1c243b; border: 1px solid #334066; color: #b7c8ff; border-radius: 999px;
        padding: 2px 8px; font-size: 0.72rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; cursor: pointer;
      }
      .pr-chip:hover { background: #2b3759; color: #fff; }
      .pr-preview { margin-top: 8px; background: #0f131f; border: 1px dashed #323c59; border-radius: 6px; padding: 7px 10px; font-size: 0.8rem; color: #cdd6ef; display: none; white-space: pre-wrap; }
    </style>

    <div class="so-card">
      <div class="so-row" style="justify-content:space-between;">
        <div class="so-row" style="flex:1;">
          <input id="pr-search" class="so-input" type="search" placeholder="Search all prompts, cues, actions, or keys..." style="max-width:320px;">
          <label class="so-check"><input type="checkbox" id="pr-mod-only"> Modified only</label>
        </div>
        <div class="so-row">
          <button type="button" class="so-btn so-btn-primary so-btn-sm" id="pr-save-cat-btn">Save Category</button>
          <button type="button" class="so-btn so-btn-sm" id="pr-reset-cat-btn">Reset Category</button>
          <a class="so-btn so-btn-sm" href="<?= $apiUrl ?>?action=export_customizations" download="sharmat-ostim-customizations.json">Export Preset JSON</a>
          <label class="so-btn so-btn-sm">
            Import Preset JSON
            <input type="file" id="pr-import-file" class="so-file-hidden" accept=".json,application/json">
          </label>
          <button type="button" class="so-btn so-btn-danger so-btn-sm" id="pr-reset-all-btn">Reset All</button>
        </div>
      </div>
      <div class="so-status" id="pr-status"></div>
    </div>

    <div class="pr-studio">
      <nav class="pr-nav" id="pr-cat-nav">
        <div style="color:#959eb8;font-size:0.82rem;padding:8px;">Loading categories...</div>
      </nav>
      <div>
        <div id="pr-cat-header" class="so-card" style="padding:10px 14px;margin-bottom:10px;">
          <strong id="pr-cat-title" style="color:#f4f6fc;">Prompts &amp; Tuning</strong>
          <div id="pr-cat-desc" style="font-size:0.82rem;color:#9aa4be;margin-top:2px;">Select a category on the left to inspect and edit every prompt, action description, and turn cue.</div>
        </div>
        <div id="pr-list"></div>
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
  const state = { page: 1, pages: 1, perPage: 40, items: [], fertLoaded: false, profilesLoaded: false, skoomaLoaded: false, promptsLoaded: false, genModelLoaded: false, npcItems: [], promptCats: [], promptItems: [], activePromptCat: 'in_scene' };
  const $ = (id) => document.getElementById(id);

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  function setStatus(id, msg, kind = '') {
    const el = $(id);
    el.textContent = msg;
    el.className = 'so-status' + (kind ? ' ' + kind : '');
  }

  // ---- Tabs ----
  document.querySelectorAll('.so-tab').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.tab;
      document.querySelectorAll('.so-tab').forEach((b) => b.classList.toggle('active', b === btn));
      document.querySelectorAll('.so-panel').forEach((p) => p.classList.toggle('active', p.id === 'so-panel-' + target));
      if (target === 'fertility' && !state.fertLoaded) {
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
      $('so-tbody').innerHTML = `<tr><td colspan="5" style="color:#ff9ba9;">${esc(data.error || 'Failed to load scenes.')}</td></tr>`;
      return;
    }
    state.items = data.items || [];
    state.pages = data.pages || 1;
    updateStats(data.stats);

    if (state.items.length === 0) {
      $('so-tbody').innerHTML = '<tr><td colspan="5" style="color:#959eb8;">No scenes match the current filter. Upload a JSON bundle or import an OStim folder above.</td></tr>';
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
              <button type="button" class="so-btn so-btn-sm" data-edit="${idx}">Edit</button>
              <button type="button" class="so-btn so-btn-danger so-btn-sm" data-del="${esc(row.scene_id)}">Delete</button>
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
      for (const sec of (data.sections || [])) {
        for (const s of (sec.settings || [])) {
          if (s.key === 'profile_llm_connector') savedVal = Number(s.value || 0);
        }
      }
      sel.innerHTML = '<option value="0">Global Default</option>'
        + rows.map((r) => `<option value="${Number(r.id)}">${esc(r.label || ('#' + r.id))}</option>`).join('');
      sel.value = String(savedVal);
    } catch (_) { /* ignore */ }
  }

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
      $('np-tbody').innerHTML = `<tr><td colspan="6" style="color:#ff9ba9;">${esc(data.error || 'Failed to load NPCs.')}</td></tr>`;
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
      $('np-tbody').innerHTML = '<tr><td colspan="6" style="color:#959eb8;">No NPCs match the current filter.</td></tr>';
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
            <button type="button" class="so-btn so-btn-sm" data-np-edit="${n.character_id}" data-np-name="${esc(n.name)}">Edit</button>
            <button type="button" class="so-btn so-btn-sm" data-np-gen="${n.character_id}" data-np-name="${esc(n.name)}">AI Gen</button>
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
      setStatus('np-status', `Generating profile for ${genBtn.dataset.npName}...`);
      const res = await fetch(`${API}?action=npc_generate`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ character_id: cid, force: true }),
      });
      const data = await res.json();
      setStatus('np-status', data.ok ? `Generated AI profile for ${genBtn.dataset.npName}.` : `${genBtn.dataset.npName}: ${data.error || data.status}`, data.ok ? 'ok' : 'err');
      loadNpcProfiles();
    }
  });

  $('np-batch-btn').addEventListener('click', async () => {
    const missing = state.npcItems.filter((n) => !n.has_profile);
    if (!missing.length) {
      setStatus('np-status', 'No missing profiles in the current list.', 'ok');
      return;
    }
    if (!confirm(`Generate AI intimacy profiles for ${missing.length} NPC(s) without one? (Minors and manual profiles are always skipped.)`)) return;
    $('np-progress-wrap').style.display = 'block';
    let ok = 0, skipped = 0, failed = 0;
    for (let i = 0; i < missing.length; i++) {
      const npc = missing[i];
      $('np-progress-bar').style.width = (((i + 1) / missing.length) * 100) + '%';
      setStatus('np-status', `Generating ${i + 1}/${missing.length}: ${npc.name}...`);
      const res = await fetch(`${API}?action=npc_generate`, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ character_id: npc.character_id, force: false }),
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
      const cls = act ? 'so-btn so-btn-sm so-btn-primary' : 'so-btn so-btn-sm';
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
        $('fert-tbody').innerHTML = '<tr><td colspan="5" style="color:#959eb8;">No fertility events received in this save yet.</td></tr>';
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
      $('sk-tbody').innerHTML = '<tr><td colspan="8" style="color:#959eb8;">No active Skooma or substance states in this save yet.</td></tr>';
      return;
    }
    $('sk-tbody').innerHTML = actors.map((a) => {
      const bCls = a.sap_haze && a.stage === 1 ? 'sk-haze' : ('sk-' + a.stage);
      const payloadBase = JSON.stringify({ is_player: !!a.is_player, character_id: a.character_id || 0, name: a.name || '' });
      const bg = a.bargain_status || 'none';
      const bgBadge = bg === 'stiffed' ? '<span class="so-badge sk-3">stiffed</span>'
        : bg === 'owed' || bg === 'in_scene_owed' ? `<span class="so-badge sk-2">${esc(bg)}</span>`
        : bg === 'paid_upfront' || bg === 'settled' ? `<span class="so-badge sk-1">${esc(bg)}</span>`
        : '<span style="color:#77819b;">—</span>';
      const npcExtras = (!a.is_player && a.character_id > 0)
        ? `<button type="button" class="so-btn so-btn-sm" data-sk-op="give_bottle" data-sk-actor='${esc(payloadBase)}' title="Simulate handing over a Skooma bottle">Bottle</button>
           <button type="button" class="so-btn so-btn-sm" data-sk-op="test_idle" data-sk-actor='${esc(payloadBase)}' title="Trigger stage idle & SpeedMult in-game">FX</button>
           <button type="button" class="so-btn so-btn-sm" data-sk-op="test_bark" data-sk-actor='${esc(payloadBase)}' title="Trigger short withdrawal craving bark">Bark</button>`
        : '';
      return `<tr>
        <td>${esc(a.is_player ? (a.name || 'Player') + ' (Player)' : (a.name || 'NPC #' + a.character_id))}</td>
        <td><span class="so-badge ${bCls}">L${esc(a.stage)} ${esc(a.stage_label)}</span>${a.addicted ? ' <span class="so-badge sk-3">addicted</span>' : ''}</td>
        <td>${esc(a.substance_label || a.substance)}</td>
        <td>${esc(a.hours_left ?? 0)}h</td>
        <td>${esc(a.doses_72h ?? 0)}</td>
        <td>${bgBadge}</td>
        <td style="font-size:0.78rem;color:#b7c1db;">${esc(skTtsSummary(a, fxOn, tempo))}</td>
        <td>
          <div class="so-row" style="gap:4px;">
            <button type="button" class="so-btn so-btn-sm" data-sk-op="set_stage" data-sk-stage="1" data-sk-sub="skooma" data-sk-actor='${esc(payloadBase)}'>L1</button>
            <button type="button" class="so-btn so-btn-sm" data-sk-op="set_stage" data-sk-stage="2" data-sk-sub="redwater_skooma" data-sk-actor='${esc(payloadBase)}'>L2</button>
            <button type="button" class="so-btn so-btn-sm" data-sk-op="set_stage" data-sk-stage="3" data-sk-sub="skooma" data-sk-actor='${esc(payloadBase)}'>L3</button>
            <button type="button" class="so-btn so-btn-sm" data-sk-op="set_stage" data-sk-stage="1" data-sk-sub="sleeping_tree_sap" data-sk-actor='${esc(payloadBase)}'>Sap</button>
            ${npcExtras}
            <button type="button" class="so-btn so-btn-danger so-btn-sm" data-sk-op="sober" data-sk-actor='${esc(payloadBase)}'>Sober</button>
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
      return `<button type="button" class="pr-cat-btn ${c.id === state.activePromptCat ? 'active' : ''}" data-pr-cat="${esc(c.id)}">`
        + `<span>${esc(c.label)}</span>`
        + `<span class="pr-cat-count ${modCount > 0 ? 'mod' : ''}">${esc(badge)}</span>`
        + `</button>`;
    }).join('');
    nav.innerHTML = html + `<div style="border-top:1px solid #262e45;margin-top:6px;padding-top:6px;">`
      + `<button type="button" class="pr-cat-btn" id="pr-jump-styles"><span>Speak Styles (20 × 4)</span><span class="pr-cat-count">→</span></button>`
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
      $('pr-list').innerHTML = '<div class="so-card" style="color:#959eb8;">No matching prompts.</div>';
      return;
    }

    $('pr-list').innerHTML = filtered.map((it) => {
      const wrap = it.store === 'registry' ? ['{', '}'] : ['{{', '}}'];
      const chips = (it.placeholders || []).map((p) =>
        `<button type="button" class="pr-chip" data-pr-insert="${esc(wrap[0] + p + wrap[1])}" data-pr-key="${esc(it.key)}">${esc(wrap[0] + p + wrap[1])}</button>`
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
        + `<button type="button" class="so-btn so-btn-primary so-btn-sm" data-pr-save="${esc(it.key)}" data-pr-store="${esc(it.store)}">Save</button>`
        + `<button type="button" class="so-btn so-btn-sm" data-pr-prev="${esc(it.key)}" data-pr-store="${esc(it.store)}">Preview</button>`
        + `<button type="button" class="so-btn so-btn-danger so-btn-sm" data-pr-reset="${esc(it.key)}" data-pr-store="${esc(it.store)}">Reset</button>`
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
        setStatus('pr-status', `Imported preset: ${imp.prompts || 0} prompts, ${imp.fertility || 0} fertility, ${imp.skooma || 0} skooma, ${imp.styles || 0} styles.`, 'ok');
      } else {
        setStatus('pr-status', data.error || 'Import failed.', 'err');
      }
    } catch (err) {
      setStatus('pr-status', 'Could not parse preset JSON: ' + (err.message || err), 'err');
    }
  });

  loadList(1);
})();
</script>
