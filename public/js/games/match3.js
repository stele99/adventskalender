// Plätzchen-Tausch: Drei-in-einer-Reihe mit Weihnachtsplätzchen. 60 Sekunden, gleiches Startfeld für beide (Seed).
import { h, fmt } from '../ui.js';
import { atServerTime, rules } from './common.js';

const N = 7;
const SYMBOLS = ['🍪', '🎄', '⭐', '🔔', '🎁', '❄️'];

function rngFrom(hex) {
  let a = parseInt(hex.slice(0, 8), 16) >>> 0;
  return () => { a = (a + 0x6D2B79F5) >>> 0; let t = a; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
}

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
      const sorted = [...g.results].sort((a, b) => b.score - a.score);
      const missing = r.players.filter((p) => !g.results.some((x) => x.uid === p));
      const winner = sorted.length === r.players.length && sorted.length > 1
        ? (sorted[0].score === sorted[1].score ? 'Unentschieden!' : sorted[0].uid === ctx.me ? 'Du gewinnst! 🎉' : sorted[0].name + ' gewinnt') : null;
      el.replaceChildren(h('div.card.result', winner ? h('div.winner', winner) : null,
        h('table.result-table', h('tbody', sorted.map((x) => h('tr', h('td', x.uid === ctx.me ? 'Du' : x.name), h('td.num', h('b', x.score.toLocaleString('de-DE') + ' Punkte')))))),
        missing.length ? h('p.small.muted', missing.map(ctx.name).join(', ') + ' spielt noch – oder später gegen deine Punkte.') : null));
      return;
    }
    if (running) return;
    if (r.myStart && scheduledFor !== r.myStart) {
      scheduledFor = r.myStart;
      clearTimeout(timer);
      timer = atServerTime(ctx, r.myStart, () => play(g));
    }
    el.replaceChildren(rules(`Tausche zwei benachbarte Plätzchen (tippen oder wischen), sodass drei oder mehr gleiche in einer Reihe liegen. Kettenreaktionen zählen doppelt. ${g.seconds} Sekunden!`));
  }

  function play(g) {
    running = true;
    const rand = rngFrom(g.seed);
    const pick = () => Math.floor(rand() * SYMBOLS.length);
    const board = [];
    for (let i = 0; i < N * N; i++) {
      let v;
      do { v = pick(); } while ((i % N >= 2 && board[i - 1] === v && board[i - 2] === v) || (i >= 2 * N && board[i - N] === v && board[i - 2 * N] === v));
      board.push(v);
    }
    let score = 0;
    let moves = 0;
    let busy = false;
    let selected = -1;
    let ended = false;
    const t0 = performance.now();
    const scoreEl = h('b', '0');
    const clock = h('span.muted');
    const bar = h('i', { style: { width: '100%' } });
    const grid = h('div.m3');
    const cells = Array.from({ length: N * N }, (_, i) => {
      const c = h('div.m3c', { dataset: { i } });
      grid.appendChild(c);
      return c;
    });
    const draw = (pop = []) => {
      cells.forEach((c, i) => {
        c.textContent = board[i] < 0 ? '' : SYMBOLS[board[i]];
        c.classList.toggle('sel', i === selected);
        c.classList.toggle('pop', pop.includes(i));
      });
      scoreEl.textContent = score.toLocaleString('de-DE');
    };
    const matches = () => {
      const hit = new Set();
      for (let r = 0; r < N; r++) for (let c = 0; c < N - 2; c++) {
        const v = board[r * N + c];
        if (v >= 0 && v === board[r * N + c + 1] && v === board[r * N + c + 2]) [0, 1, 2].forEach((k) => hit.add(r * N + c + k));
      }
      for (let c = 0; c < N; c++) for (let r = 0; r < N - 2; r++) {
        const v = board[r * N + c];
        if (v >= 0 && v === board[(r + 1) * N + c] && v === board[(r + 2) * N + c]) [0, 1, 2].forEach((k) => hit.add((r + k) * N + c));
      }
      return [...hit];
    };
    const hasMove = () => {
      for (let i = 0; i < N * N; i++) for (const j of [i + 1, i + N]) {
        if (j >= N * N || (j === i + 1 && j % N === 0)) continue;
        [board[i], board[j]] = [board[j], board[i]];
        const ok = matches().length > 0;
        [board[i], board[j]] = [board[j], board[i]];
        if (ok) return true;
      }
      return false;
    };
    const wait = (ms) => new Promise((res) => setTimeout(res, ms));
    const resolve = async () => {
      let chain = 1;
      for (;;) {
        const hit = matches();
        if (!hit.length) break;
        score += hit.length * 10 * chain + (hit.length > 3 ? (hit.length - 3) * 20 : 0);
        draw(hit);
        await wait(220);
        hit.forEach((i) => { board[i] = -1; });
        for (let c = 0; c < N; c++) {   // Schwerkraft und Nachschub von oben
          const col = [];
          for (let r = N - 1; r >= 0; r--) if (board[r * N + c] >= 0) col.push(board[r * N + c]);
          for (let r = N - 1, k = 0; r >= 0; r--, k++) board[r * N + c] = k < col.length ? col[k] : pick();
        }
        draw();
        await wait(160);
        chain++;
      }
      if (!hasMove()) { for (let i = 0; i < board.length; i++) board[i] = pick(); await resolve(); }
    };
    const swap = async (a, b) => {
      if (busy || ended) return;
      const adj = (Math.abs(a - b) === 1 && Math.floor(a / N) === Math.floor(b / N)) || Math.abs(a - b) === N;
      if (!adj) return;
      busy = true;
      selected = -1;
      [board[a], board[b]] = [board[b], board[a]];
      draw();
      if (matches().length) { moves++; await resolve(); }
      else { await wait(180); [board[a], board[b]] = [board[b], board[a]]; cells[a].classList.add('shake'); setTimeout(() => cells[a].classList.remove('shake'), 350); draw(); }
      busy = false;
    };
    let down = null;
    grid.addEventListener('pointerdown', (e) => {
      const c = e.target.closest('.m3c');
      if (!c) return;
      e.preventDefault();
      down = { i: Number(c.dataset.i), x: e.clientX, y: e.clientY };
    });
    grid.addEventListener('pointerup', (e) => {
      if (!down) return;
      const dx = e.clientX - down.x, dy = e.clientY - down.y;
      const i = down.i;
      down = null;
      if (Math.max(Math.abs(dx), Math.abs(dy)) > 18) {
        const j = Math.abs(dx) > Math.abs(dy) ? (dx > 0 && i % N < N - 1 ? i + 1 : dx < 0 && i % N > 0 ? i - 1 : -1) : (dy > 0 && i < N * (N - 1) ? i + N : dy < 0 && i >= N ? i - N : -1);
        if (j >= 0) swap(i, j);
        return;
      }
      if (selected < 0) { selected = i; draw(); } else if (selected === i) { selected = -1; draw(); } else swap(selected, i);
    });
    const tick = setInterval(() => {
      const left = g.seconds * 1000 - (performance.now() - t0);
      bar.style.width = Math.max(0, left / (g.seconds * 10)) + '%';
      clock.textContent = fmt.ms(Math.max(0, left));
      if (left <= 0 && !ended) {
        ended = true;
        clearInterval(tick);
        const finish = async () => {
          while (busy) await wait(50);   // laufende Kette noch zählen
          el.replaceChildren(h('div.card.center', h('p', 'Zeit um! ', h('b', score.toLocaleString('de-DE') + ' Punkte')), h('p.muted', 'Wird ausgewertet …')));
          ctx.act('result', { score, moves }).finally(() => { running = false; ctx.refresh(); });
        };
        finish();
      }
    }, 100);
    el.replaceChildren(h('div.card', h('div.row.between', h('span', 'Punkte: ', scoreEl), clock), h('div.timerbar', bar), grid));
    draw();
  }

  return { el, update, destroy: () => clearTimeout(timer) };
}
