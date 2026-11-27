import { h, icon, topbar, toast, errorToast, fmt } from '../ui.js';
import { api } from '../api.js';
import { loadCalendar } from '../app.js';

export async function render(id) {
  const cal = await loadCalendar(id);
  const out = h('div', topbar('Einladen', '#/c/' + id));
  if (cal.partnerJoined) {
    out.appendChild(h('div.card', h('p', 'Der Kalender ist komplett.'), h('a.btn.block', { href: '#/c/' + id }, 'Zum Kalender')));
    return out;
  }
  if (!cal.calendar.isOwner) {
    out.appendChild(h('div.card', h('p', 'Einladen kann nur, wer den Kalender angelegt hat.')));
    return out;
  }
  const box = h('div');
  const make = async () => {
    try {
      const res = await api.post('/calendars/' + id + '/invite');
      show(res.url, res.expiresAt);
    } catch (e) { errorToast(e); }
  };
  const show = (url, exp) => {
    const text = `Ich hab uns einen Adventskalender gebaut: „${cal.calendar.title}“ 🎄 Melde dich hier an: ${url}`;
    box.replaceChildren(
      h('div.card.accent',
        h('h2', 'Dein Einladungslink'),
        h('p.share-url', url),
        h('p.small.muted', 'Nur einmal einlösbar, gültig bis ' + fmt.when(exp) + '. Ein neuer Link macht diesen ungültig.'),
        h('div.btn-row',
          h('button.btn.red', { onclick: async () => {
            if (navigator.share) { try { await navigator.share({ title: cal.calendar.title, text }); return; } catch { /* abgebrochen */ } }
            location.href = 'https://wa.me/?text=' + encodeURIComponent(text);
          } }, icon('share-2'), 'Teilen'),
          h('button.btn.ghost', { onclick: async () => { try { await navigator.clipboard.writeText(url); toast('Link kopiert'); } catch { toast('Kopieren ging nicht – bitte markieren.'); } } }, icon('copy'), 'Kopieren'))),
      h('div.card.flat', h('p.small.muted', 'Dein Gegenüber meldet sich mit Google an. Wichtig, solange der Google-Client im Testmodus ist: die Adresse dort als Testnutzer eintragen.')));
  };
  box.appendChild(h('div.card',
    h('h2', 'Partner einladen'),
    h('p.muted', cal.invite?.active ? 'Es gibt schon einen gültigen Link. Aus Sicherheitsgründen speichern wir ihn nicht im Klartext – erzeuge einen neuen, um ihn zu teilen.' : 'Erzeuge einen Link und schick ihn per WhatsApp.'),
    h('button.btn.red.block', { onclick: make }, icon('send'), cal.invite?.active ? 'Neuen Link erzeugen' : 'Link erzeugen')));
  out.appendChild(box);
  out.appendChild(h('a.btn.ghost.block', { href: '#/c/' + id + '/fill' }, icon('pencil'), 'Schon mal Türchen befüllen'));
  return out;
}
