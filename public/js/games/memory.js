// Memory-Duell: gleiches Feld für beide, Zeit lokal gemessen, Fehlversuche kosten je 1 Sekunde.
import { h, fmt } from '../ui.js';
import { atServerTime, timeResults, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let timer = null;
  let scheduledFor = null;
  let running = false;

  function update(view) {
    const g = view.game;
    const r = view.room;
    if (g.mine || view.door.status === 'done') {
      if (running && !g.mine) return;
      running = false;
      el.replaceChildren(timeResults(ctx, g.results.map((x) => ({ ...x, name: x.name + (x.misses ? ` (${x.misses} daneben)` : '') })), r.players));
      return;
    }
    if (running) return;
    if (r.myStart && scheduledFor !== r.myStart) {
      scheduledFor = r.myStart;
      clearTimeout(timer);
      timer = atServerTime(ctx, r.myStart, () => play(g));
    }
    el.replaceChildren(rules(`Finde die ${g.cards.length / 2} Paare so schnell du kannst. Jeder Fehlversuch kostet ${g.missMs / 1000} Sekunde.`));
  }

  function play(g) {
    running = true;
    const t0 = performance.now();
    let moves = 0;
    let found = 0;
    let open = [];
    let lock = false;
    const clock = h('div.center.muted');
    const info = h('div.center.small.muted');
    const tick = setInterval(() => { clock.textContent = fmt.ms(performance.now() - t0); }, 100);
    const tiles = g.cards.map((sym, i) => {
      const t = h('button.mcard', { type: 'button', 'aria-label': 'Karte ' + (i + 1) }, h('span.front', sym), h('span.back'));
      t.addEventListener('pointerdown', (e) => { e.preventDefault(); flip(i, t); });
      return t;
    });
    const flip = (i, t) => {
      if (lock || t.classList.contains('up') || t.classList.contains('done')) return;
      t.classList.add('up');
      open.push([i, t]);
      if (open.length < 2) return;
      moves++;
      const [[a, ta], [b, tb]] = open;
      open = [];
      if (g.cards[a] === g.cards[b]) {
        ta.classList.add('done'); tb.classList.add('done');
        found++;
        info.textContent = `${found} von ${g.cards.length / 2} Paaren`;
        if (found === g.cards.length / 2) finish();
      } else {
        lock = true;
        setTimeout(() => { ta.classList.remove('up'); tb.classList.remove('up'); lock = false; }, 650);
      }
    };
    const finish = () => {
      clearInterval(tick);
      const ms = Math.round(performance.now() - t0);
      setTimeout(() => {
        el.replaceChildren(h('div.card.center', h('p', 'Fertig in ' + fmt.ms(ms) + ' mit ' + (moves - g.cards.length / 2) + ' Fehlversuchen'), h('p.muted', 'Wird ausgewertet …')));
        ctx.act('result', { ms, moves }).finally(() => { running = false; ctx.refresh(); });
      }, 400);
    };
    info.textContent = `0 von ${g.cards.length / 2} Paaren`;
    el.replaceChildren(h('div.card', clock, h('div.memory', tiles), info));
  }

  return { el, update, destroy: () => clearTimeout(timer) };
}
