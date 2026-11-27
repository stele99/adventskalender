// Finale am 24.12.: Lichterkette, Lösungswort raten, Gesamtwertung, Rückblick.
import { h, icon, confetti, photoUrl } from '../ui.js';
import { started } from './common.js';
import { saveImage } from './appreciation.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  let celebrated = false;

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.finished, g.guesses.length, started(ctx, view)]);
    if (key === lastKey) return;
    lastKey = key;
    const lights = h('div.lights', Array.from({ length: 14 }, () => h('i')));
    const word = h('div.word.big', g.letters.map((l) => h('span' + (l.letter ? '.got' : '') + (g.finished && l.letter ? '.new' : ''), l.letter || '')));
    if (!started(ctx, view) && !g.finished) {
      el.replaceChildren(lights, h('h2.center', 'Das Finale'), g.hasWord ? word : null, h('div.card.accent', h('p', 'Gleich: das Lösungswort, die Gesamtwertung und der Rückblick auf alle Türchen. Am schönsten zusammen im Call.')));
      return;
    }
    if (!g.finished) {
      const input = h('input', { placeholder: 'Lösungswort', autocapitalize: 'characters', autocomplete: 'off' });
      el.replaceChildren(lights, h('h2.center', 'Wie heißt das Lösungswort?'), word,
        h('p.center.small.muted', g.letters.filter((l) => l.letter).length + ' von ' + g.letters.length + ' Buchstaben habt ihr freigespielt.'),
        g.guesses.length ? h('div.answers', g.guesses.map((x) => h('div.a.' + (x.correct ? 'ok' : 'no'), icon(x.correct ? 'check' : 'x'), x.name + ': ' + x.given))) : null,
        h('form', { style: { marginTop: '12px' }, onsubmit: async (e) => { e.preventDefault(); if (input.value.trim()) await ctx.act('guess', { word: input.value }).catch(() => {}); } },
          input, h('div.spacer'), h('div.btn-row', h('button.btn.red', { type: 'submit' }, icon('send'), 'Raten'),
            h('button.btn.ghost', { type: 'button', onclick: () => ctx.act('reveal').catch(() => {}) }, 'Auflösen'))));
      if (!g.hasWord) ctx.act('reveal').catch(() => {});
      return;
    }
    if (!celebrated) { celebrated = true; confetti(); }
    const sorted = [...g.players].sort((a, b) => b.points - a.points);
    const tie = sorted.length > 1 && sorted[0].points === sorted[1].points;
    el.replaceChildren(lights,
      g.hasWord ? h('div', h('p.center.muted', g.solved ? 'Erraten!' : 'Das Lösungswort'), word) : null,
      h('div.card.result', { style: { marginTop: '14px' } },
        h('div.winner', tie ? 'Unentschieden – perfekt!' : (sorted[0].uid === ctx.me ? 'Du gewinnst den Advent! 🏆' : sorted[0].name + ' gewinnt den Advent! 🏆')),
        h('div.points-row', sorted.map((p) => h('div.p', p === sorted[0] && !tie ? icon('crown') : null, h('b', p.points), p.uid === ctx.me ? 'Du' : p.name)))),
      g.appreciation?.length ? h('div', h('h3', 'Was ihr aneinander schätzt'), h('div.acards', g.appreciation.map((c) => h('div.c', h('div.from', c.authorName + ' über ' + c.aboutName), c.photo ? h('img', { src: photoUrl(c.photo), alt: '', style: { borderRadius: '10px', margin: '6px 0' } }) : null, h('div.text', c.text)))),
        h('div.spacer'), h('button.btn.soft.block', { onclick: () => saveImage(g.appreciation) }, icon('download'), 'Karten als Bild')) : null,
      h('h3', { style: { marginTop: '18px' } }, 'Rückblick'),
      h('div.review', g.review.map((r) => h('div.r', h('span.d', r.day), icon(r.icon), h('div.grow', h('b', r.type), r.author ? h('span.small.muted', ' von ' + r.author) : null),
        h('span.small', r.scores.map((s) => s.name + ' +' + s.points).join(' · ') || (r.status === 'done' ? '✓' : '—'))))));
  }
  return { el, update };
}
