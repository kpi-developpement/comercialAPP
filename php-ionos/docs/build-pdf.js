// Génère un PDF A4 à partir d'un fichier HTML (Chromium via Playwright).
// Usage : node docs/build-pdf.js <source.html> <sortie.pdf>
const path = require('path');
const { chromium } = require('playwright');
(async () => {
  const [src, out] = process.argv.slice(2);
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.goto('file://' + path.resolve(src), { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.pdf({
    path: out, format: 'A4', printBackground: true, preferCSSPageSize: true, displayHeaderFooter: true,
    headerTemplate: '<div></div>',
    footerTemplate: '<div style="font:7.5px Inter,system-ui,sans-serif;color:#94a3b8;width:100%;padding:0 15mm;display:flex;justify-content:space-between"><span>GestCom — Description fonctionnelle</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>',
  });
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
