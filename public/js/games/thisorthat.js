// Dies oder das: für sich wählen und den anderen tippen, Auswertung automatisch.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  let formShown = false;
  const own = [];
  const guess = [];

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.submitted, g.otherSubmitted, go, view.door.status]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.submitted) {
      el.replaceChildren(rules(`${g.pairs.length} Paare: Wähle für dich und tippe, was ${g.other} wählt. Wer öfter richtig tippt, gewinnt.`));
      return;
    }
    if (!g.submitted) { if (!formShown) form(g); formShown = true; return; }
    if (!g.mine) { el.replaceChildren(h('div.card.center', h('p', h('span.waiting-dots', 'Warte auf ' + g.other)))); return; }
    results(g);
  }

  const pick = (arr, i, v, row) => { arr[i] = v; row.querySelectorAll('button').forEach((b) => b.classList.toggle('on', b.dataset.v === v)); };

  function form(g) {
    const items = g.pairs.map((p, i) => {
      const mk = (arr, label) => {
        const row = h('div.toggle');
        ['a', 'b'].forEach((v) => row.appendChild(h('button.opt', { type: 'button', dataset: { v }, onclick: () => pick(arr, i, v, row) }, p[v])));
        if (arr[i]) pick(arr, i, arr[i], row);
        return h('div', h('small.muted', label), row);
      };
      return h('div.q', h('b', `${i + 1}. ${p.a} oder ${p.b}?`), mk(own, 'Ich'), h('div', { style: { height: '6px' } }), mk(guess, 'Tipp: ' + g.other));
    });
    el.replaceChildren(h('div.judge', items), h('div.spacer'), h('button.btn.red.block', { onclick: async () => {
      if (own.filter(Boolean).length < g.pairs.length || guess.filter(Boolean).length < g.pairs.length) { alert('Bitte überall wählen und tippen.'); return; }
      await ctx.act('answers', { own, guess }).catch(() => {});
    } }, icon('send'), 'Abschicken'));
  }

  function results(g) {
    const win = g.hitsMe === g.hitsOther ? 'Unentschieden!' : g.hitsMe > g.hitsOther ? 'Du kennst ' + g.other + ' besser! 🎉' : g.other + ' kennt dich besser';
    el.replaceChildren(h('div.card.result', h('div.winner', win), h('div.points-row', h('div.p', h('b', g.hitsMe), 'deine Treffer'), h('div.p', h('b', g.hitsOther), 'Treffer von ' + g.other))),
      h('div.answers', g.pairs.map((p, i) => h('div.a', h('div.grow', h('b', `${p.a} oder ${p.b}`),
        h('div.small', 'Du: ' + p[g.mine.own[i]] + ' · ' + g.other + ': ' + p[g.theirs.own[i]]),
        h('div.small.muted', 'Dein Tipp ' + (g.mine.guess[i] === g.theirs.own[i] ? '✓' : '✗') + ' · Tipp von ' + g.other + ' ' + (g.theirs.guess[i] === g.mine.own[i] ? '✓' : '✗')))))));
  }

  return { el, update };
}
