// Montagsmaler: Ersteller zeichnet (Striche alle 200 ms an den Server), Gegenüber sieht sie per Polling und rät.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

const COLORS = ['#2a2723', '#9E2A2B', '#1F4D3A', '#C9A227', '#2c3e6b', '#ffffff'];
const WIDTHS = [0, 3, 6, 10, 18];

export function create(ctx) {
  const el = h('div');
  let canvas = null;
  let c2d = null;
  let drawn = 0;          // so viele Server-Striche sind schon gezeichnet (Ratender)
  let clearId = -1;
  let termIndex = -1;
  let pending = [];       // noch nicht gesendete Striche (Zeichner)
  let current = null;
  let flushTimer = null;
  let tickTimer = null;
  let color = 0;
  let width = 2;
  let headerKey = '';
  const header = h('div');
  const below = h('div');

  function setupCanvas(isDrawer) {
    canvas = h('canvas.drawpad', { width: 1000, height: 1000 });
    c2d = canvas.getContext('2d');
    c2d.lineCap = 'round'; c2d.lineJoin = 'round';
    paintBg();
    if (isDrawer) {
      const pos = (e) => { const r = canvas.getBoundingClientRect(); return [Math.round((e.clientX - r.left) / r.width * 1000), Math.round((e.clientY - r.top) / r.height * 1000)]; };
      canvas.addEventListener('pointerdown', (e) => { e.preventDefault(); canvas.setPointerCapture(e.pointerId); current = { c: color, w: width, p: pos(e) }; });
      canvas.addEventListener('pointermove', (e) => {
        if (!current) return;
        const [x, y] = pos(e);
        const p = current.p;
        if (Math.abs(p[p.length - 2] - x) + Math.abs(p[p.length - 1] - y) < 4) return;
        drawSeg(current.c, current.w, p[p.length - 2], p[p.length - 1], x, y);
        p.push(x, y);
      });
      const end = () => { if (current && current.p.length >= 4) pending.push(current); current = null; };
      canvas.addEventListener('pointerup', end);
      canvas.addEventListener('pointercancel', end);
      flushTimer = setInterval(flush, 200);
    }
  }

  function paintBg() { c2d.fillStyle = '#fffdf8'; c2d.fillRect(0, 0, 1000, 1000); }
  function drawSeg(ci, w, x1, y1, x2, y2) { c2d.strokeStyle = COLORS[ci]; c2d.lineWidth = WIDTHS[w] * 3; c2d.beginPath(); c2d.moveTo(x1, y1); c2d.lineTo(x2, y2); c2d.stroke(); }
  function drawStroke(s) { for (let k = 2; k < s.p.length; k += 2) drawSeg(s.c, s.w, s.p[k - 2], s.p[k - 1], s.p[k], s.p[k + 1]); }

  async function flush() {
    // laufenden Strich in Stücken mitsenden, damit der andere live zusieht
    if (current && current.p.length >= 4) {
      pending.push({ c: current.c, w: current.w, p: current.p.slice() });
      current.p = current.p.slice(-2);
    }
    if (!pending.length) return;
    const strokes = pending;
    pending = [];
    try { await ctx.act('stroke', { strokes }); } catch { /* Meldung kommt */ }
  }

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    if (!go && !g.done) {
      el.replaceChildren(rules(g.isDrawer ? `Du zeichnest ${g.count} Begriffe, ${g.guesser} rät – je ${g.seconds} Sekunden. Ab 2 erratenen gibt es für beide 2 Punkte.` : `${g.drawer} zeichnet ${g.count} Begriffe, du rätst – je ${g.seconds} Sekunden.`));
      return;
    }
    if (g.done) { stop(); return results(g); }
    if (!canvas || termIndex !== g.index) {
      if (!canvas) setupCanvas(g.isDrawer);
      if (termIndex !== g.index) { termIndex = g.index; drawn = 0; paintBg(); pending = []; current = null; }
      el.replaceChildren(header, canvas, below);
    }
    if (g.clearId !== clearId) { clearId = g.clearId; drawn = 0; paintBg(); }
    // Server-Striche nachzeichnen (beim Zeichner liegen sie schon da, doppelt schadet nicht – wichtig nach Neuladen)
    for (; drawn < g.strokes.length; drawn++) drawStroke(g.strokes[drawn]);
    const key = JSON.stringify([g.index, g.guesses, g.isDrawer, g.results.length]);
    if (key !== headerKey) { headerKey = key; renderControls(g); }
    clearInterval(tickTimer);
    const timer = header.querySelector('.timerbar i');
    if (timer && g.termStart) {
      tickTimer = setInterval(() => {
        const left = 1 - (ctx.serverNow() - g.termStart) / (g.seconds * 1000);
        timer.style.width = Math.max(0, left * 100) + '%';
      }, 250);
    }
  }

  function renderControls(g) {
    header.replaceChildren(
      h('div.row.between', h('span.pill', `Begriff ${g.index + 1} / ${g.count}`), h('span.pill.green', g.results.filter((r) => r.guessed).length + ' erraten')),
      g.isDrawer ? h('div.qtext', 'Zeichne: ', h('b', g.term)) : h('div.slots', Array.from({ length: g.letters }, () => h('span'))),
      h('div.timerbar', h('i', { style: { width: '100%' } })));
    const guesses = g.guesses.length ? h('div.answers', g.guesses.slice(-4).map((x) => h('div.a.' + (x.correct ? 'ok' : 'no'), icon(x.correct ? 'check' : 'x'), x.given))) : null;
    if (g.isDrawer) {
      const palette = h('div.palette', COLORS.map((col, i) => h('button' + (i === color ? '.on' : ''), { type: 'button', style: { background: col }, 'aria-label': 'Farbe', onclick: (e) => { color = i; palette.querySelectorAll('button').forEach((b) => b.classList.remove('on')); e.currentTarget.classList.add('on'); } })),
        h('button.wbtn', { type: 'button', onclick: (e) => { width = width % 4 + 1; e.currentTarget.textContent = '●'.repeat(width); } }, '●'.repeat(width)));
      below.replaceChildren(palette,
        h('div.btn-row', { style: { marginTop: '8px' } },
          h('button.btn.soft', { onclick: () => { paintBg(); pending = []; ctx.act('clear').catch(() => {}); } }, icon('eraser'), 'Löschen'),
          h('button.btn.ghost', { onclick: () => ctx.act('skip').catch(() => {}) }, icon('skip-forward'), 'Nächster')), guesses);
    } else {
      const input = h('input', { placeholder: 'Was wird gezeichnet?', autocomplete: 'off', enterkeyhint: 'send' });
      below.replaceChildren(h('form', { style: { marginTop: '10px' }, onsubmit: async (e) => { e.preventDefault(); const v = input.value; input.value = ''; if (v.trim()) await ctx.act('guess', { answer: v }).catch(() => {}); input.focus(); } },
        h('div.row', input, h('button.btn.red', { type: 'submit' }, icon('send')))), guesses,
        h('button.linkbtn.small', { onclick: () => ctx.act('skip').catch(() => {}) }, 'Überspringen'));
    }
  }

  function results(g) {
    const hits = g.results.filter((r) => r.guessed).length;
    el.replaceChildren(h('div.feedback.' + (hits >= 2 ? 'ok' : 'no'), hits >= 2 ? `${hits} von ${g.count} erraten! 🎨` : `${hits} von ${g.count} erraten`),
      h('div.answers', g.results.map((r) => h('div.a.' + (r.guessed ? 'ok' : 'no'), icon(r.guessed ? 'check' : 'x'), r.term + (r.guessed ? ' · ' + Math.round(r.ms / 1000) + ' s' : '')))));
  }

  function stop() { clearInterval(flushTimer); clearInterval(tickTimer); }
  return { el, update, destroy: stop };
}
