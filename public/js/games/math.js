// Kopfrechnen-Sprint mit eigener Zifferntastatur (die Handy-Tastatur verdeckt sonst die Aufgabe).
import { h, icon, fmt } from '../ui.js';
import { atServerTime, timeResults, rules } from './common.js';

const solve = (t) => ({ '+': t.a + t.b, '−': t.a - t.b, '×': t.a * t.b, ':': Math.floor(t.a / t.b) })[t.op];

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
      el.replaceChildren(timeResults(ctx, g.results.map((x) => ({ ...x, name: x.name + (x.wrong ? ` (${x.wrong} falsch)` : '') })), r.players));
      return;
    }
    if (running) return;
    if (r.myStart && scheduledFor !== r.myStart) {
      scheduledFor = r.myStart;
      clearTimeout(timer);
      timer = atServerTime(ctx, r.myStart, () => play(g));
    }
    el.replaceChildren(rules(`${g.tasks.length} Aufgaben, so schnell du kannst. Jede falsche Antwort kostet ${g.penaltyMs / 1000} Sekunden.`));
  }

  function play(g) {
    running = true;
    const answers = [];
    let i = 0;
    let entry = '';
    const t0 = performance.now();
    const clock = h('div.center.muted');
    const task = h('div.task');
    const display = h('div.entry-display');
    const progress = h('div.progress', h('i', { style: { width: '0%' } }));
    const tick = setInterval(() => { clock.textContent = fmt.ms(performance.now() - t0); }, 100);
    const draw = () => {
      const t = g.tasks[i];
      task.textContent = `${t.a} ${t.op} ${t.b}`;
      display.textContent = entry || ' ';
      progress.firstChild.style.width = (100 * i / g.tasks.length) + '%';
    };
    const submit = () => {
      if (entry === '' || entry === '-') return;
      const v = parseInt(entry, 10);
      answers.push(v);
      if (v !== solve(g.tasks[i])) { display.classList.remove('shake'); void display.offsetWidth; display.classList.add('shake'); }
      entry = '';
      i++;
      if (i >= g.tasks.length) {
        clearInterval(tick);
        const ms = Math.round(performance.now() - t0);
        el.replaceChildren(h('div.card.center', h('p', 'Fertig in ' + fmt.ms(ms)), h('p.muted', 'Wird ausgewertet …')));
        ctx.act('result', { answers, ms }).finally(() => { running = false; ctx.refresh(); });
        return;
      }
      draw();
    };
    const key = (k) => h('button', { type: 'button', onpointerdown: (e) => { e.preventDefault(); press(k); } }, k === 'del' ? icon('undo-2') : k === 'ok' ? icon('check') : k);
    const press = (k) => {
      if (k === 'del') entry = entry.slice(0, -1);
      else if (k === 'ok') return submit();
      else if (entry.length < 5) entry += k;
      draw();
    };
    const pad = h('div.keypad', ['7', '8', '9', '4', '5', '6', '1', '2', '3', 'del', '0', 'ok'].map((k) => { const b = key(k); if (k === 'ok') b.classList.add('ok'); return b; }));
    const onKey = (e) => { if (/^\d$/.test(e.key)) press(e.key); else if (e.key === 'Backspace') press('del'); else if (e.key === 'Enter') press('ok'); };
    document.addEventListener('keydown', onKey);
    el.replaceChildren(h('div.card', progress, task, display, clock), pad);
    draw();
    const stopKeys = () => document.removeEventListener('keydown', onKey);
    setTimeout(function check() { if (!running) stopKeys(); else setTimeout(check, 500); }, 500);
  }

  return { el, update, destroy: () => clearTimeout(timer) };
}
