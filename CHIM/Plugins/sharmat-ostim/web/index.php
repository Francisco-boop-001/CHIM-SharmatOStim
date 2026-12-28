<?php

/**
 * CHIM 4 embedded management UI for the ShARMAT OStim scene database.
 * Rendered inside CHIM's page shell ("frame": "shell") at /ui/plugin/sharmat-ostim/web/index.php.
 */
declare(strict_types=1);

$apiUrl = htmlspecialchars($web->baseUrl . 'api.php', ENT_QUOTES, 'UTF-8');
?>
<div id="sharmat-scenes-app" class="so-app" data-api="<?= $apiUrl ?>">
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
    .so-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 16px; }
    .so-title { margin: 0; font-size: 1.45rem; font-weight: 650; color: #f4f5fa; }
    .so-sub { margin: 4px 0 0; font-size: 0.9rem; color: #9ea6bd; }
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
    }
    .so-textarea { min-height: 76px; resize: vertical; }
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
    .so-desc { max-width: 520px; color: #dde2ee; line-height: 1.4; }
    .so-pager { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; font-size: 0.84rem; color: #a5aec4; }
  </style>

  <div class="so-head">
    <div>
      <h2 class="so-title">ShARMAT OStim Scene Database</h2>
      <p class="so-sub">Browse, edit, and upload OStim scene descriptions so NPCs know the exact position and act in play.</p>
    </div>
    <div class="so-row">
      <a class="so-btn" href="<?= $apiUrl ?>?action=export" download="sharmat-ostim-scenes-export.json">Export JSON Backup</a>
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
        Import OStim <code>scenes</code> Folder
        <input id="so-folder-input" class="so-file-hidden" type="file" webkitdirectory multiple>
      </label>
      <label class="so-btn">
        Upload JSON / Bundle / ZIP / CSV
        <input id="so-file-input" class="so-file-hidden" type="file" accept=".json,.zip,.csv" multiple>
      </label>
      <label class="so-check">
        <input id="so-overwrite" type="checkbox">
        Overwrite existing custom edits
      </label>
    </div>
    <div class="so-progress-wrap" id="so-progress-wrap"><div class="so-progress-bar" id="so-progress-bar"></div></div>
    <div class="so-status" id="so-import-status"></div>
    <p class="so-note">
      JSON bundles (including large merged files and <code>scene_defaults.json</code> maps) and whole OStim <code>scenes</code> folders are chunked locally in your browser in 250-scene batches, so PHP's upload size limit does not apply. Add any new animation pack anytime — custom edits are preserved unless you check overwrite.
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
      <select id="so-filter-modpack" class="so-select"><option value="">All Modpacks</option></select>
      <select id="so-filter-source" class="so-select">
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

<script>
(() => {
  const root = document.getElementById('sharmat-scenes-app');
  if (!root) return;
  const API = root.dataset.api;
  const state = { page: 1, pages: 1, perPage: 40, items: [] };
  const $ = (id) => document.getElementById(id);

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  function setStatus(id, msg, kind = '') {
    const el = $(id);
    el.textContent = msg;
    el.className = 'so-status' + (kind ? ' ' + kind : '');
  }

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
      $('so-tbody').innerHTML = '<tr><td colspan="5" style="color:#959eb8;">No scenes match the current filter. Import an OStim folder or upload a bundle above to get started.</td></tr>';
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
      } catch (_) { /* skip malformed JSON */ }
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

  loadList(1);
})();
</script>
