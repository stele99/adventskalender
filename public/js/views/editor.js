import { h, icon, topbar, toast, errorToast, fmt, photoUrl, confirmSheet } from '../ui.js';
import { api } from '../api.js';
import { loadTypes, uploadPhoto } from '../app.js';

const GROUPS = ['Duell', 'Kooperativ', 'Kennen', 'Tag', 'Überraschung'];

export async function render(calId, doorId) {
  const [types, view] = await Promise.all([loadTypes(), api.get('/doors/' + doorId)]);
  const door = view.door;
  const el = h('div', topbar('Türchen ' + door.day, '#/c/' + calId + '/fill'));
  if (!door.isAuthor || door.open) {
    el.appendChild(h('div.card', h('p', door.open ? 'Das Türchen ist schon offen.' : 'Dieses Türchen befüllt dein Gegenüber.'), h('a.btn.block', { href: '#/d/' + doorId }, 'Ansehen')));
    return el;
  }
  const state = { type: view.edit?.type || null, data: view.edit?.data || {}, deadline: view.edit?.deadline || '22:00' };
  const body = h('div');
  el.appendChild(h('p.small.muted', 'Für ' + door.recipient + ' · öffnet ' + fmt.full(door.opensAt) + ', ' + fmt.time(door.opensAt) + ' Uhr'));
  el.appendChild(body);

  const showPicker = () => {
    body.replaceChildren(
      ...GROUPS.flatMap((g) => {
        const list = types.filter((t) => t.group === g);
        if (!list.length) return [];
        return [h('div.group-title', g + ' · ' + (list[0].mode === 'live' ? 'live zu zweit' : 'über den Tag')),
          h('div.types', list.map((t) => h('button.type' + (t.key === state.type ? '.selected' : ''), {
            disabled: !t.available,
            onclick: () => { if (state.type !== t.key) state.data = {}; state.type = t.key; showForm(); },
          }, icon(t.icon), h('b', t.label), h('small', t.available ? t.input : 'kommt bald'))))];
      }));
  };

  const showForm = () => {
    const t = types.find((x) => x.key === state.type);
    const form = h('form', { onsubmit: (e) => { e.preventDefault(); save(); } });
    form.appendChild(h('div.card.accent',
      h('div.row', icon(t.icon, 'lg'), h('div.grow', h('b', t.label), h('div.small.muted', t.mode === 'live' ? 'Live – ihr öffnet es gemeinsam, am selben Tisch oder per Videocall' : 'Über den Tag, eigene Frist'))),
      h('p.small', { style: { marginTop: '8px' } }, t.about),
      t.ideas?.length ? h('ul.ideas', t.ideas.map((i) => h('li', i))) : null,
      h('div.btn-row', { style: { marginTop: '10px' } },
        h('button.btn.small.ghost', { type: 'button', onclick: showPicker }, 'Anderer Typ'),
        Object.keys(t.sample || {}).length ? h('button.btn.small.soft', { type: 'button', onclick: () => { state.data = structuredClone(t.sample); showForm(); } }, icon('wand-sparkles'), 'Beispiel übernehmen') : null)));
    if (!t.fields.length) form.appendChild(h('p.muted', 'Hier musst du nichts eingeben – die App erzeugt das Spiel selbst.'));
    for (const f of t.fields) form.appendChild(field(f, state.data, calId));
    if (t.deadline) {
      if (t.key === 'countdown' && !view.edit?.deadline && state.deadline === '22:00') state.deadline = '12:00';
      form.appendChild(h('label.field', h('span', t.key === 'countdown' ? 'Bis wann? (Uhrzeit am Öffnungstag)' : 'Frist am Öffnungstag'),
        h('input', { type: 'time', value: state.deadline, oninput: (e) => { state.deadline = e.target.value; } }),
        h('small', 'Bis dahin erledigt gibt es 2 Punkte.')));
    }
    form.appendChild(h('button.btn.red.block', { type: 'submit' }, icon('check'), 'Speichern'));
    if (view.edit?.type) {
      form.appendChild(h('div.spacer'));
      form.appendChild(h('button.btn.danger.block', { type: 'button', onclick: async () => {
        if (!(await confirmSheet('Türchen leeren?', 'Der Inhalt wird gelöscht.', 'Leeren', true))) return;
        try { await api.post('/doors/' + doorId + '/clear'); toast('Geleert'); location.hash = '#/c/' + calId + '/fill'; } catch (e) { errorToast(e); }
      } }, icon('trash-2'), 'Leeren'));
    }
    body.replaceChildren(form);
  };

  const save = async () => {
    try {
      await api.post('/doors/' + doorId + '/fill', { type: state.type, data: state.data, deadline: state.deadline });
      toast('Türchen ' + door.day + ' gespeichert 🎁');
      location.hash = '#/c/' + calId + '/fill';
    } catch (e) { errorToast(e); }
  };

  if (state.type) showForm(); else showPicker();
  return el;
}

