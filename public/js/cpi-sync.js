/*
 * CPISync — keeps the in-browser `db` object in sync with MySQL (Laravel),
 * safely when several people work at the same time.
 *
 * Saving: every save() compares `db` with the last state the server confirmed
 * and sends only what changed — per-record upserts/deletes for collections and
 * whole values for settings — each with the revision it was based on. If
 * someone else changed the same record first, the server refuses the whole
 * save (409); the page then loads the latest data and tells the user.
 *
 * Receiving: every few seconds the page asks for changes made since its
 * revision and merges them in, unless the user is busy (unsaved change, open
 * form/dialog, typing), in which case it waits for the next round.
 *
 * Record payloads are sent as JSON strings so the server stores exactly what
 * the browser produced.
 */
(function () {
  'use strict';

  const cfg = window.CPI_CONFIG || {};
  const KINDS = cfg.collections || {};          // key -> 'list' | 'map'
  const DEBOUNCE_MS = 300;
  const RETRY_MS = 5000;
  const POLL_MS = Math.max(5000, Number(cfg.pollMs) || 15000);

  let confirmed = {};      // key -> snapshot the server has stored
  let recRev = {};         // collection key -> Map(record key -> revision)
  let setRev = {};         // setting key -> revision
  let since = 0;           // last server revision merged into this page
  let latestDb = null;
  let timer = null;
  let inFlight = null;
  let polling = null;
  let dirty = false;
  let failing = false;
  let sessionEnded = false;

  // ------------------------------------------------------------- helpers

  function csrf() {
    const m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function bn() {
    try { return (localStorage.getItem('cpi_lang') || 'bn') === 'bn'; } catch (_) { return true; }
  }

  function notify(msg, error) {
    if (typeof window.showToast === 'function') window.showToast(msg, error);
    else console[error ? 'error' : 'log'](msg);
  }

  function listKeys(arr) {
    const keys = arr.map((item, i) =>
      item && typeof item === 'object' && item.id != null && item.id !== '' ? String(item.id) : '#' + i);
    return new Set(keys).size === keys.length ? keys : arr.map((_, i) => '#' + i);
  }

  function snapshot(key, value) {
    const kind = KINDS[key];
    if (kind === 'list' && Array.isArray(value)) {
      const order = listKeys(value);
      const recs = new Map();
      value.forEach((item, i) => recs.set(order[i], JSON.stringify(item === undefined ? null : item)));
      return { kind, order, recs };
    }
    if (kind === 'map' && value && typeof value === 'object' && !Array.isArray(value)) {
      const recs = new Map();
      for (const [k, v] of Object.entries(value)) if (v !== undefined) recs.set(k, JSON.stringify(v));
      return { kind, order: [...recs.keys()], recs };
    }
    return { kind: 'value', json: value === undefined ? undefined : JSON.stringify(value) };
  }

  function snapshotAll(state) {
    const out = {};
    if (state && typeof state === 'object') for (const k of Object.keys(state)) out[k] = snapshot(k, state[k]);
    return out;
  }

  function revOf(key, rk) {
    const m = recRev[key];
    return (m && m.get(rk)) || 0;
  }

  function loadRevisions(meta) {
    recRev = {};
    for (const [key, revs] of Object.entries((meta && meta.records) || {})) recRev[key] = new Map(Object.entries(revs));
    setRev = Object.assign({}, (meta && meta.settings) || {});
    since = Number((meta && meta.revision) || 0);
  }

  // ---------------------------------------------------------------- saving

  function diff(next) {
    const ops = [];
    const keys = new Set([...Object.keys(confirmed), ...Object.keys(next)]);
    const superOnly = new Set(cfg.superOnlyKeys || []);
    const isSuper = !!(cfg.user && cfg.user.isSuper);
    for (const key of keys) {
      // Users & roles can only be changed by a Super Admin (the server enforces it too).
      if (!isSuper && superOnly.has(key)) continue;
      const a = confirmed[key], b = next[key];
      if (!b || (b.kind === 'value' && b.json === undefined)) {
        if (a) ops.push({ key, kind: 'remove', base: setRev[key] || 0 });
        continue;
      }
      if (b.kind === 'value') {
        if (!a || a.kind !== 'value' || a.json !== b.json) ops.push({ key, kind: 'value', value: b.json, base: setRev[key] || 0 });
        continue;
      }
      const prev = a && a.kind === b.kind ? a : { recs: new Map(), order: [] };
      const upsert = [];
      const del = [];
      const prevPos = new Map(prev.order.map((k, i) => [k, i]));
      b.order.forEach((rk, i) => {
        const json = b.recs.get(rk);
        if (prev.recs.get(rk) !== json || (b.kind === 'list' && !prevPos.has(rk))) upsert.push([rk, i, json, revOf(key, rk)]);
      });
      for (const rk of prev.recs.keys()) if (!b.recs.has(rk)) del.push([rk, revOf(key, rk)]);
      const op = { key, kind: b.kind, upsert, delete: del };
      if (!a || a.kind !== b.kind) op.replace = true;
      if (b.kind === 'list' && prev.order.join('\u0000') !== b.order.join('\u0000')) op.order = b.order;
      if (upsert.length || del.length || op.order || op.replace) ops.push(op);
    }
    return ops;
  }

  function rememberWritten(ops, body) {
    const rejected = new Set(body.rejected || []);
    for (const op of ops) {
      if (rejected.has(op.key)) continue;
      if (op.kind === 'value') setRev[op.key] = (body.settingRevs || {})[op.key] || setRev[op.key] || 0;
      else if (op.kind === 'remove') delete setRev[op.key];
      else {
        const m = recRev[op.key] || (recRev[op.key] = new Map());
        if (op.replace) m.clear();
        for (const [rk] of op.delete) m.delete(rk);
        for (const [rk, rev] of Object.entries((body.revs || {})[op.key] || {})) m.set(rk, rev);
      }
    }
  }

  async function flush(keepalive) {
    timer = null;
    if (inFlight) { dirty = true; return inFlight; }
    if (!latestDb || sessionEnded) return;
    const next = snapshotAll(latestDb);
    const ops = diff(next);
    if (!ops.length) return;
    dirty = false;
    inFlight = fetch(cfg.syncUrl, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: !!keepalive,
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ ops }),
    }).then(async (res) => {
      if (res.status === 401 || res.status === 419) return endSession();
      const body = await res.json().catch(() => ({}));
      if (res.status === 409) {
        failing = false;
        dirty = false;
        await resync(conflictMessage(body.conflict));
        return;
      }
      if (res.status === 422) {
        // The server refused the data itself; retrying the same data cannot help.
        console.error('CPISync rejected data', body);
        failing = false;
        await resync(bn() ? 'তথ্য সঠিক না হওয়ায় সেভ হয়নি — সর্বশেষ তথ্য দেখানো হলো' : 'Not saved: the data was refused — the latest data is now shown');
        return;
      }
      if (res.status === 403 && body.setup) { sessionEnded = true; window.location.href = body.setup; return; }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      confirmed = next;
      rememberWritten(ops, body);
      if (failing) notify(bn() ? 'সার্ভারে সেভ আবার চালু হয়েছে' : 'Saving to server resumed', false);
      failing = false;
      // The server added to what was sent (who added a student, saved photo links): fetch it soon.
      if (body.rewritten) setTimeout(poll, 400);
      if (Array.isArray(body.rejected) && body.rejected.length) {
        console.warn('CPISync: no permission to save', body.rejected);
        await resync(bn() ? 'এই পরিবর্তন সেভ করার অনুমতি আপনার নেই — সংরক্ষিত হয়নি' : 'You do not have permission to save this change — it was not saved');
      }
    }).catch((err) => {
      console.error('CPISync save failed', err);
      if (!failing) notify(bn() ? 'ডেটাবেজে সেভ হয়নি — আবার চেষ্টা করা হচ্ছে' : 'Could not save to database — retrying', true);
      failing = true;
      dirty = true;
    }).finally(() => {
      inFlight = null;
      if (dirty && !sessionEnded) schedule(failing ? RETRY_MS : DEBOUNCE_MS);
    });
    return inFlight;
  }

  function conflictMessage(reason) {
    const b = bn();
    if (reason === 'duplicate') {
      return b ? 'এই নম্বরটি (ইনভয়েস নং / শিক্ষার্থী আইডি) এর মধ্যে অন্য কেউ ব্যবহার করেছেন। সর্বশেষ তথ্য দেখানো হলো — আবার চেষ্টা করুন।'
        : 'That number (invoice no. / student ID) was just used by someone else. The latest data is now shown — please try again.';
    }
    if (reason === 'duplicate_student') {
      return b ? 'এই শিক্ষার্থী আগে থেকেই আছে (একই ইমেইল, মোবাইল, রেজিস্ট্রেশন, রোল বা নাম ও জন্মতারিখ)। নতুন প্রোফাইল তৈরি হয়নি — সর্বশেষ তথ্য দেখানো হলো।'
        : 'This student already exists (same e-mail, mobile, registration, roll, or name and date of birth). No new profile was created — the latest data is now shown.';
    }
    if (reason === 'bad_file') {
      return b ? 'ফাইলটি নেওয়া যায়নি: ফাইলের ধরন মেলে না, অথবা এতে স্ক্রিপ্ট, ম্যাক্রো বা ভাইরাস আছে। কিছু সেভ হয়নি। অন্য ফাইল দিয়ে আবার চেষ্টা করুন।'
        : 'The file was refused: it is not the type it claims to be, or it holds a script, macro or virus. Nothing was saved. Try again with another file.';
    }
    if (reason === 'overpaid') {
      return b ? 'এই বিলের টাকা এর মধ্যে অন্য কেউ আদায় করেছেন — একই বিলে দুবার আদায় আটকানো হয়েছে। সর্বশেষ তথ্য দেখানো হলো।'
        : 'This invoice was just paid by someone else — collecting it twice was blocked. The latest data is now shown.';
    }
    return b ? 'অন্য একজন একই তথ্য এর মধ্যে বদলেছেন। সর্বশেষ তথ্য দেখানো হলো — আপনার শেষ পরিবর্তনটি সেভ হয়নি, আবার করুন।'
      : 'Someone else changed the same data. The latest data is now shown — your last change was not saved, please redo it.';
  }

  function endSession() {
    sessionEnded = true;
    notify(bn() ? 'সেশন শেষ হয়েছে — আবার লগইন করুন' : 'Your session has ended — please sign in again', true);
    setTimeout(() => { window.location.href = cfg.loginUrl || '/login'; }, 2500);
  }

  function schedule(ms) {
    if (timer) clearTimeout(timer);
    timer = setTimeout(flush, ms);
  }

  function pending() {
    return !!(timer || inFlight || failing);
  }

  /** Send everything still waiting (before logout or a password call). */
  async function flushAll() {
    for (let i = 0; i < 10; i++) {
      if (timer) { clearTimeout(timer); await flush(); }
      else if (inFlight) await inFlight;
      else break;
    }
  }

  // ------------------------------------------------------------- receiving

  async function fetchChanges(from) {
    const res = await fetch(cfg.changesUrl + '?since=' + encodeURIComponent(from) + '&scope=' + encodeURIComponent(cfg.scope || ''), {
      credentials: 'same-origin', headers: { 'Accept': 'application/json' },
    });
    if (res.status === 401 || res.status === 419) { endSession(); return null; }
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  }

  /** Merge server changes into db (in place). Returns true when anything differed. */
  function merge(ch) {
    const db = latestDb;
    let changed = false;
    // A full answer also comes when this user's permissions were changed.
    if (ch.full && ch.scope) cfg.scope = ch.scope;

    if (ch.full) {
      for (const key of Object.keys(db)) {
        if (!(key in ch.settings) && !(key in ch.collections)) { delete db[key]; changed = true; }
      }
      recRev = {};
      setRev = {};
    }

    for (const key of ch.removedSettings || []) {
      if (key in db) { delete db[key]; changed = true; }
      delete setRev[key];
    }
    for (const [key, [value, rev]] of Object.entries(ch.settings || {})) {
      if (rev) setRev[key] = rev;
      const json = JSON.stringify(value);
      if (!confirmed[key] || confirmed[key].json !== json) { db[key] = value; changed = true; }
      confirmed[key] = snapshot(key, db[key]);
    }

    for (const [key, c] of Object.entries(ch.collections || {})) {
      const kind = KINDS[key];
      const m = (recRev[key] = recRev[key] || new Map());
      if (ch.full) {
        if (kind === 'list') db[key] = c.upsert.map((u) => u[2]);
        else { const o = {}; for (const [rk, , data] of c.upsert) o[rk] = data; db[key] = o; }
        for (const [rk, , , rev] of c.upsert) if (rev) m.set(rk, rev);
        confirmed[key] = snapshot(key, db[key]);
        changed = true;
        continue;
      }
      const before = confirmed[key] && confirmed[key].recs;
      if (kind === 'map') {
        const o = db[key] && typeof db[key] === 'object' ? db[key] : (db[key] = {});
        for (const rk of c.delete) { if (rk in o) { delete o[rk]; changed = true; } m.delete(rk); }
        for (const [rk, , data, rev] of c.upsert) {
          m.set(rk, rev);
          if (!before || before.get(rk) !== JSON.stringify(data)) { o[rk] = data; changed = true; }
        }
      } else {
        const arr = Array.isArray(db[key]) ? db[key] : (db[key] = []);
        const gone = new Set(c.delete);
        for (const rk of c.delete) m.delete(rk);
        if (gone.size) {
          const keys = listKeys(arr);
          for (let i = arr.length - 1; i >= 0; i--) if (gone.has(keys[i])) { arr.splice(i, 1); changed = true; }
        }
        for (const [rk, pos, data, rev] of c.upsert) {
          m.set(rk, rev);
          if (before && before.get(rk) === JSON.stringify(data)) continue;
          const idx = listKeys(arr).indexOf(rk);
          if (idx >= 0) arr[idx] = data;
          else arr.splice(Math.min(Math.max(0, pos), arr.length), 0, data);
          changed = true;
        }
      }
      confirmed[key] = snapshot(key, db[key]);
    }

    since = Math.max(since, Number(ch.revision) || 0);
    if (ch.full) since = Number(ch.revision) || 0;
    return changed;
  }

  function userBusy() {
    if (document.querySelector('#modalRoot .modal')) return true;
    const a = document.activeElement;
    return !!(a && a !== document.body && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName));
  }

  function redraw() {
    if (typeof window.render !== 'function') return;
    const content = document.querySelector('.content');
    const y = window.scrollY, cy = content ? content.scrollTop : 0;
    window.render();
    window.scrollTo(0, y);
    if (content) content.scrollTop = cy;
  }

  async function poll() {
    if (!latestDb || sessionEnded || pending() || userBusy() || document.visibilityState === 'hidden') return;
    if (polling) return polling;
    polling = (async () => {
      try {
        const ch = await fetchChanges(since);
        // The user started something meanwhile: keep their work, try next round.
        if (!ch || pending() || userBusy()) return;
        if (merge(ch)) redraw();
      } catch (err) {
        console.warn('CPISync: could not fetch changes', err);
      } finally {
        polling = null;
      }
    })();
    return polling;
  }

  /** Replace local data with the server's latest (after a refused save). */
  async function resync(message) {
    try {
      if (timer) { clearTimeout(timer); timer = null; }
      const ch = await fetchChanges(0);
      if (!ch) return;
      merge(ch);
      if (typeof window.closeModal === 'function') window.closeModal();
      redraw();
    } catch (err) {
      console.error('CPISync: reload failed', err);
      message = bn() ? 'সর্বশেষ তথ্য আনা যায়নি — পেজ রিলোড করুন' : 'Could not load the latest data — please reload the page';
    }
    if (message) notify(message, true);
  }

  setInterval(poll, POLL_MS);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') poll(); });

  window.addEventListener('beforeunload', (e) => {
    if (sessionEnded || !pending()) return;
    if (timer) { clearTimeout(timer); flush(true); }
    e.preventDefault();
    e.returnValue = '';
  });

  window.CPISync = {
    initialState() {
      const read = (id) => {
        const el = document.getElementById(id);
        try { return el ? JSON.parse(el.textContent || 'null') : null; } catch (e) { console.error('Invalid ' + id, e); return null; }
      };
      const state = read('cpi-state');
      confirmed = snapshotAll(state);
      loadRevisions(read('cpi-revisions'));
      return state;
    },
    save(db) {
      latestDb = db;
      schedule(DEBOUNCE_MS);
    },
    flush,
    flushAll,
    pending,
    poll,
    resync,
    revision: () => since,
  };
})();
