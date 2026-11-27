// Versteck oder Post: Hinweis lesen, „Gefunden!“ melden, im Notfall das Versteck verraten lassen.
import { h, icon, photoUrl, errorToast, confetti } from '../ui.js';
import { uploadPhoto } from '../app.js';

export function create(ctx) {
  const el = h('div');
  let lastKey = '';
  const draft = { text: '', photo: null };

  function update(view) {
    const g = view.game;
    const key = JSON.stringify([g.found, g.place, g.done]);
    if (key === lastKey) return;
    lastKey = key;
    const bits = [h('div.card', h('span.pill.gold', icon('package'), 'Versteck oder Post'), h('div.riddle', { style: { marginTop: '10px' } }, g.hint)),
      g.photo ? h('div.photo', h('img', { src: photoUrl(g.photo), alt: '' })) : null];
    if (g.place && (g.isAuthor || !g.found)) bits.push(h('div.hint.secret', h('b', g.isAuthor ? 'Versteck (siehst nur du)' : 'Das Versteck'), g.place));
    if (g.found) {
      bits.push(h('div.card.accent', h('b', 'Gefunden! 🎁'), g.found.photo ? h('div.photo', { style: { marginTop: '8px' } }, h('img', { src: photoUrl(g.found.photo), alt: '' })) : null, g.found.text ? h('p', g.found.text) : null));
    } else if (g.isAuthor) {
      bits.push(h('p.center.muted', g.to + ' sucht noch.'));
    } else {
      const fileInput = h('input', { type: 'file', accept: 'image/*', capture: 'environment', hidden: true, onchange: async () => {
        if (!fileInput.files[0]) return;
        try { draft.photo = await uploadPhoto(ctx.calId, fileInput.files[0]); lastKey = ''; update(ctx.view); } catch (e) { errorToast(e); }
      } });
      bits.push(h('div.card', h('h3', 'Gefunden?'),
        draft.photo ? h('div.photo', h('img', { src: photoUrl(draft.photo), alt: '' })) : null,
        h('button.btn.soft', { type: 'button', onclick: () => fileInput.click() }, icon('camera'), draft.photo ? 'Anderes Foto' : 'Foto (optional)'), fileInput, h('div.spacer'),
        h('textarea', { placeholder: 'Ein Satz für ' + g.from + ' (optional)', maxlength: 500, value: draft.text, oninput: (e) => { draft.text = e.target.value; } }), h('div.spacer'),
        h('button.btn.red.block', { onclick: () => ctx.act('found', draft).then(() => confetti()).catch(() => {}) }, icon('gift'), 'Gefunden!'),
        g.hasPlace && !g.place ? h('button.linkbtn.small', { onclick: () => { if (confirm('Wirklich verraten lassen, wo es liegt?')) ctx.act('reveal').catch(() => {}); } }, 'Ich finde es nicht – verrat’s mir') : null));
    }
    el.replaceChildren(...bits);
  }
  return { el, update };
}
