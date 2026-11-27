// Türchen-Ansicht: zu / offen, Live-Raum mit Anwesenheit, gemeinsamer Countdown, Spielmodul, Ergebnis.
import { h, icon, avatar, bigDoor, fmt, countdownText, errorToast, confetti, confirmSheet, sheet } from '../ui.js';
import { howto } from '../games/howto.js';
import { api } from '../api.js';
import { S, loadCalendar } from '../app.js';

const GAMES = {
  reaction: () => import('../games/reaction.js'),
  math: () => import('../games/math.js'),
  memory: () => import('../games/memory.js'),
  match3: () => import('../games/match3.js'),
  connect4: () => import('../games/connect4.js'),
  zoom: () => import('../games/zoom.js'),
  estimate: () => import('../games/estimate.js'),
  thisorthat: () => import('../games/thisorthat.js'),
  sync: () => import('../games/sync.js'),
  draw: () => import('../games/draw.js'),
  escape: () => import('../games/escape.js'),
  lock: () => import('../games/lock.js'),
  memories: () => import('../games/quiz.js'),
  countdown: () => import('../games/proof.js'),
  hideout: () => import('../games/hideout.js'),
  capsule: () => import('../games/capsule.js'),
  anagram: () => import('../games/anagram.js'),
  quiz: () => import('../games/quiz.js'),
  emoji: () => import('../games/quiz.js'),
  hints: () => import('../games/hints.js'),
  know: () => import('../games/know.js'),
  riddle: () => import('../games/riddle.js'),
  photo: () => import('../games/proof.js'),
  good: () => import('../games/proof.js'),
  voucher: () => import('../games/voucher.js'),
  appreciation: () => import('../games/appreciation.js'),
  finale: () => import('../games/finale.js'),
};

const POLL_MS = 750;

