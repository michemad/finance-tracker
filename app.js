/* Finance Tracker – frontend (vanilla JS, nessuna dipendenza) */
'use strict';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const eur = new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' });
const fmt = cents => eur.format(cents / 100);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const MONTHS = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

const state = {
  categories: [],
  catById: new Map(),
  view: 'add',
  entry: { type: 'expense', amount: '', categoryId: null, editId: null },
  list: { offset: 0, q: '' },
  report: { period: 'month', donutType: 'expense', rows: [] },
  catForm: { type: 'expense' },
};

// ------------------------------------------------------------------ utilità
function pad(n) { return String(n).padStart(2, '0'); }
function isoDate(d) { return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; }
function todayIso() { return isoDate(new Date()); }
function fmtDate(iso) { const [y, m, d] = iso.split('-'); return `${d}/${m}/${y}`; }
function fmtDay(iso) {
  const d = new Date(iso + 'T12:00:00');
  const t = todayIso(), y = isoDate(new Date(Date.now() - 864e5));
  if (iso === t) return 'Oggi';
  if (iso === y) return 'Ieri';
  return d.toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

let toastTimer;
function toast(msg) {
  const el = $('#toast');
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2200);
}

async function api(action, { params = {}, body = null } = {}) {
  const qs = new URLSearchParams({ action, ...params });
  const opts = { credentials: 'same-origin', headers: {} };
  if (body !== null) {
    opts.method = 'POST';
    opts.headers['Content-Type'] = 'application/json';
    opts.headers['X-FT'] = '1';
    opts.body = JSON.stringify(body);
  }
  const res = await fetch('api.php?' + qs, opts);
  let data = {};
  try { data = await res.json(); } catch (_) { /* risposta non JSON */ }
  if (res.status === 401 && action !== 'login') { showLogin(); throw new Error('Sessione scaduta'); }
  if (!res.ok) throw new Error(data.error || 'Errore di rete');
  return data;
}

// ------------------------------------------------------------------ avvio / login
async function boot() {
  try {
    const s = await api('status');
    if (s.authenticated) await startApp(); else showLogin();
  } catch (e) {
    showLogin();
    $('#login-error').textContent = 'Impossibile contattare il server.';
  }
}

function showLogin() {
  $('#app').classList.add('hidden');
  $('#login').classList.remove('hidden');
  setTimeout(() => $('#login-password').focus(), 50);
}

$('#login-form').addEventListener('submit', async e => {
  e.preventDefault();
  $('#login-error').textContent = '';
  try {
    await api('login', { body: { password: $('#login-password').value } });
    $('#login-password').value = '';
    await startApp();
  } catch (err) {
    $('#login-error').textContent = err.message;
  }
});

$('#logout').addEventListener('click', async () => {
  if (!confirm('Vuoi uscire da questo dispositivo?')) return;
  await api('logout', { body: {} }).catch(() => {});
  showLogin();
});

async function startApp() {
  $('#login').classList.add('hidden');
  $('#app').classList.remove('hidden');
  await loadCategories();
  resetEntry();
  // Su schermi grandi si apre direttamente il report
  switchView(window.innerWidth > 900 ? 'report' : 'add');
}

// ------------------------------------------------------------------ navigazione
$('#tabs').addEventListener('click', e => {
  const b = e.target.closest('button[data-view]');
  if (b) switchView(b.dataset.view);
});

function switchView(v) {
  state.view = v;
  $$('#tabs button').forEach(b => b.classList.toggle('active', b.dataset.view === v));
  $$('.view').forEach(s => s.classList.toggle('hidden', s.id !== 'view-' + v));
  if (v === 'add') loadRecent();
  if (v === 'list') { state.list.offset = 0; loadList(); }
  if (v === 'report') loadReport();
  if (v === 'cats') renderCategoryList();
  window.scrollTo(0, 0);
}

