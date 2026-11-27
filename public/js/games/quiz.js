// Speed-Quiz und Emoji-Rätsel: Spielleiter sieht alles live, der Empfänger antwortet gegen die Uhr.
import { h, icon, photoUrl } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let shownIndex = -1;
  let qStart = 0;
  let barTimer = null;
  let sending = false;
  let feedback = null;   // { correct, solution, until }

  const qView = (q) => q.emoji !== undefined
    ? [h('div.emoji', q.emoji), q.hint ? h('p.center.muted', q.hint) : null]
    : [q.photo ? h('div.photo', h('img', { src: photoUrl(q.photo), alt: '' })) : null, h('div.qtext', q.text)];
  const label = (n) => ({ emoji: 'Emoji-Rätsel', memories: 'Erinnerungen' })[n] || 'Fragen';

  function update(view) {
    const g = view.game;
    if (g.isLeader) return leader(view, g);
    if (g.done) { clearInterval(barTimer); return summary(g, 'Deine Antworten'); }
    if (!started(ctx, view)) {
      el.replaceChildren(rules(`${g.count} ${label(view.door.type)} von ${g.leader}, je ${g.limit} Sekunden. Tippfehler und Groß-/Kleinschreibung sind egal.`));
      return;
    }
    if (sending || (feedback && Date.now() < feedback.until)) return;
    if (!g.current || g.index === shownIndex) return;
    shownIndex = g.index;
    qStart = performance.now();
    const input = h('input', { autocomplete: 'off', autocapitalize: 'off', enterkeyhint: 'send', placeholder: 'Deine Antwort' });
    const bar = h('i', { style: { width: '100%' } });
    const send = async () => {
      if (sending) return;
      sending = true;
      clearInterval(barTimer);
      const ms = Math.round(performance.now() - qStart);
      try {
        const v = await ctx.act('answer', { index: g.index, answer: input.value, ms });
        const last = v.game.answers[g.index];
        if (last) {
          feedback = { until: Date.now() + 1600 };
          el.replaceChildren(h('div.card.center',
            h('div.feedback.' + (last.correct ? 'ok' : 'no'), last.correct ? 'Richtig! ✓' : (last.timeout ? 'Zeit um' : 'Leider nicht')),
            !last.correct ? h('p', 'Richtig wäre: ', h('b', last.solution.split(/[;|]/)[0])) : null));
          setTimeout(() => { feedback = null; sending = false; update(ctx.view); }, 1600);
        } else sending = false;
      } catch { sending = false; }
    };
    el.replaceChildren(h('div.card',
      h('div.row.between', h('span.pill', `${g.index + 1} / ${g.count}`), h('span.pill.green', g.correct + ' richtig')),
      h('div.timerbar', bar), ...qView(g.current),
      h('form', { onsubmit: (e) => { e.preventDefault(); send(); } }, input, h('div.spacer'), h('button.btn.red.block', { type: 'submit' }, icon('send'), 'Antworten'))));
    input.focus();
    clearInterval(barTimer);
    barTimer = setInterval(() => {
      const left = 1 - (performance.now() - qStart) / (g.limit * 1000);
      bar.style.width = Math.max(0, left * 100) + '%';
      if (left <= 0) send();
    }, 100);
  }

  let leaderKey = '';
  function leader(view, g) {
    const key = JSON.stringify([g.answers, g.index, g.done, started(ctx, view), view.room?.state]);
    if (key === leaderKey) return;
    leaderKey = key;
    const head = g.done ? null : started(ctx, view) || view.room?.state === 'running'
      ? h('p.center', h('b', g.player), ' ist bei Frage ', h('b', Math.min(g.index + 1, g.count)), ' von ' + g.count)
      : rules('Du bist Spielleiter: Du siehst Fragen und Lösungen, ' + g.player + ' antwortet. Lies gern vor oder kommentiere im Call.');
    el.replaceChildren(head || h('div'), h('div.answers', g.all.map((q, i) => {
      const a = g.answers[i];
      return h('div.a' + (a ? (a.correct ? '.ok' : '.no') : '') + (i === g.index && !g.done ? '.current' : ''),
        a ? icon(a.correct ? 'check' : 'x') : h('span.pill', String(i + 1)),
        h('div.grow', q.emoji !== undefined ? h('div', { style: { fontSize: '1.5rem' } }, q.emoji) : h('div', q.text),
          q.photo ? h('img', { src: photoUrl(q.photo), alt: '', style: { maxHeight: '90px', borderRadius: '8px', margin: '4px 0' } }) : null,
          h('div.small.muted', 'Lösung: ', q.solution),
          a ? h('div.small', g.player + ': ', h('b', a.given || '—'), a.timeout ? ' (Zeit um)' : '', a.override ? ' · umgewertet' : '') : null,
          a ? h('button.linkbtn.small', { style: { padding: '2px 0' }, onclick: () => ctx.act('override', { index: i }).catch(() => {}) }, a.correct ? 'Zählt doch nicht' : 'Zählt doch!') : null));
    })), g.done ? h('p.center', h('b', `${g.correct} von ${g.count} richtig`)) : null);
  }

  function summary(g, title) {
    el.replaceChildren(h('div.card', h('h3', title), h('p.center', h('b', `${g.correct} von ${g.count} richtig`)),
      h('div.answers', g.answers.map((a) => h('div.a.' + (a.correct ? 'ok' : 'no'), icon(a.correct ? 'check' : 'x'),
        h('div.grow', a.question.emoji !== undefined ? h('div', a.question.emoji) : h('div', a.question.text),
          a.question.photo ? h('img', { src: photoUrl(a.question.photo), alt: '', style: { maxHeight: '90px', borderRadius: '8px', margin: '4px 0' } }) : null,
          h('div.small', 'Du: ', h('b', a.given || '—'), a.correct ? '' : ' · richtig: ' + a.solution.split(/[;|]/)[0])))))));
  }

  return { el, update, destroy: () => clearInterval(barTimer) };
}
