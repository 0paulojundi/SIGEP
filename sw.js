/* SIGEP — service worker (PWA).
 *
 * Regras de cache, pensadas para um sistema com login e dados sensíveis:
 *  - /api/...         NUNCA em cache: dados e sessão vêm sempre do servidor. Offline, a API simplesmente falha
 *                     e o app mostra o aviso de erro (não há dados antigos de alunos guardados no aparelho).
 *  - página (HTML)    rede primeiro; se estiver offline, usa a última cópia da página (a "casca" do app).
 *  - ícones/manifest  cache primeiro.
 *  - bibliotecas CDN  (React, Tailwind, Babel...) cache primeiro com atualização em segundo plano: é o que
 *                     permite abrir o app sem internet.
 * Para forçar atualização do app em todos os aparelhos, aumente VERSAO.
 */
const VERSAO = "sigep-v1";
const CACHE_APP = `${VERSAO}-app`;
const CACHE_CDN = `${VERSAO}-cdn`;
const ESCOPO = new URL(self.registration.scope);
const ESTATICOS = ["icons/icon-192.png", "icons/icon-512.png", "icons/icon-maskable-512.png", "icons/apple-touch-icon.png", "manifest.webmanifest"].map((p) => new URL(p, ESCOPO).href);

self.addEventListener("install", (evento) => {
  evento.waitUntil(
    caches.open(CACHE_APP).then((c) => c.addAll(ESTATICOS)).then(() => self.skipWaiting())
  );
});

self.addEventListener("activate", (evento) => {
  evento.waitUntil(
    caches.keys()
      .then((chaves) => Promise.all(chaves.filter((k) => !k.startsWith(VERSAO)).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

const mesmaOrigem = (url) => url.origin === self.location.origin;
const ehApi = (url) => mesmaOrigem(url) && url.pathname.startsWith(new URL("api/", ESCOPO).pathname);

self.addEventListener("fetch", (evento) => {
  const req = evento.request;
  if (req.method !== "GET") return; // gravações vão direto à rede
  const url = new URL(req.url);
  if (ehApi(url)) return; // nunca guardar respostas da API

  // Navegação (abrir/atualizar o app): rede primeiro, cópia local se estiver offline.
  if (req.mode === "navigate") {
    evento.respondWith(
      fetch(req)
        .then((resp) => {
          if (resp.ok) { const copia = resp.clone(); caches.open(CACHE_APP).then((c) => c.put(new URL("./", ESCOPO).href, copia)); }
          return resp;
        })
        .catch(() => caches.match(new URL("./", ESCOPO).href).then((r) => r || new Response("SIGEP: sem conexão e sem cópia local. Conecte-se à internet uma vez para instalar o app.", { status: 503, headers: { "Content-Type": "text/plain; charset=utf-8" } })))
    );
    return;
  }

  // Arquivos do próprio app (ícones, manifest): cache primeiro.
  if (mesmaOrigem(url)) {
    evento.respondWith(caches.match(req).then((r) => r || fetch(req)));
    return;
  }

  // Bibliotecas de CDN: cache primeiro, atualizando em segundo plano.
  evento.respondWith(
    caches.open(CACHE_CDN).then((cache) =>
      cache.match(req).then((guardado) => {
        const rede = fetch(req).then((resp) => { if (resp && (resp.ok || resp.type === "opaque")) cache.put(req, resp.clone()); return resp; }).catch(() => guardado);
        return guardado || rede;
      })
    )
  );
});