// ------------------------------------------------------------------ categorie (dati)
async function loadCategories() {
  const { categories } = await api('categories');
  state.categories = categories;
  state.catById = new Map(categories.map(c => [c.id, c]));
  renderEntryCats();
  renderCategoryFilter();
}

function catOf(id) { return state.catById.get(id) || { name: '?', icon: '❔', color: '#999999', type: 'expense' }; }

// ------------------------------------------------------------------ inserimento rapido
function amountCents(str) {
  if (!str) return 0;
  const [i, d = ''] = str.split(',');
  return (parseInt(i || '0', 10) * 100) + parseInt((d + '00').slice(0, 2), 10);
}

function renderAmount() {
  const s = state.entry.amount;
  let txt;
  if (!s) txt = '0,00';
  else {
    const [i, d] = s.split(',');
    const intFmt = new Intl.NumberFormat('it-IT').format(parseInt(i || '0', 10));
    txt = d === undefined ? intFmt : `${intFmt},${d}`;
  }
  const el = $('#entry-amount');
  el.textContent = txt + ' €';
  el.classList.toggle('income', state.entry.type === 'income');
}

function pressKey(k) {
  let s = state.entry.amount;
  if (k === 'del') s = s.slice(0, -1);
  else if (k === ',') { if (!s.includes(',')) s = (s || '0') + ','; }
  else if (/^\d$/.test(k)) {
    const [i, d] = s.split(',');
    if (d !== undefined) { if (d.length < 2) s += k; }
    else if ((i || '').length < 7) s = (s === '0' ? '' : s) + k;
  }
  state.entry.amount = s;
  renderAmount();
}

$('#keypad').addEventListener('click', e => {
  const b = e.target.closest('button');
  if (b) pressKey(b.dataset.k || b.textContent.trim());
});

// Tastiera fisica (desktop) quando si e' nella schermata di inserimento
document.addEventListener('keydown', e => {
  if (state.view !== 'add' || $('#app').classList.contains('hidden')) return;
  if (e.target.matches('input, select, textarea') || e.metaKey || e.ctrlKey) return;
  if (/^\d$/.test(e.key)) pressKey(e.key);
  else if (e.key === ',' || e.key === '.') pressKey(',');
  else if (e.key === 'Backspace') pressKey('del');
  else if (e.key === 'Enter') saveEntry();
  else return;
  e.preventDefault();
});

$('#entry-type').addEventListener('click', e => {
  const b = e.target.closest('button[data-type]');
  if (!b) return;
  setEntryType(b.dataset.type);
});

function setEntryType(type) {
  state.entry.type = type;
  $$('#entry-type button').forEach(x => x.classList.toggle('active', x.dataset.type === type));
  const cur = state.catById.get(state.entry.categoryId);
  if (cur && cur.type !== type) state.entry.categoryId = null;
  renderEntryCats();
  renderAmount();
}

function renderEntryCats() {
  const { type, categoryId } = state.entry;
  const cats = state.categories.filter(c => c.type === type && (!c.archived || c.id === categoryId));
  $('#entry-cats').innerHTML = cats.map(c => `
    <button type="button" class="cat-btn ${c.id === categoryId ? 'active' : ''}" data-id="${c.id}" style="--c:${esc(c.color)}">
      <span class="ic">${esc(c.icon || '•')}</span><span>${esc(c.name)}</span>
    </button>`).join('') || '<p class="muted">Nessuna categoria: creane una nella scheda Categorie.</p>';
}

$('#entry-cats').addEventListener('click', e => {
  const b = e.target.closest('.cat-btn');
  if (!b) return;
  state.entry.categoryId = +b.dataset.id;
  renderEntryCats();
});

function resetEntry() {
  state.entry.amount = '';
  state.entry.categoryId = null;
  state.entry.editId = null;
  $('#entry-date').value = todayIso();
  $('#entry-note').value = '';
  $('#entry-delete').classList.add('hidden');
  $('#entry-cancel').classList.add('hidden');
  $('#entry-save').textContent = 'Salva';
  setEntryType(state.entry.type || 'expense');
}

