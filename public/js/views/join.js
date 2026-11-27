import { h, icon, bigDoor, errorToast } from '../ui.js';
import { api } from '../api.js';
import { S, loadMe } from '../app.js';

export async function render(token) {
  const info = await api.get('/join/' + token);
  const out = h('div', h('div.hero', bigDoor(7, false)));
  if (!info.valid) {
    out.appendChild(h('div.card', h('h2', info.title || 'Einladung'), h('p', info.reason), h('a.btn.block', { href: '#/' }, 'Zur Startseite')));
    return out;
  }
  out.appendChild(h('div.card.accent',
    h('h2', info.title),
    h('p', h('b', info.owner), ' lädt dich zu eurem gemeinsamen Adventskalender ein.'),
    info.loggedIn
      ? h('button.btn.red.block', { onclick: async (e) => {
        e.target.disabled = true;
        try { const r = await api.post('/join/' + token); await loadMe(); location.hash = '#/c/' + r.id + '/appreciation'; } catch (err) { errorToast(err); e.target.disabled = false; }
      } }, icon('gift'), 'Beitreten')
      : (S.me.google
        ? h('a.btn.google.block', { href: '/auth/google?next=' + encodeURIComponent('/#/join/' + token) }, 'Mit Google anmelden und beitreten')
        : h('p.muted', 'Google-Login ist noch nicht eingerichtet.'))));
  if (!info.loggedIn && S.me.dev) {
    out.appendChild(h('form.card.flat', { method: 'post', action: '/auth/dev' },
      h('input', { name: 'name', placeholder: 'Name (Entwicklungsmodus)', required: true }),
      h('input', { type: 'hidden', name: 'next', value: '/#/join/' + token }), h('div.spacer'), h('button.btn.soft.block', 'Anmelden')));
  }
  return out;
}
