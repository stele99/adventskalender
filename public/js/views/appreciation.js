import { h, icon, topbar, toast, errorToast, fmt, photoUrl } from '../ui.js';
import { api } from '../api.js';
import { loadCalendar, uploadPhoto } from '../app.js';

export async function render(id) {
  const [, data] = await Promise.all([loadCalendar(id), api.get('/calendars/' + id + '/appreciation')]);
  const el = h('div', topbar('Was ich an dir schätze', '#/c/' + id));
  if (!data.other) {
    el.appendChild(h('div.card', h('p', 'Sobald dein Gegenüber beigetreten ist, tragt ihr hier verdeckt je 3 Dinge ein.')));
    return el;
  }
  if (data.doorId) {
    el.appendChild(h('a.card.green', { href: '#/d/' + data.doorId, style: { display: 'block', textDecoration: 'none' } },
      h('div.row', icon('sparkles', 'lg'), h('div.grow', h('b', data.done ? 'Die Karten sind aufgedeckt' : 'Heute ist der Tag!'), h('div.small', data.done ? 'Nochmal ansehen' : 'Zusammen aufdecken')), icon('chevron-right'))));
  }
  const items = [1, 2, 3].map((p) => data.items.find((i) => i.position === p) || { position: p, text: '', photo: null });
  const filled = items.filter((i) => i.text.trim()).length;
  el.appendChild(h('div.card.accent',
    h('p', 'Drei Dinge, die du an ', h('b', data.other), ' schätzt. Bleibt bis zum Tag geheim, dann deckt ihr alle 6 gemischt zusammen auf.'),
    h('p.small.muted', data.other + ' hat ' + data.otherCount + ' von 3 eingetragen.' + (data.surprise ? ' Der Tag ist eine Überraschung.' : ' Aufgedeckt wird am ' + data.day + '. Dezember.')),
    h('p.small.muted', data.locked ? 'Seit dem Vorabend um 22 Uhr sind ausgefüllte Einträge fest.' : (data.lockAt ? 'Änderbar bis ' + fmt.when(data.lockAt) + '.' : 'Änderbar bis zum Vorabend um 22 Uhr.'))));
  if (data.done) return el;

  const form = h('form', { onsubmit: async (e) => {
    e.preventDefault();
    try {
      await api.post('/calendars/' + id + '/appreciation', { items });
      toast('Gespeichert – bleibt geheim 🤫');
      await loadCalendar(id);
    } catch (err) { errorToast(err); }
  } });
  items.forEach((item, i) => {
    const fixed = data.locked && item.text.trim() !== '';
    const count = h('span.counter', item.text.length + '/' + data.max);
    const photoBox = h('div.photo-field');
    const drawPhoto = () => {
      const input = h('input', { type: 'file', accept: 'image/*', hidden: true, onchange: async () => {
        if (!input.files[0]) return;
        try { item.photo = await uploadPhoto(id, input.files[0]); drawPhoto(); } catch (e) { errorToast(e); }
      } });
      photoBox.replaceChildren(item.photo ? h('img', { src: photoUrl(item.photo), alt: '' }) : null,
        fixed ? null : h('button.btn.small.soft', { type: 'button', onclick: () => input.click() }, icon('image'), item.photo ? 'Anderes Foto' : 'Foto (optional)'), input,
        item.photo && !fixed ? h('button.linkbtn', { type: 'button', onclick: () => { item.photo = null; drawPhoto(); } }, 'entfernen') : null);
    };
    drawPhoto();
    form.appendChild(h('div.card',
      h('label.field', h('span', (i + 1) + '. Ding ', count),
        h('textarea', { maxlength: data.max, disabled: fixed, value: item.text, placeholder: ['Wie du morgens …', 'Dass du immer …', 'Wie du mich …'][i],
          oninput: (e) => { item.text = e.target.value; count.textContent = item.text.length + '/' + data.max; } })),
      photoBox));
  });
  form.appendChild(h('button.btn.red.block', { type: 'submit' }, icon('check'), filled ? 'Speichern' : 'Eintragen'));
  el.appendChild(form);
  return el;
}
