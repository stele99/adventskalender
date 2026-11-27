import { h, icon, topbar, photoUrl, errorToast } from '../ui.js';
import { api } from '../api.js';
import { loadCalendar } from '../app.js';

export async function render(id) {
  await loadCalendar(id);
  const el = h('div', topbar('Gutscheine', '#/c/' + id));
  const box = h('div');
  el.appendChild(box);
  const draw = async () => {
    const { vouchers } = await api.get('/calendars/' + id + '/vouchers');
    const mine = vouchers.filter((v) => v.mine);
    const given = vouchers.filter((v) => !v.mine);
    box.replaceChildren(
      mine.length ? h('div.stack', mine.map((v) => card(v, true))) : h('div.empty-state', icon('ticket'), h('p', 'Noch keine Gutscheine. Sie landen hier, sobald du einen auspackst.')),
      given.length ? h('div', h('div.group-title', 'Von dir verschenkt'), h('div.stack', given.map((v) => card(v, false)))) : null);
  };
  const card = (v, mine) => h('div.voucher' + (v.redeemed ? '.redeemed' : ''),
    h('span.pill.gold', 'Türchen ' + v.day),
    v.photo ? h('div.photo', { style: { marginTop: '10px' } }, h('img', { src: photoUrl(v.photo), alt: '' })) : null,
    h('div.t', v.text), h('p.small.muted', mine ? 'von ' + v.from : 'für dein Gegenüber'),
    mine ? h('button.btn.small' + (v.redeemed ? '.ghost' : ''), { onclick: async () => {
      try { await api.post('/doors/' + v.doorId + '/act', { action: 'redeem' }); await loadCalendar(id); draw(); } catch (e) { errorToast(e); }
    } }, icon(v.redeemed ? 'undo-2' : 'check'), v.redeemed ? 'Doch nicht eingelöst' : 'Einlösen') : (v.redeemed ? h('p.small', 'eingelöst') : null));
  await draw();
  return el;
}
