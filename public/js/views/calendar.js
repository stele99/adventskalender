import { h, icon, avatar, doorSvg, sheet, fmt, countdownText } from '../ui.js';
import { S, loadCalendar } from '../app.js';

// Durcheinander wie bei einem echten Kalender; 6, 12 und 24 sind größer.
const ORDER = [13, 4, 21, 9, 24, 17, 2, 6, 11, 19, 1, 15, 8, 22, 12, 5, 'deco', 18, 10, 3, 23, 14, 7, 20, 16];
const SPAN = { 24: 'big', 6: 'h2', 12: 'w2', 18: 'h2', 3: 'w2' };

export async function render(id) {
  const cal = await loadCalendar(id);
  const me = cal.members.find((m) => m.id === cal.me.id);
  const other = cal.members.find((m) => m.id !== cal.me.id);
  const el = h('div');
  el.appendChild(header(cal, me, other));
  cards(cal, other).forEach((c) => el.appendChild(c));
  el.appendChild(grid(cal));
  el.appendChild(h('p.tiny.muted.center', 'Türchen öffnen täglich um ' + cal.calendar.openTime + ' Uhr. ' + (cal.calendar.distribution === 'both' ? 'Jeder öffnet täglich eins vom anderen.' : 'Ungerade Tage befüllt ' + (cal.members.find((m) => m.role === 'owner')?.firstName || '') + ', gerade ' + (cal.members.find((m) => m.role === 'partner')?.firstName || 'dein Gegenüber') + '.')));
  // Zeitpunkte wie „heute offen“ ändern sich um 6 Uhr: einmal pro Minute nachsehen
  const timer = setInterval(async () => {
    if (document.hidden) return;
    const fresh = await loadCalendar(id).catch(() => null);
    if (fresh && fresh.today !== cal.today) location.reload();
  }, 60000);
  return { el, destroy: () => clearInterval(timer) };
}

function header(cal, me, other) {
  const lead = (a, b) => a && b && a.points > b.points;
  return h('div.calhead',
    h('div.row.between', h('h1.grow', cal.calendar.title), S.me.calendars.length > 1 ? h('a.iconbtn', { href: '#/', onclick: () => sessionStorage.setItem('stay-home', '1') }, icon('list-checks')) : null),
    h('div.scoreboard',
      h('div.score' + (lead(me, other) ? '.lead' : ''), avatar(me), h('div', h('b', me.points), h('div.name', 'Du'))),
      other ? h('div.score' + (lead(other, me) ? '.lead' : ''), avatar(other), h('div', h('b', other.points), h('div.name', other.firstName)))
        : h('a.score', { href: '#/c/' + cal.calendar.id + '/invite', style: { textDecoration: 'none', color: 'inherit' } }, h('span.avatar.off', '?'), h('div', h('div.name', 'Noch niemand'), h('b.small', 'Einladen')))),
    cal.letters.length ? h('div.word', { title: 'Lösungswort' }, cal.letters.map((l) => h('span' + (l.letter ? '.got' : ''), { title: 'Türchen ' + l.day }, l.letter || ''))) : null);
}

function cards(cal, other) {
  const out = [];
  const id = cal.calendar.id;
  if (!other && cal.calendar.isOwner) {
    out.push(h('a.card.red', { href: '#/c/' + id + '/invite', style: { display: 'block', textDecoration: 'none' } },
      h('div.row', icon('send', 'lg'), h('div.grow', h('b', 'Dein Gegenüber einladen'), h('div.small', 'Erst dann ist der Kalender komplett.')), icon('chevron-right'))));
  }
  const today = cal.today;
  if (today === 0) {
    const first = cal.days[0].opensAt;
    out.push(h('div.card.accent', h('div.row', icon('hourglass', 'lg'), h('div.grow',
      h('b', 'Türchen 1 öffnet ' + countdownText(first - cal.now)), h('div.small.muted', fmt.full(first) + ', ' + fmt.time(first) + ' Uhr. Bis dahin: Türchen befüllen und im „Mehr“-Tab üben.')))));
  } else if (today <= 24) {
    const d = cal.days[today - 1];
    const forMe = d.doors.filter((x) => x.open && x.status !== 'done' && (x.forMe || x.mode === 'live'));
    if (forMe.length) {
      const live = forMe.some((x) => x.mode === 'live');
      out.push(h('a.card.green', { href: '#/d/' + forMe[0].id, style: { display: 'block', textDecoration: 'none' } },
        h('div.row', icon(live ? 'users' : 'gift', 'lg'), h('div.grow', h('b', today === 24 ? 'Heute: das Finale!' : 'Türchen ' + today + ' ist offen'),
          h('div.small', live ? 'Live-Türchen: zusammen im Call öffnen.' : forMe[0].label || 'Für dich')), icon('chevron-right'))));
    }
  }
  if (other && !cal.appreciation.done && cal.appreciation.mine < 3) {
    out.push(h('a.card.accent', { href: '#/c/' + id + '/appreciation', style: { display: 'block', textDecoration: 'none', color: 'inherit' } },
      h('div.row', icon('sparkles', 'lg'), h('div.grow', h('b', '3 Dinge, die ich an dir schätze'), h('div.small.muted', `Du: ${cal.appreciation.mine} von 3 · ${other.firstName}: ${cal.appreciation.other} von 3`)), icon('chevron-right'))));
  }
  const open = cal.fill.total - cal.fill.filled;
  const nextEmpty = cal.days.flatMap((d) => d.doors).find((x) => x.mine && x.status === 'empty' && !x.open);
  if (open > 0 && nextEmpty) {
    out.push(h('a.card', { href: '#/c/' + id + '/fill', style: { display: 'block', textDecoration: 'none', color: 'inherit' } },
      h('div.row', icon('pencil', 'lg'), h('div.grow', h('b', `Meine Türchen: ${cal.fill.filled} von ${cal.fill.total} befüllt`),
        h('div.progress', { style: { marginTop: '6px' } }, h('i', { style: { width: (100 * cal.fill.filled / Math.max(1, cal.fill.total)) + '%' } }))), icon('chevron-right'))));
  }
  return out;
}

