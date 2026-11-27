import { h, icon, bigDoor } from '../ui.js';
import { S, loadMe } from '../app.js';

export async function render() {
  await loadMe();
  const cals = S.me.calendars;
  if (cals.length === 1 && !sessionStorage.getItem('stay-home')) {
    location.replace('#/c/' + cals[0].id);
    return h('div');
  }
  return h('div',
    h('div.topbar', h('h1', 'Hallo ' + S.me.user.firstName), logout()),
    cals.length ? h('div.list', cals.map((c) => h('a.item', { href: '#/c/' + c.id },
      h('span.daynum', icon('calendar')),
      h('div.grow', h('b', c.title), h('div.sub', c.partner ? 'mit ' + c.partner : 'Noch niemand eingeladen')),
      icon('chevron-right')))) : h('div.hero', bigDoor(1, false),
      h('h2', 'Euer Adventskalender'),
      h('p.muted', 'Leg einen Kalender an und lade dein Gegenüber per Link ein. Wenn du eingeladen wurdest: öffne einfach den Link, den du bekommen hast.')),
    h('div.spacer'),
    h('a.btn.red.block', { href: '#/new' }, icon('plus'), 'Kalender anlegen'),
    S.me.admin ? h('a.btn.soft.block', { href: '#/admin', style: { marginTop: '10px' } }, icon('users'), 'Admin-Überblick') : null);
}

export function logout() {
  return h('form', { method: 'post', action: '/auth/logout' },
    h('input', { type: 'hidden', name: 'csrf', value: S.me.csrf || '' }),
    h('button.iconbtn', { type: 'submit', 'aria-label': 'Abmelden', title: 'Abmelden' }, icon('log-out')));
}
