import { h, icon, topbar, toast, errorToast, confirmSheet } from '../ui.js';
import { api } from '../api.js';
import { S, loadCalendar, loadTypes, loadMe } from '../app.js';
import { enablePush, disablePush, pushSupported, isIos, isStandalone, currentSubscription } from '../push.js';
import { showInstallHint } from '../install.js';
import { logout } from './home.js';

export async function render(id) {
  const [cal, types] = await Promise.all([loadCalendar(id), loadTypes()]);
  const el = h('div', topbar('Mehr', '#/c/' + id));

  // Benachrichtigungen
  const pushBox = h('div.card');
  const drawPush = async () => {
    const sub = await currentSubscription().catch(() => null);
    const on = !!sub && Notification.permission === 'granted';
    pushBox.replaceChildren(h('h3', icon('bell'), ' Benachrichtigungen'),
      isIos() && !isStandalone()
        ? h('p.small', 'Auf dem iPhone kommen Benachrichtigungen nur, wenn die App auf dem Home-Bildschirm liegt: in Safari ', icon('share-2'), ' Teilen → „Zum Home-Bildschirm“. Dann die App von dort öffnen.')
        : !pushSupported() ? h('p.small.muted', 'Dieser Browser kann keine Benachrichtigungen.')
          : h('div.btn-row',
            on ? h('button.btn.ghost', { onclick: async () => { await disablePush(); drawPush(); } }, icon('bell-off'), 'Ausschalten')
              : h('button.btn', { onclick: async () => { try { await enablePush(); toast('Benachrichtigungen an'); drawPush(); } catch (e) { errorToast(e); } } }, icon('bell'), 'Einschalten'),
            on ? h('button.btn.soft', { onclick: async () => { await api.post('/push/test'); toast('Test verschickt'); } }, 'Test') : null),
      h('label.field', { style: { marginTop: '12px' } }, h('input', { type: 'checkbox', checked: cal.me.notifyOnline, style: { width: 'auto', minHeight: 0, marginRight: '8px' },
        onchange: async (e) => { try { await api.post('/calendars/' + id + '/notify', { online: e.target.checked }); toast(e.target.checked ? 'Du erfährst, wenn ' + (cal.members.find((m) => m.id !== cal.me.id)?.firstName || 'dein Gegenüber') + ' online kommt' : 'Aus'); } catch (err) { errorToast(err); } } }),
        'Melden, wenn ' + (cal.members.find((m) => m.id !== cal.me.id)?.firstName || 'mein Gegenüber') + ' online kommt', h('small', '1. bis 24. Dezember, höchstens alle 3 Stunden, nicht nachts.')),
      !isStandalone() ? h('button.btn.soft.block', { style: { marginBottom: '12px' }, onclick: () => showInstallHint() }, icon('smartphone'), 'Als App auf den Home-Bildschirm') : null,
      h('label.field', h('span', 'Erinnerung „Türchen ist offen“ um'),
        h('input', { type: 'time', value: cal.me.notifyTime, onchange: async (e) => { try { await api.post('/calendars/' + id + '/notify', { time: e.target.value }); toast('Gespeichert'); } catch (err) { errorToast(err); } } })));
  };
  await drawPush();
  el.appendChild(pushBox);

  // Zeitreise (nur Testserver mit APP_ENV=dev)
  if (S.me.dev) {
    const berlin = (ts) => {
      const p = Object.fromEntries(new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(ts * 1000)).map((x) => [x.type, x.value]));
      return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
    };
    const travel = async (to) => {
      try { await api.post('/dev/time', { to }); toast(to ? 'Zeitreise nach ' + to.replace('T', ' ') : 'Zurück in der Gegenwart'); setTimeout(() => location.reload(), 500); } catch (e) { errorToast(e); }
    };
    const y = cal.calendar.year;
    const input = h('input', { type: 'datetime-local', value: berlin(cal.now) });
    el.appendChild(h('div.card.accent',
      h('h3', icon('hourglass'), ' Zeitreise (Testserver)'),
      h('p.small.muted', 'Server-Zeit jetzt: ' + berlin(cal.now).replace('T', ' ') + ' Uhr. Gilt für alle auf diesem Testserver. Türchen lassen sich nur vor ihrer Öffnung befüllen – also erst befüllen, dann reisen.'),
      h('div.btn-row', { style: { marginBottom: '10px' } },
        h('button.btn.small.soft', { onclick: () => travel(`${y}-11-30T21:00`) }, '30.11. 21:00'),
        h('button.btn.small.soft', { onclick: () => travel(`${y}-12-01T07:00`) }, '1.12. 7:00'),
        h('button.btn.small.soft', { onclick: () => travel(berlin(cal.now + 86400)) }, '+1 Tag'),
        h('button.btn.small.soft', { onclick: () => travel(`${y}-12-24T07:00`) }, '24.12. 7:00')),
      h('div.row', input, h('button.btn.small', { onclick: () => input.value && travel(input.value) }, 'Los')),
      h('button.linkbtn.small', { onclick: () => travel(null) }, 'Echte Zeit')));
  }

  // Üben
  const live = types.filter((t) => t.available && t.practice);
  el.appendChild(h('div.card',
    h('h3', icon('dumbbell'), ' Übungsraum'),
    h('p.small.muted', 'Live-Türchen ohne Punkte ausprobieren – ideal für einen ersten Test mit zwei Handys. Beide öffnen den Übungsraum, dann startet der Countdown.'),
    h('div.types', live.map((t) => h('button.type', { onclick: async () => {
      try { const r = await api.post('/calendars/' + id + '/practice', { type: t.key }); location.hash = '#/d/' + r.id; } catch (e) { errorToast(e); }
    } }, icon(t.icon), h('b', t.label), h('small', ['quiz', 'emoji', 'hints', 'escape', 'lock'].includes(t.key) ? 'du leitest an' : t.key === 'draw' ? 'du zeichnest' : 'beide spielen')))),
    cal.practice ? h('a.btn.soft.block', { href: '#/d/' + cal.practice.id, style: { marginTop: '10px' } }, icon('play'), 'Zum aktuellen Übungsraum') : null));

  // Einstellungen (nur Ersteller)
  if (cal.calendar.isOwner) {
    const c = cal.calendar;
    const st = { title: c.title, open_time: c.openTime, autofill: c.autofill, final_word: c.finalWord || '', bonus_count: c.bonusCount };
    el.appendChild(h('div.card',
      h('h3', icon('settings'), ' Kalender-Einstellungen'),
      h('label.field', h('span', 'Titel'), h('input', { value: st.title, maxlength: 80, oninput: (e) => { st.title = e.target.value; } })),
      h('label.field', h('span', 'Türchen öffnen um'), h('input', { type: 'time', value: st.open_time, oninput: (e) => { st.open_time = e.target.value; } })),
      h('label.field', h('span', 'Lösungswort'), h('input', { value: st.final_word, maxlength: 23, disabled: cal.today >= 1, oninput: (e) => { e.target.value = e.target.value.toUpperCase().replace(/[^\p{L}\p{N}]/gu, ''); st.final_word = e.target.value; } }),
        h('small', cal.today >= 1 ? 'Ab dem 1. Türchen fest.' : 'Bis zum 1. Türchen änderbar.')),
      h('label.field', h('span', 'Bonus-Duelle'),
        h('select', { onchange: (e) => { st.bonus_count = Number(e.target.value); } },
          [[0, 'Keine'], [6, 'Ein paar (6 Tage)'], [12, 'Viele (12 Tage)']].map(([v, l]) => h('option', { value: v, selected: v === st.bonus_count }, l)),
          ![0, 6, 12].includes(st.bonus_count) ? h('option', { value: st.bonus_count, selected: true }, st.bonus_count + ' Tage') : null),
        h('small', 'Zusätzliche Überraschungs-Duelle an zufälligen Tagen. Änderungen gelten nur für Tage, die noch nicht offen sind.')),
      h('label.field', h('input', { type: 'checkbox', checked: st.autofill, style: { width: 'auto', minHeight: 0, marginRight: '8px' }, onchange: (e) => { st.autofill = e.target.checked; } }), 'Leere Türchen am Vorabend mit einem Duell auffüllen'),
      h('button.btn.block', { onclick: async () => { try { await api.post('/calendars/' + id + '/settings', { ...st, autofill: st.autofill ? 1 : 0 }); toast('Gespeichert'); await loadMe(); } catch (e) { errorToast(e); } } }, icon('check'), 'Speichern'),
      !cal.partnerJoined ? h('a.btn.soft.block', { href: '#/c/' + id + '/invite', style: { marginTop: '10px' } }, icon('send'), 'Einladungslink') : null));
  }

  el.appendChild(h('div.card.flat',
    h('h3', icon('info'), ' So funktioniert’s'),
    h('ul.small', { style: { paddingLeft: '18px', margin: 0 } },
      h('li', 'Türchen öffnen um ' + cal.calendar.openTime + ' Uhr und bleiben offen.'),
      h('li', 'Live-Türchen startet der Server, sobald ihr beide im Türchen seid (3 Sekunden Countdown). Jedes Handy misst die eigene Zeit.'),
      h('li', 'Duell: Sieg 3, zweiter Platz 1, Gleichstand je 2 Punkte. Kooperativ: je 2. Über den Tag: 2, wenn vor der Frist erledigt.'),
      h('li', 'Wer mehr als 10 Punkte hinten liegt, bekommt bei Duellen +1.'),
      h('li', 'Verpasste Live-Türchen kann man nachholen, aber ohne Punkte. Der Buchstabe zählt trotzdem.'),
      h('li', 'Ist dein Gegenüber nicht da: „Allein spielen“ – der andere spielt später gegen dein Ergebnis.'))));

  if (S.me.admin) el.appendChild(h('a.btn.soft.block', { href: '#/admin', style: { marginBottom: '12px' } }, icon('users'), 'Admin-Überblick'));
  const row = h('div.row.between', h('span.small.muted', 'Angemeldet als ' + S.me.user.email), logout());
  el.appendChild(row);

  if (cal.calendar.isOwner) {
    el.appendChild(h('div.spacer'));
    el.appendChild(h('button.btn.danger.block', { onclick: async () => {
      const t = prompt('Zum Löschen den Titel eintippen:\n' + cal.calendar.title);
      if (t === null) return;
      if (!(await confirmSheet('Kalender endgültig löschen?', 'Alle Türchen, Fotos, Punkte und Gutscheine sind dann weg – für euch beide.', 'Löschen', true))) return;
      try { await api.post('/calendars/' + id + '/delete', { confirm: t }); await loadMe(); sessionStorage.setItem('stay-home', '1'); location.hash = '#/'; } catch (e) { errorToast(e); }
    } }, icon('trash-2'), 'Kalender löschen'));
  }
  return el;
}
