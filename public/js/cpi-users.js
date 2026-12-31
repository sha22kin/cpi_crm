/*
 * Users, profiles and student logins:
 *  - "Student Users" page (studentAccounts): add students with a login, who added whom,
 *    login status, password / suspend / block, and the Super Admin overview;
 *  - "My Profile" page (profile) for every user; Super Admin can open anyone's;
 *  - duplicate-student check (same rules as App\Services\StudentRecords::refs);
 *  - quick suspend / block / delete for staff users.
 *
 * Loaded before app.js and only defines functions: they use app.js globals
 * (db, tr, esc, render, ...) when called.
 */

/* ------------------------------------------------------------ student files */

const STUDENT_FILE_RE = /^\/media\/student-files\/[^/]+\/[a-f0-9]{64}$/;

/** A student photo: an uploaded picture not yet saved (data: URL) or a saved file link. */
function isStudentImage(v) {
  return typeof v === 'string' && (/^data:image\/(jpeg|png|webp);base64,/i.test(v) || STUDENT_FILE_RE.test(v));
}

/** Full address, for print windows that do not share the page's base URL. */
function absoluteFileUrl(v) {
  return typeof v === 'string' && v.startsWith('/') ? location.origin + v : v;
}

/* ------------------------------------------------------------- duplicates */

function studentRefs(s) {
  const p = s.profile || {};
  const email = String(p.email || '').trim().toLowerCase();
  let phone = String(s.phone || '').replace(/[০-৯]/g, (d) => String('০১২৩৪৫৬৭৮৯'.indexOf(d))).replace(/\D+/g, '');
  phone = phone.length >= 10 ? phone.slice(-10) : '';
  const name = String(s.name || '').trim().replace(/\s+/g, ' ').toLowerCase();
  const dob = String(p.dob || '').trim();
  return {
    email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? email : '',
    phone,
    reg: String(s.reg || '').trim().toUpperCase(),
    roll: String(s.roll || '').trim().toUpperCase(),
    namedob: name && /^\d{4}-\d{2}-\d{2}$/.test(dob) ? name + '|' + dob : '',
  };
}

const DUPLICATE_LABELS = {
  email: ['ইমেইল', 'e-mail'],
  phone: ['মোবাইল নম্বর', 'mobile number'],
  reg: ['রেজিস্ট্রেশন নম্বর', 'registration number'],
  roll: ['রোল নম্বর', 'roll number'],
  namedob: ['নাম ও জন্মতারিখ', 'name and date of birth'],
};

/** {field, student} when another student already has a value this one uses (unchanged values are not re-checked). */
function studentDuplicate(candidate, id) {
  const mine = studentRefs(candidate);
  const before = id ? getStu(id) : null;
  const old = before ? studentRefs(before) : {};
  for (const k of Object.keys(mine)) {
    const v = mine[k];
    if (!v || old[k] === v) continue;
    const other = db.students.find((s) => s.id !== id && studentRefs(s)[k] === v);
    if (other) return { field: k, student: other };
  }
  return null;
}

function duplicateMessage(d) {
  const [b, e] = DUPLICATE_LABELS[d.field];
  return tr(
    `এই শিক্ষার্থী আগে থেকেই আছে: ${d.student.name} (${studentSTId(d.student)}), একই ${b}। নতুন প্রোফাইল তৈরি হয়নি।`,
    `This student already exists: ${d.student.name} (${studentSTId(d.student)}) has the same ${e}. No new profile was created.`
  );
}

/* --------------------------------------------------------- student logins */

const studentAccountInfo = { map: {}, loadedAt: 0, loading: null, failed: false };

async function loadStudentAccounts(force) {
  if (!force && (studentAccountInfo.loadedAt && Date.now() - studentAccountInfo.loadedAt < 30000)) return;
  if (studentAccountInfo.loading) return studentAccountInfo.loading;
  studentAccountInfo.loading = (async () => {
    try {
      const r = await fetch(CPI_CONFIG.studentAccountsUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!r.ok) { studentAccountInfo.failed = true; return; }
      const j = await r.json();
      studentAccountInfo.map = j.accounts || {};
      studentAccountInfo.loadedAt = Date.now();
      studentAccountInfo.failed = false;
      if ((page === 'studentAccounts' || page === 'profile') && !document.querySelector('#modalRoot .modal')) render();
    } catch (_) {
      studentAccountInfo.failed = true;
    } finally {
      studentAccountInfo.loading = null;
    }
  })();
  return studentAccountInfo.loading;
}

