<?php

/**
 * Native CHIM 4 NPC Editor tab ("npc_tab": "Intimacy").
 * Loaded inside CHIM's NPC Editor iframe with ?character_id=<id>&chim_embed=1.
 * Uses .plugin-web-page as its root so npc-editor.js auto-sizes the frame cleanly.
 */
declare(strict_types=1);

$apiUrl = htmlspecialchars($web->baseUrl . 'api.php', ENT_QUOTES, 'UTF-8');
$settingsApiRaw = preg_replace('#/plugin/[^/]+/?$#', '/plugins/' . rawurlencode($web->pluginId) . '/settings?for=web', rtrim($web->apiBase, '/'));
$settingsApiUrl = htmlspecialchars(is_string($settingsApiRaw) ? $settingsApiRaw : '', ENT_QUOTES, 'UTF-8');
$charId = max(0, (int) ($_GET['character_id'] ?? 0));
?>
<div id="so-npc-tab" class="plugin-web-page so-npc-wrap" data-scale="prisma" data-api="<?= $apiUrl ?>" data-settings-api="<?= $settingsApiUrl ?>" data-cid="<?= $charId ?>">
  <style>
    #so-npc-tab {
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
      --so-font-title: var(--chim-font-title, 'MagicCards', Georgia, serif);
      --so-font-body: var(--chim-font-body, 'Segoe UI', system-ui, -apple-system, sans-serif);

      /* Default PrismaUI scale for Skyrim overlay readability */
      --son-fs-body: 1rem;
      --son-fs-label: 0.9rem;
      --son-fs-title: 1.4rem;
      --son-fs-head: 1.15rem;
      --son-ctrl-h: 44px;
      --son-ctrl-sm-h: 38px;
      --son-pad-card: 18px 20px;
      --son-check-sz: 22px;

      font-family: var(--so-font-body);
      font-size: var(--son-fs-body);
      line-height: 1.45;
      color: var(--so-text);
      padding: 16px 18px 28px;
      background: var(--so-bg);
      box-sizing: border-box;
    }
    #so-npc-tab[data-scale="standard"] {
      --son-fs-body: 0.94rem;
      --son-fs-label: 0.84rem;
      --son-fs-title: 1.2rem;
      --son-fs-head: 1.02rem;
      --son-ctrl-h: 38px;
      --son-ctrl-sm-h: 32px;
      --son-pad-card: 14px 16px;
      --son-check-sz: 18px;
    }
    #so-npc-tab * { box-sizing: border-box; }
    .son-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; }
    .son-title {
      margin: 0;
      font-family: var(--so-font-title);
      font-size: var(--son-fs-title);
      font-weight: normal;
      word-spacing: 0.14em;
      color: var(--so-gold);
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
    }
    .son-meta { font-size: var(--son-fs-label); color: var(--so-muted); margin-top: 3px; }
    .son-badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 999px;
      font-family: var(--so-font-body);
      font-size: var(--son-fs-label);
      font-weight: 600;
      background: var(--so-s2);
      border: 1px solid var(--so-border);
      color: var(--so-text);
    }
    .son-badge.ai { background: var(--so-sel-bg); border-color: #9e6b35; color: var(--so-sel-text); }
    .son-badge.user { background: #1e3b2b; border-color: #4c996b; color: #9be8c1; }
    .son-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .son-actionbar {
      display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
      background: var(--so-s1); border: 1px solid var(--so-border); border-radius: 10px;
      padding: 12px 14px; margin-bottom: 12px;
    }
    .son-scale-seg {
      display: inline-flex; border: 1px solid var(--so-border); border-radius: 8px;
      background: var(--so-s3); padding: 3px; gap: 3px;
    }
    #so-npc-tab .son-scale-btn {
      min-height: calc(var(--son-ctrl-sm-h) - 2px); padding: 4px 12px; border: 1px solid transparent; border-radius: 6px;
      background: transparent; color: var(--so-muted); font-family: var(--so-font-body); font-size: var(--son-fs-label); font-weight: 600; cursor: pointer;
    }
    #so-npc-tab .son-scale-btn.active { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
    .son-card { background: var(--so-s1); border: 1px solid var(--so-border); border-radius: 10px; padding: var(--son-pad-card); margin-bottom: 14px; }
    .son-card h4 {
      margin: 0 0 12px;
      font-family: var(--so-font-title);
      font-size: var(--son-fs-head);
      font-weight: normal;
      word-spacing: 0.14em;
      color: var(--so-gold);
    }
    .son-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
    .son-field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 10px; }
    .son-field label { font-size: var(--son-fs-label); color: var(--so-muted); font-weight: 600; }
    #so-npc-tab .son-input,
    #so-npc-tab .son-select,
    #so-npc-tab .son-textarea {
      width: 100%; background: var(--so-bg); border: 1px solid var(--so-line-strong); color: var(--so-text);
      border-radius: 7px; padding: 8px 12px; min-height: var(--son-ctrl-h); font-size: var(--son-fs-body); font-family: var(--so-font-body);
    }
    #so-npc-tab .son-input:focus-visible,
    #so-npc-tab .son-select:focus-visible,
    #so-npc-tab .son-textarea:focus-visible { outline: 2px solid var(--so-accent-bright); outline-offset: 1px; border-color: var(--so-accent); }
    #so-npc-tab .son-textarea { min-height: 110px; resize: vertical; line-height: 1.45; }
    #so-npc-tab .son-textarea-sm { min-height: 72px; }
    #so-npc-tab .son-btn {
      display: inline-flex; align-items: center; justify-content: center;
      min-height: var(--son-ctrl-h); padding: 8px 16px; border-radius: 7px;
      border: 1px solid var(--so-sec-border); background: var(--so-sec-bg); color: var(--so-text);
      font-family: var(--so-font-body); font-size: var(--son-fs-body); font-weight: 600; cursor: pointer;
      transition: background-color 160ms cubic-bezier(0.22, 1, 0.36, 1), border-color 160ms cubic-bezier(0.22, 1, 0.36, 1), color 160ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    #so-npc-tab .son-btn:hover { background: var(--so-sec-hover); border-color: var(--so-gold); color: #fff; }
    #so-npc-tab .son-btn-sm { min-height: var(--son-ctrl-sm-h); padding: 6px 12px; font-size: var(--son-fs-label); }
    #so-npc-tab .son-btn-primary { background: var(--so-pri-bg); border-color: var(--so-pri-border); color: #fff; }
    #so-npc-tab .son-btn-primary:hover { background: var(--so-pri-hover); }
    #so-npc-tab .son-btn-ai { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
    #so-npc-tab .son-btn-ai:hover { background: #4a3728; border-color: var(--so-accent-bright); color: #ffd1a3; }
    #so-npc-tab .son-btn-danger { background: var(--so-dng-bg); border-color: var(--so-dng-border); color: #fff; }
    #so-npc-tab .son-btn-danger:hover { background: var(--so-dng-hover); }
    .son-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .son-chip {
      display: inline-flex; align-items: center; min-height: var(--son-ctrl-sm-h);
      padding: 6px 14px; border-radius: 999px; font-size: var(--son-fs-label); font-weight: 600;
      border: 1px solid var(--so-line-strong); background: var(--so-bg); color: var(--so-text);
      cursor: pointer; user-select: none;
      transition: background-color 150ms ease-out, border-color 150ms ease-out, color 150ms ease-out;
    }
    .son-chip:hover { border-color: var(--so-gold); background: var(--so-s2); }
    .son-chip.active { background: var(--so-sel-bg); border-color: var(--so-accent); color: var(--so-sel-text); }
    .son-chip.secret.active { background: #462637; border-color: #b5658e; color: #ffd6ec; }
    .son-chip.limit.active { background: #4a2020; border-color: #bd5858; color: #ffd4d4; }
    .son-mem { display: flex; flex-wrap: wrap; gap: 16px; font-size: var(--son-fs-label); color: var(--so-muted); font-variant-numeric: tabular-nums; }
    .son-mem strong { color: var(--so-text); }
    .son-toggle {
      display: flex; align-items: center; gap: 12px; min-height: var(--son-ctrl-h);
      font-size: var(--son-fs-body); color: var(--so-text); cursor: pointer; font-weight: 600;
    }
    .son-toggle input[type="checkbox"] { width: var(--son-check-sz); height: var(--son-check-sz); accent-color: var(--so-accent); cursor: pointer; flex-shrink: 0; }
    .son-subpanel { margin-top: 10px; padding-top: 12px; border-top: 1px solid var(--so-border-soft); display: none; }
    .son-subpanel.open { display: block; }
    .son-status { font-size: var(--son-fs-label); color: var(--so-gold); min-height: 1.2em; margin-bottom: 10px; }
    .son-status.ok { color: #8fe3b4; }
    .son-status.err { color: #ffb3b3; }
    .son-range { display: flex; align-items: center; gap: 10px; font-size: var(--son-fs-label); color: var(--so-muted); font-variant-numeric: tabular-nums; }
    .son-range input[type="range"] { width: 150px; height: 24px; accent-color: var(--so-accent); cursor: pointer; }
    .son-range strong { color: var(--so-gold); min-width: 28px; text-align: right; }
    @media (prefers-reduced-motion: reduce) {
      #so-npc-tab .son-btn, .son-chip { transition: none; }
    }
  </style>

  <div class="son-head">
    <div>
      <h3 class="son-title"><span id="son-name">Loading NPC...</span> <span id="son-source-badge" class="son-badge">Not Configured</span></h3>
      <div class="son-meta" id="son-meta"></div>
    </div>
    <div class="son-scale-seg" role="group" aria-label="UI display size">
      <button type="button" class="son-scale-btn chim-btn" data-scale-pick="standard">Standard</button>
      <button type="button" class="son-scale-btn active chim-btn" data-scale-pick="prisma">PrismaUI</button>
    </div>
  </div>
  <div class="son-actionbar">
    <select id="son-gen-model" class="son-select" style="flex:1 1 200px; max-width:280px;" title="Profile Generator Model">
      <option value="0">Global Default</option>
    </select>
    <select id="son-gen-intensity" class="son-select" style="flex:1 1 210px; max-width:260px;" title="AI Personality Prompt Intensity (Levels 1–4)">
      <option value="tame">1 — Tame / Romantic</option>
      <option value="sensual" selected>2 — Sensual / Natural</option>
      <option value="explicit">3 — Bold / Explicit</option>
      <option value="vulgar">4 — Deeply Vulgar / Raw</option>
    </select>
    <button type="button" class="son-btn son-btn-ai chim-btn" id="son-gen-btn">Generate with AI</button>
    <button type="button" class="son-btn son-btn-primary chim-btn" id="son-save-btn">Save Profile</button>
    <button type="button" class="son-btn son-btn-danger chim-btn" id="son-del-btn">Clear</button>
  </div>
  <div class="son-status" id="son-status"></div>

  <div class="son-card" id="son-skooma-card" style="display:none;border-color:#775599;background:#261e2e;">
    <div class="son-head" style="margin-bottom:0;">
      <div class="son-mem" id="son-skooma-strip"></div>
      <button type="button" class="son-btn son-btn-sm chim-btn" id="son-skooma-sober-btn">Sober Up</button>
    </div>
  </div>

  <div class="son-card" id="son-mem-card" style="display:none;">
    <div class="son-head" style="margin-bottom:0;">
      <div class="son-mem" id="son-mem-strip"></div>
      <div class="son-row">
        <button type="button" class="son-btn son-btn-sm chim-btn" id="son-arousal-reset-btn">Reset Arousal</button>
      </div>
    </div>
  </div>

  <div class="son-card" id="son-worker-ledger-card" style="display:none;border-color:#9e6b35;background:#2b231b;">
    <div class="son-head" style="margin-bottom:0;">
      <div class="son-mem" id="son-worker-ledger-strip"></div>
      <div class="son-row">
        <button type="button" class="son-btn son-btn-sm chim-btn" id="son-worker-pay-btn">Mark Paid</button>
        <button type="button" class="son-btn son-btn-sm chim-btn" id="son-worker-waive-btn">Waive Fee</button>
        <button type="button" class="son-btn son-btn-sm chim-btn" id="son-worker-reset-btn">Reset</button>
      </div>
    </div>
  </div>

  <div class="son-card">
    <h4>Voice, Identity &amp; Boundaries</h4>
    <div class="son-grid">
      <div class="son-field"><label>Speak Style</label><select id="son-speak-style" class="son-select"></select></div>
      <div class="son-field"><label>Profanity Level</label><select id="son-profanity" class="son-select"></select></div>
      <div class="son-field"><label>Orientation</label><select id="son-orientation" class="son-select"></select></div>
      <div class="son-field"><label>Relationship Preference</label><select id="son-relpref" class="son-select"></select></div>
      <div class="son-field"><label>Spousal Status</label><select id="son-spousal" class="son-select"></select></div>
      <div class="son-field"><label>Privacy Preference</label><select id="son-privacy" class="son-select"></select></div>
    </div>
    <div class="son-grid">
      <div class="son-field"><label>Spouse Name(s) (comma-separated)</label><input id="son-spouses" class="son-input" type="text" placeholder="e.g. Lydia"></div>
      <div class="son-field"><label>Speak Style Notes</label><input id="son-style-notes" class="son-input" type="text" placeholder="e.g. Low voice, controlled until provoked"></div>
      <div class="son-field"><label>Afterglow Style</label><input id="son-afterglow" class="son-input" type="text" placeholder="e.g. Lingers close and trades dry jokes"></div>
    </div>
    <div class="son-field">
      <label>Personal Climax Signature (optional — layered on top of Speak Style's climax cry)</label>
      <input id="son-climax-style" class="son-input" type="text" placeholder="e.g. Bites back a sharp Nord curse before gasping your name">
    </div>
    <div class="son-field">
      <label>Sex Prompt (personality &amp; demeanor during intimate scenes)</label>
      <textarea id="son-sex-prompt" class="son-textarea" placeholder="Describe how this NPC behaves, speaks, and reacts during intimacy..."></textarea>
    </div>
  </div>

  <div class="son-card">
    <div class="son-head" style="margin-bottom:6px;">
      <h4 style="margin:0;">Normal Kinks</h4>
      <div class="son-range">Unlock Desire/Affection ≥ <input id="son-norm-thresh" type="range" min="0" max="100" value="40"> <strong id="son-norm-thresh-val">40</strong></div>
    </div>
    <input id="son-norm-input" class="son-input" type="text" placeholder="Comma-separated preferences (e.g. outdoors, praise, teasing)">
    <div class="son-chips" id="son-norm-chips"></div>
  </div>

  <div class="son-card">
    <div class="son-head" style="margin-bottom:6px;">
      <h4 style="margin:0;">Secret Kinks (High Trust Only)</h4>
      <div class="son-range">Unlock Trust ≥ <input id="son-sec-thresh" type="range" min="0" max="100" value="75"> <strong id="son-sec-thresh-val">75</strong></div>
    </div>
    <input id="son-sec-input" class="son-input" type="text" placeholder="Hidden desires only revealed with deep trust">
    <div class="son-chips" id="son-sec-chips"></div>
  </div>

  <div class="son-card">
    <h4>Hard Limits (Enforced By Action Gates)</h4>
    <input id="son-lim-input" class="son-input" type="text" placeholder="Comma-separated tokens (e.g. no_anal, no_threesome, no_public)">
    <div class="son-chips" id="son-lim-chips"></div>
  </div>

  <div class="son-card">
    <h4>Lifestyle &amp; Dynamic Toggles</h4>
    <label class="son-toggle" style="margin-bottom:6px;"><input type="checkbox" id="son-is-bold"> Bold / Rapid Attraction (lower courtship threshold for this NPC)</label>
    <label class="son-toggle" style="margin-bottom:10px;"><input type="checkbox" id="son-is-vampire"> Vampire (unlocks intimate DrinkBlood feeding scene)</label>

    <div style="padding:8px 0; border-top:1px solid #262e45;">
      <label class="son-toggle"><input type="checkbox" id="son-is-worker"> Adult Worker / Courtesan (offers intimate services for coin)</label>
      <div class="son-subpanel" id="son-worker-panel">
        <div class="son-grid">
          <div class="son-field"><label>Type</label><select id="son-worker-type" class="son-select"></select></div>
          <div class="son-field"><label>Gold Price</label><input id="son-worker-price" class="son-input" type="number" min="0" max="50000" value="150"></div>
          <div class="son-field"><label>Motivation</label><input id="son-worker-mot" class="son-input" type="text" placeholder="e.g. paying tavern debts"></div>
        </div>
        <div class="son-field"><label>Service Notes</label><textarea id="son-worker-notes" class="son-textarea son-textarea-sm"></textarea></div>
      </div>
    </div>

    <div style="padding-top:8px; border-top:1px solid #262e45;">
      <label class="son-toggle"><input type="checkbox" id="son-is-bound"> Bound / Devoted Dynamic (attitude adapts to Love vs Resentment/Fear)</label>
      <div class="son-subpanel" id="son-bound-panel">
        <div class="son-grid">
          <div class="son-field"><label>Speak Style</label><input id="son-b-style" class="son-input" type="text"></div>
          <div class="son-field"><label>Scene Cues</label><input id="son-b-cues" class="son-input" type="text"></div>
        </div>
        <div class="son-grid">
          <div class="son-field"><label>Climax — Eager (High Love)</label><input id="son-b-eager" class="son-input" type="text"></div>
          <div class="son-field"><label>Climax — Neutral</label><input id="son-b-neutral" class="son-input" type="text"></div>
          <div class="son-field"><label>Climax — Reluctant (High Resentment)</label><input id="son-b-reluctant" class="son-input" type="text"></div>
        </div>
        <div class="son-field"><label>Owner Climax Reaction (distinct partner-climax cue for bound NPC)</label><input id="son-b-owner-climax" class="son-input" type="text"></div>
        <div class="son-field"><label>Aftermath</label><input id="son-b-aftermath" class="son-input" type="text"></div>
      </div>
    </div>
  </div>
</div>

<script>
(() => {
  const root = document.getElementById('so-npc-tab');
  if (!root) return;
  const API = root.dataset.api;
  const SETTINGS_API = root.dataset.settingsApi || '';
  const CID = Number(root.dataset.cid || 0);
  const $ = (id) => document.getElementById(id);
  const SCALE_KEY = 'sharmat_ostim_ui_scale';
  function applyScale(scale) {
    const s = scale === 'standard' ? 'standard' : 'prisma';
    root.dataset.scale = s;
    root.querySelectorAll('[data-scale-pick]').forEach((b) => b.classList.toggle('active', b.dataset.scalePick === s));
    try { localStorage.setItem(SCALE_KEY, s); } catch (_) {}
    if (window.parent && window.parent !== window) {
      try { window.parent.postMessage({ type: 'sharmat-npc-resize' }, '*'); } catch (_) {}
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
  window.addEventListener('message', (e) => {
    if (e.data && e.data.type === 'sharmat-ui-scale' && (e.data.scale === 'standard' || e.data.scale === 'prisma')) {
      applyScale(e.data.scale);
    }
  });
  let tagBanks = { normal: [], secret: [] };
  let hardLimitBank = [];

  const splitTags = (s) => String(s || '').split(',').map((x) => x.trim().toLowerCase()).filter(Boolean);
  const setStatus = (msg, kind = '') => { const e = $('son-status'); e.textContent = msg; e.className = 'son-status' + (kind ? ' ' + kind : ''); };
  const fillSelect = (id, opts) => { $(id).innerHTML = (opts || []).map((v) => `<option value="${v}">${v.replace(/_/g, ' ')}</option>`).join(''); };

  function renderChipBank(containerId, inputId, bank, cls) {
    const active = new Set(splitTags($(inputId).value));
    $(containerId).innerHTML = bank.map((tag) => `<span class="son-chip ${cls} ${active.has(tag.toLowerCase()) ? 'active' : ''}" data-tag="${tag}">${tag}</span>`).join('');
    $(containerId).querySelectorAll('.son-chip').forEach((chip) => {
      chip.addEventListener('click', () => {
        const list = splitTags($(inputId).value);
        const t = chip.dataset.tag.toLowerCase();
        const idx = list.indexOf(t);
        if (idx >= 0) list.splice(idx, 1); else list.push(t);
        $(inputId).value = list.join(', ');
        renderChipBank(containerId, inputId, bank, cls);
      });
    });
  }

  function applyProfile(p) {
    $('son-speak-style').value = p.speak_style || 'passionate';
    $('son-profanity').value = p.profanity_level || 'moderate';
    $('son-orientation').value = p.orientation || 'bisexual';
    $('son-relpref').value = p.relationship_pref || 'devoted';
    $('son-spousal').value = p.spousal_status || 'single';
    $('son-privacy').value = p.privacy_preference || 'discreet';
    $('son-spouses').value = (p.spouse_names || []).join(', ');
    $('son-style-notes').value = p.speak_style_notes || '';
    $('son-afterglow').value = p.afterglow_style || '';
    $('son-climax-style').value = p.climax_style || '';
    $('son-sex-prompt').value = p.sex_prompt || '';
    $('son-norm-input').value = (p.normal_kinks || []).join(', ');
    $('son-norm-thresh').value = p.normal_kinks_threshold ?? 40;
    $('son-norm-thresh-val').textContent = $('son-norm-thresh').value;
    $('son-sec-input').value = (p.secret_kinks || []).join(', ');
    $('son-sec-thresh').value = p.secret_kinks_threshold ?? 75;
    $('son-sec-thresh-val').textContent = $('son-sec-thresh').value;
    $('son-lim-input').value = (p.hard_limits || []).join(', ');
    $('son-is-bold').checked = !!p.is_bold;
    $('son-is-vampire').checked = !!p.is_vampire;
    $('son-is-worker').checked = !!p.is_worker;
    $('son-worker-panel').classList.toggle('open', !!p.is_worker);
    $('son-worker-type').value = p.worker_type || 'courtesan';
    $('son-worker-price').value = p.worker_price_gold ?? 150;
    $('son-worker-mot').value = p.worker_motivation || '';
    $('son-worker-notes').value = p.worker_notes || '';
    $('son-is-bound').checked = !!p.is_bound;
    $('son-bound-panel').classList.toggle('open', !!p.is_bound);
    $('son-b-style').value = p.bound_speak_style || '';
    $('son-b-cues').value = p.bound_scene_cues || '';
    $('son-b-eager').value = p.bound_climax_eager || '';
    $('son-b-neutral').value = p.bound_climax_neutral || '';
    $('son-b-reluctant').value = p.bound_climax_reluctant || '';
    $('son-b-owner-climax').value = p.bound_owner_climax || '';
    $('son-b-aftermath').value = p.bound_aftermath || '';

    renderChipBank('son-norm-chips', 'son-norm-input', tagBanks.normal, '');
    renderChipBank('son-sec-chips', 'son-sec-input', tagBanks.secret, 'secret');
    renderChipBank('son-lim-chips', 'son-lim-input', hardLimitBank, 'limit');
  }

  function updateBadge(src) {
    const b = $('son-source-badge');
    if (src === 'ai') { b.textContent = 'AI Generated'; b.className = 'son-badge ai'; }
    else if (src === 'user') { b.textContent = 'User Input'; b.className = 'son-badge user'; }
    else { b.textContent = 'Not Configured'; b.className = 'son-badge'; }
  }

  function collectProfile() {
    return {
      speak_style: $('son-speak-style').value,
      profanity_level: $('son-profanity').value,
      orientation: $('son-orientation').value,
      relationship_pref: $('son-relpref').value,
      spousal_status: $('son-spousal').value,
      privacy_preference: $('son-privacy').value,
      spouse_names: $('son-spouses').value.split(',').map((s) => s.trim()).filter(Boolean),
      speak_style_notes: $('son-style-notes').value.trim(),
      afterglow_style: $('son-afterglow').value.trim(),
      climax_style: $('son-climax-style').value.trim(),
      sex_prompt: $('son-sex-prompt').value.trim(),
      normal_kinks: splitTags($('son-norm-input').value),
      normal_kinks_threshold: Number($('son-norm-thresh').value),
      secret_kinks: splitTags($('son-sec-input').value),
      secret_kinks_threshold: Number($('son-sec-thresh').value),
      hard_limits: splitTags($('son-lim-input').value),
      is_bold: $('son-is-bold').checked,
      is_vampire: $('son-is-vampire').checked,
      is_worker: $('son-is-worker').checked,
      worker_type: $('son-worker-type').value,
      worker_price_gold: Number($('son-worker-price').value || 0),
      worker_motivation: $('son-worker-mot').value.trim(),
      worker_notes: $('son-worker-notes').value.trim(),
      is_bound: $('son-is-bound').checked,
      bound_speak_style: $('son-b-style').value.trim(),
      bound_scene_cues: $('son-b-cues').value.trim(),
      bound_climax_eager: $('son-b-eager').value.trim(),
      bound_climax_neutral: $('son-b-neutral').value.trim(),
      bound_climax_reluctant: $('son-b-reluctant').value.trim(),
      bound_owner_climax: $('son-b-owner-climax').value.trim(),
      bound_aftermath: $('son-b-aftermath').value.trim(),
    };
  }

  async function load() {
    if (!CID) { setStatus('Missing character_id.', 'err'); return; }
    const res = await fetch(`${API}?action=npc_get&character_id=${CID}`, { credentials: 'same-origin' });
    const data = await res.json();
    if (!data.ok) { setStatus(data.error || 'Failed to load.', 'err'); return; }
    const e = data.enums || {};
    if (Array.isArray(data.speak_styles) && data.speak_styles.length) {
      $('son-speak-style').innerHTML = data.speak_styles.map((s) =>
        `<option value="${s.id}" title="${(s.description || '').replace(/"/g, '&quot;')}">${s.label || s.id}</option>`
      ).join('');
    } else {
      fillSelect('son-speak-style', e.speak_styles);
    }
    fillSelect('son-profanity', e.profanity_levels);
    fillSelect('son-orientation', e.orientations);
    fillSelect('son-relpref', e.relationship_prefs);
    fillSelect('son-spousal', e.spousal_statuses);
    fillSelect('son-privacy', e.privacy_prefs);
    fillSelect('son-worker-type', e.worker_types);
    tagBanks = data.tag_banks || { normal: [], secret: [] };
    hardLimitBank = e.hard_limits || [];

    if (data.generator_intensity) {
      $('son-gen-intensity').value = data.generator_intensity;
    }
    const npc = data.npc || {};
    $('son-name').textContent = npc.name || ('Character #' + CID);
    $('son-meta').textContent = [npc.race, npc.gender, npc.occupation].filter(Boolean).join(' · ');
    updateBadge(data.profile ? data.profile.source : null);
    applyProfile(data.profile || data.defaults || {});

    if (data.skooma && (Number(data.skooma.stage || 0) > 0 || (data.skooma.bargain_status && data.skooma.bargain_status !== 'none'))) {
      const sk = data.skooma;
      const bg = sk.bargain_status && sk.bargain_status !== 'none'
        ? `<span class="son-badge ${sk.bargain_status === 'stiffed' ? 'ai' : 'user'}">Bargain: ${sk.bargain_status.replace(/_/g, ' ')}</span>`
        : '';
      $('son-skooma-card').style.display = 'block';
      $('son-skooma-strip').innerHTML = `<span>Substance: <strong>${sk.substance_label || 'Skooma'}</strong></span>`
        + `<span>Stage: <strong>L${sk.stage} (${sk.stage_label || ''})</strong></span>`
        + `<span>Left: <strong>${sk.hours_left ?? 0}h</strong></span>`
        + (sk.addicted ? '<span class="son-badge ai">Addicted</span>' : '')
        + bg;
    } else {
      $('son-skooma-card').style.display = 'none';
    }

    const arousalVal = data.arousal ? Number(data.arousal.arousal || 0) : 0;
    const isUndressed = data.arousal && data.arousal.is_undressed;
    if (data.memory || data.arousal) {
      $('son-mem-card').style.display = 'block';
      const mem = data.memory || {};
      $('son-mem-strip').innerHTML = `<span>Scenes: <strong>${mem.scene_count || 0}</strong></span>`
        + `<span>Climaxes: <strong>${mem.climax_count || 0}</strong></span>`
        + `<span>Last scene: <strong>${mem.last_scene_name || '—'}</strong></span>`
        + `<span>Arousal: <strong>${arousalVal}/100</strong>${isUndressed ? ' (undressed)' : ''}</span>`;
    }
    if (data.profile && data.profile.is_worker && data.worker_ledger) {
      const wl = data.worker_ledger;
      $('son-worker-ledger-card').style.display = 'block';
      const stLabel = String(wl.status || 'unpaid').toUpperCase();
      $('son-worker-ledger-strip').innerHTML = `<span>Service: <strong>${stLabel}</strong></span>`
        + `<span>Rate: <strong>${wl.effective_price || 0}g</strong></span>`
        + `<span>Paid: <strong>${wl.paid_gold || 0}g</strong></span>`
        + `<span>Sessions: <strong>${wl.completed_sessions || 0}</strong></span>`
        + `<span>Earned: <strong>${wl.total_earned_gold || 0}g</strong></span>`;
    } else {
      $('son-worker-ledger-card').style.display = 'none';
    }
  }

  $('son-norm-thresh').addEventListener('input', (e) => { $('son-norm-thresh-val').textContent = e.target.value; });
  $('son-sec-thresh').addEventListener('input', (e) => { $('son-sec-thresh-val').textContent = e.target.value; });
  $('son-is-worker').addEventListener('change', (e) => { $('son-worker-panel').classList.toggle('open', e.target.checked); });
  $('son-is-bound').addEventListener('change', (e) => { $('son-bound-panel').classList.toggle('open', e.target.checked); });
  $('son-norm-input').addEventListener('input', () => renderChipBank('son-norm-chips', 'son-norm-input', tagBanks.normal, ''));
  $('son-sec-input').addEventListener('input', () => renderChipBank('son-sec-chips', 'son-sec-input', tagBanks.secret, 'secret'));
  $('son-lim-input').addEventListener('input', () => renderChipBank('son-lim-chips', 'son-lim-input', hardLimitBank, 'limit'));

  $('son-save-btn').addEventListener('click', async () => {
    setStatus('Saving...');
    const res = await fetch(`${API}?action=npc_save`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ character_id: CID, profile: collectProfile() }),
    });
    const data = await res.json();
    if (!data.ok) { setStatus(data.error || 'Save failed.', 'err'); return; }
    updateBadge('user');
    applyProfile(data.profile);
    setStatus('Saved as User Input (protected from auto-overwrite).', 'ok');
  });

  $('son-gen-btn').addEventListener('click', async () => {
    const intensitySel = $('son-gen-intensity');
    const intensity = intensitySel.value || 'sensual';
    const intensityLabel = intensitySel.options[intensitySel.selectedIndex]?.text || intensity;
    setStatus(`Generating intimacy profile (${intensityLabel}) with LLM...`);
    const res = await fetch(`${API}?action=npc_generate`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ character_id: CID, force: true, intensity }),
    });
    const data = await res.json();
    if (!data.ok) { setStatus(data.error || 'Generation failed.', 'err'); return; }
    updateBadge('ai');
    applyProfile(data.profile);
    setStatus(`Generated AI profile (${intensityLabel}). Edit anything and click Save Profile to lock it as User Input.`, 'ok');
  });

  $('son-del-btn').addEventListener('click', async () => {
    if (!confirm('Clear intimacy profile for this NPC?')) return;
    const res = await fetch(`${API}?action=npc_delete`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ character_id: CID }),
    });
    const data = await res.json();
    if (data.ok) { updateBadge(null); setStatus('Profile cleared.', 'ok'); }
  });

  $('son-skooma-sober-btn').addEventListener('click', async () => {
    const res = await fetch(`${API}?action=skooma_actor_action`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ op: 'sober', is_player: false, character_id: CID }),
    });
    const data = await res.json();
    if (data.ok) {
      $('son-skooma-card').style.display = 'none';
      setStatus('Cleared Skooma / substance state for this NPC.', 'ok');
    }
  });

  $('son-arousal-reset-btn').addEventListener('click', async () => {
    const res = await fetch(`${API}?action=arousal_action`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ op: 'reset', character_id: CID }),
    });
    const data = await res.json();
    if (data.ok) { setStatus('Arousal reset to 0.', 'ok'); load(); }
  });

  async function workerLedgerOp(op, okMsg) {
    const res = await fetch(`${API}?action=worker_action`, {
      method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ op, character_id: CID }),
    });
    const data = await res.json();
    if (data.ok) { setStatus(okMsg, 'ok'); load(); }
  }
  $('son-worker-pay-btn').addEventListener('click', () => workerLedgerOp('pay_full', 'Marked session paid in full.'));
  $('son-worker-waive-btn').addEventListener('click', () => workerLedgerOp('waive', 'Fee waived for this session.'));
  $('son-worker-reset-btn').addEventListener('click', () => workerLedgerOp('reset', 'Worker ledger reset to unpaid.'));

  async function loadGenModelChoices() {
    if (!SETTINGS_API) return;
    try {
      const res = await fetch(SETTINGS_API, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok) return;
      const sel = $('son-gen-model');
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
        + rows.map((r) => `<option value="${Number(r.id)}">${String(r.label || ('#' + r.id)).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}</option>`).join('');
      sel.value = String(savedVal);
      if (savedIntensity) $('son-gen-intensity').value = savedIntensity;
    } catch (_) { /* ignore */ }
  }

  $('son-gen-intensity').addEventListener('change', async (e) => {
    if (!SETTINGS_API) return;
    const val = e.target.value || 'sensual';
    const label = e.target.options[e.target.selectedIndex]?.text || val;
    setStatus('Saving generator tone level...');
    try {
      const res = await fetch(SETTINGS_API, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Chim-Request': 'plugins' },
        body: JSON.stringify({ profile_gen_intensity: val }),
      });
      const data = await res.json();
      if (!res.ok) { setStatus(data.error || 'Could not save generator tone level.', 'err'); return; }
      setStatus(`Generator tone level set to ${label}.`, 'ok');
    } catch (err) {
      setStatus('Could not save generator tone level: ' + (err.message || err), 'err');
    }
  });

  $('son-gen-model').addEventListener('change', async (e) => {
    if (!SETTINGS_API) return;
    const val = Number(e.target.value || 0);
    setStatus('Saving generator model...');
    try {
      const res = await fetch(SETTINGS_API, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Chim-Request': 'plugins' },
        body: JSON.stringify({ profile_llm_connector: val === 0 ? null : val }),
      });
      const data = await res.json();
      if (!res.ok) { setStatus(data.error || 'Could not save generator model.', 'err'); return; }
      setStatus(val === 0 ? 'Generator model set to Global Default.' : 'Generator model updated.', 'ok');
    } catch (err) {
      setStatus('Could not save generator model: ' + (err.message || err), 'err');
    }
  });

  loadGenModelChoices();
  load();
})();
</script>
