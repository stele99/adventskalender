// Reaktions-Duell: Zeit wird lokal mit performance.now() gemessen, nur das Ergebnis geht an den Server.
import { h, fmt } from '../ui.js';
import { atServerTime, timeResults, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let timer = null;
  let scheduledFor = null;
  let running = false;
  let arena = null;
  const timeouts = [];

  function update(view) {
    const g = view.game;
    const r = view.room;
    if (g.mine || view.door.status === 'done') {
      cleanupArena();
      el.replaceChildren(timeResults(ctx, g.results, r.players));
      return;
    }
    if (running) return;
    if (r.myStart && scheduledFor !== r.myStart) {
      scheduledFor = r.myStart;
      clearTimeout(timer);
      timer = atServerTime(ctx, r.myStart, () => play(g));
    }
    if (!r.players.includes(ctx.me)) {
      el.replaceChildren(rules('Hier spielt ' + r.players.map(ctx.name).join(' und ') + '.'));
      return;
    }
    el.replaceChildren(rules(`${g.rounds} Runden: Sobald der Bildschirm grün wird und „Jetzt!“ erscheint, tippst du so schnell du kannst – irgendwo hin. Zu früh getippt kostet ${g.falseStartMs / 1000} Sekunde.`,
      h('p.small.muted', 'Tipp: Handy flach hinlegen, Finger bereithalten.')));
  }

  function play(g) {
    if (running) return;
    running = true;
    const times = [];
    arena = h('div.arena.pause', h('div.big', 'Achtung …'));
    document.body.appendChild(arena);
    let state = 'pause';
    let t0 = 0;
    let round = 0;
    const show = (cls, big, sub) => { arena.className = 'arena ' + cls; arena.replaceChildren(h('div.big', big), sub ? h('div.sub', sub) : null); };
    const later = (fn, ms) => timeouts.push(setTimeout(fn, ms));
    const next = () => {
      if (round >= g.rounds) return finish();
      state = 'wait';
      show('wait', 'Warte …', `Runde ${round + 1} von ${g.rounds}`);
      later(() => { if (state !== 'wait') return; state = 'go'; t0 = performance.now(); show('go', 'Jetzt!'); later(() => { if (state === 'go') record(g.maxMs); }, g.maxMs); }, g.delays[round]);
    };
    const record = (ms) => {
      state = 'pause';
      times.push(ms);
      round++;
      show('pause', ms < 0 ? 'Zu früh!' : fmt.ms(ms), ms < 0 ? '+' + g.falseStartMs / 1000 + ' s Strafe' : null);
      later(next, 1200);
    };
    arena.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      if (state === 'go') record(Math.round(performance.now() - t0));
      else if (state === 'wait') { state = 'pause'; arena.className = 'arena early'; record(-1); }
    });
    later(next, 300);
    function finish() {
      show('pause', 'Fertig!', 'Ergebnis wird übertragen …');
      ctx.act('result', { times }).catch(() => { show('early', 'Senden ging nicht', 'Tippe zum Wiederholen'); arena.onclick = () => ctx.act('result', { times }); }).finally(() => { setTimeout(cleanupArena, 400); });
    }
  }

  function cleanupArena() {
    timeouts.forEach(clearTimeout);
    if (arena) arena.remove();
    arena = null;
  }

  return { el, update, destroy: () => { clearTimeout(timer); cleanupArena(); } };
}