/** Ein Formularfeld laut Schema des Typs; schreibt direkt in data. */
function field(f, data, calId) {
  if (f.kind === 'list') {
    if (!Array.isArray(data[f.name])) data[f.name] = [];
    const items = data[f.name];
    while (items.length < (f.min || 1)) items.push({});
    const box = h('div.listfield');
    const draw = () => {
      box.replaceChildren(h('b', f.label), h('p.tiny.muted', `${f.min || 0}–${f.max} Einträge`),
        ...items.map((item, i) => h('div.entry',
          items.length > (f.min || 0) ? h('button.iconbtn.rm', { type: 'button', 'aria-label': 'Entfernen', onclick: () => { items.splice(i, 1); draw(); } }, icon('x')) : null,
          h('p.tiny.muted', (f.itemLabel || 'Eintrag') + ' ' + (i + 1)),
          ...f.fields.map((sub) => field(sub, item, calId)))),
        items.length < f.max ? h('button.btn.small.soft', { type: 'button', onclick: () => { items.push({}); draw(); } }, icon('plus'), (f.itemLabel || 'Eintrag') + ' hinzufügen') : null);
    };
    draw();
    return box;
  }
  if (f.kind === 'photo') {
    const wrap = h('div.photo-field');
    const draw = () => {
      const input = h('input', { type: 'file', accept: 'image/*', hidden: true, onchange: async () => {
        const file = input.files[0];
        if (!file) return;
        btn.disabled = true; btn.textContent = 'Lädt …';
        try { data[f.name] = await uploadPhoto(calId, file); draw(); } catch (e) { errorToast(e); btn.disabled = false; btn.textContent = 'Foto wählen'; }
      } });
      const btn = h('button.btn.small.soft', { type: 'button', onclick: () => input.click() }, icon('camera'), data[f.name] ? 'Anderes Foto' : 'Foto wählen');
      wrap.replaceChildren(data[f.name] ? h('img', { src: photoUrl(data[f.name]), alt: '' }) : null, btn, input,
        data[f.name] ? h('button.linkbtn', { type: 'button', onclick: () => { data[f.name] = null; draw(); } }, 'entfernen') : null);
    };
    draw();
    return h('div.field', { style: { marginBottom: '14px' } }, h('b.small', f.label), h('div', { style: { marginTop: '6px' } }, wrap));
  }
  const attrs = { value: data[f.name] ?? '', maxlength: f.maxlength || 200, placeholder: f.placeholder || '', required: !!f.required, oninput: (e) => { data[f.name] = e.target.value; } };
  const input = f.kind === 'textarea' ? h('textarea', attrs) : h('input', { ...attrs, type: f.kind === 'number' ? 'number' : 'text' });
  return h('label.field', h('span', f.label, f.secret ? h('span.pill.red', { style: { marginLeft: '6px' } }, icon('lock'), 'geheim') : null), input, f.help ? h('small', f.help) : null);
}
