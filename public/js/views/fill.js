import { h, icon, topbar, fmt } from '../ui.js';
import { api } from '../api.js';
import { loadCalendar } from '../app.js';

export async function render(id) {
  const [cal, { doors }] = await Promise.all([loadCalendar(id), api.get('/calendars/' + id + '/mine')]);
  const filled = doors.filter((d) => d.status !== 'empty').length;
  const other = cal.members.find((m) => m.id !== cal.me.id);
  return h('div',
    topbar('Meine Türchen', '#/c/' + id),
    h('div.card',
      h('div.row.between', h('b', `${filled} von ${doors.length} befüllt`), h('span.pill.green', other ? 'für ' + other.firstName : 'für dein Gegenüber')),
      h('div.progress', { style: { margin: '8px 0' } }, h('i', { style: { width: (100 * filled / Math.max(1, doors.length)) + '%' } })),
      h('p.small.muted', 'Inhalte bleiben verborgen, bis das Türchen öffnet. Ändern geht bis zur Öffnung.' + (cal.calendar.autofill ? ' Leere Türchen füllt die App am Vorabend um 22 Uhr mit einem Live-Duell.' : ''))),
    h('div.list', doors.map((d) => h('a.item' + (d.status === 'empty' ? '.empty' : '') + (!d.editable ? '.locked' : ''), { href: d.editable ? '#/c/' + id + '/fill/' + d.id : '#/d/' + d.id },
      h('span.daynum', String(d.day)),
      h('div.grow',
        h('b', d.label || (d.editable ? 'Noch leer' : 'Leer geblieben')),
        h('div.sub', d.status === 'empty' ? 'öffnet ' + fmt.day(d.opensAt) : [d.auto ? 'von der App eingesetzt · ' : '', d.preview || (d.mode === 'live' ? 'Live' : 'über den Tag')].join(''))),
      d.editable ? icon(d.status === 'empty' ? 'plus' : 'pencil') : icon('lock')))));
}