function editTransaction(tx) {
  switchView('add');
  state.entry.editId = tx.id;
  state.entry.amount = (tx.amount_cents / 100).toFixed(2).replace('.', ',').replace(/,00$/, '');
  state.entry.categoryId = tx.category_id;
  $('#entry-date').value = tx.tx_date;
  $('#entry-note').value = tx.note || '';
  $('#entry-delete').classList.remove('hidden');
  $('#entry-cancel').classList.remove('hidden');
  $('#entry-save').textContent = 'Aggiorna';
  setEntryType(tx.type);
  window.scrollTo(0, 0);
}

async function saveEntry() {
  const cents = amountCents(state.entry.amount);
  if (cents <= 0) return toast('Inserisci un importo');
  if (!state.entry.categoryId) return toast('Scegli una categoria');
  const date = $('#entry-date').value;
  if (!date) return toast('Inserisci la data');
  const btn = $('#entry-save');
  btn.disabled = true;
  try {
    await api('transaction_save', { body: {
      id: state.entry.editId, date, amount_cents: cents, type: state.entry.type,
      category_id: state.entry.categoryId, note: $('#entry-note').value,
    } });
    toast(state.entry.editId ? 'Movimento aggiornato' : 'Salvato ✓');
    resetEntry();
    loadRecent();
  } catch (e) { toast(e.message); }
  finally { btn.disabled = false; }
}

$('#entry-save').addEventListener('click', saveEntry);
$('#entry-cancel').addEventListener('click', resetEntry);
$('#entry-delete').addEventListener('click', async () => {
  if (!state.entry.editId || !confirm('Eliminare questo movimento?')) return;
  try {
    await api('transaction_delete', { body: { id: state.entry.editId } });
    toast('Movimento eliminato');
    resetEntry();
    loadRecent();
  } catch (e) { toast(e.message); }
});

// ------------------------------------------------------------------ liste movimenti
function txItemsHtml(rows, lastDay = null) {
  let html = '';
  for (const tx of rows) {
    if (tx.tx_date !== lastDay) { html += `<li class="tx-day">${esc(fmtDay(tx.tx_date))}</li>`; lastDay = tx.tx_date; }
    const c = catOf(tx.category_id);
    const sign = tx.type === 'expense' ? '−' : '+';
    html += `<li class="tx-item" data-id="${tx.id}">
      <span class="ic" style="background:${esc(c.color)}22">${esc(c.icon || '•')}</span>
      <span class="info"><div class="c">${esc(c.name)}</div>${tx.note ? `<div class="n">${esc(tx.note)}</div>` : ''}</span>
      <span class="amt ${tx.type === 'expense' ? 'neg' : 'pos'}">${sign} ${fmt(tx.amount_cents)}</span>
    </li>`;
  }
  return { html, lastDay };
}

const txCache = new Map();
function bindTxClicks(container) {
  container.onclick = e => {
    const li = e.target.closest('[data-id]');
    if (li && txCache.has(+li.dataset.id)) editTransaction(txCache.get(+li.dataset.id));
  };
}

async function loadRecent() {
  try {
    const { transactions } = await api('transactions', { params: { limit: 15 } });
    transactions.forEach(t => txCache.set(t.id, t));
    const el = $('#recent-list');
    el.innerHTML = transactions.length ? txItemsHtml(transactions).html : '<li class="empty">Ancora nessun movimento.</li>';
    bindTxClicks(el);
  } catch (e) { /* gestito da api() */ }
}

