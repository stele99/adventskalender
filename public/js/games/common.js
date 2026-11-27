// Gemeinsame Bausteine der Spielansichten.
import { h, fmt } from '../ui.js';

/** Ruft fn genau einmal zum Server-Zeitpunkt startMs auf. */
export function atServerTime(ctx, startMs, fn) {
  const wait = Math.max(0, startMs - ctx.serverNow());
  return setTimeout(fn, wait);
}

export function started(ctx, view) {
  const s = view.room?.myStart;
  return !!s && ctx.serverNow() >= s - 30;
}

/** Ergebnistabelle für Zeit-Duelle (kleiner = besser). */
export function timeResults(ctx, results, players, label = 'Zeit') {
  const sorted = [...results].sort((a, b) => a.total - b.total);
  const missing = players.filter((p) => !results.some((r) => r.uid === p));
  const winner = results.length === players.length && players.length > 1
    ? (sorted[0].total === sorted[1].total ? 'Unentschieden!' : (sorted[0].uid === ctx.me ? 'Du gewinnst! 🎉' : sorted[0].name + ' gewinnt'))
    : null;
  return h('div.card.result',
    winner ? h('div.winner', winner) : null,
    h('table.result-table', h('tbody', sorted.map((r) => h('tr', h('td', r.uid === ctx.me ? 'Du' : r.name), h('td.num', h('b', fmt.ms(r.total))))))),
    missing.length ? h('p.small.muted', missing.map((u) => ctx.name(u)).join(', ') + ' spielt noch – oder später gegen ' + (results.length === 1 && results[0].uid === ctx.me ? 'deine' : 'die') + ' ' + label + '.') : null);
}

export function rules(text, extra) {
  return h('div.card.accent', h('p', text), extra || null);
}
