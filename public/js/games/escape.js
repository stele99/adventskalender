// Mini-Escape-Room: Stufe für Stufe Codes knacken, der Ersteller hilft.
import { h, icon, photoUrl, fmt } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.stage, g.attempts.length, g.done, go, g.stages.map((s) => !!s.hint)]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done && !g.isHelper) {
      el.replaceChildren(rules(`${g.count} Stufen, jede öffnet sich mit einem Code. ${g.helper} hilft dir im Call. Schafft ihr alle, gibt es für beide 2 Punkte.`));
      return;
    }
    const bits = [h('div.progress', { style: { margin: '4px 0 12px' } }, h('i', { style: { width: (100 * Math.min(g.stage, g.count) / g.count) + '%' } }))];
    g.stages.forEach((s, i) => {
      const current = i === g.stage && !g.done;
      bits.push(h('div.card' + (s.solved ? '.flat' : current ? '.accent' : ''),
        h('div.row.between', h('b', 'Stufe ' + (i + 1)), s.solved ? h('span.pill.green', icon('lock-open'), s.code) : (g.isHelper || g.done) && s.code ? h('span.pill.red', icon('lock'), s.code) : h('span.pill', icon('lock'), 'zu')),
        !s.solved || current || g.done ? h('div.riddle', { style: { marginTop: '8px' } }, s.text) : null,
        s.photo && (!s.solved || g.done) ? h('div.photo', { style: { marginTop: '8px' } }, h('img', { src: photoUrl(s.photo), alt: '' })) : null,
        s.hint ? h('div.hint', h('b', 'Tipp'), s.hint) : null,
        current && !g.isHelper ? codeForm(s) : null));
    });
    const wrong = g.attempts.filter((a) => !a.correct).slice(-3);
    if (wrong.length && !g.done) bits.push(h('p.small.muted', 'Zuletzt falsch: ' + wrong.map((a) => a.given).join(', ')));
    if (g.done) bits.push(h('div.feedback.' + (g.gaveUp ? 'no' : 'ok'), g.gaveUp ? 'Aufgegeben' : 'Ausgebrochen in ' + fmt.ms(g.finishedMs || 0) + '! 🔓'));
    else if (g.isHelper) bits.push(h('p.center.muted', h('span.waiting-dots', g.solver + ' rätselt an Stufe ' + (g.stage + 1))));
    else bits.push(h('button.linkbtn.small', { onclick: () => { if (confirm('Wirklich aufgeben?')) ctx.act('giveup').catch(() => {}); } }, 'Aufgeben'));
    el.replaceChildren(...bits);
  }

  function codeForm(s) {
    const input = h('input', { placeholder: 'Code', autocomplete: 'off', autocapitalize: 'characters', enterkeyhint: 'send' });
    return h('form', { style: { marginTop: '10px' }, onsubmit: async (e) => { e.preventDefault(); if (input.value.trim()) await ctx.act('code', { code: input.value }).catch(() => {}); } },
      h('div.row', input, h('button.btn.red', { type: 'submit' }, icon('lock-open'))),
      s.hasHint && !s.hint ? h('button.linkbtn.small', { type: 'button', onclick: () => ctx.act('hint').catch(() => {}) }, icon('lightbulb'), ' Tipp aufdecken') : null);
  }

  return { el, update };
}