const PAGE = 50;
let listLastDay = null;
async function loadList() {
  const el = $('#all-list');
  const { transactions } = await api('transactions', { params: { limit: PAGE, offset: state.list.offset, q: state.list.q } });
  transactions.forEach(t => txCache.set(t.id, t));
  if (state.list.offset === 0) { el.innerHTML = ''; listLastDay = null; }
  const r = txItemsHtml(transactions, listLastDay);
  listLastDay = r.lastDay;
  el.insertAdjacentHTML('beforeend', r.html);
  if (state.list.offset === 0 && !transactions.length) el.innerHTML = '<li class="empty">Nessun movimento trovato.</li>';
  $('#list-more').classList.toggle('hidden', transactions.length < PAGE);
  bindTxClicks(el);
}

$('#list-more').addEventListener('click', () => { state.list.offset += PAGE; loadList(); });
let searchTimer;
$('#list-search').addEventListener('input', e => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => { state.list.q = e.target.value.trim(); state.list.offset = 0; loadList(); }, 250);
});

// ------------------------------------------------------------------ report
function periodRange(p) {
  const now = new Date();
  const y = now.getFullYear(), m = now.getMonth();
  const endOfMonth = isoDate(new Date(y, m + 1, 0));
  switch (p) {
    case 'month': return [isoDate(new Date(y, m, 1)), endOfMonth];
    case '2m': return [isoDate(new Date(y, m - 1, 1)), endOfMonth];
    case '3m': return [isoDate(new Date(y, m - 2, 1)), endOfMonth];
    case 'year': return [`${y}-01-01`, `${y}-12-31`];
    case '12m': return [isoDate(new Date(y, m - 11, 1)), endOfMonth];
    case 'custom': return [$('#f-from').value, $('#f-to').value];
  }
}

function renderCategoryFilter() {
  const sel = $('#f-category');
  const cur = sel.value;
  const group = (type, label) => {
    const opts = state.categories.filter(c => c.type === type)
      .map(c => `<option value="${c.id}">${esc((c.icon ? c.icon + ' ' : '') + c.name)}${c.archived ? ' (archiviata)' : ''}</option>`).join('');
    return opts ? `<optgroup label="${label}">${opts}</optgroup>` : '';
  };
  sel.innerHTML = '<option value="">Tutte le categorie</option>' + group('expense', 'Spese') + group('income', 'Entrate');
  sel.value = cur;
}

$('#period-chips').addEventListener('click', e => {
  const b = e.target.closest('button[data-p]');
  if (!b) return;
  state.report.period = b.dataset.p;
  $$('#period-chips button').forEach(x => x.classList.toggle('active', x === b));
  const custom = b.dataset.p === 'custom';
  $('#custom-range').classList.toggle('hidden', !custom);
  if (custom && !$('#f-from').value) {
    const [f, t] = periodRange('month');
    $('#f-from').value = f; $('#f-to').value = t;
  }
  loadReport();
});
['#f-from', '#f-to', '#f-category'].forEach(s => $(s).addEventListener('change', loadReport));

$('#donut-type').addEventListener('click', e => {
  const b = e.target.closest('button[data-type]');
  if (!b) return;
  state.report.donutType = b.dataset.type;
  $$('#donut-type button').forEach(x => x.classList.toggle('active', x === b));
  renderDonut();
});

function reportParams() {
  const [from, to] = periodRange(state.report.period);
  const p = {};
  if (from) p.from = from;
  if (to) p.to = to;
  if ($('#f-category').value) p.category = $('#f-category').value;
  return p;
}

let lastStats = null;
async function loadReport() {
  const params = reportParams();
  $('#period-label').textContent = params.from && params.to
    ? `Periodo: ${fmtDate(params.from)} – ${fmtDate(params.to)}` : 'Seleziona le date';
  try {
    const [stats, list] = await Promise.all([
      api('stats', { params }),
      api('transactions', { params: { ...params, limit: 5000 } }),
    ]);
    lastStats = stats;
    state.report.rows = list.transactions;
    list.transactions.forEach(t => txCache.set(t.id, t));
    const { income, expense } = stats.totals;
    $('#k-income').textContent = fmt(income);
    $('#k-expense').textContent = fmt(expense);
    const bal = $('#k-balance');
    bal.textContent = fmt(income - expense);
    bal.className = income - expense >= 0 ? 'pos' : 'neg';
    renderDonut();
    renderBars(stats.monthly, params.from, params.to);
    renderTable();
  } catch (e) { toast(e.message); }
}

