/* Super Star Chore Chart – Frontend (version: see SSCC.version)
 * Features: PWA (offline viewing and offline check-offs), Light/Dark Mode, Invite Links, Kid Accounts,
 * Editable Archives, Earnings History, Template Engine
 */

// ── PWA Installation Handling ───────────────────────────────────────────────
let deferredPrompt;
if ('serviceWorker' in navigator && window.SSCC?.swUrl) {
    // Remove the old worker that lived in the plugin folder (it could never control the app).
    navigator.serviceWorker.getRegistrations()
      .then(regs => regs.forEach(r => { if (r.scope.includes('/wp-content/plugins/')) r.unregister(); }))
      .catch(() => {});
    navigator.serviceWorker.register(window.SSCC.swUrl, { scope: window.SSCC.swScope || '/' }).catch(() => {});
}

// ── In-app dialogs (instead of the browser's alert/confirm/prompt) ─────────
const ssccDialog = ({ title = '', message = '', input = null, ok = 'OK', cancel = 'Cancel', fields = null }) => new Promise(resolve => {
    const escD = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const overlay = document.createElement('div');
    overlay.className = 'sscc-modal-overlay sscc-dialog-overlay';
    const inputs = fields || (input !== null ? [{ name: 'value', label: '', value: input, type: 'text' }] : []);
    overlay.innerHTML = `
      <div class="sscc-modal sscc-dialog" role="dialog" aria-modal="true" aria-labelledby="sscc-dialog-title">
        ${title ? `<h2 id="sscc-dialog-title" class="sscc-dialog-title">${escD(title)}</h2>` : ''}
        ${message ? `<p class="sscc-dialog-msg">${escD(message).replace(/\n/g, '<br>')}</p>` : ''}
        ${inputs.map(f => `<label class="sscc-dialog-field">${escD(f.label || '')}
            <input name="${escD(f.name)}" type="${escD(f.type || 'text')}" value="${escD(f.value ?? '')}" autocomplete="${escD(f.autocomplete || 'off')}">
          </label>`).join('')}
        <div class="sscc-dialog-msg sscc-msg sscc-msg-err" data-role="err"></div>
        <div class="sscc-modal-footer">
          <button class="sscc-btn" data-role="ok">${escD(ok)}</button>
          ${cancel ? `<button class="sscc-btn sscc-btn-outline" data-role="cancel">${escD(cancel)}</button>` : ''}
        </div>
      </div>`;
    document.body.appendChild(overlay);
    const first = overlay.querySelector('input') || overlay.querySelector('[data-role="ok"]');
    first.focus();
    const close = val => { overlay.remove(); document.removeEventListener('keydown', onKey); resolve(val); };
    const collect = () => {
        if (!inputs.length) return true;
        const vals = {};
        overlay.querySelectorAll('input').forEach(i => { vals[i.name] = i.value; });
        return fields ? vals : vals.value;
    };
    const onKey = e => {
        if (e.key === 'Escape' && cancel) close(fields || input !== null ? null : false);
        if (e.key === 'Enter') close(collect());
    };
    document.addEventListener('keydown', onKey);
    overlay.querySelector('[data-role="ok"]').onclick = () => close(collect());
    const c = overlay.querySelector('[data-role="cancel"]');
    if (c) c.onclick = () => close(fields || input !== null ? null : false);
});
const uiConfirm = (message, ok = 'OK', title = '') => ssccDialog({ title, message, ok });
const uiAlert   = (message, title = '') => ssccDialog({ title, message, cancel: '' });
const uiPrompt  = (message, value = '', title = '') => ssccDialog({ title, message, input: value });

const isIos = () => /iphone|ipad|ipod/.test(window.navigator.userAgent.toLowerCase());
const isStandalone = () => ('standalone' in window.navigator) && (window.navigator.standalone);

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    const btn = document.getElementById('btn-install-pwa');
    if (btn) btn.style.display = 'inline-block';
});

// ── Theme Handling ──────────────────────────────────────────────────────────
window.toggleTheme = () => {
    const current = document.documentElement.getAttribute('data-theme');
    const newTheme = current === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('sscc-theme', newTheme);
};

const initTheme = () => {
    const saved = localStorage.getItem('sscc-theme');
    const systemDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    if (saved) document.documentElement.setAttribute('data-theme', saved);
    else if (systemDark) document.documentElement.setAttribute('data-theme', 'dark');
};
initTheme();

