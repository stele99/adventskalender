// Anagramm-Rennen: Buchstaben antippen, richtig erkennt der Browser über eine Prüfsumme, der Server prüft am Ende.
import { h, icon, fmt } from '../ui.js';
import { atServerTime, timeResults, rules } from './common.js';

function fnv(text) {
  let h1 = 0x811c9dc5;
  for (let i = 0; i < text.length; i++) { h1 ^= text.charCodeAt(i); h1 = Math.imul(h1, 0x01000193) >>> 0; }
  return h1.toString(16);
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
      el.replaceChildren(timeResults(ctx, g.results.map((x) => ({ ...x, name: x.name + (x.skipped ? ` (${x.skipped} übersprungen)` : '') })), r.players),
        g.puzzles[0].word ? h('p.center.small.muted', 'Die Wörter: ' + g.puzzles.map((p) => p.word).join(', ')) : null);
      return;
    }
    if (running) return;
    if (r.myStart && scheduledFor !== r.myStart) {
      scheduledFor = r.myStart;
      clearTimeout(timer);
      timer = atServerTime(ctx, r.myStart, () => play(g));
    }
    el.replaceChildren(rules(`${g.puzzles.length} verwürfelte Weihnachtswörter. Tippe die Buchstaben in der richtigen Reihenfolge an. Überspringen kostet ${g.skipMs / 1000} Sekunden.`));
  }

  function play(g) {
    running = true;
    const t0 = performance.now();
    const answers = [];
    let i = 0;
    let picked = [];
    const clock = h('div.center.muted');
    const tick = setInterval(() => { clock.textContent = fmt.ms(performance.now() - t0); }, 100);
    const box = h('div');
    const draw = () => {
      const p = g.puzzles[i];
      const word = picked.map((k) => p.letters[k]).join('');
      const slots = h('div.slots', p.letters.map((_, k) => h('span' + (picked[k] !== undefined ? '.filled' : ''), picked[k] !== undefined ? p.letters[picked[k]] : '')));
      const letters = h('div.letters', p.letters.map((ch, k) => h('button' + (picked.includes(k) ? '.used' : ''), {
        type: 'button', disabled: picked.includes(k),
        onpointerdown: (e) => { e.preventDefault(); if (!picked.includes(k)) { picked.push(k); afterPick(); } },
      }, ch)));
      box.replaceChildren(
        h('div.row.between', h('span.pill', `${i + 1} / ${g.puzzles.length}`), clock),
        slots, letters,
        h('div.btn-row', { style: { marginTop: '14px' } },
          h('button.btn.soft', { type: 'button', onclick: () => { picked.pop(); draw(); } }, icon('undo-2'), 'Zurück'),
          h('button.btn.ghost', { type: 'button', onclick: () => next(null) }, 'Überspringen')));
      return word;
    };
    const afterPick = () => {
      const p = g.puzzles[i];
      const word = draw();
      if (picked.length < p.letters.length) return;
      if (fnv(g.salt + ':' + word) === p.check) { box.querySelector('.slots').classList.add('ok'); setTimeout(() => next(word), 350); return; }
      const slots = box.querySelector('.slots');
      slots.classList.add('shake');
      setTimeout(() => { picked = []; draw(); }, 450);
    };
    const next = (word) => {
      answers.push(word);
      i++;
      picked = [];
      if (i < g.puzzles.length) { draw(); return; }
      clearInterval(tick);
      const ms = Math.round(performance.now() - t0);
      el.replaceChildren(h('div.card.center', h('p', 'Fertig in ' + fmt.ms(ms)), h('p.muted', 'Wird ausgewertet …')));
      ctx.act('result', { answers, ms }).finally(() => { running = false; ctx.refresh(); });
    };
    el.replaceChildren(h('div.card', box));
    draw();
  }

  return { el, update, destroy: () => clearTimeout(timer) };
}
