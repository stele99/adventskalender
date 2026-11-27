// Wer kennt wen besser: eigene Antwort + Tipp für den anderen, danach die Tipps über sich bewerten.
import { h, icon } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let phaseShown = '';
  const draft = { own: [], guess: [], marks: [] };

  function update(view) {
    const g = view.game;
    if (!started(ctx, view) && g.phase !== 'done') {
      el.replaceChildren(rules(`${g.questions.length} Fragen: Schreib deine eigene Antwort und tippe, was ${g.other} antwortet. Danach bewertet jeder die Tipps über sich. Mehr Treffer gewinnt.`));
      phaseShown = '';
      return;
    }
    if (g.phase === phaseShown) return;
    phaseShown = g.phase;
    if (g.phase === 'answer') return answerForm(g);
    if (g.phase === 'waitAnswers') return el.replaceChildren(h('div.card.center', h('p', h('span.waiting-dots', 'Warte auf die Antworten von ' + g.other))));
    if (g.phase === 'judge') return judgeForm(g);
    if (g.phase === 'waitJudge') return el.replaceChildren(h('div.card.center', h('p', h('span.waiting-dots', g.other + ' bewertet deine Tipps'))));
    return results(g);
  }

  function answerForm(g) {
    const form = h('form', { onsubmit: async (e) => {
      e.preventDefault();
      try { await ctx.act('answers', { own: draft.own, guess: draft.guess }); } catch { phaseShown = ''; }
    } }, g.questions.map((q, i) => h('div.card',
      h('b', (i + 1) + '. ' + q),
      h('label.field', { style: { marginTop: '8px' } }, h('span', 'Meine Antwort'), h('input', { required: true, maxlength: 160, value: draft.own[i] || '', oninput: (e) => { draft.own[i] = e.target.value; } })),
      h('label.field', h('span', 'Mein Tipp: Was sagt ' + g.other + '?'), h('input', { required: true, maxlength: 160, value: draft.guess[i] || '', oninput: (e) => { draft.guess[i] = e.target.value; } })))),
    h('button.btn.red.block', { type: 'submit' }, icon('send'), 'Abschicken'));
    el.replaceChildren(form);
  }

  function judgeForm(g) {
    g.aboutMe.forEach((_, i) => { if (draft.marks[i] === undefined) draft.marks[i] = null; });
    const items = g.aboutMe.map((p, i) => {
      const yes = h('button.yes', { type: 'button' }, icon('check'), ' stimmt');
      const no = h('button.no', { type: 'button' }, icon('x'), ' stimmt nicht');
      const set = (v) => { draft.marks[i] = v; yes.classList.toggle('on', v === true); no.classList.toggle('on', v === false); };
      yes.onclick = () => set(true); no.onclick = () => set(false);
      if (draft.marks[i] !== null) set(draft.marks[i]);
      return h('div.q', h('b', (i + 1) + '. ' + g.questions[i]),
        h('div.pair', h('div', h('small', 'Du'), p.own), h('div', h('small', 'Tipp von ' + g.other), p.guess)), h('div.toggle', yes, no));
    });
    el.replaceChildren(h('p', 'Hat ' + g.other + ' richtig getippt? Sei ehrlich – und großzügig bei fast richtig.'), h('div.judge', items), h('div.spacer'),
      h('button.btn.red.block', { onclick: async () => {
        if (draft.marks.some((m) => m === null)) { alert('Bitte jede Antwort bewerten.'); return; }
        try { await ctx.act('judge', { marks: draft.marks }); } catch { phaseShown = ''; }
      } }, icon('check'), 'Bewertung abschicken'));
  }

  function results(g) {
    const win = g.hitsMe === g.hitsOther ? 'Unentschieden!' : g.hitsMe > g.hitsOther ? 'Du kennst ' + g.other + ' besser! 🎉' : g.other + ' kennt dich besser';
    el.replaceChildren(h('div.card.result', h('div.winner', win),
      h('div.points-row', h('div.p', h('b', g.hitsMe), 'Treffer von dir'), h('div.p', h('b', g.hitsOther), 'Treffer von ' + g.other))),
      h('div.judge', g.questions.map((q, i) => h('div.q', h('b', q),
        h('div.pair', h('div', h('small', g.other + ' sagt'), g.aboutOther[i].own), h('div', h('small', 'Dein Tipp ' + (g.aboutOther[i].right ? '✓' : '✗')), g.aboutOther[i].guess)),
        h('div.pair', h('div', h('small', 'Du sagst'), g.aboutMe[i].own), h('div', h('small', 'Tipp von ' + g.other + ' ' + (g.marksMe[i] ? '✓' : '✗')), g.aboutMe[i].guess))))));
  }

  return { el, update };
}