// ── Main Application ────────────────────────────────────────────────────────
(function () {
  'use strict';

  const cfg    = window.SSCC || {};
  const AJAX   = cfg.ajaxUrl || '/wp-admin/admin-ajax.php';
  const NONCE  = cfg.nonce   || '';
  const POLL   = cfg.pollInterval || 15000;
  const DAYS   = ['mon','tue','wed','thu','fri','sat','sun'];
  const DLBLS  = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];

  let state = { family: cfg.family || null, kids: [], weekOf: '', defaults: [], rev: 0,
                activeKidIdx: 0, editMode: false, saving: false, pollTimer: null, 
                archives: [], currentArchiveIndex: -1, settings: {}, offline: false };

  const el  = id => document.getElementById(id);
  const app = () => el('sscc-app');
  const esc = s  => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  function post(action, data) {
    const fd = new FormData();
    fd.append('action', action);
    fd.append('nonce',  NONCE);
    for (const [k, v] of Object.entries(data || {})) fd.append(k, v);
    return fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(res => res.json().then(j => ({ status: res.status, r: j }), () => {
        // Not JSON (a captive portal, a proxy error page…): treat it like no connection.
        const err = new Error('The server could not be reached.');
        err.network = true;
        throw err;
      }))
      .then(({ status, r }) => {
        if (r && r.success) return r.data;
        const err = new Error(r?.data?.message || 'Server error');
        err.code = r?.data?.code || '';
        err.status = status;
        // The page's security token expired (e.g. the app stayed open for a day): reload once to get a fresh one.
        if (err.code === 'bad_nonce' && !sessionStorageGet('sscc-reloaded')) {
          sessionStorageSet('sscc-reloaded', '1');
          window.location.reload();
        }
        throw err;
      });
  }

  const isNetErr = e => e instanceof TypeError || !!e?.network;

  function sessionStorageGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
  function sessionStorageSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
  try { sessionStorage.removeItem('sscc-reloaded'); } catch (e) {}

  const isAdmin = () => (state.family?.role || cfg.family?.role) === 'admin';
  // A "kid account" is a member linked to one kid: they only see and tick that kid's chart.
  const myKidId = () => (!isAdmin() && (state.family?.kid_id || null)) || null;
  const canEdit = () => !myKidId() && !state.offline;
  const money   = n => '$' + (Number(n) || 0).toFixed(2);
  const userLabel = () => cfg.isGuest ? 'Guest' : String(cfg.user?.email || '').split('@')[0];

  // Last loaded chart, so the installed app can still show it offline.
  const cacheKey = () => 'sscc-state-' + (state.family?.id || cfg.family?.id || 0);
  function saveOfflineCopy(d) { try { localStorage.setItem(cacheKey(), JSON.stringify(d)); } catch (e) {} }
  function readOfflineCopy() { try { return JSON.parse(localStorage.getItem(cacheKey()) || 'null'); } catch (e) { return null; } }
  window.addEventListener('online', () => { if (state.offline) tryReconnect(); });
  window.addEventListener('offline', () => { if (!state.offline && state.family && state.kids.length) setOffline(true); });

  function applyState(d) {
    state.weekOf    = d.weekOf;
    state.kids      = d.kids || [];
    state.defaults  = d.defaults || [];
    state.rev       = d.rev;
    state.family    = d.family || state.family;
    state.settings  = d.settings || {};
    const mine = myKidId();
    if (mine) {
      const i = state.kids.findIndex(k => k.id === mine);
      state.activeKidIdx = i >= 0 ? i : 0;
      state.editMode = false;
    }
    if (state.activeKidIdx >= state.kids.length) state.activeKidIdx = 0;
    applyOutbox();
  }

  // ── Offline ticks (outbox) ────────────────────────────────────────────────
  // Every tick on the live week is written here first, then sent. Without a
  // connection it stays here (it survives closing the app) and is sent when the
  // connection comes back. Each entry sets one box to a value, so sending it late
  // or twice is harmless, and taps on the same box collapse into one entry. The
  // entry also remembers its week: if that week was archived before the tick got
  // through, the server keeps it as an "unsynced change" on that archived week,
  // and a parent applies or discards it in Past Weeks.
  const outboxKey = () => 'sscc-outbox-' + (state.family?.id || cfg.family?.id || 0) + '-' + (cfg.user?.id || 0);
  const boxKey    = o => [o.week, o.kid, o.task, o.day].join('|');
  let memOutbox = [];   // used when the browser won't let us write to localStorage
  let sendingKey = null;
  let flushing = null;
  function readOutbox() {
    try { const raw = localStorage.getItem(outboxKey()); if (raw !== null) return JSON.parse(raw) || []; } catch (e) {}
    return memOutbox.slice();
  }
  function writeOutbox(list) {
    memOutbox = list.slice();
    try { if (list.length) localStorage.setItem(outboxKey(), JSON.stringify(list)); else localStorage.removeItem(outboxKey()); } catch (e) {}
  }
  function queueTick(kid, task, day, value, base) {
    const list = readOutbox();
    const entry = { week: state.weekOf, kid, task, day };
    const k = boxKey(entry);
    const i = list.findIndex(o => boxKey(o) === k);
    if (i >= 0) {
      list[i].value = value;
      list[i].seq = (list[i].seq || 0) + 1;
      // Tapped back to what the server has: nothing left to send (unless it's on its way right now).
      if (value === list[i].base && k !== sendingKey) list.splice(i, 1);
    } else {
      list.push(Object.assign(entry, { value, base, seq: 1, at: Date.now() }));
    }
    writeOutbox(list);
  }
  // Show waiting ticks on top of the chart from the server (or from this device's copy).
  function applyOutbox() {
    readOutbox().forEach(o => {
      if (o.week !== state.weekOf) return;
      const kid = state.kids.find(k => k.id === o.kid);
      (kid?.categories || []).forEach(c => (c.tasks || []).forEach(t => {
        if (t.id === o.task) { t.checks = t.checks || {}; t.checks[o.day] = o.value; }
      }));
    });
  }
  // Ticks still waiting after a moment (so a normal tick, sent at once, never shows the mark).
  const pendingKeys = () => new Set(readOutbox().filter(o => Date.now() - (o.at || 0) > 1500).map(boxKey));
  let renderPending = new Set(); // filled once per renderChart()

  function flushOutbox() {
    if (flushing) return flushing;
    if (state.offline) return Promise.resolve();
    const refused = [];
    let archivedWeek = 0;
    let forReview = 0;
    let authProblem = '';
    let weekMoved = false;
    const removeEntry = (k, seq, sentValue, always) => {
      const list = readOutbox();
      const i = list.findIndex(o => boxKey(o) === k);
      if (i < 0) return;
      if (always || list[i].seq === seq) list.splice(i, 1);
      else { list[i].base = sentValue; if (list[i].value === list[i].base) list.splice(i, 1); } // tapped again while sending
      writeOutbox(list);
    };
    const step = () => {
      const next = readOutbox()[0];
      if (!next || state.offline) return null;
      const k = boxKey(next), seq = next.seq;
      sendingKey = k;
      return queueWrite(() => post('sscc_toggle_check', {
          kid_id: next.kid, task_id: next.task, day: next.day, value: next.value ? '1' : '0', week_of: next.week }))
        .then(d => {
          sendingKey = null;
          removeEntry(k, seq, next.value, false);
          if (d.queued) forReview++;
          if (d.weekOf && d.weekOf !== state.weekOf) weekMoved = true;
          else state.rev = d.rev;
          return step();
        }, e => {
          sendingKey = null;
          if (isNetErr(e)) { setOffline(true); return null; }
          // Keep it: the page reloads for a fresh token, or the person has to log in again.
          if (e.code === 'bad_nonce' || e.status === 401) { authProblem = e.message; return null; }
          // The server refused it (week archived, task removed…): drop it.
          if (e.code === 'week_archived') archivedWeek++; else refused.push(e.message);
          removeEntry(k, seq, next.value, true);
          return step();
        });
    };
    flushing = Promise.resolve().then(step).catch(() => {}).then(() => {
      flushing = null;
      refreshSyncUi();
      const tell = () => {
        if (authProblem) showMsg(authProblem + ' Your ticks are saved on this device and will be sent after you log in.', true);
        // A dialog, not a brief message, so it isn't missed while the app reconnects.
        if (forReview) {
          const n = forReview + (forReview === 1 ? ' tick' : ' ticks');
          uiAlert(isAdmin()
            ? `${n} made offline arrived after that week was archived, so the archive wasn't changed. They're waiting in View Past Weeks for you to apply or discard.`
            : `${n} made offline arrived after that week was archived, so the archive wasn't changed. A parent can apply ${forReview === 1 ? 'it' : 'them'} in View Past Weeks.`, 'Week archived');
        }
        if (archivedWeek) {
          uiAlert(archivedWeek + (archivedWeek === 1 ? ' tick made offline was' : ' ticks made offline were') + ' not saved, because that week is no longer on the chart.', 'Week archived');
        } else if (refused.length) {
          const n = refused.length;
          showMsg(n + (n === 1 ? ' tick' : ' ticks') + ' could not be saved: ' + [...new Set(refused)].join(' '), true);
        }
      };
      if (forReview) refreshArchives();
      if (refused.length || archivedWeek || weekMoved) forceReload().then(tell); else tell();
    });
    return flushing;
  }

  function refreshArchives() {
    return post('sscc_get_archives', {}).then(a => {
      const opened = new Map(state.archives.map(x => [x.id, x.kids]));
      state.archives = (a.archives || []).map(x => Object.assign(x, opened.get(x.id) ? { kids: opened.get(x.id) } : {}));
      if (state.currentArchiveIndex === -1) renderChart();
    }).catch(() => {});
  }

  // ── Unsynced changes (parents, in Past Weeks) ─────────────────────────────
  const DAY_NAMES = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' };
  function unsyncedCount() { return state.archives.reduce((n, a) => n + (a.unsynced?.length || 0), 0); }
  function renderUnsynced(archive) {
    const list = archive?.unsynced || [];
    if (!isAdmin() || !list.length) return '';
    const kidName  = id => state.kids.find(k => k.id === id)?.name || 'A removed kid';
    const taskName = (kidId, taskId) => {
      for (const c of state.kids.find(k => k.id === kidId)?.categories || []) for (const t of c.tasks || []) if (t.id === taskId) return t.name;
      return 'a removed task';
    };
    return `<div class="sscc-unsynced" role="region" aria-label="Unsynced changes">
      <strong>📥 ${list.length} unsynced ${list.length === 1 ? 'change' : 'changes'}</strong>
      <p>Made offline and sent after this week was archived. The week hasn't changed; apply or discard each one.</p>
      <ul>${list.map(u => `<li>
        <span>${esc(kidName(u.kid_id))}: ${u.value ? 'tick' : 'untick'} <em>${esc(taskName(u.kid_id, u.task_id))}</em> on ${DAY_NAMES[u.day] || esc(u.day)}${u.by ? ` <small>(${esc(u.by)})</small>` : ''}</span>
        <span><button class="sscc-btn-sm sscc-unsynced-btn" data-ids="${esc(u.id)}" data-apply="1">Apply</button>
        <button class="sscc-btn-sm sscc-btn-outline sscc-unsynced-btn" data-ids="${esc(u.id)}" data-apply="0">Discard</button></span>
      </li>`).join('')}</ul>
      ${list.length > 1 ? `<div><button class="sscc-btn-sm sscc-unsynced-btn" data-ids="${esc(list.map(u => u.id).join(','))}" data-apply="1">Apply all</button>
        <button class="sscc-btn-sm sscc-btn-outline sscc-unsynced-btn" data-ids="${esc(list.map(u => u.id).join(','))}" data-apply="0">Discard all</button></div>` : ''}
    </div>`;
  }
  function resolveUnsynced(ids, apply) {
    const index = state.currentArchiveIndex;
    const archive = state.archives[index];
    if (!archive) return;
    // Save any change to this week that is still waiting, so applying doesn't undo it.
    const pendingEdit = saveTimer ? JSON.stringify(state.kids) : null;
    clearTimeout(saveTimer); saveTimer = null;
    const save = pendingEdit ? queueWrite(() => post('sscc_update_archive', { archive_id: archive.id, kids: pendingEdit })) : Promise.resolve();
    save.then(() => queueWrite(() => post('sscc_resolve_unsynced', { archive_id: archive.id, ids, apply: apply ? '1' : '0' })))
      .then(d => {
        archive.kids = d.kids || [];
        archive.earnings = d.earnings || archive.earnings;
        archive.unsynced = d.unsynced || [];
        if (state.currentArchiveIndex === index) {
          state.kids = JSON.parse(JSON.stringify(archive.kids));
          renderChart();
        }
        if (d.skipped) showMsg(d.skipped + (d.skipped === 1 ? ' change was' : ' changes were') + ' skipped: the task is no longer in that week.', true);
        else showMsg(apply ? 'Applied to the archived week.' : 'Discarded.');
      })
      .catch(e => showMsg(e.message, true));
  }

  // Switch between online and offline without throwing away what's on screen.
  function setOffline(off) {
    if (state.offline === off) return;
    state.offline = off;
    if (off) {
      state.editMode = false;
      if (state.currentArchiveIndex !== -1) { state.currentArchiveIndex = -1; const copy = readOfflineCopy(); if (copy) applyState(copy); }
      renderChart();
    } else {
      loadAndRender(true);
    }
  }
  // While offline, check now and then (and when the browser says it's back) whether the site answers.
  function tryReconnect() {
    post('sscc_poll', { rev: state.rev }).then(() => setOffline(false)).catch(e => { if (!isNetErr(e)) setOffline(false); });
  }

  // The banner and the small "waiting" marks on ticked boxes.
  function syncBannerHtml() {
    const n = readOutbox().length;
    const waiting = n ? ` ${n} ${n === 1 ? 'tick is' : 'ticks are'} saved on this device and will be sent when you reconnect.` : ' Ticks you make now are saved on this device and sent when you reconnect.';
    if (state.offline) return `<div class="sscc-offline-banner" role="status">📴 You are offline. This is the last chart saved on this device.${waiting} Other changes are paused.</div>`;
    // Online, ticks normally leave within a moment; only mention ones that are taking a while.
    const slow = readOutbox().filter(o => Date.now() - (o.at || 0) > 5000).length;
    if (slow) return `<div class="sscc-offline-banner sscc-sync-banner" role="status">⏳ Sending ${slow} saved ${slow === 1 ? 'tick' : 'ticks'}…</div>`;
    return '';
  }
  function refreshSyncUi() {
    const box = el('sscc-sync-status');
    if (box) box.innerHTML = syncBannerHtml();
    const kid = state.kids[state.activeKidIdx];
    if (!kid || state.currentArchiveIndex !== -1) return;
    const pend = pendingKeys();
    app()?.querySelectorAll('.sscc-check').forEach(b => {
      const task = kid.categories?.[b.dataset.ci]?.tasks?.[b.dataset.ti];
      b.classList.toggle('sscc-check-pending', !!task && pend.has(boxKey({ week: state.weekOf, kid: kid.id, task: task.id, day: b.dataset.day })));
    });
  }

  // ── Write queue ───────────────────────────────────────────────────────────
  // Writes run one at a time so each one carries the latest `rev`, and polling
  // waits while any write is pending, so a reload can't wipe out an unsaved edit.
  let writeChain = Promise.resolve();
  let pendingWrites = 0;
  function queueWrite(fn) {
    pendingWrites++;
    const p = writeChain.then(fn);
    writeChain = p.catch(() => {}).then(() => { pendingWrites--; });
    return p;
  }
  function onWriteError(e) {
    showMsg(e.message, true);
    if (e.code === 'conflict') { clearTimeout(saveTimer); saveTimer = null; forceReload(); }
  }

  function fmtWeek(w) {
    if (!w) return '';
    const d = new Date(w + 'T00:00:00');
    const e = new Date(d); e.setDate(d.getDate() + 6);
    return d.toLocaleDateString('en-US',{month:'short',day:'numeric'}) + ' – ' +
           e.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
  }

  function uid() { return 'id_' + Math.random().toString(36).slice(2,9); }

  function showMsg(text, isErr) {
    const m = el('sscc-msg');
    if (!m) return;
    m.textContent = text;
    m.className = 'sscc-msg ' + (isErr ? 'sscc-msg-err' : 'sscc-msg-ok');
    clearTimeout(m._t);
    m._t = setTimeout(() => { m.textContent = ''; m.className = 'sscc-msg'; }, 4000);
  }

  // ── Boot Sequence ─────────────────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', () => {
    const container = app();
    if (!container) return;
    
    if (cfg.loggedIn) {
        if (state.family || cfg.family) {
            state.family = cfg.family;
            loadAndRender();
        } else {
            renderFamilyGate();
        }
    }
  });

  // ── Family Create / Join ──────────────────────────────────────────────────
  function renderFamilyGate() {
    app().innerHTML = `
    <div class="sscc-gate">
      <div class="sscc-gate-card">
        <div class="sscc-gate-icon">⭐</div>
        <h2>Welcome, ${esc(cfg.user?.name || 'there')}!</h2>
        <p>You're not in a family yet. Create a new one or join an existing family.</p>
        <div class="sscc-tabs">
          <button class="sscc-tab active" data-tab="create">Create Family</button>
          <button class="sscc-tab" data-tab="join">Join Family</button>
        </div>
        <div id="tab-create" class="sscc-tab-panel">
          <label>Family Name <input id="cf-name" type="text" placeholder="e.g. The Russells" maxlength="60"></label>
          <label>Family Password <input id="cf-pass" type="password" placeholder="Min 8 characters" minlength="8"></label>
          <label>Confirm Password <input id="cf-pass2" type="password" placeholder="Repeat password"></label>
          <button class="sscc-btn" id="btn-create">Create Family ⭐</button>
        </div>
        <div id="tab-join" class="sscc-tab-panel" hidden>
          <label>Family Name <input id="jf-name" type="text" placeholder="Exact family name"></label>
          <label>Family Password <input id="jf-pass" type="password" placeholder="Family password"></label>
          <button class="sscc-btn" id="btn-join">Join Family</button>
        </div>
        <div id="sscc-msg" class="sscc-msg"></div>
      </div>
    </div>`;

    app().querySelectorAll('.sscc-tab').forEach(tab => {
      tab.onclick = () => {
        app().querySelectorAll('.sscc-tab').forEach(t => t.classList.remove('active'));
        app().querySelectorAll('.sscc-tab-panel').forEach(p => p.hidden = true);
        tab.classList.add('active');
        el('tab-' + tab.dataset.tab).hidden = false;
      };
    });

    el('btn-create').onclick = () => {
      const name = el('cf-name').value.trim(), pass = el('cf-pass').value, pass2 = el('cf-pass2').value;
      if (!name || pass.length < 8) return showMsg('Name required; password must be 8+ characters.', true);
      if (pass !== pass2) return showMsg('Passwords do not match.', true);
      el('btn-create').disabled = true;
      post('sscc_create_family', { family_name: name, family_pass: pass }).then(d => { state.family = d.family; loadAndRender(); }).catch(e => { showMsg(e.message, true); el('btn-create').disabled = false; });
    };

    el('btn-join').onclick = () => {
      const name = el('jf-name').value.trim(), pass = el('jf-pass').value;
      if (!name || !pass) return showMsg('Enter family name and password.', true);
      el('btn-join').disabled = true;
      post('sscc_join_family', { family_name: name, family_pass: pass }).then(d => { state.family = d.family; loadAndRender(); }).catch(e => { showMsg(e.message, true); el('btn-join').disabled = false; });
    };
  }

  // ── Load Data & Render Chart ──────────────────────────────────────────────
  // quiet: keep the chart on screen while reloading (used when the connection comes back).
  function loadAndRender(quiet) {
    if (!quiet) app().innerHTML = '<div class="sscc-loading"><span class="sscc-spinner">⭐</span> Loading chart…</div>';
    
    post('sscc_get_state', {})
      .then(d => {
        state.offline = false;
        applyState(d);
        saveOfflineCopy(d);
        state.currentArchiveIndex = -1; // Force Live Mode
        if (quiet) renderChart();

        post('sscc_get_archives', {}).then(a => { state.archives = a.archives || []; renderChart(); }).catch(() => renderChart());
        startPolling();
        flushOutbox(); // ticks made while offline
      }).catch(e => {
        // No connection: show the last chart this device loaded. Ticks still work and wait in the outbox.
        const copy = isNetErr(e) ? readOfflineCopy() : null;
        if (copy) {
          state.offline = true;
          applyState(copy);
          state.currentArchiveIndex = -1;
          renderChart();
          startPolling();
          return;
        }
        if (quiet && isNetErr(e)) { state.offline = true; renderChart(); startPolling(); return; }
        app().innerHTML = `<div class="sscc-err">Error: ${esc(e.message)}</div>`;
      });
  }

  function startPolling() {
    clearInterval(state.pollTimer);
    state.pollTimer = setInterval(() => {
      if (state.offline) return tryReconnect();
      if (state.currentArchiveIndex !== -1) return; // Prevent live-sync overwriting an open archive
      if (pendingWrites > 0 || saveTimer) return; // our own change is still being saved
      // Don't redraw under someone who is typing in an edit field.
      const focused = document.activeElement;
      if (focused && app()?.contains(focused) && /^(INPUT|SELECT|TEXTAREA)$/.test(focused.tagName)) return;
      post('sscc_poll', { rev: state.rev }).then(d => { if (d.changed) silentReload(); }).catch(() => {});
    }, POLL);
  }

  function silentReload() {
    if (state.currentArchiveIndex !== -1) return;
    if (pendingWrites > 0 || saveTimer) return;
    forceReload();
  }

  function forceReload() {
    if (state.currentArchiveIndex !== -1) return Promise.resolve();
    return post('sscc_get_state', {}).then(d => {
        applyState(d);
        saveOfflineCopy(d);
        renderChart();
      }).catch(() => {});
  }

  // ── Smart Save (Context Aware) ────────────────────────────────────────────
  let saveTimer = null;
  function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveChart, 800);
  }

  function saveChart() {
    saveTimer = null;
    if (state.currentArchiveIndex !== -1) {
        // Save edits directly to the historical archive
        const archiveId = state.archives[state.currentArchiveIndex].id;
        const kids = JSON.stringify(state.kids);
        queueWrite(() => post('sscc_update_archive', { archive_id: archiveId, kids }))
          .then(d => { const a = state.archives.find(x => x.id === archiveId); if (a && d?.earnings) a.earnings = d.earnings; })
          .catch(e => showMsg('Archive save failed: ' + e.message, true));
    } else {
        // Save to live chart. base_rev lets the server refuse the save if someone else changed the chart meanwhile.
        queueWrite(() => post('sscc_save_chart', { kids: JSON.stringify(state.kids), base_rev: state.rev }))
          .then(d => { state.rev = d.rev; })
          .catch(onWriteError);
    }
  }

  // Past weeks are listed up front, but each week's chart is only downloaded when it's opened.
  function loadArchive(index) {
      if (index < 0 || index >= state.archives.length) return;
      const archive = state.archives[index];
      const show = () => {
          state.currentArchiveIndex = index;
          state.kids = JSON.parse(JSON.stringify(archive.kids || []));
          state.weekOf = archive.week_of;
          state.editMode = false; // Turn off edit mode to prevent accidental overrides initially
          const mine = myKidId();
          const i = mine ? state.kids.findIndex(k => k.id === mine) : -1;
          state.activeKidIdx = i >= 0 ? i : (state.activeKidIdx < state.kids.length ? state.activeKidIdx : 0);
          renderChart();
      };
      if (archive.kids) return show();
      post('sscc_get_archive_by_id', { archive_id: archive.id })
        .then(d => { archive.kids = d.kids || []; show(); })
        .catch(e => showMsg(e.message, true));
  }

  // ── Main Chart Renderer ───────────────────────────────────────────────────
  function renderChart() {
    renderPending = state.currentArchiveIndex === -1 ? pendingKeys()
      : new Set(isAdmin() ? (state.archives[state.currentArchiveIndex]?.unsynced || []).map(u => boxKey({ week: state.weekOf, kid: u.kid_id, task: u.task_id, day: u.day })) : []);
    const kid  = state.kids[state.activeKidIdx] || null;
    const fam  = state.family;
    const isLive = state.currentArchiveIndex === -1;
    
    app().innerHTML = `
    <div class="sscc-header">
      <div class="sscc-header-top">
        <h1>⭐ Super Star Chore Chart</h1>
        <button onclick="toggleTheme()" class="sscc-btn-sm sscc-theme-toggle" title="Toggle Light/Dark Mode" aria-label="Toggle light or dark mode">☀️/🌙</button>
        <div class="sscc-family-badge" title="Family: ${esc(fam?.name)}">${esc(fam?.name)}</div>
      </div>
      <div class="sscc-header-meta">
        Week of: <strong>${esc(fmtWeek(state.weekOf))}</strong>
        &nbsp;·&nbsp; Hi, ${esc(userLabel())}
        <a href="#" id="btn-leave" class="sscc-link-sm">Leave Family</a>
      </div>
    </div>

    <div id="sscc-sync-status">${syncBannerHtml()}</div>
    ${cfg.isGuest && !state.offline ? '<div class="sscc-guest-banner">You joined with an invite link. <button class="sscc-btn-sm" id="btn-claim">Add your email</button> so you can log in on other devices.</div>' : ''}

    <div class="sscc-toolbar">
      <button class="sscc-btn-sm sscc-btn-install" id="btn-install-pwa" style="display:${(deferredPrompt || (isIos() && !isStandalone())) ? 'inline-block' : 'none'};">📱 Install App</button>
      ${isAdmin() && !state.offline ? '<button class="sscc-btn-sm" id="btn-magic-link">🔗 Invite Link</button>' : ''}

      ${isLive && isAdmin() && !state.offline ? `
          <button class="sscc-btn-sm" id="btn-archive">🗄 Archive & New Week</button>
          <button class="sscc-btn-sm" id="btn-defaults">⚙ Edit Settings</button>
      ` : ''}
      ${canEdit() ? `<button class="sscc-btn-sm ${state.editMode?'active':''}" id="btn-edit">
        ${state.editMode ? '✅ Done Editing' : '✏ Edit Kid'}
      </button>` : ''}
      ${!state.offline ? '<button class="sscc-btn-sm" id="btn-earnings">💰 Earnings</button>' : ''}
      <button class="sscc-btn-sm" id="btn-print">🖨 Print</button>
    </div>
    
    ${state.editMode ? '<div class="sscc-edit-banner">✏️ Edit Mode — changes save automatically</div>' : ''}

    ${!isLive ? `
      <div class="sscc-nav-bar" style="background:var(--bg-card, #f5f5f5); padding:10px; display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; border-radius:6px; border:1px solid #ccc;">
        <button id="btn-prev-week" class="sscc-btn-sm" ${state.currentArchiveIndex === state.archives.length - 1 ? 'disabled' : ''}>◀ Older Week</button>
        <span style="font-weight:bold; color:#e11d48;">${isAdmin() ? 'Editing Past Week' : 'Viewing Past Week'}</span>
        <div>
          ${isAdmin() ? `<button id="btn-make-current" class="sscc-btn-sm" style="background:#f59e0b; color:#fff; border-color:#d97706;">Restore as Live Week</button>` : ''}
          <button id="btn-next-week" class="sscc-btn-sm">Newer Week ▶</button>
          <button id="btn-back-live" class="sscc-btn-sm" style="margin-left:10px; background:#10b981; color:#fff; border-color:#059669;">Back to Live</button>
        </div>
      </div>
    ` : (state.archives.length > 0 && !state.offline ? `
      <div class="sscc-nav-bar" style="margin-bottom:15px;">
        <button id="btn-view-archives" class="sscc-btn-sm sscc-btn-outline" style="width:100%; text-align:center;">🕒 View Past Weeks${isAdmin() && unsyncedCount() ? ` · 📥 ${unsyncedCount()} unsynced ${unsyncedCount() === 1 ? 'change' : 'changes'} to review` : ''}</button>
      </div>
    ` : '')}

    ${!isLive ? renderUnsynced(state.archives[state.currentArchiveIndex]) : ''}

    <div class="sscc-kid-tabs">
      ${state.kids.map((k,i) => (myKidId() && k.id !== myKidId()) ? '' : `
        <button class="sscc-kid-tab ${i===state.activeKidIdx?'active':''}" data-idx="${i}">
          ${esc(k.name)}
          ${state.kids.length > 1 && state.editMode && isLive && isAdmin() ? `<span class="sscc-rm-kid" data-kidid="${esc(k.id)}">✕</span>` : ''}
        </button>`).join('')}
      ${state.editMode && isLive && isAdmin() ? '<button class="sscc-kid-tab sscc-add-kid" id="btn-add-kid">+ Add Kid</button>' : ''}
    </div>

    <div id="sscc-msg" class="sscc-msg"></div>

    ${kid ? renderKidChart(kid) : '<div class="sscc-no-kids">No kids yet. Click Edit Kid → + Add Kid.</div>'}
    ${kid ? renderEarnings(kid) : ''}
    `;

    bindChartEvents();
  }

  function renderKidChart(kid) {
    const isLive = state.currentArchiveIndex === -1;
    return `
    <div class="sscc-print-header sscc-print-only">
      <h2 style="text-align:center; font-size: 24px; margin: 0 0 15px 0;">Super Star Chore Chart</h2>
      <div style="display:flex; justify-content: space-between; font-size: 16px; margin-bottom: 10px;">
        <div><strong>Name:</strong> ${esc(kid.name)}</div>
        <div><strong>Week of:</strong> ${esc(fmtWeek(state.weekOf))}</div>
      </div>
      <div style="font-size: 14px; margin-bottom: 15px; border-bottom: 2px solid #000; padding-bottom: 5px;">
        Team Duty (unpaid) | <strong>$</strong> Paid Gig
      </div>
    </div>
    
    <div class="sscc-chart-wrap">
    ${state.editMode && state.kids.length > 0 && isLive && isAdmin() ? `
      <div class="sscc-edit-kid-name">
        Kid Name: <input class="sscc-kid-name-input" type="text" value="${esc(kid.name)}" maxlength="40">
      </div>` : ''}
    <table class="sscc-table">
      <thead>
        <tr>
          <th class="sscc-th-task">Task</th>
          ${DLBLS.map(d=>`<th>${d}</th>`).join('')}
          <th>Total</th>
        </tr>
      </thead>
      <tbody>
        ${(kid.categories||[]).map((cat,ci) => `
          <tr class="sscc-cat-row">
            <td colspan="9">
              <strong>${ci + 1}. ${esc(cat.name).toUpperCase()}</strong> ${cat.isPaidCat ? '<span class="sscc-paid-badge sscc-no-print">💰 Paid</span>' : '<span class="sscc-unpaid-badge sscc-no-print">Team Duty</span>'}
            </td>
          </tr>
          ${(cat.tasks||[]).map((task,ti) => renderTaskRow(task, ci, ti, cat.isPaidCat)).join('')}
          ${state.editMode ? `<tr class="sscc-add-task-row"><td colspan="9">
            <button class="sscc-add-task sscc-btn-outline sscc-btn-sm" data-ci="${ci}">+ Add Personal Task</button>
          </td></tr>` : ''}
        `).join('')}
      </tbody>
    </table>
    </div>`;
  }

  function renderTaskRow(task, ci, ti, isCatPaid) {
    const paid   = task.isPaid || isCatPaid;
    const checks = task.checks || {};
    const done   = DAYS.filter(d => checks[d]).length;
    const earned = paid ? (task.unit === 'flat' ? (done > 0 ? task.amount : 0) : done * (task.amount||0)) : null;
    const isShared = task.scope !== 'personal'; // Default to shared if undefined
    const isLive   = state.currentArchiveIndex === -1;
    const kidId    = state.kids[state.activeKidIdx]?.id;
    const pending  = d => renderPending.has(boxKey({ week: state.weekOf, kid: kidId, task: task.id, day: d }));
    
    let taskNameCell = '';
    if (state.editMode) {
        const tasksLen = state.kids[state.activeKidIdx].categories[ci].tasks.length;
        // Move controls for ALL tasks in edit mode
        const moveControls = `
          <span class="sscc-move-task-up" data-ci="${ci}" data-ti="${ti}" style="cursor:${ti === 0 ? 'default' : 'pointer'}; opacity:${ti === 0 ? '0.3' : '1'}; margin-right:2px;" title="Move Up">⬆️</span>
          <span class="sscc-move-task-down" data-ci="${ci}" data-ti="${ti}" style="cursor:${ti === tasksLen - 1 ? 'default' : 'pointer'}; opacity:${ti === tasksLen - 1 ? '0.3' : '1'}; margin-right:8px;" title="Move Down">⬇️</span>
        `;

        if (isShared) {
            // Locked Shared Task (Visually distinct in Edit Mode)
            taskNameCell = `
              <span title="Shared Task (Edit in Settings)">🔒</span>
              ${moveControls}
              ${paid ? `<span class="sscc-paid-dot">$</span>` : ''}
              <span style="opacity:0.7;">${esc(task.name)}</span>
              ${paid && task.unit === 'flat' ? ` <em class="sscc-flat" style="opacity:0.7;">- $${Number(task.amount).toFixed(2)}/flat</em>` : ''}
              ${paid && task.unit === 'day'  ? ` <em class="sscc-rate" style="opacity:0.7;">$${Number(task.amount).toFixed(2)}/day</em>` : ''}
            `;
        } else {
            // Fully Editable Personal Task
            taskNameCell = `
              <span class="sscc-rm-task" data-ci="${ci}" data-ti="${ti}" style="cursor:pointer; color:#e11d48; margin-right:4px;" title="Remove Task">✕</span>
              ${moveControls}
              <input class="sscc-task-input" type="text" data-ci="${ci}" data-ti="${ti}" value="${esc(task.name)}" maxlength="80">
              <label class="sscc-paid-toggle">
                <input type="checkbox" class="sscc-task-paid" data-ci="${ci}" data-ti="${ti}" ${task.isPaid?'checked':''}>
                Paid
              </label>
              ${task.isPaid ? `<input class="sscc-task-amount" type="number" step="0.01" min="0" data-ci="${ci}" data-ti="${ti}" value="${esc(Number(task.amount)||0)}" style="width:55px">
                <select class="sscc-task-unit" data-ci="${ci}" data-ti="${ti}">
                  <option ${task.unit==='day'?'selected':''}>day</option>
                  <option ${task.unit==='flat'?'selected':''}>flat</option>
                </select>` : ''}
            `;
        }
    } else {
        // Standard View Mode
        taskNameCell = `
          ${paid ? `<span class="sscc-paid-dot">$</span>` : ''}
          ${esc(task.name)}
          ${paid && task.unit === 'flat' ? ` <em class="sscc-flat">- $${Number(task.amount).toFixed(2)}/flat</em>` : ''}
          ${paid && task.unit === 'day'  ? ` <em class="sscc-rate">$${Number(task.amount).toFixed(2)}/day</em>` : ''}
        `;
    }

    return `<tr class="sscc-task-row ${paid?'paid':'unpaid'} ${isShared && state.editMode ? 'sscc-shared-task' : ''}" data-ci="${ci}" data-ti="${ti}">
      <td class="sscc-task-name">${taskNameCell}</td>
      ${DAYS.map(d => `
        <td class="sscc-check-cell">
          <button class="sscc-check ${checks[d]?'checked':''} ${pending(d)?'sscc-check-pending':''}" data-ci="${ci}" data-ti="${ti}" data-day="${d}" aria-label="${DLBLS[DAYS.indexOf(d)]}: ${esc(task.name)}" aria-pressed="${checks[d]?'true':'false'}" ${(state.editMode || (state.offline && !isLive) || (!isLive && !isAdmin()))?'disabled':''}>
            ${checks[d]?'✓':''}
          </button>
        </td>`).join('')}
      <td class="sscc-total">${paid ? (earned > 0 ? '$' + earned.toFixed(2) : '$0.00') : '—'}</td>
    </tr>`;
  }

  function renderEarnings(kid) {
    let total = 0;
    (kid.categories||[]).forEach(cat => {
      (cat.tasks||[]).forEach(t => {
        if (!t.isPaid && !cat.isPaidCat) return;
        const done = DAYS.filter(d => t.checks?.[d]).length;
        total += t.unit === 'flat' ? (done > 0 ? (t.amount||0) : 0) : done * (t.amount||0);
      });
    });
    return `<div class="sscc-earnings">
      <div style="font-size:16px; font-weight:bold; margin-bottom:8px;" class="sscc-print-only">WEEKLY EARNINGS SUMMARY</div>
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <span>Weekly Earnings for <strong>${esc(kid.name)}</strong>:</span>
        <span class="sscc-earnings-total">$${total.toFixed(2)}</span>
      </div>
    </div>`;
  }

  // ── Event Binding ─────────────────────────────────────────────────────────
  function bindChartEvents() {
    
    // Archive Navigation
    const btnViewArch = el('btn-view-archives');
    if (btnViewArch) btnViewArch.onclick = () => {
        // Open the newest week that has unsynced changes, if any.
        const i = isAdmin() ? state.archives.findIndex(a => a.unsynced?.length) : -1;
        loadArchive(i >= 0 ? i : 0);
    };
    app().querySelectorAll('.sscc-unsynced-btn').forEach(b => {
        b.onclick = () => resolveUnsynced(b.dataset.ids, b.dataset.apply === '1');
    });

    const btnPrev = el('btn-prev-week');
    if (btnPrev) btnPrev.onclick = () => loadArchive(state.currentArchiveIndex + 1);

    const btnNext = el('btn-next-week');
    if (btnNext) btnNext.onclick = () => {
        if (state.currentArchiveIndex === 0) {
            state.currentArchiveIndex = -1;
            loadAndRender(); // Back to live
        } else {
            loadArchive(state.currentArchiveIndex - 1);
        }
    };

    const btnBack = el('btn-back-live');
    if (btnBack) btnBack.onclick = () => {
        state.currentArchiveIndex = -1;
        loadAndRender();
    };

    const btnMakeCurrent = el('btn-make-current');
    if (btnMakeCurrent) {
        btnMakeCurrent.onclick = async () => {
            if (!await uiConfirm('Make this past week the live chart again? The current live week moves into Past Weeks in its place.', 'Restore week')) return;
            const archiveId = state.archives[state.currentArchiveIndex].id;
            queueWrite(() => post('sscc_make_current', { archive_id: archiveId }))
                .then(() => { state.currentArchiveIndex = -1; loadAndRender(); showMsg('Week restored successfully!'); })
                .catch(e => showMsg(e.message, true));
        };
    }

    const btnInstall = el('btn-install-pwa');
    if (btnInstall) {
        if (isIos() && !isStandalone()) {
            btnInstall.style.display = 'inline-block';
            btnInstall.onclick = () => uiAlert('1. Tap the Share button at the bottom of Safari.\n2. Scroll down and tap "Add to Home Screen".', 'Install on iPhone or iPad');
        } else {
            btnInstall.onclick = async () => {
                if (deferredPrompt) {
                    deferredPrompt.prompt();
                    const { outcome } = await deferredPrompt.userChoice;
                    if (outcome === 'accepted') btnInstall.style.display = 'none';
                    deferredPrompt = null;
                }
            };
        }
    }

    const btnMagic = el('btn-magic-link');
    if (btnMagic) {
        btnMagic.onclick = () => {
            post('sscc_get_magic_link', {}).then(d => { navigator.clipboard.writeText(d.url); showMsg('Invite Link copied to clipboard!'); }).catch(e => showMsg(e.message, true));
        };
    }

    app().querySelectorAll('.sscc-kid-tab[data-idx]').forEach(btn => {
      btn.onclick = () => { state.activeKidIdx = parseInt(btn.dataset.idx); renderChart(); };
    });

    app().querySelectorAll('.sscc-rm-kid').forEach(btn => {
      btn.onclick = async e => {
        e.stopPropagation();
        if (!await uiConfirm('Remove this kid and all their data?', 'Remove kid')) return;
        queueWrite(() => post('sscc_remove_kid', { kid_id: btn.dataset.kidid })).then(d => { state.kids = d.kids; state.rev = d.rev; state.activeKidIdx = 0; renderChart(); }).catch(onWriteError);
      };
    });

    const addKid = el('btn-add-kid');
    if (addKid) addKid.onclick = async () => {
      const name = await uiPrompt('Kid name:', 'Kid ' + (state.kids.length + 1), 'Add a kid');
      if (!name) return;
      queueWrite(() => post('sscc_add_kid', { kid_name: name })).then(d => { state.kids = d.kids; state.rev = d.rev; state.activeKidIdx = state.kids.length - 1; renderChart(); }).catch(onWriteError);
    };

    const kidInput = app().querySelector('.sscc-kid-name-input');
    if (kidInput) kidInput.onchange = () => {
      const kid = state.kids[state.activeKidIdx];
      if (!kid || !kidInput.value.trim()) return;
      queueWrite(() => post('sscc_rename_kid', { kid_id: kid.id, kid_name: kidInput.value.trim() })).then(d => { state.kids = d.kids; state.rev = d.rev; renderChart(); }).catch(onWriteError);
    };

    // Task Editing (Personal Only)
    app().querySelectorAll('.sscc-task-input').forEach(inp => {
      inp.onchange = () => {
        const ci = parseInt(inp.dataset.ci), ti = parseInt(inp.dataset.ti);
        state.kids[state.activeKidIdx].categories[ci].tasks[ti].name = inp.value;
        scheduleSave();
      };
    });

    app().querySelectorAll('.sscc-task-paid').forEach(cb => {
      cb.onchange = () => {
        const ci = parseInt(cb.dataset.ci), ti = parseInt(cb.dataset.ti);
        state.kids[state.activeKidIdx].categories[ci].tasks[ti].isPaid = cb.checked;
        scheduleSave(); renderChart(); 
      };
    });

    app().querySelectorAll('.sscc-task-amount').forEach(inp => {
      inp.onchange = () => {
        const ci = parseInt(inp.dataset.ci), ti = parseInt(inp.dataset.ti);
        state.kids[state.activeKidIdx].categories[ci].tasks[ti].amount = parseFloat(inp.value)||0;
        scheduleSave();
      };
    });

    app().querySelectorAll('.sscc-task-unit').forEach(sel => {
      sel.onchange = () => {
        const ci = parseInt(sel.dataset.ci), ti = parseInt(sel.dataset.ti);
        state.kids[state.activeKidIdx].categories[ci].tasks[ti].unit = sel.value;
        scheduleSave();
      };
    });

    app().querySelectorAll('.sscc-rm-task').forEach(btn => {
      btn.onclick = async () => {
        const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti);
        if (!await uiConfirm('Remove this personal task?', 'Remove task')) return;
        state.kids[state.activeKidIdx].categories[ci].tasks.splice(ti, 1);
        scheduleSave(); renderChart();
      };
    });
	
	// Move Tasks Up/Down
    app().querySelectorAll('.sscc-move-task-up').forEach(btn => {
      btn.onclick = () => {
        const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti);
        if (ti > 0) {
          const tasks = state.kids[state.activeKidIdx].categories[ci].tasks;
          [tasks[ti - 1], tasks[ti]] = [tasks[ti], tasks[ti - 1]]; // Swap array items
          scheduleSave(); renderChart();
        }
      };
    });

    app().querySelectorAll('.sscc-move-task-down').forEach(btn => {
      btn.onclick = () => {
        const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti);
        const tasks = state.kids[state.activeKidIdx].categories[ci].tasks;
        if (ti < tasks.length - 1) {
          [tasks[ti + 1], tasks[ti]] = [tasks[ti], tasks[ti + 1]]; // Swap array items
          scheduleSave(); renderChart();
        }
      };
    });

    // Add Personal Task
    app().querySelectorAll('.sscc-add-task').forEach(btn => {
      btn.onclick = () => {
        const ci = parseInt(btn.dataset.ci);
        const cat = state.kids[state.activeKidIdx].categories[ci];
        // Inject as 'personal' scope
        cat.tasks.push({ id: uid(), name: 'New Personal Task', isPaid: cat.isPaidCat, amount: 0, unit: 'day', scope: 'personal', checks: Object.fromEntries(DAYS.map(d=>[d,false])) });
        scheduleSave(); renderChart();
      };
    });

    // Checkboxes (Now allow saving to archives!)
    app().querySelectorAll('.sscc-check').forEach(btn => {
      btn.onclick = () => {
        const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti), day = btn.dataset.day;
        const task = state.kids[state.activeKidIdx].categories[ci].tasks[ti];
        task.checks = task.checks || {};
        const before = !!task.checks[day];
        task.checks[day] = !before;
        btn.classList.toggle('checked', task.checks[day]);
        btn.textContent = task.checks[day] ? '✓' : '';
        if (state.currentArchiveIndex !== -1) {
          scheduleSave(); // past week: save the archive copy
        } else {
          // Live week: send just this box, so ticks from two devices never overwrite each other.
          // It goes through the outbox, so it's kept if the connection drops (or is already gone).
          const kid = state.kids[state.activeKidIdx];
          queueTick(kid.id, task.id, day, task.checks[day], before);
          refreshSyncUi();
          flushOutbox();
          setTimeout(refreshSyncUi, 1600); // mark it if it's still waiting
        }
        
        const earn = app().querySelector('.sscc-earnings-total');
        if (earn) {
          let t = 0;
          (state.kids[state.activeKidIdx].categories||[]).forEach(cat => {
            (cat.tasks||[]).forEach(tk => {
              if (!tk.isPaid && !cat.isPaidCat) return;
              const done = DAYS.filter(d => tk.checks?.[d]).length;
              t += tk.unit==='flat' ? (done>0?tk.amount:0) : done*(tk.amount||0);
            });
          });
          earn.textContent = '$' + t.toFixed(2);
        }
        
        const totalCell = btn.closest('tr').querySelector('.sscc-total');
        if (totalCell) {
          const task2 = state.kids[state.activeKidIdx].categories[ci].tasks[ti];
          const paid  = task2.isPaid || state.kids[state.activeKidIdx].categories[ci].isPaidCat;
          const done  = DAYS.filter(d => task2.checks?.[d]).length;
          const earned = paid ? (task2.unit==='flat' ? (done>0?task2.amount:0) : done*(task2.amount||0)) : null;
          totalCell.textContent = paid ? (earned > 0 ? '$' + earned.toFixed(2) : '$0.00') : '—';
        }
      };
    });

    const btnEarn = el('btn-earnings');
    if (btnEarn) btnEarn.onclick = openEarningsHistory;

    const btnClaim = el('btn-claim');
    if (btnClaim) btnClaim.onclick = async () => {
      const v = await ssccDialog({ title: 'Add your email', message: 'Use this email and password to log in on other devices.', ok: 'Save',
        fields: [ { name: 'email', label: 'Email', type: 'email', autocomplete: 'email' }, { name: 'password', label: 'Password (6+ characters)', type: 'password', autocomplete: 'new-password' } ] });
      if (!v) return;
      post('sscc_claim_account', v).then(() => window.location.reload()).catch(e => uiAlert(e.message, 'Could not save'));
    };

    const btnEdit = el('btn-edit');
    if (btnEdit) btnEdit.onclick = () => { state.editMode = !state.editMode; renderChart(); };

    const btnPrint = el('btn-print');
    if (btnPrint) {
      btnPrint.onclick = () => {
        const iframe = document.createElement('iframe');
        iframe.style.position = 'fixed';
        iframe.style.right = '0';
        iframe.style.bottom = '0';
        iframe.style.width = '0';
        iframe.style.height = '0';
        iframe.style.border = 'none';
        document.body.appendChild(iframe);

        const appHtml = document.getElementById('sscc-app').innerHTML;
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(`
          <!DOCTYPE html>
          <html>
          <head>
            <title>Super Star Chore Chart</title>
            <link rel="stylesheet" href="${cfg.pluginUrl}assets/app.css" type="text/css" />
            <style>
              body { margin: 0; padding: 0; background: #fff; }
              .sscc-toolbar, .sscc-kid-tabs, .sscc-header, .sscc-nav-bar,
              .sscc-edit-banner, .sscc-msg, .sscc-add-task-row, 
              .sscc-add-cat-row, .sscc-btn, .sscc-btn-sm, 
              .sscc-rm-kid, .sscc-modal-overlay, .sscc-no-print { 
                display: none !important; 
              }
              .sscc-print-only { display: block !important; }
            </style>
          </head>
          <body>
            <div id="sscc-app">
              ${appHtml}
            </div>
            <script>
              window.onload = function() {
                setTimeout(function() { window.focus(); window.print(); }, 400); 
              };
            </script>
          </body>
          </html>
        `);
        doc.close();

        setTimeout(() => { if (document.body.contains(iframe)) document.body.removeChild(iframe); }, 10000);
      };
    }

    const btnArchive = el('btn-archive');
    if (btnArchive) btnArchive.onclick = handleArchive;

    const btnDefaults = el('btn-defaults');
    if (btnDefaults) btnDefaults.onclick = handleEditDefaults;

    const btnLeave = el('btn-leave');
    if (btnLeave) btnLeave.onclick = async e => {
      e.preventDefault();
      if (!await uiConfirm('Leave the ' + (state.family?.name||'') + ' family? You will need the family password or a new invite link to rejoin.', 'Leave family')) return;
      post('sscc_leave_family', {}).then(() => { state.family = null; clearInterval(state.pollTimer); renderFamilyGate(); }).catch(e => showMsg(e.message, true));
    };
  }

  // ── Automatic Smart Archive ───────────────────────────────────────────────
  async function handleArchive() {
    if (!await uiConfirm('Archive this week and start a new one?\n\nThe new week uses your current task template and keeps each kid\'s personal tasks.', 'Archive week')) return;
    
    const btn = el('btn-archive');
    if (btn) btn.disabled = true; // no double taps
    queueWrite(() => post('sscc_archive_week', { week_of: state.weekOf }))
      .then(d => {
        state.weekOf = d.newWeekOf;
        state.kids   = d.kids;
        state.rev    = d.rev;
        state.activeKidIdx = 0;
        showMsg('Week archived! New week starting ' + fmtWeek(d.newWeekOf));
        
        post('sscc_get_archives', {}).then(a => { state.archives = a.archives || []; renderChart(); }).catch(() => renderChart());
      })
      .catch(e => { if (btn) btn.disabled = false; onWriteError(e); });
  }

  // ── Earnings History ──────────────────────────────────────────────────────
  // One row per archived week, one column per kid. Admins tick "paid" when a
  // week's money has been handed over; the totals show what is still owed.
  function openEarningsHistory() {
      const overlay = document.createElement('div');
      overlay.className = 'sscc-modal-overlay';
      document.body.appendChild(overlay);
      const close = () => overlay.remove();

      const render = () => {
          const mine = myKidId();
          // Kids: current ones first, then any that only appear in older weeks.
          const kids = state.kids.map(k => ({ id: k.id, name: k.name }));
          state.archives.forEach(a => (a.earnings || []).forEach(e => { if (!kids.find(k => k.id === e.kid_id)) kids.push({ id: e.kid_id, name: e.name }); }));
          const shown = mine ? kids.filter(k => k.id === mine) : kids;
          const liveKids = state.currentArchiveIndex === -1 ? state.kids : [];
          const live = id => { const k = liveKids.find(x => x.id === id); return k ? kidTotal(k) : null; };
          const cell = (a, k) => (a.earnings || []).find(e => e.kid_id === k.id);
          const totals = shown.map(k => {
              let earned = 0, paid = 0;
              state.archives.forEach(a => { const c = cell(a, k); if (!c) return; earned += c.total; if ((a.paid || []).includes(k.id)) paid += c.total; });
              return { earned, paid, owed: earned - paid };
          });

          overlay.innerHTML = `
          <div class="sscc-modal sscc-earnings-modal" role="dialog" aria-modal="true" aria-labelledby="earn-title">
            <div class="sscc-modal-hdr">
              <h2 id="earn-title">💰 Earnings History</h2>
              <button class="sscc-modal-close" id="earn-close" aria-label="Close">✕</button>
            </div>
            <p class="sscc-modal-sub">Totals for archived weeks. ${isAdmin() ? 'Tick <strong>Paid</strong> once you have paid a kid for that week.' : ''}</p>
            ${shown.length ? `
            <div class="sscc-earn-summary">
              ${shown.map((k, i) => `
                <div class="sscc-earn-card">
                  <div class="sscc-earn-name">${esc(k.name)}</div>
                  <div><span>Earned</span><strong>${money(totals[i].earned)}</strong></div>
                  <div><span>Paid out</span><strong>${money(totals[i].paid)}</strong></div>
                  <div class="sscc-earn-owed"><span>Still owed</span><strong>${money(totals[i].owed)}</strong></div>
                </div>`).join('')}
            </div>
            <div class="sscc-earn-table-wrap">
            <table class="sscc-earn-table">
              <thead><tr><th>Week of</th>${shown.map(k => `<th>${esc(k.name)}</th>`).join('')}</tr></thead>
              <tbody>
                ${liveKids.length ? `<tr class="sscc-earn-live"><td>${esc(fmtWeek(state.weekOf))}<br><em>this week, in progress</em></td>
                  ${shown.map(k => { const v = live(k.id); return `<td>${v === null ? '—' : money(v)}</td>`; }).join('')}</tr>` : ''}
                ${state.archives.map(a => `<tr><td>${esc(fmtWeek(a.week_of))}</td>
                  ${shown.map(k => { const c = cell(a, k); if (!c) return '<td>—</td>';
                      const paid = (a.paid || []).includes(k.id);
                      return `<td>${money(c.total)}
                        ${isAdmin() ? `<label class="sscc-paid-toggle"><input type="checkbox" class="sscc-paid-out" data-aid="${a.id}" data-kid="${esc(k.id)}" ${paid ? 'checked' : ''}> Paid</label>`
                                    : (paid ? '<span class="sscc-paid-badge">Paid</span>' : '')}</td>`; }).join('')}</tr>`).join('')}
              </tbody>
            </table>
            </div>
            ${state.archives.length ? '' : '<p class="sscc-modal-sub">No archived weeks yet. Earnings appear here after the first "Archive & New Week".</p>'}
            ` : '<p class="sscc-modal-sub">No kids yet.</p>'}
            <div id="sscc-msg-earn" class="sscc-msg"></div>
          </div>`;

          overlay.querySelector('#earn-close').onclick = close;
          overlay.onclick = e => { if (e.target === overlay) close(); };
          overlay.querySelectorAll('.sscc-paid-out').forEach(cb => {
              cb.onchange = () => {
                  const a = state.archives.find(x => x.id === parseInt(cb.dataset.aid));
                  post('sscc_set_paid_out', { archive_id: a.id, kid_id: cb.dataset.kid, paid: cb.checked ? '1' : '0' })
                    .then(d => { a.paid = d.paid || []; render(); })
                    .catch(e => { cb.checked = !cb.checked; const m = el('sscc-msg-earn'); m.textContent = e.message; m.className = 'sscc-msg sscc-msg-err'; });
              };
          });
      };

      // Refresh the list (it holds each week's totals) before showing it.
      post('sscc_get_archives', {}).then(a => {
          const old = new Map(state.archives.map(x => [x.id, x.kids]));
          state.archives = (a.archives || []).map(x => ({ ...x, kids: old.get(x.id) }));
          render();
      }).catch(() => render());
  }

  function kidTotal(kid) {
      let total = 0;
      (kid.categories || []).forEach(cat => (cat.tasks || []).forEach(t => {
          if (!t.isPaid && !cat.isPaidCat) return;
          const done = DAYS.filter(d => t.checks?.[d]).length;
          total += t.unit === 'flat' ? (done > 0 ? (Number(t.amount) || 0) : 0) : done * (Number(t.amount) || 0);
      }));
      return total;
  }

  // ── Edit Settings / Defaults Modal (Global Shared Template) ─────────────
  function handleEditDefaults() {
      const overlay = document.createElement('div');
      overlay.className = 'sscc-modal-overlay';
      document.body.appendChild(overlay);

      const defs = JSON.parse(JSON.stringify(state.defaults));

      function renderModal() {
          overlay.innerHTML = `
          <div class="sscc-modal">
            <div class="sscc-modal-hdr">
              <h2>⚙ Edit Global Settings</h2>
              <button class="sscc-modal-close" id="def-close">✕</button>
            </div>
            <div style="margin-bottom: 20px; padding: 15px; background: rgba(0,0,0,0.05); border-radius: 8px;">
              <label style="font-weight:bold; display:block; margin-bottom:8px;">Change Family Password:</label>
              <input type="text" id="new-fam-pass" placeholder="Leave blank to keep current password" style="width:100%; padding:10px; border:1px solid var(--border-color, #ccc); border-radius:4px;">
            </div>
            <div class="sscc-settings-box">
              <label class="sscc-check-label"><input type="checkbox" id="set-auto-archive" ${state.settings?.autoArchive ? 'checked' : ''}>
                Archive the week automatically early on Monday morning</label>
            </div>
            <div class="sscc-settings-box">
              <h3 class="sscc-settings-h">Family members</h3>
              <p class="sscc-modal-sub">Admins (parents) manage everything. Members can tick boxes and edit personal tasks. Link a member to a kid to make a <strong>kid account</strong>: they only see and tick that kid's chart.</p>
              <div id="set-members">Loading…</div>
            </div>
            <h3 style="margin-bottom:10px; font-size:16px;">Global Task Template (All Kids):</h3>
            <p style="margin-bottom:15px; font-size:14px; font-weight: bold; color: #d97706;">
              ⚠️ Saving changes here will instantly update the live chart for ALL kids. Existing checkmarks will be kept.
            </p>
            
            <div id="def-cats">
              ${defs.map((cat, ci) => `
                <div class="sscc-def-cat" data-ci="${ci}" style="margin-bottom:15px; padding:10px; border:1px solid var(--border-color, #ddd); border-radius:6px; background:var(--bg-card, #fff);">
                  <div class="sscc-def-cat-hdr" style="margin-bottom:10px; display:flex; gap:10px; align-items:center;">
                    <input class="sscc-def-catname" type="text" data-ci="${ci}" value="${esc(cat.name)}" maxlength="60" style="flex:1; padding:5px;">
                    <label style="white-space:nowrap;"><input type="checkbox" class="sscc-def-catpaid" data-ci="${ci}" ${cat.isPaidCat ? 'checked' : ''}> Paid</label>
                    <button class="sscc-rm-defcat sscc-btn-sm" data-ci="${ci}">✕ Remove</button>
                  </div>
                  ${(cat.tasks || []).map((t, ti) => `
                    <div class="sscc-def-task" data-ci="${ci}" data-ti="${ti}" style="display:flex; gap:10px; margin-bottom:5px; align-items:center; padding-left:20px;">
                      <button class="sscc-rm-deftask sscc-btn-sm" data-ci="${ci}" data-ti="${ti}" style="padding: 2px 6px;" title="Remove">✕</button>
					  <button class="sscc-move-deftask-up sscc-btn-sm" data-ci="${ci}" data-ti="${ti}" style="padding: 2px 6px;" title="Move Up" ${ti === 0 ? 'disabled' : ''}>⬆️</button>
					  <button class="sscc-move-deftask-down sscc-btn-sm" data-ci="${ci}" data-ti="${ti}" style="padding: 2px 6px;" title="Move Down" ${ti === cat.tasks.length - 1 ? 'disabled' : ''}>⬇️</button>
                      <input class="sscc-def-taskname" type="text" data-ci="${ci}" data-ti="${ti}" value="${esc(t.name)}" maxlength="80" style="flex:1; padding:5px;">
                      <label style="white-space:nowrap;"><input type="checkbox" class="sscc-def-taskpaid" data-ci="${ci}" data-ti="${ti}" ${t.isPaid ? 'checked' : ''}> $</label>
                      <input class="sscc-def-amount" type="number" step="0.01" min="0" data-ci="${ci}" data-ti="${ti}" value="${esc(Number(t.amount) || 0)}" style="width:60px; padding:5px;">
                      <select class="sscc-def-unit" data-ci="${ci}" data-ti="${ti}" style="padding:5px;">
                        <option ${t.unit === 'day' ? 'selected' : ''}>day</option>
                        <option ${t.unit === 'flat' ? 'selected' : ''}>flat</option>
                      </select>
                    </div>`).join('')}
                  <button class="sscc-add-deftask sscc-btn-sm" data-ci="${ci}" style="margin-left:20px; margin-top:5px;">+ Add Shared Task</button>
                </div>`).join('')}
            </div>
            <button id="btn-add-defcat" class="sscc-btn-sm" style="margin-bottom:20px;">+ Add Category</button>
            <div class="sscc-modal-footer">
              <button class="sscc-btn" id="def-save">💾 Save Settings</button>
              <button class="sscc-btn sscc-btn-outline" id="def-cancel">Cancel</button>
            </div>
            <div id="sscc-msg-modal" class="sscc-msg"></div>
          </div>`;
          bindModalEvents();
          renderMembers();
      }

      let members = null;
      function renderMembers() {
          const box = overlay.querySelector('#set-members');
          if (!box) return;
          if (!members) {
              post('sscc_get_members', {}).then(d => { members = d.members || []; renderMembers(); })
                .catch(e => { box.textContent = e.message; });
              return;
          }
          box.innerHTML = `<table class="sscc-members-table">
            <thead><tr><th>Account</th><th>Role</th><th>Kid account for</th><th></th></tr></thead>
            <tbody>${members.map(m => `
              <tr data-uid="${m.user_id}">
                <td>${esc(m.email)}${m.is_me ? ' <em>(you)</em>' : ''}</td>
                <td><select class="sscc-mem-role" aria-label="Role for ${esc(m.email)}">
                  <option value="admin" ${m.role === 'admin' ? 'selected' : ''}>Admin (parent)</option>
                  <option value="member" ${m.role !== 'admin' ? 'selected' : ''}>Member</option>
                </select></td>
                <td><select class="sscc-mem-kid" aria-label="Kid for ${esc(m.email)}" ${m.role === 'admin' ? 'disabled' : ''}>
                  <option value="">Whole family</option>
                  ${state.kids.map(k => `<option value="${esc(k.id)}" ${m.kid_id === k.id ? 'selected' : ''}>${esc(k.name)}</option>`).join('')}
                </select></td>
                <td>${m.is_me ? '' : '<button class="sscc-btn-sm sscc-mem-remove">Remove</button>'}</td>
              </tr>`).join('')}</tbody></table>
            <div id="sscc-msg-members" class="sscc-msg"></div>`;

          const say = (t, err) => { const m = overlay.querySelector('#sscc-msg-members'); m.textContent = t; m.className = 'sscc-msg ' + (err ? 'sscc-msg-err' : 'sscc-msg-ok'); };
          box.querySelectorAll('tr[data-uid]').forEach(row => {
              const uid = parseInt(row.dataset.uid);
              const m = members.find(x => x.user_id === uid);
              const save = () => {
                  const role = row.querySelector('.sscc-mem-role').value;
                  const kid  = role === 'admin' ? '' : row.querySelector('.sscc-mem-kid').value;
                  post('sscc_update_member', { user_id: uid, role, kid_id: kid })
                    .then(() => { m.role = role; m.kid_id = kid || null; renderMembers(); say('Saved.'); })
                    .catch(e => { renderMembers(); say(e.message, true); });
              };
              row.querySelector('.sscc-mem-role').onchange = save;
              row.querySelector('.sscc-mem-kid').onchange = save;
              const rm = row.querySelector('.sscc-mem-remove');
              if (rm) rm.onclick = async () => {
                  if (!await uiConfirm('Remove ' + m.email + ' from the family?', 'Remove')) return;
                  post('sscc_remove_member', { user_id: uid })
                    .then(() => { members = members.filter(x => x.user_id !== uid); renderMembers(); })
                    .catch(e => say(e.message, true));
              };
          });
      }

      function bindModalEvents() {
          overlay.querySelector('#def-close').onclick = () => overlay.remove();
          overlay.querySelector('#def-cancel').onclick = () => overlay.remove();
          
          overlay.querySelectorAll('.sscc-add-deftask').forEach(btn => {
              btn.onclick = () => { collect(); defs[btn.dataset.ci].tasks.push({ id: uid(), name: 'New Shared Task', isPaid: false, amount: 0, unit: 'day', scope: 'shared' }); renderModal(); };
          });

          overlay.querySelectorAll('.sscc-rm-deftask').forEach(btn => {
              btn.onclick = () => { collect(); defs[btn.dataset.ci].tasks.splice(btn.dataset.ti, 1); renderModal(); };
          });
		  overlay.querySelectorAll('.sscc-move-deftask-up').forEach(btn => {
              btn.onclick = () => { 
                  collect(); 
                  const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti); 
                  if (ti > 0) { 
                      [defs[ci].tasks[ti - 1], defs[ci].tasks[ti]] = [defs[ci].tasks[ti], defs[ci].tasks[ti - 1]]; 
                      renderModal(); 
                  } 
              };
          });

          overlay.querySelectorAll('.sscc-move-deftask-down').forEach(btn => {
              btn.onclick = () => { 
                  collect(); 
                  const ci = parseInt(btn.dataset.ci), ti = parseInt(btn.dataset.ti); 
                  if (ti < defs[ci].tasks.length - 1) { 
                      [defs[ci].tasks[ti + 1], defs[ci].tasks[ti]] = [defs[ci].tasks[ti], defs[ci].tasks[ti + 1]]; 
                      renderModal(); 
                  } 
              };
          });

          overlay.querySelectorAll('.sscc-rm-defcat').forEach(btn => {
              btn.onclick = () => { collect(); defs.splice(btn.dataset.ci, 1); renderModal(); };
          });

          overlay.querySelector('#btn-add-defcat').onclick = () => { 
              collect(); defs.push({ id: uid(), name: 'New Category', isPaidCat: false, tasks: [] }); renderModal(); 
          };

          overlay.querySelector('#def-save').onclick = () => {
              collect();
              const newPass = el('new-fam-pass').value.trim();
              const msgModal = el('sscc-msg-modal');
              const showModalMsg = (txt, err) => { msgModal.textContent = txt; msgModal.className = 'sscc-msg ' + (err ? 'sscc-msg-err' : 'sscc-msg-ok'); };

              const savePromises = [queueWrite(() => post('sscc_save_defaults', { defaults: JSON.stringify(defs) }))];
              const auto = el('set-auto-archive').checked;
              if (auto !== !!state.settings?.autoArchive) {
                  savePromises.push(post('sscc_save_family_settings', { auto_archive: auto ? '1' : '0' }).then(d => { state.settings = d.settings; }));
              }
              
              if (newPass.length > 0) {
                  if (newPass.length < 8) return showModalMsg('Family password must be at least 8 characters.', true);
                  savePromises.push(post('sscc_change_family_password', { new_password: newPass }));
              }

              Promise.all(savePromises).then(() => { 
                  showMsg('Global Settings Applied to Live Chart!'); 
                  overlay.remove(); 
                  forceReload(); // show the merged chart right away
              }).catch(e => showModalMsg(e.message, true));
          };
      }

      const collect = () => {
          overlay.querySelectorAll('.sscc-def-cat').forEach(catEl => {
              const ci = parseInt(catEl.dataset.ci);
              if(isNaN(ci)) return;
              defs[ci].name = catEl.querySelector('.sscc-def-catname').value;
              defs[ci].isPaidCat = catEl.querySelector('.sscc-def-catpaid').checked;
              
              catEl.querySelectorAll('.sscc-def-task').forEach(taskEl => {
                  const ti = parseInt(taskEl.dataset.ti);
                  if (defs[ci].tasks[ti]) {
                      defs[ci].tasks[ti].name = taskEl.querySelector('.sscc-def-taskname').value;
                      defs[ci].tasks[ti].isPaid = taskEl.querySelector('.sscc-def-taskpaid').checked;
                      defs[ci].tasks[ti].amount = parseFloat(taskEl.querySelector('.sscc-def-amount').value) || 0;
                      defs[ci].tasks[ti].unit = taskEl.querySelector('.sscc-def-unit').value;
                  }
              });
          });
      };

      renderModal();
  }

})();