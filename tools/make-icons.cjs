// Erzeugt die App-Icons (PNG) aus public/favicon.svg mit Playwright/Chromium.
// Aufruf: NODE_PATH=/pfad/zu/node_modules node tools/make-icons.cjs
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const svg = fs.readFileSync(path.join(__dirname, '../public/favicon.svg'), 'utf8');
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const out = path.join(__dirname, '../public/app-icons');
  for (const [name, size, pad, bg] of [['icon-192.png', 192, 0, null], ['icon-512.png', 512, 0, null], ['apple-touch-icon.png', 180, 0, '#1F4D3A'], ['icon-maskable-512.png', 512, 0.12, '#1F4D3A']]) {
    const inner = Math.round(size * (1 - pad * 2));
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(`<html><body style="margin:0;width:${size}px;height:${size}px;display:grid;place-items:center;background:${bg || 'transparent'}">
      <div style="width:${inner}px;height:${inner}px">${svg.replace('<svg ', `<svg width="${inner}" height="${inner}" `)}</div></body></html>`);
    await page.screenshot({ path: path.join(out, name), omitBackground: !bg });
    console.log(name);
  }
  await browser.close();
})();
