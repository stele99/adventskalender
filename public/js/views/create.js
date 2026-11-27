import { h, icon, topbar, errorToast } from '../ui.js';
import { api } from '../api.js';
import { S, loadMe } from '../app.js';

const WEEKEND = [6, 13, 20];
const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

export function render() {
  const year = new Date().getMonth() === 11 && new Date().getDate() >= 25 ? new Date().getFullYear() + 1 : new Date().getFullYear();
  const wd = (d) => WEEKDAYS[new Date(year, 11, d).getDay()];
  const title = h('input', { name: 'title', required: true, maxlength: 80, value: S.me.user.firstName + ' & … – Advent ' + year });
  const word = h('input', { name: 'final_word', maxlength: 23, placeholder: 'z. B. SCHNEEFLOCKE', autocapitalize: 'characters', oninput: () => { word.value = word.value.toUpperCase().replace(/[^\p{L}\p{N}]/gu, ''); count.textContent = word.value.length + '/23'; } });
  const count = h('span.counter', '0/23');
  const day = h('select', { name: 'appreciation_day' },
    h('option', { value: 'surprise' }, 'Überraschung (App lost 8.–20.12. aus, verrät es keinem)'),
    Array.from({ length: 22 }, (_, i) => i + 2).map((d) => h('option', { value: d, selected: d === 13 }, `${wd(d)}, ${d}. Dezember${WEEKEND.includes(d) ? ' – Wochenende ★' : ''}`)));
  const open = h('input', { type: 'time', name: 'open_time', value: '06:00', required: true });
  const btn = h('button.btn.red.block', { type: 'submit' }, icon('sparkles'), 'Kalender anlegen');

  const form = h('form', {
    onsubmit: async (e) => {
      e.preventDefault();
      btn.disabled = true;
      const fd = new FormData(form);
      try {
        const res = await api.post('/calendars', Object.fromEntries(fd.entries()));
        await loadMe();
        location.hash = '#/c/' + res.id + '/invite';
      } catch (err) { errorToast(err); btn.disabled = false; }
    },
  },
  h('label.field', h('span', 'Titel'), title),
  h('div.field', h('span.label', h('b', 'Verteilung der Türchen')), h('div.spacer'),
    h('div.choice',
      h('label', h('input', { type: 'radio', name: 'distribution', value: 'alternating', checked: true }),
        h('div', h('b', 'Abwechselnd'), h('div.small.muted', 'Ungerade Tage befüllst du, gerade dein Gegenüber. Jeder bereitet 11–12 Türchen vor.'))),
      h('label', h('input', { type: 'radio', name: 'distribution', value: 'both' }),
        h('div', h('b', 'Jeder für jeden'), h('div.small.muted', 'Jeden Tag öffnet jeder ein Türchen vom anderen. Doppelt so viele Inhalte.'))))),
  h('div.spacer'),
  h('label.field', h('span', '„Was ich an dir schätze“ am'), day, h('small', 'Empfehlung: ein Wochenende, dann ist mehr Zeit fürs Frühstück.')),
  h('label.field', h('span', 'Lösungswort fürs Finale ', count), word, h('small', 'Bis zu 23 Buchstaben. Jedes gelöste Türchen deckt einen Buchstaben auf. Leer lassen geht auch.')),
  h('label.field', h('span', 'Türchen öffnen um'), open, h('small', 'Gilt für alle Türchen (Europe/Berlin). Später änderbar.')),
  h('input', { type: 'hidden', name: 'autofill', value: '0' }),
  h('label.field', h('input', { type: 'checkbox', name: 'autofill', value: '1', checked: true, style: { width: 'auto', minHeight: 0, marginRight: '8px' } }),
    'Leere Türchen am Vorabend um 22 Uhr mit einem Live-Duell auffüllen'),
  btn);
  return h('div', topbar('Neuer Kalender', '#/'), h('div.card', form));
}
