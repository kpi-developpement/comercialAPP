// Génère guide.pdf à partir de guide.html (Chromium via Playwright).
// Usage : node guide/build-pdf.js <guide.html> <guide.pdf>
const path = require('path');
const { chromium } = require('playwright');
(async () => {
  const [src, out] = process.argv.slice(2);
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.goto('file://' + path.resolve(src), { waitUntil: 'load' });
  await page.pdf({
    path: out, format: 'A4', printBackground: true, preferCSSPageSize: true,
    displayHeaderFooter: true, headerTemplate: '<div></div>',
    footerTemplate: '<div style="font:8px system-ui,sans-serif;color:#94a3b8;width:100%;text-align:center">GestCom — guide d\'installation · page <span class="pageNumber"></span> / <span class="totalPages"></span></div>',
  });
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
