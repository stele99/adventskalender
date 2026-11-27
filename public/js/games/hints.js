// Geteilte Hinweise: Empfänger löst mit Hinweis A, Ersteller hält Hinweis B und die Lösung.
import { h, icon, photoUrl } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let input = null;
  let lastKey = '';

  function update(view) {
    const g = view.game;
    if (!started(ctx, view) && !g.isHelper && !g.done) {
      el.replaceChildren(rules('Gemeinsames Rätsel: Du siehst Hinweis A, ' + g.helper + ' hat Hinweis B. Redet miteinander! Gelöst gibt es für beide 2 Punkte.'));
      return;
    }
    const key = JSON.stringify([g.attempts.length, g.done, started(ctx, view)]);
    if (key === lastKey) return;
    lastKey = key;
    const bits = [h('div.card', h('div.riddle', g.riddle)), g.photo ? h('div.photo', h('img', { src: photoUrl(g.photo), alt: '' })) : null,
      h('div.hint', h('b', 'Hinweis A' + (g.isHelper ? ' (sieht ' + g.solver + ')' : '')), g.hintA)];
    if (g.hintB !== undefined) bits.push(h('div.hint.secret', h('b', 'Hinweis B' + (g.isHelper && !g.done ? ' – nur du siehst ihn, gib ihn weiter, wenn es klemmt' : '')), g.hintB));
    if (g.solution !== undefined && (g.isHelper || g.done)) bits.push(h('p.small.muted', 'Lösung: ', h('b', g.solution.split(/[;|]/)[0])));
    if (g.attempts.length) {
      bits.push(h('div.answers', g.attempts.map((a) => h('div.a.' + (a.correct ? 'ok' : 'no'), icon(a.correct ? 'check' : 'x'), a.given))));
    }
    if (g.done) bits.push(h('div.feedback.' + (g.solved ? 'ok' : 'no'), g.solved ? 'Gemeinsam gelöst! 🎉' : 'Aufgegeben'));
    else if (!g.isHelper) {
      input = h('input', { placeholder: 'Eure Lösung', autocomplete: 'off', enterkeyhint: 'send' });
      bits.push(h('form', { style: { marginTop: '12px' }, onsubmit: async (e) => { e.preventDefault(); if (!input.value.trim()) return; await ctx.act('guess', { answer: input.value }).catch(() => {}); } },
        input, h('div.spacer'), h('div.btn-row', h('button.btn.red', { type: 'submit' }, icon('send'), 'Lösen'),
          h('button.btn.ghost', { type: 'button', onclick: () => { if (confirm('Wirklich aufgeben? Dann gibt es keine Punkte.')) ctx.act('giveup').catch(() => {}); } }, 'Aufgeben'))));
    } else bits.push(h('p.center.muted', h('span.waiting-dots', g.solver + ' rätselt')));
    el.replaceChildren(...bits);
  }

  return { el, update };
}