function studentAccountState(st) {
  const a = studentAccountInfo.map[st.id];
  if (!a || !a.email) return { key: 'none', pill: 'gray', label: tr('ইমেইল নেই', 'No e-mail') };
  if (a.status === 'blocked') return { key: 'blocked', pill: 'red', label: tr('ব্লক', 'Blocked') };
  if (a.status === 'suspended') return { key: 'suspended', pill: 'orange', label: tr('সাসপেন্ড', 'Suspended') + (a.until ? ' · ' + fmtDate(a.until) : '') };
  if (!a.passwordSet) return { key: 'nopass', pill: 'blue', label: tr('পাসওয়ার্ড সেট হয়নি', 'No password yet') };
  return { key: 'active', pill: 'green', label: tr('চালু', 'Active') };
}

const addedAt = (st) => String(st.createdBy?.at || '').slice(0, 10);
const addedSort = (a, b) => (b.createdBy?.at || b.admittedAt || '').localeCompare(a.createdBy?.at || a.admittedAt || '');

function addedByCell(st) {
  const c = st.createdBy;
  if (!c || !c.name) return `<span class="rbac-soft">${tr('আগের ডেটা', 'Earlier data')}</span>`;
  return `<strong>${esc(c.name)}</strong><small>${esc(roleName(c.role))} · ${fmtDate(addedAt(st))}</small>`;
}

let studentUserFilters = { search: '', by: '', state: 'all', limit: 100 };

function studentUsersRows() {
  const me = activeDemoUser();
  const by = studentUserFilters.by || (currentRole() === 'super' ? 'all' : 'mine');
  const q = studentUserFilters.search.trim().toLowerCase();
  return db.students.filter((st) => {
    if (by === 'mine' && st.createdBy?.id !== me?.id) return false;
    if (by === 'earlier' && st.createdBy?.id) return false;
    if (!['all', 'mine', 'earlier'].includes(by) && st.createdBy?.id !== by) return false;
    if (studentUserFilters.state !== 'all' && studentAccountState(st).key !== studentUserFilters.state) return false;
    if (q && ![st.name, studentSTId(st), st.roll, st.phone, st.profile?.email].some((v) => String(v || '').toLowerCase().includes(q))) return false;
    return true;
  }).sort(addedSort);
}

function studentUsersOverview() {
  const month = localDate().slice(0, 7);
  const states = db.students.map(studentAccountState);
  const count = (k) => states.filter((s) => s.key === k).length;
  if (currentRole() !== 'super') {
    const me = activeDemoUser();
    const mine = db.students.filter((s) => s.createdBy?.id === me?.id);
    return `<div class="grid-kpi su-kpi">
      ${suTile(tr('আমার যোগ করা শিক্ষার্থী', 'Students I added'), num(mine.length), 'users')}
      ${suTile(tr('এই মাসে যোগ করেছি', 'Added this month'), num(mine.filter((s) => addedAt(s).startsWith(month)).length), 'plus')}
      ${suTile(tr('লগইন চালু (আমার যোগ করা)', 'Logins active (mine)'), num(mine.filter((s) => studentAccountState(s).key === 'active').length), 'check')}
      ${suTile(tr('মোট শিক্ষার্থী', 'All students'), num(db.students.length), 'graduate')}
    </div>`;
  }
  const groups = new Map();
  for (const st of db.students) {
    const id = st.createdBy?.id || '';
    const g = groups.get(id) || { id, name: st.createdBy?.name || '', role: st.createdBy?.role || '', total: 0, month: 0, last: '' };
    g.total++;
    if (addedAt(st).startsWith(month)) g.month++;
    if (addedAt(st) > g.last) g.last = addedAt(st);
    groups.set(id, g);
  }
  const rows = [...groups.values()].sort((a, b) => (a.id ? 0 : 1) - (b.id ? 0 : 1) || b.total - a.total);
  return `<div class="grid-kpi su-kpi">
      ${suTile(tr('মোট শিক্ষার্থী', 'Total students'), num(db.students.length), 'users')}
      ${suTile(tr('লগইন চালু', 'Logins active'), num(count('active')), 'check', 'green')}
      ${suTile(tr('পাসওয়ার্ড সেট হয়নি / ইমেইল নেই', 'No password yet / no e-mail'), num(count('nopass')) + ' / ' + num(count('none')), 'key', 'orange')}
      ${suTile(tr('সাসপেন্ড / ব্লক', 'Suspended / blocked'), num(count('suspended')) + ' / ' + num(count('blocked')), 'bell', 'red')}
    </div>
    <section class="panel" style="margin-bottom:20px"><div class="panel-header"><div><h3>${tr('কে কতজন শিক্ষার্থী যোগ করেছেন', 'Who added how many students')}</h3><p>${tr('নামে চাপলে শুধু তাঁর যোগ করা শিক্ষার্থী দেখাবে', 'Click a name to list only the students they added')}</p></div></div>
    <div class="table-wrap"><table class="data-table su-table"><thead><tr><th>${tr('ইউজার', 'User')}</th><th>${tr('মোট', 'Total')}</th><th>${tr('এই মাসে', 'This month')}</th><th>${tr('সর্বশেষ যোগ', 'Last added')}</th></tr></thead><tbody>
    ${rows.map((g) => `<tr><td>${g.id ? `<button type="button" class="link-btn" data-action="studentUsersBy" data-id="${esc(g.id)}"><strong>${esc(g.name)}</strong></button> <span class="rbac-tag">${esc(roleName(g.role))}</span>` : `<button type="button" class="link-btn" data-action="studentUsersBy" data-id="earlier">${tr('আগের ডেটা (কে যোগ করেছেন জানা নেই)', 'Earlier data (adder unknown)')}</button>`}</td><td><strong>${num(g.total)}</strong></td><td>${num(g.month)}</td><td>${g.last ? fmtDate(g.last) : '—'}</td></tr>`).join('') || `<tr><td colspan="4" class="empty">${tr('এখনো কোনো শিক্ষার্থী নেই', 'No students yet')}</td></tr>`}
    </tbody></table></div></section>`;
}

