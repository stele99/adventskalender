import { h, icon, topbar, errorToast } from '../ui.js';
import { api } from '../api.js';
import { loadMe } from '../app.js';

const WEEKEND = [6, 13, 20];
const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

/** Anlegen in einem Schritt: drei Entscheidungen, der Rest hat gute Standardwerte. */
export function render() {
  const now = new Date();
  const year = now.getMonth() === 11 && now.getDate() >= 25 ? now.getFullYear() + 1 : now.getFullYear();
  const wd = (d) => WEEKDAYS[new Date(year, 11, d).getDay()];
  const radio = (name, value, title, text, checked = false) => h('label', h('input', { type: 'radio', name, value, checked }),
    h('div', h('b', title), h('div.small.muted', text)));
  const word = h('input', { name: 'final_word', maxlength: 23, value: 'WEIHNACHTSWUNDER', autocapitalize: 'characters',
    oninput: () => { word.value = word.value.toUpperCase().replace(/[^\p{L}\p{N}]/gu, ''); count.textContent = word.value.length + '/23'; } });
  const count = h('span.counter', '16/23');
  const btn = h('button.btn.red.block', { type: 'submit' }, icon('sparkles'), 'Kalender anlegen');

  const form = h('form', {
    onsubmit: async (e) => {
      e.preventDefault();
      btn.disabled = true;
      try {
        const res = await api.post('/calendars', Object.fromEntries(new FormData(form).entries()));
        await loadMe();
        location.hash = '#/c/' + res.id + '/invite';
      } catch (err) { errorToast(err); btn.disabled = false; }
    },
  },
  h('label.field', h('span', 'Titel'), h('input', { name: 'title', required: true, maxlength: 80, value: 'Unser Adventskalender ' + year })),

  h('div.field', h('b', 'Wer befüllt welche Türchen?'), h('div.spacer'),
    h('div.choice',
      radio('distribution', 'alternating', 'Abwechselnd (empfohlen)', 'Ungerade Tage befüllst du, gerade dein Gegenüber.', true),
      radio('distribution', 'both', 'Jeder für jeden', 'Jeden Tag öffnet jeder ein Türchen vom anderen – doppelt so viel Inhalt.'))),
  h('div.spacer'),

  h('div.field', h('b', 'Wie viel soll die App vorbereiten?'), h('div.spacer'),
    h('div.choice',
      radio('prefill', 'half', 'Die Hälfte (empfohlen)', 'Die App füllt per Zufall die Hälfte eurer Türchen mit fertigen Spielen, Rätseln und Aufgaben. Ihr könnt alles bis zur Öffnung ändern.', true),
      radio('prefill', 'all', 'Alles', 'Sofort startklar – ihr tauscht nur noch aus, was ihr selbst gestalten wollt.'),
      radio('prefill', 'none', 'Nichts', 'Ihr befüllt alles selbst.'))),
  h('div.spacer'),

  h('details.more',
    h('summary', 'Weitere Einstellungen'),
    h('label.field', h('span', '„Was ich an dir schätze“ am'),
      h('select', { name: 'appreciation_day' },
        h('option', { value: 'surprise' }, 'Überraschung (die App lost 8.–20.12. aus)'),
        Array.from({ length: 22 }, (_, i) => i + 2).map((d) => h('option', { value: d, selected: d === 13 }, `${wd(d)}, ${d}. Dezember${WEEKEND.includes(d) ? ' – Wochenende ★' : ''}`))),
      h('small', 'An diesem Tag deckt ihr gemeinsam je 3 Dinge auf, die ihr aneinander schätzt.')),
    h('label.field', h('span', 'Lösungswort fürs Finale ', count), word,
      h('small', 'Bis zu 23 Buchstaben. Jedes erledigte Türchen deckt einen auf, am 24.12. wird geraten. Leer = ohne Lösungswort.')),
    h('label.field', h('span', 'Bonus-Duelle'),
      h('select', { name: 'bonus_count' }, h('option', { value: '0' }, 'Keine'), h('option', { value: '6', selected: true }, 'Ein paar (6 Tage)'), h('option', { value: '12' }, 'Viele (12 Tage)')),
      h('small', 'Überraschungs-Duelle zusätzlich an zufälligen Tagen.')),
    h('label.field', h('span', 'Türchen öffnen um'), h('input', { type: 'time', name: 'open_time', value: '06:00', required: true })),
    h('input', { type: 'hidden', name: 'autofill', value: '0' }),
    h('label.field', h('input', { type: 'checkbox', name: 'autofill', value: '1', checked: true, style: { width: 'auto', minHeight: 0, marginRight: '8px' } }),
      'Leer gebliebene Türchen am Vorabend um 22 Uhr mit einem Duell füllen')),
  h('div.spacer'),
  btn,
  h('p.tiny.muted.center', { style: { marginTop: '8px' } }, 'Titel, Uhrzeit, Bonus-Duelle und (bis zum 1.12.) das Lösungswort lassen sich später unter „Mehr“ ändern.'));
  return h('div', topbar('Neuer Kalender', '#/'), h('div.card', form));
}
