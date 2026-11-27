// Vier in einer Reihe: abwechselnd Kugeln werfen, der Server prüft jeden Zug; beide sehen das Brett per Polling.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  let sending = false;

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.board, g.turn, g.winner, go, view.door.status]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done) {
      el.replaceChildren(rules(`Abwechselnd eine Kugel in eine Spalte werfen – wer zuerst vier in einer Reihe hat (waagrecht, senkrecht oder schräg), gewinnt. Du spielst ${g.myMark === 1 ? 'die roten Kugeln' : 'die goldenen Sterne'}.`));
      return;
    }
    const myTurn = g.turn === ctx.me && g.winner === null;
    const line = new Set(g.line);
    const board = h('div.c4' + (myTurn ? '.mine' : ''));
    for (let c = 0; c < g.cols; c++) {
      const col = h('button.c4col', { type: 'button', 'aria-label': 'Spalte ' + (c + 1), disabled: !myTurn || g.board[c] !== 0,
        onclick: async () => {
          if (sending) return;
          sending = true;
          try { await ctx.act('drop', { col: c }); } catch { /* Meldung kommt vom Server */ }
          sending = false;
        } });
      for (let r = 0; r < g.rows; r++) {
        const i = r * g.cols + c;
        const v = g.board[i];
        col.appendChild(h('span.c4cell', v ? h('i.tok.m' + v + (i === g.last ? '.drop' : '') + (line.has(i) ? '.win' : ''), { style: { '--rows': r + 1 } }, v === 2 ? '★' : '') : null));
      }
      board.appendChild(col);
    }
    let status;
    if (g.winner === null) status = myTurn ? h('b', 'Du bist dran – tippe auf eine Spalte') : h('span.waiting-dots', g.turnName + ' ist dran');
    else if (g.winner === 0) status = h('b', 'Unentschieden – das Brett ist voll!');
    else status = h('b', g.winner === ctx.me ? 'Vier in einer Reihe – du gewinnst! 🎉' : g.other + ' gewinnt');
    el.replaceChildren(
      h('div.row.between', { style: { marginBottom: '8px' } },
        h('span.row', { style: { gap: '6px' } }, h('i.tok.m1.small'), g.myMark === 1 ? 'Du' : g.other),
        h('span.row', { style: { gap: '6px' } }, h('i.tok.m2.small', '★'), g.myMark === 2 ? 'Du' : g.other)),
      board,
      h('p.center', { style: { marginTop: '10px' } }, status),
      g.winner === null ? h('div.center', h('button.linkbtn.small', { onclick: () => { if (confirm('Wirklich aufgeben?')) ctx.act('giveup').catch(() => {}); } }, icon('flag'), ' Aufgeben')) : null);
  }

  return { el, update };
}
