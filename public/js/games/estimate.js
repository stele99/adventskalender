// Schätz-Duell: pro Runde schätzen, danach Lösung und Schätzung des anderen sehen.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

const nf = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });
const pct = (e) => (e * 100).toLocaleString('de-DE', { maximumFractionDigits: 0 }) + ' %';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  let formIndex = -1;
  const formBox = h('div');
  const listBox = h('div');

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.rounds, g.index, g.done, go]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done && !g.isLeader) {
      el.replaceChildren(rules(g.own ? `${g.rounds.length} Schätzfragen. Liegst du höchstens 25 % daneben, zählt die Runde.` : `${g.rounds.length} Schätzfragen für euch beide. Wer näher dran ist, gewinnt die Runde.`));
      formIndex = -1;
      return;
    }
    if (!el.contains(listBox)) el.replaceChildren(formBox, listBox);
    listBox.replaceChildren(h('div.answers', g.rounds.filter((r) => r.answer !== undefined).map((r) => roundBox(r))));
    if (g.isLeader || g.done || g.index >= g.rounds.length) {
      formIndex = -2;
      formBox.replaceChildren(g.done ? h('p.center', h('b', 'Runden: ' + Object.entries(g.wins).map(([u, w]) => ctx.name(Number(u)) + ' ' + w).join(' · ')))
        : h('p.center.muted', h('span.waiting-dots', g.isLeader ? 'Schätzungen laufen' : 'Warte auf die anderen Schätzungen')));
      return;
    }
    if (formIndex === g.index) return;
    formIndex = g.index;
    const r = g.rounds[g.index];
    const input = h('input', { inputmode: 'decimal', placeholder: 'Deine Schätzung', autocomplete: 'off', enterkeyhint: 'send' });
    formBox.replaceChildren(h('div.card', h('span.pill', `Runde ${g.index + 1} / ${g.rounds.length}`), h('div.qtext', r.q),
      h('form', { onsubmit: async (e) => { e.preventDefault(); if (input.value.trim()) await ctx.act('estimate', { index: g.index, value: input.value }).catch(() => {}); } },
        h('div.row', input, r.unit ? h('b', r.unit) : null), h('div.spacer'), h('button.btn.red.block', { type: 'submit' }, icon('send'), 'Schätzen'))));
    input.focus();
  }

  function roundBox(r) {
    const best = Math.min(...r.guesses.filter((x) => x.error !== null).map((x) => x.error));
    return h('div.a', h('div.grow', h('b', r.q), h('div.small', 'Richtig: ', h('b', nf.format(r.answer) + (r.unit ? ' ' + r.unit : ''))),
      ...r.guesses.map((x) => h('div.small', (x.uid === ctx.me ? 'Du' : x.name) + ': ', x.value === null ? h('span.muted', 'schätzt noch') : [nf.format(x.value), ' (', pct(x.error), ' daneben)', x.error === best && r.guesses.length > 1 && r.guesses.every((y) => y.value !== null) ? ' 🏆' : '']))));
  }

  return { el, update };
}