function grid(cal) {
  const g = h('div.grid');
  for (const key of ORDER) {
    if (key === 'deco') {
      const t = h('div.tile.deco', { 'aria-hidden': 'true' });
      t.innerHTML = `<svg class="door" viewBox="0 0 100 100" aria-hidden="true"><rect width="100" height="100" rx="10" fill="var(--surface-2)"/><path d="M50 14 74 50H62l16 24H22l16-24H26z" fill="var(--green)"/><rect x="45" y="74" width="10" height="12" fill="#7a4a2a"/><path d="M50 6l2.4 5 5.4.6-4 3.7 1.1 5.4L50 18l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6z" fill="var(--gold)"/></svg>`;
      g.appendChild(t);
      continue;
    }
    g.appendChild(tile(cal, cal.days[key - 1]));
  }
  return g;
}

function tile(cal, d) {
  const span = SPAN[d.day] || '';
  const doors = d.doors;
  const done = doors.length > 0 && doors.every((x) => x.status === 'done');
  const isToday = d.open && cal.today === d.day && !done;
  const opened = d.open && !done;
  const cls = ['tile', span, d.open ? 'open' : 'locked', done ? 'done' : '', isToday ? 'today' : '', opened && !isToday ? 'opened' : ''].filter(Boolean).join('.');
  const [w, hh] = span === 'big' ? [200, 200] : span === 'w2' ? [200, 100] : span === 'h2' ? [100, 200] : [100, 100];
  const flags = h('span.flag');
  if (doors.some((x) => x.mine)) flags.appendChild(h('i', { title: doors.find((x) => x.mine).status === 'empty' ? 'von dir, noch leer' : 'von dir befüllt' }, icon(doors.find((x) => x.mine).status === 'empty' ? 'circle' : 'pencil')));
  const visible = doors.find((x) => x.icon && x.open);
  if (visible) flags.appendChild(h('i', { title: visible.label }, icon(visible.icon)));
  const t = h('button.' + cls, {
    'aria-label': 'Türchen ' + d.day + (d.open ? ', offen' : ', öffnet ' + fmt.day(d.opensAt)),
    onclick: () => openDay(cal, d),
  });
  t.innerHTML = doorSvg(d.day, w, hh);
  t.appendChild(h('span.num', String(d.day)));
  t.appendChild(flags);
  if (done) t.appendChild(h('span.stamp', icon('check')));
  return t;
}

function openDay(cal, d) {
  const doors = d.doors;
  if (doors.length === 1) { location.hash = '#/d/' + doors[0].id; return; }
  if (!doors.length) return;
  const close = sheet([
    h('h2', 'Türchen ' + d.day),
    h('div.list', doors.map((x) => h('button.item', { onclick: () => { close(); location.hash = '#/d/' + x.id; } },
      h('span.daynum', icon(x.icon || (x.kind === 'appreciation' ? 'sparkles' : 'gift'))),
      h('div.grow', h('b', x.kind === 'appreciation' ? 'Was ich an dir schätze' : x.mine ? 'Von dir für ' + (cal.members.find((m) => m.id !== cal.me.id)?.firstName || 'dein Gegenüber') : 'Von ' + (x.author || '?') + ' für dich'),
        h('div.sub', x.status === 'done' ? 'erledigt' : x.open ? (x.label || 'offen') : x.status === 'empty' ? 'noch leer' : 'befüllt')),
      icon('chevron-right')))),
  ]);
}