function suTile(label, value, ic, tone = '') {
  return `<div class="kpi"><div class="kpi-icon su-ico ${tone}">${icon(ic)}</div><div class="kpi-label">${label}</div><div class="kpi-value">${value}</div></div>`;
}

function studentAccountsView() {
  loadStudentAccounts();
  const isSuper = currentRole() === 'super';
  const by = studentUserFilters.by || (isSuper ? 'all' : 'mine');
  const rows = studentUsersRows();
  const shown = rows.slice(0, studentUserFilters.limit);
  const adders = new Map();
  for (const st of db.students) if (st.createdBy?.id) adders.set(st.createdBy.id, st.createdBy.name);
  for (const u of db.roleUsers) if (!adders.has(u.id)) adders.set(u.id, u.name);
  const canPw = can('studentAccounts', 'edit'), canStatus = can('studentAccounts', 'delete');
  const states = [['all', tr('সব অবস্থা', 'All login states')], ['active', tr('লগইন চালু', 'Active')], ['nopass', tr('পাসওয়ার্ড সেট হয়নি', 'No password yet')], ['none', tr('ইমেইল নেই', 'No e-mail')], ['suspended', tr('সাসপেন্ড', 'Suspended')], ['blocked', tr('ব্লক', 'Blocked')]];
  const loading = !studentAccountInfo.loadedAt && !studentAccountInfo.failed;

  return pageHead(tr('স্টুডেন্ট ইউজার', 'Student Users'), tr('শিক্ষার্থী যোগ করুন, তাদের লগইন দেখুন; কে কোন শিক্ষার্থী যোগ করেছেন তা এখানে থাকে', 'Add students, manage their logins and see who added each student'),
    `${btn(`${icon('refresh')} ${tr('রিফ্রেশ', 'Refresh')}`, 'refreshStudentAccounts', 'btn-secondary')}${allowAction('newStudentAccount') ? btn(`${icon('plus')} ${tr('নতুন শিক্ষার্থী যোগ', 'Add Student')}`, 'newStudentAccount', 'btn-primary') : ''}`) +
    `<div class="rbac-notice"><strong>${tr('স্টুডেন্ট প্যানেল', 'STUDENT PANEL')}</strong><div>${tr('শিক্ষার্থী নিজের ইমেইল ও পাসওয়ার্ড দিয়ে আলাদা ঠিকানায় লগইন করে নিজের প্রোফাইল, ফি, বকেয়া, রেজাল্ট ও হাজিরা দেখে:', 'Students sign in at their own address with their e-mail and password to see their profile, fees, dues, results and attendance:')} <a class="wa-link" href="${esc(CPI_CONFIG.studentPanelUrl)}" target="_blank" rel="noopener">${esc(CPI_CONFIG.studentPanelUrl)}</a>. ${tr('ইমেইল থাকলেই লগইন তৈরি হয়; পাসওয়ার্ড এখানে দিন, নয়তো শিক্ষার্থী "পাসওয়ার্ড ভুলে গেছেন?" থেকে নিজে সেট করবে।', 'A login exists for every student with an e-mail; set a password here, or the student sets one with "Forgot password?".')}</div></div>` +
    studentUsersOverview() +
    `<section class="panel"><div class="panel-header"><div><h3>${tr('শিক্ষার্থী ও লগইন', 'Students & logins')}</h3><p>${loading ? tr('লগইনের তথ্য আনা হচ্ছে…', 'Loading login details…') : `${num(rows.length)} ${tr('জন', 'students')}`}</p></div></div>
    <div class="filterbar"><input class="control input-search" id="studentUsersSearch" placeholder="${tr('নাম / এসটি আইডি / রোল / মোবাইল / ইমেইল', 'Name / ST ID / roll / mobile / e-mail')}" value="${esc(studentUserFilters.search)}">
      <select class="control" id="studentUsersBy"><option value="mine" ${by === 'mine' ? 'selected' : ''}>${tr('আমার যোগ করা', 'Added by me')}</option><option value="all" ${by === 'all' ? 'selected' : ''}>${tr('সবার যোগ করা', 'Added by anyone')}</option>${isSuper ? [...adders].map(([id, name]) => `<option value="${esc(id)}" ${by === id ? 'selected' : ''}>${esc(name)}</option>`).join('') + `<option value="earlier" ${by === 'earlier' ? 'selected' : ''}>${tr('আগের ডেটা', 'Earlier data')}</option>` : ''}</select>
      <select class="control" id="studentUsersState">${states.map(([v, l]) => `<option value="${v}" ${studentUserFilters.state === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
    <div class="table-wrap"><table class="data-table su-table"><thead><tr><th>${tr('শিক্ষার্থী', 'Student')}</th><th>${tr('টেকনোলজি', 'Technology')}</th><th>${tr('ইমেইল', 'E-mail')}</th><th>${tr('লগইন', 'Login')}</th><th>${tr('যোগ করেছেন', 'Added by')}</th><th>${tr('অ্যাকশন', 'Actions')}</th></tr></thead><tbody>
    ${shown.map((st) => {
      const s = studentAccountState(st), a = studentAccountInfo.map[st.id];
      const statusBtns = !canStatus || !a || !a.email ? '' : s.key === 'blocked' || s.key === 'suspended'
        ? btn(tr('চালু করুন', 'Activate'), 'studentActivate', 'btn-secondary btn-sm', `data-id="${esc(st.id)}"`)
        : btn(tr('সাসপেন্ড', 'Suspend'), 'studentSuspend', 'btn-secondary btn-sm', `data-id="${esc(st.id)}"`) + btn(tr('ব্লক', 'Block'), 'studentBlock', 'btn-danger btn-sm', `data-id="${esc(st.id)}"`);
      return `<tr><td><span class="table-name">${avatar(st.name, st.id)}<span><strong>${esc(st.name)}</strong><small>${tr('এসটি আইডি', 'ST ID')}: ${esc(studentSTId(st))}${st.roll ? ` · ${tr('রোল', 'Roll')}: ${esc(st.roll)}` : ''}</small></span></span></td>
        <td>${esc(techName(st.technology))}<small class="su-sub">${semLabel(st.semester)}</small></td>
        <td>${esc(st.profile?.email || '—')}</td>
        <td><span class="pill ${s.pill}">${s.label}</span>${a?.lastLogin ? `<small class="su-sub">${tr('শেষ লগইন', 'Last sign-in')}: ${fmtDate(a.lastLogin.slice(0, 10))}</small>` : ''}</td>
        <td class="su-by">${addedByCell(st)}</td>
        <td><div class="mini-actions">${can('students', 'view') ? btn(tr('প্রোফাইল', 'Profile'), 'viewStudent', 'btn-secondary btn-sm', `data-id="${esc(st.id)}"`) : ''}${canPw && a && a.email ? btn(tr('পাসওয়ার্ড', 'Password'), 'studentPwSet', 'btn-secondary btn-sm', `data-id="${esc(st.id)}"`) : ''}${!a?.email && can('students', 'edit') ? btn(tr('ইমেইল দিন', 'Add e-mail'), 'editStudent', 'btn-secondary btn-sm', `data-id="${esc(st.id)}"`) : ''}${statusBtns}</div></td></tr>`;
    }).join('') || `<tr><td colspan="6" class="empty">${by === 'mine' ? tr('আপনি এখনো কোনো শিক্ষার্থী যোগ করেননি', 'You have not added any students yet') : tr('কোনো শিক্ষার্থী পাওয়া যায়নি', 'No students found')}</td></tr>`}
    </tbody></table></div>
    ${rows.length > shown.length ? `<div style="text-align:center;padding:14px">${btn(tr(`আরও দেখুন (${num(rows.length - shown.length)} জন বাকি)`, `Show more (${rows.length - shown.length} more)`), 'studentUsersMore', 'btn-secondary')}</div>` : ''}
    </section>`;
}

function studentPasswordForm(id) {
  const st = getStu(id), a = studentAccountInfo.map[id];
  if (!st || !a?.email) return showToast(tr('এই শিক্ষার্থীর ইমেইল নেই, আগে প্রোফাইলে ইমেইল দিন', 'This student has no e-mail; add one to the profile first'), true);
  showModal(tr('শিক্ষার্থীর পাসওয়ার্ড সেট', 'Set Student Password'), `<form data-form="studentPassword"><input type="hidden" name="studentId" value="${esc(id)}">
    <p class="rbac-soft" style="margin-top:0">${esc(st.name)} · ${esc(studentSTId(st))} · ${esc(a.email)}</p>
    <div class="field-grid">${field(tr('নতুন পাসওয়ার্ড (কমপক্ষে ৮টি, অক্ষর ও সংখ্যা মিলিয়ে)', 'New password (min. 8, letters and digits)'), 'password', '', 'password', true, 'minlength="8" maxlength="200" autocomplete="new-password"')}${field(tr('আবার লিখুন', 'Type it again'), 'password_confirmation', '', 'password', true, 'minlength="8" maxlength="200" autocomplete="new-password"')}</div>
    <div class="rbac-notice">${tr('শিক্ষার্থীকে পাসওয়ার্ডটি জানিয়ে দিন। লগইনের পর সে নিজে বদলে নিতে পারবে। পুরনো পাসওয়ার্ডে খোলা সব ডিভাইস লগআউট হয়ে যাবে।', 'Tell the student the password; they can change it after signing in. Devices signed in with the old password are signed out.')}</div>${formSubmit(tr('পাসওয়ার্ড সেট করুন', 'Set password'))}</form>`);
}

async function setStudentPassword(id, password, quiet) {
  try { await CPISync.flushAll(); } catch (_) {}
  const r = await cpiPost(CPI_CONFIG.studentPasswordUrl.replace('__ID__', encodeURIComponent(id)), { password });
  if (!r.ok) {
    showToast(r.status === 404 ? tr('শিক্ষার্থীর লগইন পাওয়া যায়নি (ইমেইল আছে কি না দেখুন)', 'No login for this student (check the e-mail)') : tr('পাসওয়ার্ড সেট হয়নি', 'The password was not set'), true);
    return false;
  }
  if (!quiet) showToast(tr('শিক্ষার্থীর পাসওয়ার্ড সেট হয়েছে', 'Student password set'));
  await loadStudentAccounts(true);
  return true;
}

async function saveStudentPassword(d) {
  if (d.password !== d.password_confirmation) return showToast(tr('দুটো পাসওয়ার্ড মেলেনি', 'The passwords do not match'), true);
  if (cpiWeakPassword(d.password)) return showToast(CPI_PW_RULE(), true);
  if (await setStudentPassword(d.studentId, d.password)) closeModal();
}

function studentSuspendForm(id) {
  const st = getStu(id);
  if (!st) return;
  const min = localDate(new Date(Date.now() + 86400000));
  showModal(tr('শিক্ষার্থীর লগইন সাসপেন্ড', 'Suspend Student Login'), `<form data-form="studentSuspend"><input type="hidden" name="studentId" value="${esc(id)}">
    <p class="rbac-soft" style="margin-top:0">${esc(st.name)} · ${esc(studentSTId(st))}</p>
    <div class="field-grid">${field(tr('কোন তারিখ পর্যন্ত বন্ধ থাকবে', 'Suspended until (inclusive)'), 'until', min, 'date', true, `min="${localDate()}"`)}</div>
    <div class="rbac-notice">${tr('এই তারিখ পার হলে লগইন নিজে থেকেই আবার চালু হবে। শিক্ষার্থীর তথ্য মুছবে না।', 'The login opens again by itself after this date. No student data is removed.')}</div>${formSubmit(tr('সাসপেন্ড করুন', 'Suspend'))}</form>`);
}

async function setStudentStatus(id, status, until) {
  const r = await cpiPost(CPI_CONFIG.studentStatusUrl.replace('__ID__', encodeURIComponent(id)), { status, until: until || null });
  if (!r.ok) return showToast(tr('লগইনের অবস্থা বদলানো যায়নি', 'Could not change the login status'), true);
  closeModal();
  showToast(status === 'active' ? tr('লগইন চালু করা হয়েছে', 'Login activated') : status === 'blocked' ? tr('লগইন ব্লক করা হয়েছে', 'Login blocked') : tr('লগইন সাসপেন্ড করা হয়েছে', 'Login suspended'));
  await loadStudentAccounts(true);
  render();
}

/* ----------------------------------------------------------------- profile */

let profileUserId = '';

function userStatus(u) {
  if (u.active === false || u.status === 'blocked') return 'blocked';
  if (u.status === 'suspended' && u.suspendedUntil && u.suspendedUntil >= localDate()) return 'suspended';
  return 'active';
}

function userStatusPill(u) {
  const s = userStatus(u);
  if (s === 'blocked') return `<span class="pill red">${tr('ব্লক', 'Blocked')}</span>`;
  if (s === 'suspended') return `<span class="pill orange">${tr('সাসপেন্ড', 'Suspended')} · ${fmtDate(u.suspendedUntil)}</span>`;
  return `<span class="pill green">${tr('সক্রিয়', 'Active')}</span>`;
}

function profileView() {
  const me = activeDemoUser();
  const isSuper = currentRole() === 'super';
  const u = (isSuper && profileUserId && db.roleUsers.find((x) => x.id === profileUserId)) || me;
  if (!u) return `<div class="panel panel-pad">${tr('প্রোফাইল পাওয়া যায়নি', 'Profile not found')}</div>`;
  const own = u.id === me?.id;
  const acc = own ? (CPI_CONFIG.user || {}) : (CPI_CONFIG.accounts?.[u.id] || {});
  const staff = u.staffId ? db.staff.find((s) => s.id === u.staffId) || (own ? CPI_CONFIG.user?.staff : null) : null;
  const added = db.students.filter((s) => s.createdBy?.id === u.id).sort(addedSort);
  const month = localDate().slice(0, 7);
  const photo = typeof staff?.photo === 'string' && /^data:image\/(png|jpeg|webp);base64,/i.test(staff.photo) ? staff.photo : '';
  const fact = (bn, en, v) => `<div class="detail-item"><small>${tr(bn, en)}</small><strong>${v || '—'}</strong></div>`;
  const when = (iso) => iso ? `${fmtDate(String(iso).slice(0, 10))} ${tr(String(iso).slice(11, 16).replace(/\d/g, (x) => '০১২৩৪৫৬৭৮৯'[x]), String(iso).slice(11, 16))}` : '';

  return pageHead(own ? tr('আমার প্রোফাইল', 'My Profile') : tr('ইউজার প্রোফাইল', 'User Profile'), own ? tr('আপনার অ্যাকাউন্ট ও কাজের সারাংশ', 'Your account and work summary') : tr('সুপার অ্যাডমিন হিসেবে এই ইউজারের তথ্য দেখছেন', 'Viewing this user as Super Admin'),
    (own && CPI_CONFIG.securityUrl ? `<a class="btn btn-secondary" href="${esc(CPI_CONFIG.securityUrl)}">${icon('check')} ${tr('২-ধাপ লগইন', 'Two-step sign-in')}</a>` : '') +
    (own ? btn(`${icon('key')} ${tr('পাসওয়ার্ড পরিবর্তন', 'Change password')}`, 'changePassword', 'btn-secondary') : '') +
    (isSuper ? btn(tr('ইউজার ও রোল', 'Users & Roles'), 'roleOpen', 'btn-secondary', 'data-target="roleMgmt"') : '') +
    (isSuper ? btn(tr('ইউজার এডিট', 'Edit User'), 'roleUserEdit', 'btn-primary', `data-id="${esc(u.id)}"`) : '')) +
    `<section class="panel panel-pad profile-card"><div class="profile-top">
      <span class="profile-photo">${photo ? `<img src="${esc(photo)}" alt="">` : esc(CPII18n.term(u.name).slice(0, 2).toUpperCase())}</span>
      <div><h3>${esc(u.name)}</h3><p>${esc(u.email)}</p><div class="summary-strip" style="margin:8px 0 0"><span class="rbac-tag">${esc(roleName(u.role))}</span>${userStatusPill(u)}</div></div></div>
      <div class="two-col-detail profile-facts">
        ${fact('পদবি', 'Designation', esc(staff?.designation || ''))}
        ${fact('বিভাগ', 'Department', esc(staff?.department || ''))}
        ${fact('ফোন', 'Phone', esc(staff?.phone || ''))}
        ${fact('যুক্ত স্টাফ প্রোফাইল', 'Linked staff profile', esc(staff?.name || ''))}
        ${fact('শেষ লগইন', 'Last sign-in', when(acc.lastLoginAt))}
        ${fact('অ্যাকাউন্ট তৈরি', 'Account created', when(acc.createdAt))}
      </div></section>
    <div class="grid-kpi su-kpi" style="margin-top:18px">
      ${suTile(tr('যোগ করা শিক্ষার্থী', 'Students added'), num(added.length), 'users')}
      ${suTile(tr('এই মাসে', 'This month'), num(added.filter((s) => addedAt(s).startsWith(month)).length), 'plus')}
      ${suTile(tr('ভর্তি নিশ্চিত', 'Admission confirmed'), num(added.filter((s) => s.admissionConfirmed).length), 'check', 'green')}
      ${suTile(tr('ভর্তি অপেক্ষমাণ', 'Pending admission'), num(added.filter((s) => !s.admissionConfirmed).length), 'clock', 'orange')}
    </div>
    <section class="panel"><div class="panel-header"><div><h3>${own ? tr('আমার যোগ করা শিক্ষার্থী', 'Students I added') : tr('এই ইউজারের যোগ করা শিক্ষার্থী', 'Students added by this user')}</h3><p>${tr('সর্বশেষ ২০ জন', 'Latest 20')}</p></div>${allowPage('studentAccounts') && added.length ? btn(tr('সব দেখুন', 'See all'), 'studentUsersBy', 'btn-secondary btn-sm', `data-id="${esc(own ? 'mine' : u.id)}"`) : ''}</div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>${tr('শিক্ষার্থী', 'Student')}</th><th>${tr('টেকনোলজি', 'Technology')}</th><th>${tr('সেমিস্টার', 'Semester')}</th><th>${tr('যোগের তারিখ', 'Added on')}</th><th>${tr('অবস্থা', 'Status')}</th></tr></thead><tbody>
    ${added.slice(0, 20).map((st) => `<tr><td><span class="table-name">${avatar(st.name, st.id)}<span><strong>${esc(st.name)}</strong><small>${esc(studentSTId(st))}</small></span></span></td><td>${esc(techName(st.technology))}</td><td>${semLabel(st.semester)}</td><td>${fmtDate(addedAt(st))}</td><td>${st.admissionConfirmed ? status('Active') : `<span class="pill orange">${tr('অপেক্ষমাণ', 'Pending')}</span>`}</td></tr>`).join('') || `<tr><td colspan="5" class="empty">${tr('এখনো কোনো শিক্ষার্থী যোগ করা হয়নি', 'No students added yet')}</td></tr>`}
    </tbody></table></div></section>`;
}

function openProfile(id) {
  profileUserId = currentRole() === 'super' ? String(id || '') : '';
  page = 'profile';
  closeModal();
  render();
  window.scrollTo(0, 0);
  document.getElementById('sidebar')?.classList.remove('open');
  document.getElementById('shade')?.classList.remove('open');
}

/* ------------------------------------------------- staff: suspend / block / delete */

function userSuspendForm(id) {
  const u = db.roleUsers.find((x) => x.id === id);
  if (!u || currentRole() !== 'super') return roleDenied();
  const min = localDate(new Date(Date.now() + 86400000));
  showModal(tr('ইউজার সাসপেন্ড', 'Suspend User'), `<form data-form="userSuspend"><input type="hidden" name="id" value="${esc(id)}">
    <p class="rbac-soft" style="margin-top:0">${esc(u.name)} · ${esc(u.email)} · ${esc(roleName(u.role))}</p>
    <div class="field-grid">${field(tr('কোন তারিখ পর্যন্ত বন্ধ থাকবে', 'Suspended until (inclusive)'), 'until', min, 'date', true, `min="${localDate()}"`)}</div>
    <div class="rbac-notice">${tr('সাসপেন্ড হলে ইউজার সাথে সাথে লগআউট হয়ে যাবেন; তারিখ পার হলে আবার লগইন করতে পারবেন।', 'The user is signed out at once and can sign in again after this date.')}</div>${formSubmit(tr('সাসপেন্ড করুন', 'Suspend'))}</form>`);
}

function setUserStatus(id, status, until) {
  if (currentRole() !== 'super') return roleDenied();
  const u = db.roleUsers.find((x) => x.id === id);
  if (!u) return;
  if (u.id === activeDemoUser()?.id && status !== 'active') return showToast(tr('নিজের অ্যাকাউন্ট বন্ধ করা যাবে না', 'You cannot suspend or block your own account'), true);
  const next = { ...u, status, suspendedUntil: status === 'suspended' ? until : '', active: status !== 'blocked' };
  const users = db.roleUsers.map((x) => (x.id === id ? next : x));
  if (!users.some((x) => x.role === 'super' && userStatus(x) === 'active')) return showToast(tr('অন্তত একজন সক্রিয় সুপার অ্যাডমিন রাখতে হবে', 'At least one active Super Admin is required'), true);
  db.roleUsers = users;
  permissionLog(id, status === 'active' ? 'User activated' : status === 'blocked' ? 'User blocked' : 'User suspended until ' + until);
  if (!save()) return showToast(tr('সেভ হয়নি', 'Could not save'), true);
  closeModal();
  render();
  showToast(status === 'active' ? tr('ইউজার সক্রিয় করা হয়েছে', 'User activated') : status === 'blocked' ? tr('ইউজার ব্লক করা হয়েছে', 'User blocked') : tr('ইউজার সাসপেন্ড করা হয়েছে', 'User suspended'));
}

function deleteUser(id) {
  if (currentRole() !== 'super') return roleDenied();
  const u = db.roleUsers.find((x) => x.id === id);
  if (!u) return;
  if (u.id === activeDemoUser()?.id) return showToast(tr('নিজের অ্যাকাউন্ট মুছে ফেলা যাবে না', 'You cannot delete your own account'), true);
  const users = db.roleUsers.filter((x) => x.id !== id);
  if (!users.some((x) => x.role === 'super' && userStatus(x) === 'active')) return showToast(tr('অন্তত একজন সক্রিয় সুপার অ্যাডমিন রাখতে হবে', 'At least one active Super Admin is required'), true);
  if (!confirm(tr(`${u.name} (${u.email}) ইউজারটি মুছে ফেলবেন? তিনি আর লগইন করতে পারবেন না। তাঁর যোগ করা শিক্ষার্থীর তথ্য থেকে যাবে।`, `Delete ${u.name} (${u.email})? They will no longer be able to sign in. Students they added stay as they are.`))) return;
  db.roleUsers = users;
  if (db.userOverrides) delete db.userOverrides[id];
  permissionLog(id, 'User deleted: ' + u.email);
  if (!save()) return showToast(tr('সেভ হয়নি', 'Could not save'), true);
  if (profileUserId === id) profileUserId = '';
  render();
  showToast(tr('ইউজার মুছে ফেলা হয়েছে', 'User deleted'));
}

/** Action buttons of the Users & Roles table. */
function userRowActions(a) {
  const self = a.id === activeDemoUser()?.id, s = userStatus(a);
  return `<div class="mini-actions">${btn(tr('প্রোফাইল', 'Profile'), 'userProfile', 'btn-secondary btn-sm', `data-id="${esc(a.id)}"`)}${btn(tr('এডিট', 'Edit'), 'roleUserEdit', 'btn-secondary btn-sm', `data-id="${esc(a.id)}"`)}${self ? '' : s === 'active'
    ? btn(tr('সাসপেন্ড', 'Suspend'), 'userSuspend', 'btn-secondary btn-sm', `data-id="${esc(a.id)}"`) + btn(tr('ব্লক', 'Block'), 'userBlock', 'btn-danger btn-sm', `data-id="${esc(a.id)}"`)
    : btn(tr('চালু করুন', 'Activate'), 'userActivate', 'btn-secondary btn-sm', `data-id="${esc(a.id)}"`)}${self ? '' : btn(tr('মুছুন', 'Delete'), 'userDelete', 'btn-danger btn-sm', `data-id="${esc(a.id)}"`)}</div>`;
}

/** Actions handled here; returns true when handled. */
function usersAction(name, el) {
  const id = el.dataset.id;
  switch (name) {
    case 'newStudentAccount': studentForm(); return true;
    case 'refreshStudentAccounts': loadStudentAccounts(true); return true;
    case 'studentUsersMore': studentUserFilters.limit += 100; render(); return true;
    case 'studentUsersBy':
      studentUserFilters.by = id || 'all'; studentUserFilters.limit = 100; studentUserFilters.state = 'all';
      page = 'studentAccounts'; render(); window.scrollTo(0, 0); return true;
    case 'studentPwSet': studentPasswordForm(id); return true;
    case 'studentSuspend': studentSuspendForm(id); return true;
    case 'studentBlock': {
      const st = getStu(id);
      if (st && confirm(tr(`${st.name}-এর লগইন ব্লক করবেন? আবার চালু না করা পর্যন্ত লগইন করতে পারবে না।`, `Block ${st.name}'s login? They cannot sign in until it is activated again.`))) setStudentStatus(id, 'blocked');
      return true;
    }
    case 'studentActivate': setStudentStatus(id, 'active'); return true;
    case 'openProfile': openProfile(''); return true;
    case 'userProfile': openProfile(id); return true;
    case 'userSuspend': userSuspendForm(id); return true;
    case 'userBlock': {
      const u = db.roleUsers.find((x) => x.id === id);
      if (u && confirm(tr(`${u.name}-কে ব্লক করবেন? সাথে সাথে লগআউট হয়ে যাবেন।`, `Block ${u.name}? They are signed out at once.`))) setUserStatus(id, 'blocked');
      return true;
    }
    case 'userActivate': setUserStatus(id, 'active'); return true;
    case 'userDelete': deleteUser(id); return true;
  }
  return false;
}

/** Forms handled here; returns true when handled. */
function usersForm(kind, d) {
  if (kind === 'studentPassword') { saveStudentPassword(d); return true; }
  if (kind === 'studentSuspend') {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(d.until || '') || d.until < localDate()) { showToast(tr('সঠিক তারিখ দিন', 'Choose a valid date'), true); return true; }
    setStudentStatus(d.studentId, 'suspended', d.until);
    return true;
  }
  if (kind === 'userSuspend') {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(d.until || '') || d.until < localDate()) { showToast(tr('সঠিক তারিখ দিন', 'Choose a valid date'), true); return true; }
    setUserStatus(d.id, 'suspended', d.until);
    return true;
  }
  return false;
}

/** Filter inputs of the Student Users page. */
function usersInput(e) {
  const t = e.target;
  if (t.id === 'studentUsersSearch') { studentUserFilters.search = t.value; studentUserFilters.limit = 100; searchRerender('studentUsersSearch', t.value); return true; }
  if (t.id === 'studentUsersBy') { studentUserFilters.by = t.value; studentUserFilters.limit = 100; render(); return true; }
  if (t.id === 'studentUsersState') { studentUserFilters.state = t.value; studentUserFilters.limit = 100; render(); return true; }
  return false;
}
