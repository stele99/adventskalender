// Zoom-Bild: Foto zoomt in 45 s heraus, früher erraten = mehr Punkte. Zeit läuft lokal ab dem Start.
import { h, icon, photoUrl, fmt } from '../ui.js';
import { started, rules } from './common.js';

export function create(ctx) {
  const el = h('div');
  let t0 = null;
  let raf = null;
  let img = null;
  let lastKey = '';

  function update(view) {
    const g = view.game;
    const go = started(ctx, view);
    const key = JSON.stringify([g.attempts.length, g.done, go, g.solvedAt]);
    if (key === lastKey) return;
    lastKey = key;
    if (!go && !g.done && !g.isLeader) {
      el.replaceChildren(rules(`Ein Foto startet ganz nah und zoomt in ${g.seconds} Sekunden heraus. Wer früh errät, bekommt mehr Punkte (bis 15 s: 3, bis 30 s: 2, sonst 1).` + (g.hint ? ' Kategorie: ' + g.hint : '')));
      return;
    }
    if (go && t0 === null && !g.done) t0 = performance.now() - Math.max(0, ctx.serverNow() - view.room.myStart);
    const frame = h('div.zoom', img = h('img', { src: photoUrl(g.photo), alt: '' }));
    const bits = [g.hint ? h('p.center.muted', 'Kategorie: ' + g.hint) : null, frame];
    if (g.attempts.length) bits.push(h('div.answers', g.attempts.map((a) => h('div.a.' + (a.correct ? 'ok' : 'no'), icon(a.correct ? 'check' : 'x'), a.given + ' · ' + fmt.ms(a.ms)))));
    if (g.done) {
      bits.push(h('div.feedback.' + (g.solvedAt !== null ? 'ok' : 'no'), g.solvedAt !== null ? 'Erraten nach ' + fmt.ms(g.solvedAt) : 'Aufgelöst'));
      if (g.solution) bits.push(h('p.center', 'Lösung: ', h('b', g.solution.split(/[;|]/)[0])));
    } else if (g.isLeader) {
      bits.push(h('p.center.small.muted', 'Lösung: ', h('b', g.solution.split(/[;|]/)[0]), ' – ', g.player + ' rät.'));
      if (g.attempts.length && !g.attempts[g.attempts.length - 1].correct) {
        bits.push(h('button.btn.soft.block', { onclick: () => ctx.act('accept').catch(() => {}) }, icon('check'), '„' + g.attempts[g.attempts.length - 1].given + '“ gelten lassen'));
      }
    } else {
      const input = h('input', { placeholder: 'Was ist das?', autocomplete: 'off', enterkeyhint: 'send' });
      bits.push(h('form', { style: { marginTop: '12px' }, onsubmit: async (e) => {
        e.preventDefault();
        if (!input.value.trim()) return;
        await ctx.act('guess', { answer: input.value, ms: Math.round(performance.now() - t0) }).catch(() => {});
      } }, input, h('div.spacer'), h('div.btn-row', h('button.btn.red', { type: 'submit' }, icon('send'), 'Raten'),
        h('button.btn.ghost', { type: 'button', onclick: () => { if (confirm('Aufgeben?')) ctx.act('giveup').catch(() => {}); } }, 'Aufgeben'))));
    }
    el.replaceChildren(...bits);
    animate(g);
  }

  function animate(g) {
    cancelAnimationFrame(raf);
    const step = () => {
      if (!img) return;
      const p = g.done || t0 === null ? 1 : Math.min(1, (performance.now() - t0) / (g.seconds * 1000));
      const scale = g.done || g.isLeader && t0 === null ? 1 : 8 - 7 * p;
      img.style.transform = `scale(${scale})`;
      if (p < 1 && !g.done) raf = requestAnimationFrame(step);
    };
    step();
  }

  return { el, update, destroy: () => cancelAnimationFrame(raf) };
}
