// Einstieg: Anmeldung prüfen, Hash-Router, Navigation unten.
import { api, setCsrf } from './api.js';
import { h, icon, clear, errorToast, startSnow, resizeImage, toast } from './ui.js';
import { maybeInstallHint } from './install.js';

export const S = { me: null, types: null, cal: null, calId: null };

const routes = [
  [/^\/?$/, () => import('./views/home.js')],
  [/^\/new$/, () => import('./views/create.js')],
  [/^\/admin$/, () => import('./views/admin.js')],
  [/^\/join\/([\w-]+)$/, () => import('./views/join.js')],
  [/^\/c\/(\d+)$/, () => import('./views/calendar.js')],
  [/^\/c\/(\d+)\/invite$/, () => import('./views/invite.js')],
  [/^\/c\/(\d+)\/fill$/, () => import('./views/fill.js')],
  [/^\/c\/(\d+)\/fill\/(\d+)$/, () => import('./views/editor.js')],
  [/^\/c\/(\d+)\/appreciation$/, () => import('./views/appreciation.js')],
  [/^\/c\/(\d+)\/vouchers$/, () => import('./views/vouchers.js')],
  [/^\/c\/(\d+)\/more$/, () => import('./views/more.js')],
  [/^\/d\/(\d+)$/, () => import('./views/door.js')],
];

let current = null;   // { destroy }
let seq = 0;

export async function loadMe() {
  S.me = await api.get('/me');
  setCsrf(S.me.csrf || null);
  return S.me;
}

export async function loadTypes() {
  if (!S.types) S.types = (await api.get('/types')).types;
  return S.types;
}

export function typeMeta(key) {
  return (S.types || []).find((t) => t.key === key) || null;
}

/** Kalender laden und für Navigation/Badges merken. */
export async function loadCalendar(id) {
  S.cal = await api.get('/calendars/' + id);
  S.calId = Number(id);
  renderNav();
  return S.cal;
}

export async function uploadPhoto(calendarId, file) {
  const blob = await resizeImage(file);
  const form = new FormData();
  form.append('calendar', String(calendarId));
  form.append('photo', blob, 'foto.jpg');
  return (await api.upload('/upload', form)).id;
}

export function navigate(hash) {
  if (location.hash === hash) route(); else location.hash = hash;
}

function renderNav() {
  const nav = document.getElementById('nav');
  const path = location.hash.slice(1);
  const show = S.me?.user && S.calId && (/^\/c\/\d+/.test(path) || /^\/d\/\d+/.test(path));
  nav.hidden = !show;
  document.getElementById('app').classList.toggle('no-nav', !show);
  if (!show) return;
  const c = S.cal;
  const id = S.calId;
  const fillOpen = c ? c.fill.total - c.fill.filled : 0;
  const apprOpen = c && !c.appreciation.done && c.partnerJoined && c.appreciation.mine < 3 ? 1 : 0;
  const items = [
    ['#/c/' + id, 'calendar', 'Kalender', 0, /^\/(c\/\d+|d\/\d+)$/],
    ['#/c/' + id + '/fill', 'pencil', 'Befüllen', fillOpen, /\/fill/],
    ['#/c/' + id + '/appreciation', 'sparkles', 'Schätzen', apprOpen, /\/appreciation/],
    ['#/c/' + id + '/vouchers', 'ticket', 'Gutscheine', c ? c.vouchers : 0, /\/vouchers/],
    ['#/c/' + id + '/more', 'settings', 'Mehr', 0, /\/more/],
  ];
  clear(nav).appendChild(h('div.nav-inner', items.map(([href, ic, label, badge, re]) =>
    h('a' + (re.test(path) ? '.active' : ''), { href }, icon(ic), label, badge ? h('span.badge', badge > 9 ? '9+' : badge) : null))));
}

async function route() {
  const my = ++seq;
  const path = decodeURIComponent(location.hash.slice(1) || '/');
  if (current && current.destroy) { try { current.destroy(); } catch { /* egal */ } }
  current = null;
  const app = document.getElementById('app');
  if (!S.me) {
    try { await loadMe(); } catch (e) { clear(app).appendChild(h('div.card', h('p', e.message), h('button.btn', { onclick: () => location.reload() }, 'Neu laden'))); return; }
  }
  if (!S.me.user && !/^\/join\//.test(path)) {
    const v = await import('./views/login.js');
    if (my !== seq) return;
    clear(app).appendChild(v.render({ next: '/' + location.hash }));
    renderNav();
    return;
  }
  const hit = routes.find(([re]) => re.test(path));
  if (!hit) { location.hash = '#/'; return; }
  const params = path.match(hit[0]).slice(1);
  const m = /^\/c\/(\d+)/.exec(path);
  if (m && Number(m[1]) !== S.calId) { S.calId = Number(m[1]); S.cal = null; }
  renderNav();
  try {
    const mod = await hit[1]();
    if (my !== seq) return;
    const view = await mod.render(...params);
    if (my !== seq) { view && view.destroy && view.destroy(); return; }
    const el = view instanceof Node ? view : view.el;
    clear(app).appendChild(el);
    current = view instanceof Node ? null : view;
    window.scrollTo(0, 0);
    renderNav();
    if (!/^\/join\//.test(path)) maybeInstallHint();
  } catch (e) {
    if (my !== seq) return;
    if (e.status === 403 || e.status === 404) {
      clear(app).appendChild(h('div.empty-state', icon('circle-help'), h('p', e.message), h('a.btn', { href: '#/' }, 'Zur Übersicht')));
    } else {
      errorToast(e);
      clear(app).appendChild(h('div.empty-state', h('p', e.message), h('button.btn', { onclick: route }, 'Nochmal versuchen')));
    }
  }
}

export function refreshNav() { renderNav(); }

addEventListener('hashchange', route);
const params = new URLSearchParams(location.search);
if (params.get('fehler')) { setTimeout(() => toast(params.get('fehler'), 'error'), 300); history.replaceState(null, '', '/' + location.hash); }
startSnow();
route();

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/sw.js').catch(() => {});
}