// --- grafico a ciambella
function renderDonut() {
  if (!lastStats) return;
  const type = state.report.donutType;
  const items = lastStats.by_category.filter(r => r.type === type);
  const total = items.reduce((s, r) => s + r.total, 0);
  const svg = $('#donut');
  const R = 80, C = 2 * Math.PI * R, W = 28;
  let html = `<circle cx="100" cy="100" r="${R}" fill="none" stroke="var(--line)" stroke-width="${W}"/>`;
  let offset = 0;
  const gap = items.length > 1 ? 1.5 : 0;
  for (const r of items) {
    const len = (r.total / total) * C;
    const c = catOf(r.category_id);
    html += `<circle cx="100" cy="100" r="${R}" fill="none" stroke="${esc(c.color)}" stroke-width="${W}"
      stroke-dasharray="${Math.max(len - gap, 0.01)} ${C}" stroke-dashoffset="${-offset}" transform="rotate(-90 100 100)">
      <title>${esc(c.name)}: ${fmt(r.total)}</title></circle>`;
    offset += len;
  }
  html += `<text x="100" y="96" text-anchor="middle" font-size="12" opacity=".6">${type === 'expense' ? 'Spese' : 'Entrate'}</text>
           <text x="100" y="116" text-anchor="middle" font-size="17" font-weight="700">${esc(fmt(total))}</text>`;
  svg.innerHTML = html;
  $('#donut-legend').innerHTML = items.length ? items.map(r => {
    const c = catOf(r.category_id);
    return `<li><i class="sw" style="background:${esc(c.color)}"></i><span class="nm">${esc((c.icon ? c.icon + ' ' : '') + c.name)}</span>
      <span class="pc">${(r.total / total * 100).toFixed(1).replace('.', ',')}%</span><span class="vl">${fmt(r.total)}</span></li>`;
  }).join('') : '<li class="muted">Nessun dato nel periodo.</li>';
}

// --- barre mensili entrate vs spese
function monthsBetween(from, to) {
  const out = [];
  let [y, m] = from.split('-').map(Number);
  const [ty, tm] = to.split('-').map(Number);
  while ((y < ty || (y === ty && m <= tm)) && out.length < 120) {
    out.push(`${y}-${pad(m)}`);
    m++; if (m > 12) { m = 1; y++; }
  }
  return out;
}

function niceStep(v) {
  if (v <= 0) return 25;
  const p = Math.pow(10, Math.floor(Math.log10(v)));
  for (const k of [1, 2, 2.5, 5, 10]) if (k * p >= v) return k * p;
  return 10 * p;
}

