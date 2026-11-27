// Gedanken-Sync: zu jedem Stichwort ein Wort, aufgedeckt wird, wenn beide geschrieben haben.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';

  let formIndex = -1;
  const headBox = h('div');
  const formBox = h('div');
  const listBox = h('div');

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.rounds, g.index, g.done, go]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done) {
      el.replaceChildren(rules(`${g.rounds.length} Stichwörter: Schreibt beide das erste Wort, das euch einfällt. Gleiche Wörter zählen – ab ${g.needed} Treffern gibt es für beide 2 Punkte.`));
      formIndex = -1;
      return;
    }
    if (!el.contains(listBox)) el.replaceChildren(headBox, formBox, listBox);
    const revealed = g.rounds.filter((r) => r.theirs !== undefined);
    headBox.replaceChildren(h('div.row.between', h('span.pill.green', `${g.hits} Treffer`), h('span.small.muted', `ab ${g.needed} geschafft`)));
    listBox.replaceChildren(h('div.answers', revealed.map((r) => {
      const i = g.rounds.indexOf(r);
      return h('div.a.' + (r.match ? 'ok' : 'no'), icon(r.match ? 'check' : 'x'),
        h('div.grow', h('b', r.word), h('div.small', 'Du: ' + r.mine + ' · ' + g.other + ': ' + r.theirs)),
        !r.match && !g.done ? h('button.linkbtn.small', { onclick: () => ctx.act('override', { index: i }).catch(() => {}) }, 'Zählt!') : null);
    })));
    if (g.done) {
      formIndex = -2;
      formBox.replaceChildren(h('div.feedback.' + (g.hits >= g.needed ? 'ok' : 'no'), g.hits >= g.needed ? 'Ihr seid im Gleichklang! 🎉' : 'Diesmal nicht ganz synchron'));
      return;
    }
    if (g.index >= g.rounds.length) {
      formIndex = g.index;
      formBox.replaceChildren(revealed.length === g.rounds.length
        ? h('button.btn.red.block', { style: { margin: '12px 0' }, onclick: () => ctx.act('finish').catch(() => {}) }, icon('check'), 'Fertig – auswerten')
        : h('p.center.muted', h('span.waiting-dots', 'Warte auf ' + g.other)));
      return;
    }
    if (formIndex === g.index) return;   // Eingabe stehen lassen, während der andere schreibt
    formIndex = g.index;
    const r = g.rounds[g.index];
    const input = h('input', { placeholder: 'Erstes Wort, das dir einfällt', autocomplete: 'off', enterkeyhint: 'send', maxlength: 60 });
    formBox.replaceChildren(h('div.card', h('span.pill', `${g.index + 1} / ${g.rounds.length}`), h('div.qtext', r.word),
      h('form', { onsubmit: async (e) => { e.preventDefault(); if (input.value.trim()) await ctx.act('word', { index: g.index, word: input.value }).catch(() => {}); } },
        input, h('div.spacer'), h('button.btn.red.block', { type: 'submit' }, icon('send'), 'Abschicken'))));
    input.focus();
  }

  return { el, update };
}
