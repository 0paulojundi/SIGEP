#!/usr/bin/env node
/**
 * Gera a pasta public/ que a Vercel serve como site estático:
 *   - index.html  = frontend/index.php sem a parte PHP (que só define cabeçalhos e a base da API);
 *   - sw.js, manifest.webmanifest e icons/ (PWA), copiados da raiz.
 * Assim existe UMA só fonte do front (frontend/index.php), usada no Apache, no servidor local e na Vercel.
 * Uso: node scripts/build-vercel.js   (a Vercel roda isto sozinha, via "buildCommand" do vercel.json)
 */
const fs = require('fs');
const path = require('path');

const raiz = path.resolve(__dirname, '..');
const saida = path.join(raiz, 'public');

function falhar(msg) { console.error('build-vercel: ' + msg); process.exit(1); }

fs.rmSync(saida, { recursive: true, force: true });
fs.mkdirSync(saida, { recursive: true });

// 1) front: tira o bloco PHP do começo e fixa a base da API em "" (mesma origem)
let html = fs.readFileSync(path.join(raiz, 'frontend', 'index.php'), 'utf8');
html = html.replace(/^<\?php[\s\S]*?\?>\s*/, '');
html = html.replace(/<script>window\.SIGEP_API_BASE = <\?=[\s\S]*?\?>;<\/script>/, '<script>window.SIGEP_API_BASE = "";</script>');
if (html.includes('<?')) falhar('sobrou código PHP em frontend/index.php; ajuste a expressão regular deste script.');
if (!html.includes('id="app-src"')) falhar('frontend/index.php não parece conter o app (id="app-src").');
fs.writeFileSync(path.join(saida, 'index.html'), html);

// 2) PWA
for (const arquivo of ['sw.js', 'manifest.webmanifest']) {
  const origem = path.join(raiz, arquivo);
  if (!fs.existsSync(origem)) falhar('arquivo ausente: ' + arquivo);
  fs.copyFileSync(origem, path.join(saida, arquivo));
}
fs.cpSync(path.join(raiz, 'icons'), path.join(saida, 'icons'), { recursive: true });

const itens = fs.readdirSync(saida);
console.log('build-vercel: public/ gerado com ' + itens.join(', ') + ' (index.html: ' + Math.round(html.length / 1024) + ' KB)');