export async function render(doorId) {
  let view = await api.get('/doors/' + doorId);
  if (!S.cal || S.calId !== view.door.calendarId) await loadCalendar(view.door.calendarId).catch(() => null);
  const calId = view.door.calendarId;

  let offset = view.serverMs - Date.now();   // Server-Uhr minus eigene Uhr
  const serverNow = () => Date.now() + offset;

  const el = h('div');
  const head = h('div');
  const roomBox = h('div');
  const gameBox = h('div');
  const resultBox = h('div');
  const overlay = h('div');
  const helpBtn = h('button.iconbtn', { 'aria-label': 'So geht’s', title: 'So geht’s', onclick: () => showHowto(true) }, icon('circle-help', 'lg'));
  el.append(h('div.topbar', h('a.iconbtn', { href: '#/c/' + calId, 'aria-label': 'Zurück' }, icon('chevron-left', 'lg')), h('h1', title(view.door)), helpBtn), head, roomBox, gameBox, resultBox, overlay);
  let introOpen = false;

  let game = null;
  let gameType = null;
  let timer = null;
  let stopped = false;
  let celebrated = view.door.status === 'done';
  let countdownTimer = null;

  const ctx = {
    get view() { return view; },
    me: S.me.user.id,
    doorId: Number(doorId),
    calId,
    serverNow,
    act: async (action, body = {}) => {
      try {
        view = await api.post('/doors/' + doorId + '/act', { action, ...body });
        apply();
        return view;
      } catch (e) { errorToast(e); throw e; }
    },
    refresh: async () => { await poll(true); },
    name: (uid) => (view.room?.members || S.cal?.members || []).find((m) => m.id === uid)?.firstName || (S.cal?.members || []).find((m) => m.id === uid)?.firstName || '?',
  };

  async function poll(force = false) {
    if (stopped) return;
    const t0 = Date.now();
    try {
      const v = await api.get('/doors/' + doorId + (needsPresence() ? '?poll=1' : ''));
      const t1 = Date.now();
      if (v.door.kind === 'practice' && (v.door.type !== view.door.type || (view.door.status === 'done' && v.door.status !== 'done'))) {
        // neue Übung unter derselben Adresse: Ansicht frisch aufbauen
        stopped = true;
        location.reload();
        return;
      }
      // Uhrabgleich mit halber Laufzeit; nur übernehmen, wenn die Messung gut war
      const est = v.serverMs - (t0 + t1) / 2;
      if (t1 - t0 < 600 || force) offset = est;
      view = v;
      apply();
      maybeIntro();
    } catch (e) { /* kurz offline: weiter versuchen */ }
  }

  // im Raum zählt erst, wer die Erklärung gelesen hat – sonst startet der Countdown hinter dem Dialog
  const needsPresence = () => !introOpen && view.door.open && view.room && view.door.status !== 'done';

  const seenKey = () => 'howto:' + doorId + ':' + view.door.type;
  function seen() { try { return localStorage.getItem(seenKey()) === '1'; } catch { return false; } }
  function markSeen() { try { localStorage.setItem(seenKey(), '1'); } catch { /* privat */ } }

  let introTried = false;
  /** Beim ersten Mal, wenn das Türchen offen ist, die Erklärung zeigen (auch wenn es erst während des Wartens aufgeht). */
  function maybeIntro() {
    if (introTried || !view.door.open || !view.game) return false;
    introTried = true;
    return showHowto();
  }

  /** „So geht’s“-Dialog; automatisch einmal pro Türchen, über „?“ jederzeit. */
  function showHowto(manual = false) {
    const info = view.door.open && view.game ? howto(view, ctx.name) : null;
    if (!info || introOpen) return false;
    if (!manual && (seen() || view.door.status === 'done')) return false;
    if (!manual) introOpen = true;
    const live = view.door.mode === 'live' && view.door.status !== 'done';
    sheet([
      h('div.row', { style: { gap: '10px', marginBottom: '6px' } }, view.door.icon ? icon(view.door.icon, 'lg') : null, h('h2', { style: { margin: 0 } }, 'So geht’s: ' + (view.door.label || ''))),
      h('ol.howto', info.steps.map((t) => h('li', t))),
      info.points ? h('p.hint', h('b', 'Punkte'), info.points) : null,
      h('button.btn.red.block', { onclick: (e) => e.target.closest('.sheet-bg').click() }, icon(live && !manual ? 'play' : 'check'), live && !manual ? 'Los geht’s' : 'Verstanden'),
    ], { onClose: () => { markSeen(); if (introOpen) { introOpen = false; poll(true); } } });
    return true;
  }

  function schedule() {
    clearTimeout(timer);
    if (stopped) return;
    const live = view.door.open && view.room && view.door.status !== 'done';
    const waitingAsync = view.door.open && !view.room && view.door.status !== 'done' && view.game && (view.game.pending || view.game.isAuthor);
    // fertiger Übungsraum: weiter beobachten, damit eine neue Übung des anderen hier auftaucht
    const practiceDone = view.door.kind === 'practice' && view.door.status === 'done';
    const ms = live ? POLL_MS : practiceDone ? 2000 : waitingAsync ? 8000 : view.door.open ? 0 : Math.min(60000, Math.max(1000, (view.door.opensAt * 1000 - serverNow()) + 500));
    if (ms > 0) timer = setTimeout(async () => { await poll(); schedule(); }, document.hidden ? Math.max(ms, 3000) : ms);
  }

  function apply() {
    helpBtn.hidden = !(view.door.open && view.game && howto(view, ctx.name));
    renderHead();
    renderRoom();
    renderGame();
    renderResult();
    schedule();
  }

  function renderHead() {
    const d = view.door;
    const bits = [];
    if (!d.open) {
      bits.push(h('div.doorhead', bigDoor(d.day, false),
        d.kind === 'appreciation' && Date.now() / 1000 >= d.opensAt
          ? h('p', 'Wartet, bis ihr beide eure 3 Dinge eingetragen habt.')
          : h('p', h('b', 'Öffnet ' + fmt.full(d.opensAt) + ', ' + fmt.time(d.opensAt) + ' Uhr'), h('br'), h('span.muted', countdownText(d.opensAt - Math.floor(serverNow() / 1000))))));
      if (d.isAuthor && d.kind === 'regular') {
        bits.push(h('div.card.accent', h('p', view.edit?.type ? 'Von dir befüllt. Bis zur Öffnung kannst du es noch ändern.' : 'Dieses Türchen befüllst du für ' + d.recipient + '.'),
          h('a.btn.block', { href: '#/c/' + calId + '/fill/' + d.id }, icon('pencil'), view.edit?.type ? 'Bearbeiten' : 'Jetzt befüllen')));
      } else if (d.kind === 'regular') {
        bits.push(h('p.center.muted', d.status === 'empty' ? 'Noch leer.' : 'Befüllt von ' + d.author + '. Was drin ist, bleibt bis dahin geheim.'));
      } else if (d.kind === 'appreciation') {
        bits.push(h('a.btn.block', { href: '#/c/' + calId + '/appreciation' }, icon('sparkles'), 'Meine 3 Dinge eintragen'));
      }
    } else if (!view.game) {
      bits.push(h('div.doorhead', bigDoor(d.day, true), h('p.muted', 'Dieses Türchen ist leer geblieben.')));
    } else {
      const showArt = !head.dataset.shown;
      bits.push(h('div.doorhead',
        showArt && d.kind !== 'finale' ? bigDoor(d.day, true) : null,
        h('div.row', { style: { justifyContent: 'center', gap: '6px' } }, d.icon ? icon(d.icon) : null, h('b', d.label || ''),
          d.mode ? h('span.pill' + (d.mode === 'live' ? '.red' : '.green'), d.mode === 'live' ? 'live' : 'über den Tag') : null),
        d.author && d.kind === 'regular' ? h('p.small.muted', { style: { marginTop: '4px' } }, d.isAuthor ? 'Von dir für ' + d.recipient : 'Von ' + d.author + ' für dich') : null,
        d.kind === 'practice' ? h('span.pill.gold', 'Übung – ohne Punkte') : null,
        d.deadline && d.status !== 'done' ? h('p.small.muted', 'Frist: ' + fmt.when(d.deadline)) : null,
        d.late ? h('p.small.pill.gold', 'Nachgeholt: Live-Türchen bringen heute keine Punkte mehr') : null));
      head.dataset.shown = '1';
    }
    head.replaceChildren(...bits);
  }

  function renderRoom() {
    const r = view.room;
    const d = view.door;
    if (!r || !d.open || !view.game) { roomBox.replaceChildren(); return; }
    const present = new Set(r.present);
    const me = ctx.me;
    const other = r.members.find((m) => m.id !== me);
    const mePlayer = r.players.includes(me);
    const myStart = r.myStart;
    const shared = d.type === 'appreciation' || d.type === 'finale';
    const bits = [];
    if (r.state !== 'done' && d.status !== 'done') {
      bits.push(h('div.room',
        ...r.members.map((m, i) => [i ? h('span.vs', 'und') : null,
          h('div.who', avatar(m, present.has(m.id) || m.id === me ? 'on' : 'off'), m.id === me ? 'Du' : m.firstName)])));
      if (r.state === 'waiting') {
        if (!other) bits.push(h('p.center.muted', 'Dein Gegenüber ist noch nicht beigetreten.'));
        else if (!present.has(other.id)) bits.push(h('p.center', h('span.waiting-dots', 'Warte auf ' + other.firstName)));
        else bits.push(h('p.center', 'Gleich geht’s los …'));
      } else if (!myStart && !shared) {
        bits.push(h('p.center.muted', mePlayer ? 'Das Spiel läuft schon.' : 'Hier spielt ' + ctx.name(r.players[0]) + ' – du leitest an.'));
      }
      const row = h('div.btn-row');
      if (other && !myStart && (mePlayer || shared) && r.soloAllowed !== false && !(r.state === 'waiting' && present.has(other.id))) {
        row.appendChild(h('button.btn.soft', { onclick: async () => {
          if (r.state === 'waiting' && !(await confirmSheet('Allein spielen?', shared ? 'Ihr seht es dann nicht gleichzeitig.' : (other.firstName + ' spielt es später gegen dein Ergebnis.'), 'Los'))) return;
          ctx.act('solo').catch(() => {});
        } }, icon('play'), r.state === 'waiting' ? 'Allein spielen' : 'Jetzt mitspielen'));
      }
      if (r.state === 'running' && d.type !== 'appreciation') {
        bits.push(h('div.center', h('button.linkbtn.small', { onclick: async () => {
          if (await confirmSheet('Neu starten?', 'Alle Ergebnisse dieses Türchens werden zurückgesetzt.', 'Neu starten', true)) ctx.act('restart').catch(() => {});
        } }, icon('rotate-ccw'), ' Neu starten')));
      }
      if (!other && !myStart && mePlayer && r.state === 'waiting' && r.soloAllowed !== false) {
        row.appendChild(h('button.btn.soft', { onclick: () => ctx.act('solo').catch(() => {}) }, icon('play'), 'Allein spielen'));
      }
      if (row.children.length) bits.push(row);
    }
    roomBox.replaceChildren(...bits);
    // gemeinsamer Countdown nach Server-Startzeit
    const start = myStart || (r.state === 'running' && !mePlayer ? r.startAt : null);
    const left = start ? start - serverNow() : -1;
    if (left > 0 && left < 5000) showCountdown(start); else hideCountdown();
  }

  function showCountdown(start) {
    if (countdownTimer) return;
    const b = h('b');
    overlay.replaceChildren(h('div.countdown', b));
    const tick = () => {
      const left = start - serverNow();
      if (left <= 0) { hideCountdown(); renderGame(); return; }
      b.textContent = String(Math.ceil(left / 1000));
      countdownTimer = setTimeout(tick, Math.min(100, left));
    };
    countdownTimer = -1;
    tick();
  }

  function hideCountdown() {
    if (countdownTimer > 0) clearTimeout(countdownTimer);
    countdownTimer = null;
    overlay.replaceChildren();
  }

  async function renderGame() {
    const d = view.door;
    if (!d.open || !view.game || !d.type) { gameBox.replaceChildren(); return; }
    if (!game || gameType !== d.type) {
      gameType = d.type;
      const mod = await GAMES[d.type]();
      if (stopped) return;
      game = mod.create(ctx);
      gameBox.replaceChildren(game.el);
    }
    game.update(view);
  }

  function renderResult() {
    if (view.door.status !== 'done' || !view.scores) { resultBox.replaceChildren(); return; }
    const scores = view.scores;
    const mine = scores.find((s) => s.uid === ctx.me);
    const best = Math.max(...scores.map((s) => s.points), 0);
    const bits = [];
    if (scores.length && view.door.kind !== 'practice') {
      bits.push(h('div.points-row', scores.map((s) => h('div.p', h('b', '+' + s.points), s.uid === ctx.me ? 'Du' : s.name))));
      const note = scores.find((s) => s.note)?.note;
      if (note) bits.push(h('p.center.small.muted', note === 'nachgeholt' ? 'Nachgeholt – keine Punkte, aber der Buchstabe zählt.' : note));
    }
    if (view.letter) {
      bits.push(h('div.center', h('p.small.muted', `Buchstabe ${view.letter.index + 1} von ${view.letter.length} fürs Lösungswort`), h('div.letterbox', view.letter.letter)));
    }
    resultBox.replaceChildren(...(bits.length ? [h('div.card.result', ...bits)] : []));
    if (!celebrated) {
      celebrated = true;
      if ((mine && mine.points === best && best > 0) || (!scores.length && view.door.kind !== 'practice') || view.door.type === 'finale') confetti();
      if (S.calId) loadCalendar(S.calId).catch(() => {});
    }
  }

  apply();
  if (!maybeIntro()) poll(true);   // ohne Dialog sofort als anwesend melden
  const onVis = () => { if (!document.hidden) poll(true); };
  document.addEventListener('visibilitychange', onVis);

  return {
    el,
    destroy: () => {
      stopped = true;
      clearTimeout(timer);
      hideCountdown();
      document.removeEventListener('visibilitychange', onVis);
      game && game.destroy && game.destroy();
    },
  };
}

function title(d) {
  if (d.kind === 'practice') return 'Übungsraum';
  if (d.kind === 'finale') return 'Finale';
  if (d.kind === 'appreciation') return 'Was ich an dir schätze';
  if (d.bonus) return 'Bonus-Duell · ' + d.day;
  return 'Türchen ' + d.day;
}
