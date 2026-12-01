// DOM-Helfer, Formatierung, Hinweise, Türchen-Grafik, Schnee und Konfetti.

// replaceChildren/append überspringen leere Werte (sonst landet „null“ als Text im DOM)
for (const name of ['replaceChildren', 'append']) {
  const orig = Element.prototype[name];
  Element.prototype[name] = function (...nodes) { return orig.apply(this, nodes.filter((n) => n !== null && n !== undefined && n !== false)); };
}

/** h('div.card#id', {onclick, class, style}, ...children) */
export function h(spec, props, ...children) {
  if (props === null || typeof props !== 'object' || props instanceof Node || Array.isArray(props)) {
    children.unshift(props);
    props = {};
  }
  const id = (spec.match(/#([\w-]+)/) || [])[1];
  const [tag, ...classes] = spec.replace(/#[\w-]+/, '').split('.');
  const el = document.createElement(tag || 'div');
  if (id) el.id = id;
  if (classes.length) el.className = classes.join(' ');
  for (const [k, v] of Object.entries(props)) {
    if (v === undefined || v === null || v === false) continue;
    if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
    else if (k === 'class') el.className += (el.className ? ' ' : '') + v;
    else if (k === 'style' && typeof v === 'object') Object.entries(v).forEach(([p, val]) => val != null && (p.startsWith('--') ? el.style.setProperty(p, val) : (el.style[p] = val)));
    else if (k === 'dataset') Object.assign(el.dataset, v);
    else if (k === 'value') el.value = v;
    else if (k === 'checked' || k === 'disabled' || k === 'selected') el[k] = !!v;
    else if (k === 'html') el.innerHTML = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  append(el, children);
  return el;
}

function append(el, children) {
  for (const c of children) {
    if (c === null || c === undefined || c === false || c === true) continue;
    if (Array.isArray(c)) append(el, c);
    else el.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
  }
}

// Icons liegen neben js/ unter derselben Version (siehe Advent\Assets)
const ICONS = new URL('../icons.svg', import.meta.url).pathname;

export function icon(name, cls = '') {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'icon ' + cls);
  svg.setAttribute('aria-hidden', 'true');
  const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  use.setAttribute('href', ICONS + '#' + name);
  svg.appendChild(use);
  return svg;
}

export function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }

// ---------- Formatierung (immer Europe/Berlin)
const TZ = 'Europe/Berlin';
const dfDay = new Intl.DateTimeFormat('de-DE', { timeZone: TZ, weekday: 'short', day: 'numeric', month: 'numeric' });
const dfTime = new Intl.DateTimeFormat('de-DE', { timeZone: TZ, hour: '2-digit', minute: '2-digit' });
const dfFull = new Intl.DateTimeFormat('de-DE', { timeZone: TZ, weekday: 'long', day: 'numeric', month: 'long' });
export const fmt = {
  day: (ts) => dfDay.format(new Date(ts * 1000)),
  time: (ts) => dfTime.format(new Date(ts * 1000)),
  full: (ts) => dfFull.format(new Date(ts * 1000)),
  when: (ts) => dfDay.format(new Date(ts * 1000)) + ', ' + dfTime.format(new Date(ts * 1000)) + ' Uhr',
  ms: (ms) => (ms / 1000).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' s',
  points: (p) => p === 1 ? '1 Punkt' : p + ' Punkte',
};

export function countdownText(sec) {
  if (sec <= 0) return 'jetzt';
  const d = Math.floor(sec / 86400), hh = Math.floor((sec % 86400) / 3600), mm = Math.floor((sec % 3600) / 60);
  if (d > 0) return `in ${d} ${d === 1 ? 'Tag' : 'Tagen'}`;
  if (hh > 0) return `in ${hh} Std. ${mm} Min.`;
  return `in ${Math.max(1, mm)} Min.`;
}

// ---------- Hinweise
export function toast(msg, type = '') {
  const box = document.getElementById('toasts');
  const t = h('div.toast' + (type ? '.' + type : ''), msg);
  box.appendChild(t);
  setTimeout(() => t.remove(), type === 'error' ? 5000 : 3000);
}

export function errorToast(e) { toast(e && e.message ? e.message : String(e), 'error'); }

/** Bottom-Sheet; gibt eine close()-Funktion zurück. */
export function sheet(content, { onClose } = {}) {
  const bg = h('div.sheet-bg', { onclick: (e) => { if (e.target === bg) close(); } }, h('div.sheet', { role: 'dialog' }, h('div.grabber'), content));
  function close() { bg.remove(); document.removeEventListener('keydown', esc); onClose && onClose(); }
  function esc(e) { if (e.key === 'Escape') close(); }
  document.addEventListener('keydown', esc);
  document.body.appendChild(bg);
  return close;
}

export function confirmSheet(title, text, okLabel = 'Ja', danger = false) {
  return new Promise((resolve) => {
    let done = false;
    const close = sheet([
      h('h2', title), text ? h('p.muted', text) : null,
      h('div.btn-row', h('button.btn.ghost', { onclick: () => { done = true; close(); resolve(false); } }, 'Abbrechen'),
        h('button.btn' + (danger ? '.red' : ''), { onclick: () => { done = true; close(); resolve(true); } }, okLabel)),
    ], { onClose: () => { if (!done) resolve(false); } });
  });
}

export function avatar(member, cls = '') {
  const el = h('span.avatar' + (cls ? '.' + cls : ''), { title: member?.name || '' });
  if (member?.avatar) el.appendChild(h('img', { src: member.avatar, alt: '', referrerpolicy: 'no-referrer', onerror: (e) => e.target.remove() }));
  else el.textContent = (member?.name || member?.firstName || '?').trim().charAt(0).toUpperCase();
  return el;
}

export function photoUrl(id) { return '/api/files/' + id; }

export function topbar(title, back) {
  return h('div.topbar',
    back ? h('a.iconbtn', { href: back, 'aria-label': 'Zurück' }, icon('chevron-left', 'lg')) : null,
    h('h1', title));
}

export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// ---------- Türchen-Grafik (gezeichnet statt Standard-Kacheln)
const PALETTES = [
  ['#1F4D3A', '#2c6a50', '#C9A227'], ['#9E2A2B', '#b8393a', '#e0bd4a'], ['#2c3e6b', '#3c5490', '#e0bd4a'],
  ['#7a4a2a', '#94603a', '#f2d48b'], ['#1F4D3A', '#9E2A2B', '#C9A227'], ['#5d2a4e', '#7b3a67', '#e0bd4a'],
];
const MOTIFS = ['snow', 'star', 'tree', 'bell', 'moon', 'heart', 'candle', 'gift'];

function motif(name, x, y, s, color) {
  const g = `stroke="${color}" stroke-width="${s * 0.09}" stroke-linecap="round" fill="none"`;
  switch (name) {
    case 'snow': return `<g ${g}><path d="M${x} ${y - s}v${2 * s}M${x - s * .87} ${y - s / 2}l${s * 1.73} ${s}M${x - s * .87} ${y + s / 2}l${s * 1.73} ${-s}"/></g>`;
    case 'star': { let p = ''; for (let i = 0; i < 10; i++) { const r = i % 2 ? s * .42 : s; const a = Math.PI / 5 * i - Math.PI / 2; p += (i ? 'L' : 'M') + (x + r * Math.cos(a)).toFixed(1) + ' ' + (y + r * Math.sin(a)).toFixed(1); } return `<path d="${p}Z" fill="${color}" opacity=".9"/>`; }
    case 'tree': return `<path d="M${x} ${y - s}L${x + s * .7} ${y + s * .55}H${x - s * .7}Z" fill="${color}" opacity=".85"/><rect x="${x - s * .1}" y="${y + s * .55}" width="${s * .2}" height="${s * .35}" fill="${color}"/>`;
    case 'bell': return `<path d="M${x - s * .7} ${y + s * .5}Q${x - s * .6} ${y - s * .9} ${x} ${y - s * .9}Q${x + s * .6} ${y - s * .9} ${x + s * .7} ${y + s * .5}Z" fill="${color}" opacity=".85"/><circle cx="${x}" cy="${y + s * .7}" r="${s * .15}" fill="${color}"/>`;
    case 'moon': return `<path d="M${x + s * .3} ${y - s}A${s} ${s} 0 1 0 ${x + s * .3} ${y + s}A${s * .75} ${s * .75} 0 1 1 ${x + s * .3} ${y - s}Z" fill="${color}" opacity=".9"/>`;
    case 'heart': return `<path d="M${x} ${y + s * .8}C${x - s * 1.2} ${y - s * .1} ${x - s * .6} ${y - s} ${x} ${y - s * .35}C${x + s * .6} ${y - s} ${x + s * 1.2} ${y - s * .1} ${x} ${y + s * .8}Z" fill="${color}" opacity=".85"/>`;
    case 'candle': return `<rect x="${x - s * .22}" y="${y - s * .3}" width="${s * .44}" height="${s * 1.2}" rx="${s * .06}" fill="${color}" opacity=".85"/><path d="M${x} ${y - s}Q${x + s * .25} ${y - s * .6} ${x} ${y - s * .4}Q${x - s * .25} ${y - s * .6} ${x} ${y - s}Z" fill="#ffd36b"/>`;
    case 'gift': return `<rect x="${x - s * .7}" y="${y - s * .3}" width="${s * 1.4}" height="${s}" fill="${color}" opacity=".85"/><path d="M${x} ${y - s * .3}v${s}" stroke="#fff6" stroke-width="${s * .14}"/><path d="M${x} ${y - s * .3}c${-s * .5} ${-s * .6} ${-s * .8} 0 0 0c${s * .5} ${-s * .6} ${s * .8} 0 0 0" ${g}/>`;
  }
  return '';
}

/** SVG eines gezeichneten Türchens. w/h im Verhältnis der Kachel. */
export function doorSvg(day, w = 100, h = 100, { open = false } = {}) {
  const [c1, c2, c3] = PALETTES[(day * 7) % PALETTES.length];
  const m = MOTIFS[(day * 5) % MOTIFS.length];
  const m2 = MOTIFS[(day * 3 + 2) % MOTIFS.length];
  const r = Math.min(w, h) * 0.1;
  const inset = Math.min(w, h) * 0.08;
  const arch = day % 3 === 0;
  const frame = arch
    ? `<path d="M${inset} ${h - inset}V${inset + (w - 2 * inset) / 2}A${(w - 2 * inset) / 2} ${(w - 2 * inset) / 2} 0 0 1 ${w - inset} ${inset + (w - 2 * inset) / 2}V${h - inset}Z" fill="none" stroke="${c3}" stroke-width="${inset * .28}" stroke-dasharray="${day % 2 ? '0' : inset * .5 + ' ' + inset * .35}"/>`
    : `<rect x="${inset}" y="${inset}" width="${w - 2 * inset}" height="${h - 2 * inset}" rx="${r * .6}" fill="none" stroke="${c3}" stroke-width="${inset * .28}" stroke-dasharray="${day % 2 ? '0' : inset * .5 + ' ' + inset * .35}"/>`;
  const s = Math.min(w, h) * 0.11;
  const deco = motif(m, w * 0.22, h * 0.24, s, c3) + motif(m2, w * 0.8, h * 0.8, s * .8, '#fffaf0');
  const knob = `<circle cx="${w - inset * 2.1}" cy="${h / 2 + s}" r="${inset * .45}" fill="${c3}"/>`;
  const dots = Array.from({ length: 6 }, (_, i) => `<circle cx="${((day * 37 + i * 53) % 90 + 5) * w / 100}" cy="${((day * 23 + i * 31) % 90 + 5) * h / 100}" r="${Math.min(w, h) * 0.012}" fill="#fff" opacity=".35"/>`).join('');
  // offen: dunkles Inneres mit warmem Licht, die Tür ist nach links aufgeklappt (schmal und schattiert)
  const inside = open ? `<rect width="${w}" height="${h}" rx="${r}" fill="#2b1d12"/><circle cx="${w * .6}" cy="${h / 2}" r="${Math.min(w, h) * .34}" fill="${c3}" opacity=".3"/><circle cx="${w * .6}" cy="${h / 2}" r="${Math.min(w, h) * .18}" fill="#e0bd4a" opacity=".35"/>` : '';
  const leaf = open ? ` transform="scale(.22 1)"` : '';
  const shade = open ? `<rect width="${w}" height="${h}" rx="${r}" fill="#000" opacity=".28"/>` : '';
  return `<svg class="door" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <defs><linearGradient id="g${day}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${c2}"/><stop offset="1" stop-color="${c1}"/></linearGradient></defs>
    ${inside}<g class="leaf"${leaf}><rect width="${w}" height="${h}" rx="${r}" fill="url(#g${day})"/>${dots}${frame}${deco}${knob}${shade}</g></svg>`;
}

/** Großes Türchen für die Türchen-Ansicht (klappt auf, wenn offen). */
export function bigDoor(day, open) {
  const wrap = h('div.art');
  wrap.innerHTML = `<svg viewBox="0 0 160 200" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <rect x="0" y="0" width="160" height="200" rx="14" fill="#2b1d12"/>
    <circle cx="80" cy="100" r="46" fill="#C9A227" opacity=".25"/><circle cx="80" cy="100" r="24" fill="#e0bd4a" opacity=".5"/>
    <g class="${open ? 'leaf' : ''}">${doorSvg(day, 160, 200).replace(/^<svg[^>]*>/, '').replace(/<\/svg>$/, '')}
    <text x="80" y="118" text-anchor="middle" font-family="Fraunces, serif" font-weight="800" font-size="56" fill="#fffaf0" opacity=".95">${day || '★'}</text></g></svg>`;
  return wrap;
}

// ---------- Schnee
export function startSnow() {
  const c = document.getElementById('snow');
  if (!c || reducedMotion()) return;
  const ctx = c.getContext('2d');
  let flakes = [];
  const resize = () => {
    c.width = innerWidth * devicePixelRatio; c.height = innerHeight * devicePixelRatio;
    const n = Math.min(70, Math.round(innerWidth / 10));
    flakes = Array.from({ length: n }, () => ({ x: Math.random() * c.width, y: Math.random() * c.height, r: (Math.random() * 1.8 + .6) * devicePixelRatio, v: Math.random() * .5 + .25, d: Math.random() * Math.PI * 2 }));
  };
  resize();
  addEventListener('resize', resize);
  const dark = matchMedia('(prefers-color-scheme: dark)');
  const step = () => {
    if (!document.hidden) {
      ctx.clearRect(0, 0, c.width, c.height);
      ctx.fillStyle = dark.matches ? 'rgba(255,255,255,.75)' : 'rgba(170,190,210,.55)';
      for (const f of flakes) {
        f.y += f.v * devicePixelRatio; f.d += .01; f.x += Math.sin(f.d) * .3 * devicePixelRatio;
        if (f.y > c.height) { f.y = -5; f.x = Math.random() * c.width; }
        ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2); ctx.fill();
      }
    }
    requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

// ---------- Konfetti beim Sieg
export function confetti() {
  if (reducedMotion()) return;
  const c = h('canvas#confetti');
  document.body.appendChild(c);
  c.width = innerWidth * devicePixelRatio; c.height = innerHeight * devicePixelRatio;
  const ctx = c.getContext('2d');
  const colors = ['#9E2A2B', '#C9A227', '#1F4D3A', '#e0bd4a', '#ffffff', '#b8393a'];
  const parts = Array.from({ length: 140 }, () => ({
    x: c.width / 2 + (Math.random() - .5) * c.width * .3, y: c.height * .35, vx: (Math.random() - .5) * 16, vy: -Math.random() * 18 - 6,
    s: (Math.random() * 6 + 4) * devicePixelRatio, a: Math.random() * 6, va: (Math.random() - .5) * .3, col: colors[Math.floor(Math.random() * colors.length)],
  }));
  const t0 = performance.now();
  const step = (t) => {
    ctx.clearRect(0, 0, c.width, c.height);
    for (const p of parts) {
      p.vy += .45; p.vx *= .99; p.x += p.vx; p.y += p.vy; p.a += p.va;
      ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.a); ctx.fillStyle = p.col; ctx.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2); ctx.restore();
    }
    if (t - t0 < 3500) requestAnimationFrame(step); else c.remove();
  };
  requestAnimationFrame(step);
}

// ---------- Fotos: im Browser verkleinern (max. 1600 px, JPEG) und hochladen
export async function resizeImage(file, max = 1600) {
  let bitmap;
  try { bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch { bitmap = null; }
  if (!bitmap) {
    const url = URL.createObjectURL(file);
    bitmap = await new Promise((res, rej) => { const img = new Image(); img.onload = () => res(img); img.onerror = rej; img.src = url; });
  }
  const scale = Math.min(1, max / Math.max(bitmap.width, bitmap.height));
  const cv = document.createElement('canvas');
  cv.width = Math.round(bitmap.width * scale); cv.height = Math.round(bitmap.height * scale);
  cv.getContext('2d').drawImage(bitmap, 0, 0, cv.width, cv.height);
  return await new Promise((res) => cv.toBlob(res, 'image/jpeg', 0.86));
}
