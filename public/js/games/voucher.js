// Gutschein: Geschenk antippen zum Auspacken.
import { h, icon, photoUrl, confetti } from '../ui.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.unwrapped, g.redeemed]);
    if (key === lastKey) return;
    lastKey = key;
    if (!g.unwrapped && !g.isAuthor) {
      const gift = h('div.gift', { role: 'button', 'aria-label': 'Auspacken', onclick: async () => {
        gift.classList.add('opening');
        setTimeout(() => ctx.act('unwrap').then(() => confetti()).catch(() => gift.classList.remove('opening')), 600);
      } }, h('div.box'), h('div.ribbon-v'), h('div.lid'));
      gift.querySelector('.lid').innerHTML = '';
      el.replaceChildren(h('div.center', gift, h('p', h('b', 'Ein Geschenk von ' + g.from)), h('p.muted', 'Antippen zum Auspacken')));
      return;
    }
    el.replaceChildren(h('div.voucher' + (g.redeemed ? '.redeemed' : ''),
      h('span.pill.gold', icon('ticket'), 'Gutschein'),
      g.photo ? h('div.photo', { style: { marginTop: '10px' } }, h('img', { src: photoUrl(g.photo), alt: '' })) : null,
      h('div.t', g.text),
      h('p.small.muted', 'von ' + g.from + ' für ' + g.to),
      g.isAuthor ? h('p.small', g.unwrapped ? (g.redeemed ? 'Eingelöst.' : 'Ausgepackt, noch nicht eingelöst.') : g.to + ' hat noch nicht ausgepackt.')
        : h('button.btn' + (g.redeemed ? '.ghost' : '.red'), { onclick: () => ctx.act('redeem').catch(() => {}) }, icon(g.redeemed ? 'undo-2' : 'check'), g.redeemed ? 'Doch nicht eingelöst' : 'Einlösen')),
      !g.isAuthor ? h('p.tiny.muted.center', { style: { marginTop: '10px' } }, 'Liegt jetzt auch unter „Gutscheine“ – einlösbar auch nach dem Advent.') : null);
  }
  return { el, update };
}
