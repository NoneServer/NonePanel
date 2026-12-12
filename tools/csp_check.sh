#!/bin/bash
# Livewire'ın CSP derlemesindeki Alpine ayrıştırıcısıyla Blade ifadelerini denetler (karar #108):
# ayrıştırma hataları + çalışma anı yasakları (genel değişkenler, DOM öğesine özellik ataması, yasaklı adlar)
set -e
D=/opt/nonepanel/panel/vendor/livewire/livewire/dist/livewire.csp.esm.js
S=$(grep -n "^    var Token = class" $D | cut -d: -f1)
E=$(grep -n "^    var Evaluator = class" $D | cut -d: -f1)
K=$(grep -n "^    var dangerousKeywords = " $D | cut -d: -f1)
{ sed -n "${K},$((S-1))p" $D; sed -n "${S},$((E-1))p" $D; echo 'module.exports={Tokenizer,Parser,dangerousKeywords};'; } > /tmp/cspparser.cjs
cat > /tmp/cspcheck.cjs <<'JS'
const {Tokenizer,Parser,dangerousKeywords}=require('/tmp/cspparser.cjs');
const fs=require('fs');
const items=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const GLOBALS=new Set(['window','document','globalThis','self','Math','JSON','console','Date','setTimeout','setInterval','clearTimeout','clearInterval','navigator','location','localStorage','sessionStorage','fetch','parseInt','parseFloat','Number','String','Object','Array','Boolean','RegExp','URL','Blob','history','alert','confirm','prompt','Intl','Promise','Reflect','Proxy','Function','eval','requestAnimationFrame','structuredClone','encodeURIComponent','decodeURIComponent','atob','btoa','Livewire','Alpine']);
const DOMROOT=new Set(['$el','$refs','$event','$root']);
function rootName(n){ while(n && n.type==='MemberExpression') n=n.object; return n && n.type==='Identifier' ? n.name : null; }
function walk(n,errs){
  if(!n||typeof n!=='object') return;
  if(Array.isArray(n)){ n.forEach(x=>walk(x,errs)); return; }
  if(n.type==='Identifier'){ if(GLOBALS.has(n.name) && !walk.wire) errs.push('genel değişken: '+n.name); return; }
  if(n.type==='MemberExpression'){
    walk(n.object,errs);
    const p=n.computed?null:(n.property&&n.property.name);
    if(p&&dangerousKeywords.has(p)) errs.push('yasaklı ad: '+p);
    if(n.computed) walk(n.property,errs);
    return;
  }
  if(n.type==='AssignmentExpression' && n.left && n.left.type==='MemberExpression' && DOMROOT.has(rootName(n.left))) errs.push('DOM öğesine atama: '+rootName(n.left));
  for(const k of Object.keys(n)) if(k!=='type') walk(n[k],errs);
}
let bad=0;
for (const it of items){
  let errs=[];
  try { const ast=new Parser(new Tokenizer(it.e).tokenize()).parse(); walk.wire=it.a.startsWith('wire:'); walk(ast,errs); }
  catch(e){ errs.push(e.message); }
  if(errs.length){ bad++; console.log(`${it.f}:${it.l} ${it.a}\n   ${[...new Set(errs)].join('; ')}\n   ${it.e.replace(/\s+/g,' ').slice(0,200)}`); }
}
console.log(`\n${items.length} ifade, ${bad} sorunlu`);
process.exit(bad?1:0);
JS
node /tmp/cspcheck.cjs /tmp/csp-exprs.json
