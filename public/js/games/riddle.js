// Rätsel des Tages (asynchron): Tipps aufdecken, raten, Server prüft.
import { h, icon, photoUrl, fmt } from '../ui.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.attempts.length, g.tipsUsed, g.solved, g.gaveUp, view.door.status]);
    if (key === lastKey) return;
    lastKey = key;
    const bits = [h('div.card', h('div.riddle', g.riddle)), g.photo ? h('div.photo', h('img', { src: photoUrl(g.photo), alt: '' })) : null];
    g.tips.forEach((t, i) => bits.push(h('div.hint', h('b', 'Tipp ' + (i + 1) + (g.isAuthor && i >= g.tipsUsed ? ' (noch nicht aufgedeckt)' : '')), t)));
    if (g.attempts.length) bits.push(h('div.answers', g.attempts.map((a) => h('div.a.' + (a.correct ? 'ok' : 'no'), icon(a.correct ? 'check' : 'x'), a.given))));
    if (g.solution) bits.push(h('p.small.muted', 'Lösung: ', h('b', g.solution.split(/[;|]/)[0])));
    if (g.solved) bits.push(h('div.feedback.ok', 'Gelöst! 🎉'));
    else if (g.gaveUp) bits.push(h('div.feedback.no', 'Aufgegeben'));
    else if (g.isAuthor) bits.push(h('p.center.muted', g.solver + ' hat ' + (g.attempts.length ? g.attempts.length + '× geraten' : 'noch nicht geraten') + ', ' + g.tipsUsed + ' von ' + g.tipCount + ' Tipps genutzt.'));
    else {
      const input = h('input', { placeholder: 'Deine Lösung', autocomplete: 'off', enterkeyhint: 'send' });
      bits.push(h('form', { style: { marginTop: '12px' }, onsubmit: async (e) => { e.preventDefault(); if (input.value.trim()) await ctx.act('guess', { answer: input.value }).catch(() => {}); } },
        input, h('div.spacer'), h('button.btn.red.block', { type: 'submit' }, icon('send'), 'Lösen')));
      const row = h('div.btn-row', { style: { marginTop: '10px' } });
      if (g.tipsUsed < g.tipCount) row.appendChild(h('button.btn.soft', { onclick: () => ctx.act('tip').catch(() => {}) }, icon('lightbulb'), 'Tipp ' + (g.tipsUsed + 1) + ' aufdecken'));
      row.appendChild(h('button.btn.ghost', { onclick: () => { if (confirm('Wirklich aufgeben? Dann gibt es keine Punkte, aber die Lösung.')) ctx.act('giveup').catch(() => {}); } }, 'Aufgeben'));
      bits.push(row);
      bits.push(h('p.tiny.muted.center', { style: { marginTop: '8px' } }, 'Gelöst bis ' + fmt.when(g.deadline) + ' gibt es 2 Punkte.'));
    }
    el.replaceChildren(...bits);
  }
  return { el, update };
}
