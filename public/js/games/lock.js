// Gemeinsames Codeschloss: Zahlenräder drehen, Teilrätsel A hier, B liest der Ersteller vor.
import { h, icon, photoUrl } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  let digits = null;

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.attempts.length, g.done, go]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done && !g.isHelper) {
      el.replaceChildren(rules(`Ein ${g.length}-stelliges Zahlenschloss. Rätsel A siehst du, Rätsel B liest ${g.helper} dir vor. Zusammen ergibt sich der Code.`));
      return;
    }
    digits ??= Array(g.length).fill(0);
    const bits = [
      h('div.hint', h('b', 'Rätsel A' + (g.isHelper ? ' (sieht ' + g.solver + ')' : '')), h('div', { style: { whiteSpace: 'pre-wrap' } }, g.riddleA)),
      g.photo ? h('div.photo', h('img', { src: photoUrl(g.photo), alt: '' })) : null,
      g.riddleB !== undefined ? h('div.hint.secret', h('b', 'Rätsel B' + (g.isHelper && !g.done ? ' – lies es vor' : '')), h('div', { style: { whiteSpace: 'pre-wrap' } }, g.riddleB)) : h('p.small.muted', 'Rätsel B liest dir ' + g.helper + ' vor.'),
    ];
    if (g.isHelper || g.done) bits.push(h('p.center', 'Code: ', h('b', g.code)));
    const wheels = h('div.wheels', digits.map((d, i) => h('div.wheel',
      h('button', { type: 'button', disabled: g.done || g.isHelper, onclick: () => { digits[i] = (digits[i] + 1) % 10; lastKey = ''; update(ctx.view); } }, '▲'),
      h('b', String(g.done && g.code ? g.code[i] : d)),
      h('button', { type: 'button', disabled: g.done || g.isHelper, onclick: () => { digits[i] = (digits[i] + 9) % 10; lastKey = ''; update(ctx.view); } }, '▼'))));
    bits.push(h('div.lockbox' + (g.solved ? '.open' : ''), icon(g.solved ? 'lock-open' : 'lock', 'xl'), wheels));
    if (g.attempts.filter((a) => !a.correct).length) bits.push(h('p.small.muted.center', 'Probiert: ' + g.attempts.filter((a) => !a.correct).slice(-5).map((a) => a.given).join(', ')));
    if (g.done) bits.push(h('div.feedback.' + (g.solved ? 'ok' : 'no'), g.solved ? 'Offen! 🔓' : 'Aufgegeben'));
    else if (!g.isHelper) {
      bits.push(h('div.btn-row', h('button.btn.red', { onclick: () => ctx.act('try', { code: digits.join('') }).catch(() => {}) }, icon('lock-open'), 'Öffnen'),
        h('button.btn.ghost', { onclick: () => { if (confirm('Aufgeben?')) ctx.act('giveup').catch(() => {}); } }, 'Aufgeben')));
    } else bits.push(h('p.center.muted', h('span.waiting-dots', g.solver + ' dreht an den Rädern')));
    el.replaceChildren(...bits);
  }

  return { el, update };
}
