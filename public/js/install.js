// Hinweis „Zum Home-Bildschirm“ und Karte „Benachrichtigungen einschalten“.
import { h, icon, sheet, toast } from './ui.js';
import { isIos, isStandalone } from './push.js';

let deferred = null;   // Android/Chrome: aufgeschobener Installations-Dialog
addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); deferred = e; });
addEventListener('appinstalled', () => { deferred = null; remember('install-done', 'immer'); });

const SNOOZE_DAYS = 3;

function remember(key, value) { try { localStorage.setItem(key, value); } catch { /* privat */ } }
function recall(key) { try { return localStorage.getItem(key); } catch { return null; } }

function snoozed(key) {
  const v = recall(key);
  if (v === 'nie') return true;
  return v !== null && Date.now() < Number(v);
}

const mobile = () => matchMedia('(pointer: coarse)').matches || /android|iphone|ipad/i.test(navigator.userAgent);
let shownThisLoad = false;

/** Beim Öffnen im Browser (nicht als App) einmal pro Aufruf, höchstens alle 3 Tage. */
export function maybeInstallHint() {
  if (shownThisLoad || isStandalone() || !mobile() || snoozed('install-hint')) return;
  shownThisLoad = true;
  setTimeout(showInstallHint, 1200);
}

export function showInstallHint() {
  const ios = isIos();
  const later = () => remember('install-hint', String(Date.now() + SNOOZE_DAYS * 86400000));
  let close = null;
  const steps = ios
    ? [h('li', 'Tippe unten in Safari auf ', h('span.inline-icon', icon('share')), ' „Teilen“.'),
      h('li', 'Wähle ', h('span.inline-icon', icon('square-plus')), ' „Zum Home-Bildschirm“.'),
      h('li', 'Tippe auf „Hinzufügen“ – fertig. Ab jetzt den Adventskalender über das Icon öffnen.')]
    : [h('li', 'Tippe oben rechts auf ', h('span.inline-icon', icon('ellipsis-vertical')), ' (Browsermenü).'),
      h('li', 'Wähle „App installieren“ oder „Zum Startbildschirm hinzufügen“.'),
      h('li', 'Ab jetzt den Adventskalender über das Icon öffnen.')];
  close = sheet([
    h('div.center', h('img.install-icon', { src: '/app-icons/icon-192.png', alt: '' }), h('h2', 'Als App auf den Home-Bildschirm')),
    h('p', 'So öffnest du den Adventskalender mit einem Tipp wie eine echte App – im Vollbild, neben dem Videocall.'),
    ios ? h('p.hint', h('b', 'Wichtig fürs iPhone'), 'Benachrichtigungen („Türchen ist offen“, „Katrin ist online“) gibt es auf dem iPhone nur, wenn die App auf dem Home-Bildschirm liegt.') : null,
    deferred
      ? h('button.btn.red.block', { onclick: async () => {
        const e = deferred; deferred = null;
        e.prompt();
        const r = await e.userChoice.catch(() => null);
        if (r && r.outcome === 'accepted') { remember('install-hint', 'nie'); toast('Installiert 🎄'); }
        close();
      } }, icon('smartphone'), 'Jetzt installieren')
      : h('ol.howto', steps),
    h('div.btn-row', { style: { marginTop: '6px' } },
      h('button.btn.ghost', { onclick: () => { later(); close(); } }, 'Später'),
      h('button.btn.soft', { onclick: () => { remember('install-hint', 'nie'); close(); } }, 'Nicht mehr zeigen')),
  ], { onClose: () => { if (!snoozed('install-hint')) later(); } });
}