function renderBars(monthly, from, to) {
  const el = $('#bars');
  const months = from && to ? monthsBetween(from, to)
    : monthly.map(r => r.month);
  const map = new Map(monthly.map(r => [r.month, r]));
  const data = months.map(m => ({ month: m, income: map.get(m)?.income || 0, expense: map.get(m)?.expense || 0 }));
  if (!data.length) { el.innerHTML = '<p class="muted">Nessun dato.</p>'; return; }

  const rawMax = Math.max(...data.map(d => Math.max(d.income, d.expense))) / 100;
  const step = niceStep(rawMax / 4);
  const ticks = Math.max(1, Math.ceil(rawMax / step));
  const maxCents = step * ticks * 100;
  const H = 240, top = 12, bottom = 28, left = 46, right = 4;
  const avail = Math.max(200, el.clientWidth || 300);
  // Le barre si adattano alla larghezza; scorrimento orizzontale solo oltre ~2 anni
  const slot = Math.max(20, Math.min(110, (avail - left - right) / data.length));
  const W = left + right + slot * data.length;
  const ph = H - top - bottom;
  const bw = Math.max(3, Math.min(22, slot * 0.36));
  const y = v => top + ph - (v / maxCents) * ph;
  const many = data.length > 6;

  let s = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}">`;
  for (let i = 0; i <= ticks; i++) {
    const v = step * i * 100, yy = y(v);
    s += `<line class="grid" x1="${left}" x2="${W - right}" y1="${yy}" y2="${yy}"/>
          <text class="axis" x="${left - 6}" y="${yy + 4}" text-anchor="end">${esc(shortEur(v))}</text>`;
  }
  data.forEach((d, i) => {
    const cx = left + slot * i + slot / 2;
    const [yr, mo] = d.month.split('-');
    const hi = ph * d.income / maxCents, he = ph * d.expense / maxCents;
    const label = many ? MONTHS[+mo - 1] : `${MONTHS[+mo - 1]} ${yr.slice(2)}`;
    s += `<rect class="b-inc" x="${cx - bw - 1}" y="${top + ph - hi}" width="${bw}" height="${Math.max(hi, 0)}" rx="2">
            <title>${MONTHS[+mo - 1]} ${yr} – Entrate ${fmt(d.income)}</title></rect>
          <rect class="b-exp" x="${cx + 1}" y="${top + ph - he}" width="${bw}" height="${Math.max(he, 0)}" rx="2">
            <title>${MONTHS[+mo - 1]} ${yr} – Spese ${fmt(d.expense)} · Saldo ${fmt(d.income - d.expense)}</title></rect>
          <text class="axis" x="${cx}" y="${H - 9}" text-anchor="middle"${many && slot < 30 ? ' font-size="9"' : ''}>${label}</text>`;
  });
  s += '</svg>';
  el.innerHTML = s;
}

function shortEur(cents) {
  const v = cents / 100;
  if (v >= 1000) return (v / 1000).toLocaleString('it-IT', { maximumFractionDigits: 1 }) + 'k €';
  return Math.round(v).toLocaleString('it-IT') + ' €';
}

// --- tabella dettagliata
function renderTable() {
  const q = $('#table-search').value.trim().toLowerCase();
  const rows = state.report.rows.filter(t => !q ||
    (t.note || '').toLowerCase().includes(q) || catOf(t.category_id).name.toLowerCase().includes(q));
  let inc = 0, exp = 0;
  const body = rows.map(t => {
    const c = catOf(t.category_id);
    if (t.type === 'income') inc += t.amount_cents; else exp += t.amount_cents;
    return `<tr data-id="${t.id}"><td>${fmtDate(t.tx_date).slice(0, 5)}<span class="yr">${fmtDate(t.tx_date).slice(5)}</span></td>
      <td>${esc((c.icon ? c.icon + ' ' : '') + c.name)}${t.note ? `<div class="tn">${esc(t.note)}</div>` : ''}</td><td>${esc(t.note)}</td>
      <td class="num ${t.type === 'expense' ? 'neg' : 'pos'}">${t.type === 'expense' ? '−' : '+'} ${fmt(t.amount_cents)}</td></tr>`;
  }).join('');
  $('#tx-tbody').innerHTML = body || '<tr><td colspan="4" class="empty">Nessun movimento.</td></tr>';
  const table = $('.tx-table');
  table.querySelector('tfoot')?.remove();
  if (rows.length) {
    table.insertAdjacentHTML('beforeend', `<tfoot><tr><td colspan="2">${rows.length} movimenti · saldo</td><td></td>
      <td class="num ${inc - exp >= 0 ? 'pos' : 'neg'}">${fmt(inc - exp)}</td></tr></tfoot>`);
  }
  const p = { action: 'export', ...reportParams() };
  if (q) p.q = q;
  $('#export-csv').href = 'api.php?' + new URLSearchParams(p);
}

