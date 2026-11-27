// Admin-Überblick (nur für ADMIN_EMAILS): Zahlen, keine Türchen-Inhalte.
import { h, icon, topbar, fmt } from '../ui.js';
import { api } from '../api.js';

const ago = (ts, now) => {
  if (!ts) return 'nie';
  const s = now - ts;
  if (s < 120) return 'gerade eben';
  if (s < 3600) return 'vor ' + Math.round(s / 60) + ' Min.';
  if (s < 86400) return 'vor ' + Math.round(s / 3600) + ' Std.';
  return 'vor ' + Math.round(s / 86400) + ' Tagen';
};

export async function render() {
  const d = await api.get('/admin');
  const stat = (n, label) => h('div', h('b', n), h('span.tiny.muted', label));
  return h('div',
    topbar('Admin', '#/'),
    h('div.admin-stats',
      stat(d.calendars.length, 'Kalender'), stat(d.users, 'Nutzer'), stat(d.activeToday, 'aktiv (24 h)'), stat(d.pushDevices, 'Push-Geräte')),
    h('div.card.flat', h('p.small', icon('clock'), ' Cron zuletzt: ', h('b', ago(d.cronAt, d.now)),
      d.webcron ? '' : ' · ', d.webcron ? null : h('span.pill.red', 'CRON_TOKEN fehlt'),
      d.pushPending ? h('span.small.muted', ' · ' + d.pushPending + ' Push-Nachrichten warten') : null)),
    d.calendars.length ? null : h('div.empty-state', h('p', 'Noch keine Kalender.')),
    ...d.calendars.map((c) => h('div.card',
      h('div.row.between', h('b', c.title), h('span.pill', c.year)),
      h('p.small.muted', 'angelegt ' + fmt.day(c.createdAt) + ' · ' + (c.distribution === 'both' ? 'jeder für jeden' : 'abwechselnd') + ' · Türchen ' + (c.today || '–') + ' offen'),
      h('div.progress', h('i', { style: { width: (100 * c.doorsDone / Math.max(1, c.doorsTotal)) + '%' } })),
      h('p.tiny.muted', `${c.doorsDone} von ${c.doorsTotal} Türchen erledigt` + (c.wordLength ? ` · Lösungswort ${c.letters}/${c.wordLength}` : '')),
      ...c.members.map((m) => h('div.admin-member',
        h('div.row.between', h('b', m.name + (m.role === 'owner' ? ' (angelegt)' : '')), h('span', m.points + ' Punkte')),
        h('div.tiny.muted', m.email),
        h('div.small', `Befüllt ${m.filled}/${m.total}` + (m.auto ? ` (davon ${m.auto} von der App)` : '') + ` · 3 Dinge ${m.appreciation}/3 · ${m.push ? 'Push an' : 'kein Push'} · zuletzt ${ago(m.lastSeen, d.now)}`))),
      c.members.length < 2 ? h('p.small', h('span.pill.gold', c.inviteOpen ? 'Einladung offen' : 'Noch niemand eingeladen')) : null)));
}
