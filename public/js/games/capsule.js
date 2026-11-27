// Zeitkapsel: versiegelt bis zum 1.12. nächsten Jahres.
import { h, icon, photoUrl, fmt, countdownText } from '../ui.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.accepted, g.unsealed, g.message !== null]);
    if (key === lastKey) return;
    lastKey = key;
    const seal = h('div.capsule' + (g.unsealed ? '.open' : ''), icon('hourglass', 'xl'));
    const bits = [h('div.center', seal, h('h2', 'Zeitkapsel'), h('p.muted', g.unsealed ? 'Geöffnet am ' + fmt.full(g.opensAt) : 'Versiegelt bis ' + fmt.full(g.opensAt) + ' ' + new Date(g.opensAt * 1000).getFullYear() + ' – ' + countdownText(g.opensAt - Math.floor(ctx.serverNow() / 1000)) + '.'))];
    if (g.message !== null) {
      bits.push(h('div.voucher', g.isAuthor && !g.unsealed ? h('span.pill.red', icon('lock'), 'nur du siehst das bis dahin') : null,
        g.photo ? h('div.photo', { style: { marginTop: '10px' } }, h('img', { src: photoUrl(g.photo), alt: '' })) : null,
        h('div.t', g.message), h('p.small.muted', 'von ' + g.from + ' für ' + g.to)));
    }
    if (!g.isAuthor && !g.accepted) bits.push(h('button.btn.red.block', { onclick: () => ctx.act('accept').catch(() => {}) }, icon('check'), 'Kapsel entgegennehmen'));
    else if (!g.isAuthor && !g.unsealed) bits.push(h('p.center.small.muted', 'Liegt unter „Gutscheine“ und öffnet sich dort von selbst.'));
    el.replaceChildren(...bits);
  }
  return { el, update };
}
