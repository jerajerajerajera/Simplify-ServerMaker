// SM-B18: the EULA checkbox on the last step of Create server had no edge and no fill until it was ticked. Simplify styles a
// checkbox in its frame (html.ps-frame) from its --ps-* colours, but in the Create server popup those colours are left
// empty on purpose (core resources/css/simplify.css, "A page without the dashboard"). In a real browser, without a panel:
// the core's two rules as they are on core main (8-12), Pelican's grays, and the Server Maker's styles; the box must show
// an edge and a fill when off and the accent when on, light and dark. Needs Chrome or Chromium.
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const candidates = [process.env.CHROME, '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/opt/pw-browsers/chromium'].filter(Boolean);
const chrome = candidates.map((file) => (fs.existsSync(file) && fs.statSync(file).isDirectory() ? findChrome(file) : file)).find((file) => file && fs.existsSync(file));
function findChrome(dir) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isFile() && entry.name === 'chrome') return full;
    if (entry.isDirectory()) { const found = findChrome(full); if (found) return found; }
  }
  return null;
}
if (!chrome) { console.error('FAIL no Chrome or Chromium found for tests/checkbox.cjs (set CHROME)'); process.exit(1); }

const blade = fs.readFileSync(path.join(__dirname, '..', 'resources', 'views', 'wizard', 'styles.blade.php'), 'utf8');
const style = (blade.match(/<style>[\s\S]*?<\/style>/) || [''])[0];
// The core's rules (a copy): colours left empty on a page without .ps, and the checkbox in a frame drawn from them.
const core = `<style>
:root { --gray-50:#f9fafb; --gray-100:#f3f4f6; --gray-200:#e5e7eb; --gray-400:#9ca3af; --gray-500:#6b7280; --gray-800:#1f2937; --gray-900:#111827; --gray-950:#030712; --primary-400:#38bdf8; --primary-600:#0284c7; }
:root:not(:has(.ps)), :root.dark:not(:has(.ps)) { --ps-surface: initial; --ps-field: initial; --ps-ink: initial; --ps-line: initial; --ps-line-strong: initial; --ps-accent: initial; --ps-on-accent: initial; }
:is(html.ps-frame body) input[type="checkbox"]:is(.fi-checkbox-input):not(.ps-switch) { appearance: none; display: inline-grid; width: 18px; height: 18px; margin: 0; border: 1.5px solid var(--ps-line-strong); border-radius: 5px; background: var(--ps-field); box-shadow: none; color: var(--ps-on-accent); }
:is(html.ps-frame body) input[type="checkbox"]:is(.fi-checkbox-input):not(.ps-switch):checked { border-color: var(--ps-accent); background: var(--ps-accent); }
</style>`;
const box = (theme) => `<div class="${theme}"><div class="smk"><input type="checkbox" class="fi-checkbox-input" data-theme="${theme}-off"><input type="checkbox" class="fi-checkbox-input" data-theme="${theme}-on" checked></div></div>`;
const page = `<!doctype html><html class="ps-frame"><meta charset="utf-8">${core}${style}<body>
${box('light')}${box('dark')}<pre id="out"></pre>
<script>
  const results = [];
  const ok = (name, pass, detail) => results.push((pass ? 'PASS ' : 'FAIL ') + name + (pass ? '' : ': ' + JSON.stringify(detail)));
  const seen = (colour) => colour !== '' && colour !== 'transparent' && !/^rgba\\(.*, 0\\)$/.test(colour) && !/ \\/ 0\\)$/.test(colour);
  for (const theme of ['light', 'dark']) {
    const off = getComputedStyle(document.querySelector('[data-theme="' + theme + '-off"]'));
    const on = getComputedStyle(document.querySelector('[data-theme="' + theme + '-on"]'));
    ok('the EULA box shows an edge and a fill when it is off (' + theme + ')', off.borderTopStyle === 'solid' && parseFloat(off.borderTopWidth) > 0 && seen(off.borderTopColor) && seen(off.backgroundColor), { style: off.borderTopStyle, width: off.borderTopWidth, edge: off.borderTopColor, fill: off.backgroundColor });
    ok('the EULA box shows the accent when it is ticked (' + theme + ')', seen(on.backgroundColor) && on.backgroundColor !== off.backgroundColor, { on: on.backgroundColor, off: off.backgroundColor });
  }
  document.getElementById('out').textContent = results.join('\\n') + '\\nDONE';
</script>`;

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'smk-checkbox-'));
const file = path.join(dir, 'page.html');
fs.writeFileSync(file, page);
let dom = '';
try {
  dom = execFileSync(chrome, ['--headless', '--no-sandbox', '--disable-gpu', '--no-first-run', '--disable-background-networking', '--window-size=800,600', '--virtual-time-budget=5000', '--dump-dom', 'file://' + file], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], timeout: 60000 });
} finally {
  fs.rmSync(dir, { recursive: true, force: true });
}
const out = (dom.match(/<pre id="out">([\s\S]*?)<\/pre>/) || [])[1] || '';
const lines = out.replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').split('\n').filter(Boolean);
if (!lines.includes('DONE')) { console.error('FAIL the checkbox test did not finish in the browser'); process.exit(1); }
const tests = lines.filter((line) => line !== 'DONE');
tests.forEach((line) => console.log(line));
if (tests.some((line) => line.startsWith('FAIL'))) process.exit(1);
