import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const helfer = await lesen('public/pdf-umbruch.js');
const desktop = await lesen('public/script.js');
const mobile = await lesen('public/mobile.html');
const index = await lesen('public/index.html');
const sw = await lesen('public/sw.js');
const din = await lesen('public/modules/din1090/din1090.js');

const ctx = { console };
ctx.window = ctx;
vm.createContext(ctx);
vm.runInContext(helfer, ctx, { filename: 'pdf-umbruch.js' });

test('Seitenhöhe entspricht der Schnittkante von html2pdf (gemessen im Browser)', () => {
  const m = o => ctx.bkPdfSeitenMasse(o);
  const hoch = m({ margin: [15, 10, 15, 10], jsPDF: { format: 'a4' }, html2canvas: { scale: 2 } });
  assert.equal(hoch.seitePx, 1010);
  assert.ok(Math.abs(hoch.breitePx - 718.11) < 0.01);
  assert.equal(m({ margin: 10, jsPDF: { format: 'a4' }, html2canvas: { scale: 2 } }).seitePx, 1048);
  const quer = m({ margin: [12, 10], jsPDF: { format: 'a4', orientation: 'landscape' }, html2canvas: { scale: 2 } });
  assert.equal(quer.seitePx, 703);
  assert.ok(quer.breitePx > 1000);
});

test('Alle html2pdf-Exporte setzen die Umbrüche über bkPdfVorbereiten', () => {
  for (const [name, src] of [['script.js', desktop], ['mobile.html', mobile], ['din1090.js', din]]) {
    const aufrufe = src.match(/html2pdf\(\)\.set\([^)]{0,40}/g) || [];
    assert.ok(aufrufe.length > 0, name);
    for (const a of aufrufe) assert.match(a, /^html2pdf\(\)\.set\(bkPdfVorbereiten\(/, `${name}: ${a}`);
    // html2pdf-eigene Umbruchmodi würden die vorab gesetzten Umbrüche wieder verschieben
    assert.doesNotMatch(src, /mode:\s*\[?\s*['"](avoid-all|css)['"]/, name);
  }
  assert.match(index, /<script src="pdf-umbruch\.js\?v=\d+"><\/script>/);
  assert.match(mobile, /<script src="pdf-umbruch\.js\?v=\d+"><\/script>/);
  assert.match(sw, /'\.\/pdf-umbruch\.js\?v=\d+'/);
});

test('DIN 1090: E-Mail-PDF wird aus sichtbarem Container mit lokaler Bibliothek erzeugt', () => {
  assert.doesNotMatch(din, /cdnjs|cdn\.jsdelivr/, 'keine CDN-Abhängigkeit');
  assert.match(din, /lib\/html2pdf\.bundle\.min\.js/);
  assert.doesNotMatch(din, /container\.style\.display\s*=\s*['"]none['"]/, 'unsichtbarer Container ergab leeres PDF');
  assert.match(din, /din1090ExportPDF\(\{\s*alsBase64:\s*true\s*\}\)/);
});

test('Druckansichten: Tabellenkopf je Seite, Summenzeile nur am Ende', () => {
  assert.match(desktop, /tfoot\{display:table-row-group;\}thead\{display:table-header-group;\}/);
  assert.ok((desktop.match(/thead \{ display: table-header-group; \}/g) || []).length >= 6);
  assert.ok((mobile.match(/thead \{ display: table-header-group; \}/g) || []).length >= 2);
});
