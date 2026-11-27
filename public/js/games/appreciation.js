// „Was ich an dir schätze“: verdeckter Stapel, abwechselnd umdrehen, am Ende Zusammenfassung als Bild.
import { h, icon, photoUrl, toast } from '../ui.js';
import { started } from './common.js';

export function create(ctx) {
  const el = h('div');
  let shown = -1;
  let busy = false;

  function update(view) {
    const g = view.game;
    if (!view.door.open) {
      el.replaceChildren(h('div.card.center', h('p', `Du: ${g.mineCount} von 3 · ${g.other}: ${g.otherCount} von 3`)));
      return;
    }
    if (!started(ctx, view) && !g.done) {
      el.replaceChildren(h('div.card.accent', h('p', '6 Karten, gemischt: je 3 von euch beiden. Ihr dreht abwechselnd um – beide sehen es gleichzeitig.')));
      return;
    }
    if (g.done || g.revealed >= 6) { if (shown !== 99) summary(g); shown = 99; return; }
    if (g.revealed === shown && !busy) { turnLine(g); return; }
    const isNew = shown >= 0 && g.revealed > shown;
    shown = g.revealed;
    drawDeck(g, isNew);
  }

  let turnEl = null;
  function turnLine(g) {
    if (!turnEl) return;
    turnEl.replaceChildren(g.turn === ctx.me ? h('b', 'Du bist dran – tippe auf den Stapel') : h('span.muted', g.turnName + ' ist dran'));
  }

  function drawDeck(g, animateLast) {
    const deck = h('div.deck');
    const remaining = 6 - g.revealed;
    // verdeckter Stapel (höchstens 3 Karten sichtbar versetzt)
    for (let i = Math.min(remaining, 3) - 1; i >= 0; i--) {
      deck.appendChild(h('div.acard', { style: { transform: `translate(${i * 4}px, ${i * 4}px)` } },
        h('div.face.back', icon('sparkles', 'xl'), h('p', { style: { marginTop: '10px', fontFamily: 'var(--font-head)', fontSize: '1.2rem' } }, 'Was ich an dir schätze'), h('p.small', `noch ${remaining} von 6`))));
    }
    // zuletzt aufgedeckte Karte liegt obenauf und dreht sich beim Aufdecken um
    const last = g.cards[g.revealed - 1];
    if (last) {
      const card = h('div.acard' + (animateLast ? '' : '.flipped'), { style: { zIndex: '5' } },
        h('div.face.back', icon('sparkles', 'xl')),
        h('div.face.front',
          h('div.from', last.authorName + ' über ' + (last.author === ctx.me ? last.aboutName : 'dich')),
          last.photo ? h('img', { src: photoUrl(last.photo), alt: '' }) : null,
          h('div.text', last.text)));
      deck.appendChild(card);
      if (animateLast) requestAnimationFrame(() => requestAnimationFrame(() => card.classList.add('flipped')));
    }
    if (remaining > 0) deck.addEventListener('click', flip);
    turnEl = h('p.center');
    el.replaceChildren(deck, turnEl, g.cards.length > 1 ? h('div.acards', g.cards.slice(0, -1).reverse().map(cardBox)) : null);
    turnLine(g);
  }

  async function flip() {
    const g = ctx.view.game;
    if (busy || g.turn !== ctx.me) { if (g.turn !== ctx.me) toast(g.turnName + ' ist dran'); return; }
    busy = true;
    try { await ctx.act('flip', { index: g.revealed }); } catch { /* Meldung kommt vom Server */ }
    busy = false;
  }

  function cardBox(c) {
    return h('div.c', h('div.from', c.authorName + ' über ' + (c.author === ctx.me ? c.aboutName : 'dich')), c.photo ? h('img', { src: photoUrl(c.photo), alt: '', style: { borderRadius: '10px', margin: '6px 0' } }) : null, h('div.text', c.text));
  }

  function summary(g) {
    el.replaceChildren(h('h2.center', 'Alle 6 Karten'), h('div.acards', g.cards.map(cardBox)), h('div.spacer'),
      h('button.btn.gold.block', { onclick: () => saveImage(g.cards) }, icon('download'), 'Als Bild speichern'),
      h('p.tiny.muted.center', { style: { marginTop: '8px' } }, 'Im Finale am 24.12. kommen sie noch einmal.'));
  }

  return { el, update };
}

/** Zeichnet die 6 Karten auf ein Bild (ohne Fotos) und bietet es zum Speichern/Teilen an. */
export async function saveImage(cards) {
  const W = 1080, pad = 60, cardH = 260;
  const cv = document.createElement('canvas');
  cv.width = W; cv.height = 260 + cards.length * (cardH + 30) + 80;
  const c = cv.getContext('2d');
  c.fillStyle = '#FAF5EC'; c.fillRect(0, 0, cv.width, cv.height);
  c.fillStyle = '#9E2A2B'; c.font = '700 64px Fraunces, Georgia, serif'; c.textAlign = 'center';
  c.fillText('Was ich an dir schätze', W / 2, 140);
  c.fillStyle = '#6e675b'; c.font = '500 30px Inter, sans-serif'; c.fillText('861-Adventskalender', W / 2, 195);
  let y = 250;
  for (const card of cards) {
    c.fillStyle = '#fffdf8'; c.strokeStyle = '#C9A227'; c.lineWidth = 4;
    roundRect(c, pad, y, W - 2 * pad, cardH, 28); c.fill(); c.stroke();
    c.textAlign = 'left'; c.fillStyle = '#6e675b'; c.font = '600 26px Inter, sans-serif';
    c.fillText((card.authorName + ' über ' + card.aboutName).toUpperCase(), pad + 36, y + 56);
    c.fillStyle = '#2a2723'; c.font = '500 36px Fraunces, Georgia, serif';
    wrap(c, card.text, pad + 36, y + 110, W - 2 * pad - 72, 46, 3);
    y += cardH + 30;
  }
  const blob = await new Promise((r) => cv.toBlob(r, 'image/png'));
  const file = new File([blob], 'was-ich-an-dir-schaetze.png', { type: 'image/png' });
  if (navigator.canShare && navigator.canShare({ files: [file] })) {
    try { await navigator.share({ files: [file], title: 'Was ich an dir schätze' }); return; } catch { /* abgebrochen */ }
  }
  const a = h('a', { href: URL.createObjectURL(blob), download: file.name });
  document.body.appendChild(a); a.click(); a.remove();
}

function roundRect(c, x, y, w, h, r) {
  c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath();
}

function wrap(c, text, x, y, maxW, lineH, maxLines) {
  const words = String(text).split(/\s+/);
  let line = '', lines = 0;
  for (const w of words) {
    const test = line ? line + ' ' + w : w;
    if (c.measureText(test).width > maxW && line) {
      c.fillText(line, x, y); y += lineH; line = w; lines++;
      if (lines >= maxLines - 1) { line = words.slice(words.indexOf(w)).join(' '); break; }
    } else line = test;
  }
  while (c.measureText(line).width > maxW && line.length > 4) line = line.slice(0, -2) + '…';
  c.fillText(line, x, y);
}