$('#table-search').addEventListener('input', renderTable);
$('#tx-tbody').addEventListener('click', e => {
  const tr = e.target.closest('tr[data-id]');
  if (tr) editTransaction(txCache.get(+tr.dataset.id));
});
window.addEventListener('resize', () => {
  if (state.view === 'report' && lastStats) { const p = reportParams(); renderBars(lastStats.monthly, p.from, p.to); }
});

// ------------------------------------------------------------------ gestione categorie
function renderCategoryList() {
  for (const type of ['expense', 'income']) {
    $('#cats-' + type).innerHTML = state.categories.filter(c => c.type === type).map(c => `
      <li class="${c.archived ? 'archived' : ''}">
        <span class="ic" style="background:${esc(c.color)}33">${esc(c.icon || '•')}</span>
        <span class="nm">${esc(c.name)}${c.archived ? ' <small>(archiviata)</small>' : ''}</span>
        <button data-act="edit" data-id="${c.id}">Modifica</button>
        ${c.archived
          ? `<button data-act="restore" data-id="${c.id}">Ripristina</button>`
          : `<button data-act="delete" data-id="${c.id}">Elimina</button>`}
      </li>`).join('') || '<li class="muted">Nessuna categoria.</li>';
  }
}

function setCatFormType(type) {
  state.catForm.type = type;
  $$('#cat-type button').forEach(b => b.classList.toggle('active', b.dataset.type === type));
}
$('#cat-type').addEventListener('click', e => {
  const b = e.target.closest('button[data-type]');
  if (b) setCatFormType(b.dataset.type);
});

function resetCatForm() {
  $('#cat-id').value = '';
  $('#cat-name').value = '';
  $('#cat-icon').value = '';
  $('#cat-color').value = '#1565c0';
  $('#cat-form-title').textContent = 'Nuova categoria';
  $('#cat-cancel').classList.add('hidden');
}
$('#cat-cancel').addEventListener('click', resetCatForm);

$('#cat-form').addEventListener('submit', async e => {
  e.preventDefault();
  const id = +$('#cat-id').value || null;
  const existing = id ? state.catById.get(id) : null;
  try {
    await api('category_save', { body: {
      id, name: $('#cat-name').value, icon: $('#cat-icon').value, color: $('#cat-color').value,
      type: state.catForm.type, archived: existing ? existing.archived : false,
    } });
    toast('Categoria salvata');
    resetCatForm();
    await loadCategories();
    renderCategoryList();
  } catch (err) { toast(err.message); }
});

$('#view-cats').addEventListener('click', async e => {
  const b = e.target.closest('button[data-act]');
  if (!b) return;
  const c = state.catById.get(+b.dataset.id);
  if (b.dataset.act === 'edit') {
    $('#cat-id').value = c.id;
    $('#cat-name').value = c.name;
    $('#cat-icon').value = c.icon;
    $('#cat-color').value = c.color;
    setCatFormType(c.type);
    $('#cat-form-title').textContent = 'Modifica categoria';
    $('#cat-cancel').classList.remove('hidden');
    window.scrollTo(0, 0);
    return;
  }
  try {
    if (b.dataset.act === 'delete') {
      if (!confirm(`Eliminare la categoria "${c.name}"?\nSe ha già dei movimenti verrà solo archiviata (resta nei report).`)) return;
      const r = await api('category_delete', { body: { id: c.id } });
      toast(r.archived ? 'Categoria archiviata' : 'Categoria eliminata');
    } else if (b.dataset.act === 'restore') {
      await api('category_save', { body: { ...c, archived: false } });
      toast('Categoria ripristinata');
    }
    await loadCategories();
    renderCategoryList();
  } catch (err) { toast(err.message); }
});

// ------------------------------------------------------------------ PWA
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('sw.js').catch(() => {}));
}

boot();
