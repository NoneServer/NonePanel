// resources/design/tokens.json (Ink & Signal tasarım sistemi) → resources/css/tokens.css
// Tasarım sisteminde bir değer değişince bu betik CSS değişkenlerini yeniden üretir.
import { readFileSync, writeFileSync } from 'node:fs';

const t = JSON.parse(readFileSync(new URL('../resources/design/tokens.json', import.meta.url)));
const themes = t.color.themes.map((x) => x.id);
const first = themes[0];
const val = (tok, theme) => (typeof tok.value === 'string' ? tok.value : tok.value[theme] ?? tok.value[first]);

let css = `/* ${t.name} — tokens.json'dan üretildi, elle düzenleme */\n`;
css += `:root, [data-theme="${first}"] {\n  color-scheme: ${first};\n`;
for (const tok of t.color.tokens) css += `  --${tok.name}: ${val(tok, first)};\n`;
for (const tok of t.shadow?.tokens ?? []) css += `  --${tok.name}: ${val(tok, first)};\n`;
css += '}\n';
for (const th of themes.slice(1)) {
  css += `[data-theme="${th}"] {\n  color-scheme: ${th};\n`;
  for (const tok of t.color.tokens) css += `  --${tok.name}: ${val(tok, th)};\n`;
  for (const tok of t.shadow?.tokens ?? []) css += `  --${tok.name}: ${val(tok, th)};\n`;
  css += '}\n';
}
css += ':root {\n';
for (const fam of ['spacing', 'radius']) for (const tok of t[fam]?.tokens ?? []) css += `  --${tok.name}: ${tok.value};\n`;
css += '}\n';
writeFileSync(new URL('../resources/css/tokens.css', import.meta.url), css);
console.log(`tokens.css: ${t.color.tokens.length} renk, ${themes.length} tema`);
