// Erzeugt die App-Icons (PNG) aus public/app-icon.svg mit Playwright/Chromium.
// Aufruf: NODE_PATH=/pfad/zu/node_modules node tools/make-icons.cjs
// (Auf Rechnern ohne Chromium-Systembibliotheken: LD_LIBRARY_PATH auf entpackte Bibliotheken setzen.)
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const root = path.join(__dirname, '..', 'public');
  const svg = fs.readFileSync(path.join(root, 'app-icon.svg'), 'utf8');
  const font = fs.readFileSync(path.join(root, 'fonts', 'fraunces-var.woff2')).toString('base64');
  const browser = await chromium.launch();
  const page = await browser.newPage();
  // [Datei, Größe, Ecken abgerundet?, Innenabstand] – maskable randlos, die Tür liegt in der Schutzzone (80 %)
  const variants = [
    ['icon-192.png', 192, true, 0], ['icon-512.png', 512, true, 0],
    ['apple-touch-icon.png', 180, false, 0], ['icon-maskable-512.png', 512, false, 0],
  ];
  for (const [name, size, rounded, pad] of variants) {
    let s = rounded ? svg : svg.replaceAll('rx="112"', 'rx="0"');
    s = s.replace('<svg ', `<svg width="${size}" height="${size}" `);
    const inner = Math.round(size * (1 - pad * 2));
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(`<html><head><style>@font-face{font-family:Fraunces;src:url(data:font/woff2;base64,${font}) format('woff2');font-weight:300 900}
      body{margin:0;width:${size}px;height:${size}px;overflow:hidden;background:${rounded ? 'transparent' : '#163728'}}
      .w{width:${size}px;height:${size}px;display:grid;place-items:center} .w svg{width:${inner}px;height:${inner}px}</style></head>
      <body><div class="w">${s}</div></body></html>`);
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: path.join(root, 'app-icons', name), omitBackground: rounded });
    console.log(name);
  }
  await browser.close();
})();
