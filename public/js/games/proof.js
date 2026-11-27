// Foto-Challenge und Gutes tun: Nachweis einreichen, Ersteller bestätigt.
import { h, icon, photoUrl, fmt, errorToast, countdownText } from '../ui.js';
import { uploadPhoto } from '../app.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  const draft = { text: '', photo: null };
  let countdownTimer = null;

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.proofs.map((p) => [p.id, p.confirmed, p.rejected]), view.door.status]);
    if (key === lastKey) return;
    lastKey = key;
    const bits = [h('div.card', h('div.riddle', g.task)), g.photo ? h('div.photo', h('img', { src: photoUrl(g.photo), alt: '' })) : null];
    if (g.countdown && view.door.status !== 'done') {
      const clock = h('div.task');
      const tick = () => {
        const left = g.deadline - Math.floor(ctx.serverNow() / 1000);
        clock.textContent = left <= 0 ? 'Zeit um' : [Math.floor(left / 3600), Math.floor(left % 3600 / 60), left % 60].map((n) => String(n).padStart(2, '0')).join(':');
      };
      tick();
      clearInterval(countdownTimer);
      countdownTimer = setInterval(tick, 1000);
      bits.splice(1, 0, h('div.card.center', h('p.small.muted', 'Noch bis ' + fmt.time(g.deadline) + ' Uhr'), clock));
    }
    for (const p of g.proofs) {
      bits.push(h('div.card' + (p.confirmed ? '.accent' : ''),
        h('div.row.between', h('b', p.confirmed ? 'Bestätigt ✓' : p.rejected ? 'Nochmal, bitte' : 'Nachweis'), h('span.small.muted', fmt.when(p.submittedAt) + (p.inTime ? '' : ' · nach der Frist'))),
        p.photo ? h('div.photo', { style: { marginTop: '8px' } }, h('img', { src: photoUrl(p.photo), alt: 'Nachweis' })) : null,
        p.text ? h('p', { style: { marginTop: '8px', whiteSpace: 'pre-wrap' } }, p.text) : null,
        p.kind === 'done' && !p.text ? h('p.muted', 'Erledigt!') : null,
        g.isAuthor && !p.confirmed && !p.rejected ? h('div.btn-row', h('button.btn', { onclick: () => ctx.act('confirm', { proof: p.id }).catch(() => {}) }, icon('check'), 'Bestätigen'),
          h('button.btn.ghost', { onclick: () => ctx.act('reject', { proof: p.id }).catch(() => {}) }, 'Nochmal')) : null));
    }
    if (view.door.status === 'done') {
      bits.push(h('div.feedback.ok', 'Erledigt! 🎉'));
    } else if (g.isAuthor) {
      if (!g.pending) bits.push(h('p.center.muted', 'Noch kein Nachweis von ' + g.doer + '. Frist: ' + fmt.when(g.deadline)));
    } else if (g.pending) {
      bits.push(h('p.center.muted', h('span.waiting-dots', 'Wartet auf Bestätigung von ' + g.author)));
    } else {
      bits.push(form(g));
    }
    el.replaceChildren(...bits);
  }

  function form(g) {
    const box = h('div.card');
    const draw = () => {
      const fileInput = h('input', { type: 'file', accept: 'image/*', capture: 'environment', hidden: true, onchange: async () => {
        const f = fileInput.files[0];
        if (!f) return;
        upBtn.disabled = true; upBtn.textContent = 'Lädt …';
        try { draft.photo = await uploadPhoto(ctx.calId, f); draw(); } catch (e) { errorToast(e); upBtn.disabled = false; upBtn.textContent = 'Foto'; }
      } });
      const upBtn = h('button.btn.soft', { type: 'button', onclick: () => fileInput.click() }, icon('camera'), draft.photo ? 'Anderes Foto' : 'Foto aufnehmen');
      const text = h('textarea', { placeholder: g.kinds.includes('text') ? 'Was hast du gemacht? (optional)' : 'Kommentar (optional)', maxlength: 1000, value: draft.text, oninput: (e) => { draft.text = e.target.value; } });
      const send = (kind) => ctx.act('proof', { kind, text: draft.text, photo: draft.photo }).catch(() => {});
      box.replaceChildren(h('h3', 'Nachweis einreichen'),
        draft.photo ? h('div.photo', h('img', { src: photoUrl(draft.photo), alt: '' })) : null,
        upBtn, fileInput, h('div.spacer'), text, h('div.spacer'),
        h('div.btn-row',
          g.kinds.includes('photo') ? h('button.btn.red', { disabled: !draft.photo, onclick: () => send('photo') }, icon('send'), g.kinds.length === 1 ? 'Foto einreichen' : 'Mit Foto') : null,
          g.kinds.includes('done') ? h('button.btn', { onclick: () => send(draft.text.trim() ? 'text' : 'done') }, icon('check'), 'Erledigt') : null),
        h('p.tiny.muted', { style: { marginTop: '8px' } }, 'Bis ' + fmt.when(g.deadline) + ' eingereicht gibt es 2 Punkte, sobald ' + g.author + ' bestätigt.'));
    };
    draw();
    return box;
  }

  return { el, update, destroy: () => clearInterval(countdownTimer) };
}
