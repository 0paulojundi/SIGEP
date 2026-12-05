# SIGEP — Sistema Integrado de Gestão Educacional e Pedagógica

Projeto com **front-end PHP** (`index.php` → `frontend/index.php`) e **back-end em PHP 8** (`backend/`), uma API REST em JSON.

> **Estado atual (leia primeiro):** o front-end (`frontend/index.php`) conversa com a API PHP e grava no banco: login real (sessão + CSRF), listas carregadas do servidor e cada cadastro, alteração ou exclusão enviado à API. Com `STORAGE_DRIVER=pdo` os dados vão para o MySQL/MariaDB (`database/schema.sql`); com `file` ficam em `backend/storage/data`. Veja [Limitações](#limitações-e-o-que-ainda-falta).

---

## 1. Estrutura

```text
SIGEP/
├── index.php                     entrada principal PHP
├── frontend/index.php            interface SIGEP servida pelo PHP
├── manifest.webmanifest · sw.js · icons/   PWA (app instalável)
├── api/index.php                 entrada da API na Vercel · vercel.json · scripts/build-vercel.js · .vercelignore
├── backend/
│   ├── index.php                 ponto de entrada da API
│   ├── bootstrap.php             autoload (sem Composer) + leitura do .env
│   ├── dev-router.php            servidor de desenvolvimento (front + API juntos)
│   ├── .htaccess                 Apache/InfinityFree: reescrita para index.php + bloqueios
│   ├── config/                   app.php (listas), permissions.php (matriz de permissões), database.php (PDO)
│   ├── routes/api.php            TABELA DE ROTAS (76 rotas) — a documentação é gerada daqui
│   ├── src/
│   │   ├── Core/                 Request, Response, Router, Container, Validator, Sessão, Kernel
│   │   ├── Controllers/          só traduzem HTTP ⇄ serviços
│   │   ├── Services/             REGRAS DE NEGÓCIO (conflitos, status, permissões por registro, notificações, auditoria…)
│   │   ├── Models/                constantes: Perfil, StatusAtendimento, Categoria
│   │   ├── Middleware/           Auth (sessão), Csrf, Permission
│   │   ├── Repositories/
│   │   │   ├── Contracts/        INTERFACES de persistência (o que os serviços conhecem)
│   │   │   ├── Store/            implementação TEMPORÁRIA (arquivos JSON)
│   │   │   └── Pdo/              persistência MySQL (PDO): base + 10 repositórios, esquema em database/schema.sql
│   │   ├── Storage/              armazenamento temporário (JsonFileStore, ArrayStore)
│   │   ├── Database/Connection.php   conexão PDO (só abre com STORAGE_DRIVER=pdo)
│   │   ├── Mail/                 MailerInterface, LogMailer, NativeMailer
│   │   ├── Seed/DemoData.php     dados de demonstração
│   │   └── App.php               monta tudo — PONTO DE TROCA da persistência
│   ├── bin/                      seed.php (recria dados demo) · docs.php (gera docs/API.md)
│   ├── tests/                    run.php (246 verificações) · http_smoke.php (63 verificações pela rede)
│   ├── docs/API.md               rotas documentadas (gerado) · docs/TESTES.md guia de testes
│   └── storage/                  data/ logs/ sessions/  (bloqueados na web)
├── .env.example                  modelo de configuração
└── README.md
```

Fluxo de uma requisição: `Kernel → Middleware (auth, csrf, permissão) → Controller → Service → Repository (interface) → Store temporário / futuro PDO`.

## Como o front-end usa a API

O front não guarda dados no navegador: ao entrar, `POST /api/auth/login` abre a sessão e as listas são lidas da API. Quando você cadastra, altera ou exclui algo, o front compara com o último retrato do servidor, envia só o que mudou e recarrega tudo (ids, notificações e auditoria são gerados pelo servidor). Os dados também são atualizados sozinhos a cada 45 s, para um perfil enxergar o que outro cadastrou. Os botões "Contas demonstrativas" só preenchem o e-mail; a senha é a `DEMO_PASSWORD` do `.env`.

A logo do SIGEP está incorporada diretamente no código como imagem Base64, então não depende de um arquivo de imagem externo separado. Ícones são fornecidos pela biblioteca Lucide carregada no navegador.

## 2. Como executar (desenvolvimento)

Requisitos: **PHP 8.0 ou superior** (testado no 8.3). Sem Composer, sem frameworks, sem banco.

```bash
php -S localhost:8000 -t . backend/dev-router.php      # inicia o servidor PHP local
```

* SIGEP: <http://localhost:8000/>
* Alternativa: <http://localhost:8000/frontend/index.php>
* O front usa a API na mesma origem (`/api/...`). Para abrir o site é preciso ter o `.env` com o driver de dados (`file` ou `pdo`), `SEED_DEMO=true` e `DEMO_PASSWORD` para criar os usuários de demonstração (ou `php backend/bin/seed-pdo.php` com `pdo`).

### Instalando o PHP no Windows (passo a passo resumido)

1. Instale o **Microsoft Visual C++ Redistributable 2015–2022 (x64)** (<https://aka.ms/vs/17/release/vc_redist.x64.exe>), se ainda não tiver.
2. Em <https://windows.php.net/download/> baixe o **Zip** da linha **"VS17 x64 Non Thread Safe"** (ou "VS16" no caso do PHP 8.3). O back-end foi testado no **PHP 8.3**; 8.4 e 8.5 devem funcionar, mas não foram testados.
3. Extraia o zip em `C:\php` (o arquivo `C:\php\php.exe` deve existir).
4. Em `C:\php`, copie `php.ini-development` para `php.ini`, abra no Bloco de Notas e tire o `;` do começo das linhas `;extension_dir = "ext"` e `;extension=mbstring`. Salve. **Sem `mbstring` o SIGEP avisa e não inicia.**
5. Coloque `C:\php` no **Path** (Windows → "Editar as variáveis de ambiente do sistema" → Variáveis de Ambiente → Path → Novo). Abra um terminal **novo** e confira com `php -v` e `php -m` (a lista deve ter `mbstring`).
6. Na pasta do SIGEP, execute `php -S localhost:8000 -t . backend/dev-router.php` e abra `http://localhost:8000/` no navegador. Antes, copie `.env.example` para `.env` e defina `DEMO_PASSWORD` e `SEED_DEMO=true` (driver `file`), ou use `STORAGE_DRIVER=pdo` com o banco criado por `database/schema.sql`.

Problemas comuns: *"php não é reconhecido"* → terminal antigo ou Path errado (ou use `C:\php\php.exe` completo); *`VCRUNTIME140.dll` ausente* → passo 1; *porta ocupada* → troque `8000` por `8080`; *erro 500* → veja `backend\storage\logs\app.log` (com `APP_DEBUG=true` no `.env` o erro aparece na resposta).

**Contas de demonstração** (a senha de **todas** é o valor de `DEMO_PASSWORD` no seu `.env`; não existe senha no código):

| Perfil | E-mail |
|---|---|
| Administrador | `instituicao@sigep.com` · `coordenacao@sigep.com` |
| Orientador | `orientador@sigep.com` (Prof. Marcelo) · `orientador2@sigep.com` … `orientador5@sigep.com` |
| Responsável | `responsavel@sigep.com` (4 alunos) · `responsavel2@sigep.com` … `responsavel8@sigep.com` |

Exemplo de uso da API (cookie de sessão + CSRF):

```js
const API = 'http://localhost:8000/api';
const login = await fetch(`${API}/auth/login`, { method: 'POST', credentials: 'include',
  headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: 'orientador@sigep.com', senha: '...' }) });
const { csrfToken } = (await login.json()).data;
// toda operação que ALTERA dados envia o token no cabeçalho:
await fetch(`${API}/solicitacoes/A0010/aprovar`, { method: 'POST', credentials: 'include', headers: { 'X-CSRF-Token': csrfToken } });
```

## 3. Testes

```bash
php backend/tests/run.php          # 323 verificações das regras de negócio (sem servidor e sem banco)
php backend/tests/http_smoke.php   # 63 verificações PELA REDE: liga o servidor sozinho, usa cookie e CSRF reais (exige .env com DEMO_PASSWORD e SEED_DEMO=true)
php backend/tests/pdo_check.php    # camada PDO contra MySQL/MariaDB real (48 verificações). APAGA os dados do banco: só roda com DB_NAME contendo "teste"
```

Os dois rodam no Windows, sem bash, curl ou python. **Guia completo — o que cada teste cobre, cenários passo a passo no PowerShell e checklist manual:** [`backend/docs/TESTES.md`](backend/docs/TESTES.md).

## 4. API

Rotas completas (método, caminho, função, dados esperados, resposta e permissão): **[`backend/docs/API.md`](backend/docs/API.md)** — gerado por `php backend/bin/docs.php` a partir de `backend/routes/api.php`.

Convenções: sucesso `{"ok":true,"data":…,"meta":…}` · erro `{"ok":false,"error":{"code","message","details"}}` · códigos 400/401/403/404/409 (conflito)/422 (validação)/429/501.

### Como o front se encaixa (mapa de telas → rotas)

| Tela do front | Rotas principais |
|---|---|
| Login / Cadastre-se / Esqueci a senha | `POST /auth/login` · `/auth/register` · `/auth/forgot-password` · `/auth/reset-password` |
| Dashboard / Relatórios | `GET /relatorios/resumo` · `/relatorios/atendimentos/exportar` |
| Alunos · Responsáveis · Orientadores | `/alunos` · `/responsaveis` · `/orientadores` (+ `/orientadores/basico`) |
| Usuários e Permissões | `/usuarios` · `/usuarios/{id}/status` · `/usuarios/{id}/perfil` · `/permissoes` |
| Solicitar Atendimento (responsável) | `GET /orientadores/{id}/horarios?data=…` · `POST /solicitacoes` |
| Solicitações (orientador/admin) | `GET /solicitacoes` · `POST /solicitacoes/{id}/aprovar` · `/recusar` |
| Agendamentos / Novo atendimento | `/agendamentos` (GET, POST direto, PUT, `/cancelar`) |
| Atendimentos | `/atendimentos` · `/iniciar` · `/registro` · `/horarios` · `/finalizar` · `GET /alunos/{rm}/historico` |
| Disponibilidade · Reuniões · Auditoria · Notificações | `/disponibilidades` · `/reunioes` · `/auditoria` · `/notificacoes` |
| Perfil · Configurações | `/perfil` · `/perfil/senha` · `/preferencias` · `/lgpd/meus-dados` |

Pontos a ajustar no front **quando for integrar** (a API segue o modelo dele, com estas diferenças):

* O array `atendimentos` do front corresponde a `/agendamentos` (mesma entidade, status Pendente → Confirmado → Em Andamento → Finalizado/Cancelado/Recusado).
* Notificações: o campo que o front chama `responsavelId` (destinatário) é `usuarioId` na API.
* Senha: a API exige **mínimo de 8 caracteres com letras e números** (`PASSWORD_MIN_LENGTH` no `.env`); o front hoje aceita 6. Ajuste a validação do front ou o `.env`.
* CPF: a API valida os **dígitos verificadores** (RF10). Os CPFs/CNPJ de exemplo do front não passam; o seed usa números válidos.
* O front deve usar `credentials: 'include'` e enviar `X-CSRF-Token` nas operações que alteram dados.
* O link de redefinição de senha aponta para `PASSWORD_RESET_URL` (por padrão `…/#redefinir-senha/{token}`); essa tela ainda precisa existir no front.

## 5. Regras de negócio implementadas (resumo)

* **Perfis e permissões** — administrador (`instituicao`), orientador e responsável. A matriz fica em `config/permissions.php`; toda rota exige permissão e os serviços ainda conferem o dono do registro (orientador só vê/mexe no que é dele; responsável só vê os próprios alunos e agendamentos). O sistema nunca fica sem administrador ativo.
* **Solicitação → agendamento → atendimento** — o responsável solicita (Pendente); orientador/administrador aprova ou recusa; orientador/administrador também **agenda direto**, sem solicitação (nasce Confirmado). Atendimento: Confirmado → Em Andamento (grava hora inicial real) → Finalizado (exige descrição e resultado; grava hora final real).
* **Conflito de horários** — orientador com atendimento ativo a menos de 30 min do horário (409) e aluno com dois agendamentos ao mesmo tempo (409). Aprovar uma solicitação confere o conflito de novo.
* **Disponibilidade** — janelas por dia da semana, sem sobreposição; horários livres em blocos de 30 min (`GET /orientadores/{id}/horarios`); solicitações do responsável só passam dentro da disponibilidade.
* **Status automático** (`AUTO_STATUS`) — solicitação pendente cujo horário já passou vira Cancelado; agendamento Confirmado que **não for iniciado em 10 minutos** de atraso vira Cancelado (`ATRASO_CANCELA_MINUTOS`, 0 desliga). Cancelar manualmente não tem prazo.
* **Duração do atendimento** — padrão de 30 min na agenda; o tempo real é limitado a **3 h** (`ATENDIMENTO_MAX_MINUTOS`). Ao finalizar, o sistema respeita as horas reais que o orientador já ajustou.
* **O orientador decide** (ao finalizar ou depois) se **avisa o responsável** (`notificarResponsavel`) e se o **registro fica visível** a ele (`registroVisivel`: descrição e resultado; as observações são sempre internas).
* **Quem vê o quê** — administrador e orientador consultam todos os atendimentos (`ORIENTADOR_VE_TODOS=true`, padrão); o orientador **só age** (aprovar, iniciar, finalizar, cancelar) nos próprios. Com `false`, ele vê apenas os dele (mais restritivo para a LGPD).
* **Reuniões** — 1 ou mais participantes, edição/cancelamento só de reuniões futuras, histórico (Realizada/Cancelada).
* **Notificações e auditoria** — geradas pelo servidor em cada ação (quem fez não é notificado); o orientador pode desligar o aviso ao responsável num agendamento; a preferência `notifSistema` do usuário é respeitada. A auditoria guarda **quem, o quê e quando** (e o IP nos eventos de login/logout), e nunca o conteúdo pedagógico.
* **Validação no servidor** — e-mail, CPF/CNPJ (dígitos verificadores), telefone, datas, horários, listas (curso, ano, período, motivo).

## 6. Segurança e LGPD

* Senhas com `password_hash()`/`password_verify()` (com rehash automático); política de senha configurável.
* Sessão com cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` em HTTPS), ID renovado no login, expiração por inatividade (30 min) e por tempo total (8 h). O usuário é relido a cada requisição (desativar/trocar perfil vale na hora).
* **CSRF**: token por sessão no cabeçalho `X-CSRF-Token` + checagem de `Origin`. CORS fechado por padrão (`CORS_ALLOWED_ORIGINS` para liberar outra origem).
* **Força bruta**: 5 falhas por e-mail+IP em 15 min bloqueiam (429); respostas de login/recuperação não revelam se o e-mail existe.
* Redefinição de senha: token aleatório de 256 bits, **só o hash é guardado**, vale 60 min e uma única vez.
* Cabeçalhos de segurança, erros 500 genéricos (detalhes só no log) e `.htaccess` bloqueando `storage/`, `src/`, `config/` e `.env`.
* **Proteção contra SQL Injection**: a futura camada PDO usa *prepared statements* reais (`ATTR_EMULATE_PREPARES=false`) e nomes de coluna de uma lista fixa.
* **LGPD (preparação)**: minimização (CPF mascarado para quem não é dono nem administrador; listas de escolha só com id e nome); anotações pedagógicas (`observacoes`, e `descricao` de atendimentos em andamento/finalizados) **não vão para o responsável**; auditoria sem conteúdo sensível; direito de acesso do titular em `GET /lgpd/meus-dados`. *Ainda faltam, por serem decisões da instituição:* política de retenção/eliminação, base legal documentada e canal do encarregado (DPO).

## 7. Conectando o MySQL (quando o banco estiver pronto)

A regra de negócio só conhece as **interfaces** de `src/Repositories/Contracts`. Para trocar a persistência **sem mexer nos serviços**:

1. **Crie o banco e as tabelas** com `database/schema.sql`: `mysql -u USUARIO -p NOME_DO_BANCO < database/schema.sql`. Cada tabela tem `id` (texto, ex.: `U001`), colunas de consulta (e-mail, perfil, orientador, data, status…) e `dados` (JSON com o registro completo).
2. **Preencha o `.env`**: `STORAGE_DRIVER=pdo`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` e `SEED_DEMO=false`. Confira com `php backend/bin/db-check.php` (conecta, lista as tabelas e aponta as que faltam).
3. **Repositórios PDO** (`backend/src/Repositories/Pdo/`): já implementados para os 10 contratos. A base `PdoRepository` faz o CRUD; cada repositório declara `$table`, `$indices` (coluna => campo) e as consultas específicas.
4. **Valide**: rode `php backend/tests/run.php` trocando o `ArrayStore` por um banco de testes (ou adapte os testes), pois eles definem o comportamento esperado de cada repositório.
5. **Aposente o temporário**: com tudo em PDO, `Storage/` e `Repositories/Store/` deixam de ser usados e podem ser removidos.

> A camada PDO ainda **não foi executada contra um MySQL/MariaDB real** (o ambiente de desenvolvimento não tinha PHP nem banco). Antes de usar `STORAGE_DRIVER=pdo`, rode `db-check.php` e os testes com um banco de testes.

## 8. Publicação (InfinityFree / hospedagem compartilhada com Apache)

1. **Banco**: crie um banco MySQL no painel e importe `database/schema.sql` (phpMyAdmin → Importar).
2. **Primeiro administrador**: sem terminal na hospedagem, siga `database/primeiro-admin.sql` (gere o hash da senha no seu computador, edite 3 campos e execute no phpMyAdmin). Depois apague o arquivo do servidor.
3. **Arquivos**: envie **tudo** para a pasta pública (`htdocs`), mantendo a estrutura. Os `.htaccess` da raiz e de `backend/` precisam ir junto (arquivos ocultos): eles mandam `/api/...` para `backend/index.php` e bloqueiam `backend/src`, `config`, `bin`, `storage`, `tests`, `database` e o `.env`.
4. **`.env`**: copie `.env.example` para `.env` na raiz e preencha: `STORAGE_DRIVER=pdo`, `DB_HOST` (o host que o painel informa, não `127.0.0.1`), `DB_PORT=3306`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENV=production`, `APP_DEBUG=false`, `SEED_DEMO=false`, `MAIL_DRIVER=native`, `APP_URL` e `PASSWORD_RESET_URL` com o seu domínio. Se puder, deixe o `.env` fora da pasta pública e aponte para ele com a variável `SIGEP_ENV_FILE`; senão, confirme que `https://seu-site/.env` dá 403.
5. **Permissões**: `backend/storage/` (sessões e logs) precisa ser gravável pelo PHP.
6. **PHP 8.0+** com `mbstring`, `pdo_mysql`, `json`, `ctype` e `session` (escolha a versão no painel). Use HTTPS.
7. **Confira**: abra `https://seu-site/api/health` (deve devolver JSON), `https://seu-site/database/schema.sql` e `/.env` (devem dar 403) e entre com o administrador criado.

> O SIGEP também funciona numa subpasta (`https://site/sigep/`): o front descobre a pasta sozinho. As regras do Apache acima **não foram testadas** num servidor Apache real (só no servidor embutido do PHP).

## PWA (app instalável)

O SIGEP é um PWA: no Chrome/Edge aparece o ícone de **instalar** na barra de endereço (no celular: "Adicionar à tela inicial"). Arquivos: `manifest.webmanifest`, `sw.js` (service worker) e `icons/`. Só funciona em **HTTPS ou `localhost`**.

* **Abre sem internet?** A tela do app abre (a "casca" e as bibliotecas ficam em cache), mas **os dados não**: a API nunca é guardada em cache, para não deixar dados de alunos no aparelho. Sem conexão, o login avisa "Não foi possível falar com o servidor".
* **Atualização**: a página é buscada primeiro na rede; o service worker é revalidado a cada visita. Para forçar a renovação do cache em todos os aparelhos, aumente `VERSAO` em `sw.js`.
* **Ícones**: gerados a partir do logo do SIGEP (192, 512 e uma versão *maskable* para o Android).
* **Testado** no Edge (navegador real): registro do service worker, instalabilidade, cache, e abertura com o servidor desligado.

> **Nunca envie o `.env` para o GitHub.** Ele já está no `.gitignore`. Na Vercel, configure as variáveis em *Settings → Environment Variables*; elas têm prioridade sobre qualquer arquivo `.env` (um `.env` esquecido no repositório não anula o painel). Um `.env` com `STORAGE_DRIVER=array` faz o sistema guardar tudo só na memória e **nunca usar o banco**.

## 9. Publicação na Vercel

A Vercel não roda PHP de forma nativa: o projeto usa o runtime comunitário [`vercel-php`](https://github.com/juicyfx/vercel-php) (PHP 8.3, com `pdo_mysql` e `mbstring`). O disco é só de leitura e cada requisição pode cair numa instância diferente, por isso, **com `STORAGE_DRIVER=pdo`, a sessão de login e a trava da agenda ficam no banco** (tabelas `sessions` e `locks`) e os logs vão para o log da Vercel.

**O que já está pronto no projeto:** `vercel.json` (runtime e rotas: `/api/*` vai para a função PHP, o resto sai de `public/`), `api/index.php` (entrada da API), `scripts/build-vercel.js` (gera `public/` a partir de `frontend/index.php`, `sw.js`, `manifest.webmanifest` e `icons/`), `.vercelignore` e `package.json`.

**Passo a passo**
1. **Banco MySQL em nuvem** (a Vercel não tem banco MySQL próprio): TiDB Cloud, Aiven, Railway, Clever Cloud etc. Crie o banco e importe `database/schema.sql` (cria também `sessions` e `locks`).
2. **Primeiro administrador**: rode `database/primeiro-admin.sql` no console do banco (veja o cabeçalho do arquivo) **ou**, do seu computador, `php backend/bin/seed-pdo.php` com um `.env` apontando para o banco da nuvem (cria usuários de demonstração; use só para testes).
3. **Suba o projeto**: `vercel` (CLI) ou conecte o repositório no painel da Vercel. Framework: *Other*. O build (`node scripts/build-vercel.js`) e o diretório de saída (`public`) já estão no `vercel.json`.
4. **Variáveis de ambiente** (Vercel → Settings → Environment Variables):

| Variável | Valor |
|---|---|
| `STORAGE_DRIVER` | `pdo` |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | os dados do banco em nuvem |
| `DB_SSL` | `true` (quase todo MySQL em nuvem exige TLS). Já vem com `certs/cacert.pem` (autoridades da Mozilla). Se o provedor usa certificado próprio (ex.: Aiven), coloque-o em `certs/` e defina `DB_SSL_CA=certs/arquivo.pem` |
| `DIAGNOSTICO_TOKEN` | opcional, só para investigar problemas (veja abaixo). Remova depois |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://seu-projeto.vercel.app` |
| `PASSWORD_RESET_URL` | `https://seu-projeto.vercel.app/#redefinir-senha/{token}` |
| `SEED_DEMO` | `false` |
| `MAIL_DRIVER` | `log` (veja a limitação abaixo) |

5. **Confira**: `https://seu-projeto.vercel.app/api/health` deve devolver JSON, e o login deve funcionar. O app é instalável como PWA (a Vercel serve HTTPS).

**O banco não conectou? Use o diagnóstico**
1. Na Vercel, crie a variável `DIAGNOSTICO_TOKEN` com 12+ caracteres aleatórios e faça um novo deploy.
2. Abra `https://seu-projeto.vercel.app/api/health?diagnostico=SEU_TOKEN`. A resposta mostra: se o PHP enxerga cada variável (a senha aparece só como "definida (N caracteres)"), a URL que a Vercel entregou ao PHP, se a conexão abriu (e com TLS?), as tabelas que faltam, quantos usuários existem e uma **dica** em português para o erro.
3. Corrija o que ela apontar, faça novo deploy e **apague** `DIAGNOSTICO_TOKEN`. Sem a variável (ou com token errado) o endereço responde 404, como uma rota qualquer.

Causas mais comuns: variável com nome errado ou criada **depois** do deploy (variáveis só valem em um novo deploy); `DB_HOST=localhost`; `DB_SSL` esquecido; banco sem as tabelas (`schema.sql` não importado); banco que só aceita conexões de IPs liberados (a Vercel não tem IP fixo); usuário sem permissão para entrar de fora.
Os logs da função ficam em Vercel → Deployments → (deploy) → **Functions → Logs**; erros internos do SIGEP aparecem como `[SIGEP] ...`.

**Limites e o que NÃO foi testado**
* **Não foi testado numa Vercel real** (precisa de conta e login). Testei com o **código real do launcher do `vercel-php`** (em Node, com o PHP local): `api/index.php` como roteador, variáveis de ambiente vindas do processo, disco impossível de escrever, `VERCEL=1`, login com sessão no banco e cookie `Secure`. Não foram exercitados: o roteamento da própria Vercel (`routes`), o binário Linux do PHP e o TLS contra um banco em nuvem de verdade.
* **E-mail**: a Vercel não tem `mail()`. Com `MAIL_DRIVER=log` o e-mail de "esqueci a senha" **não é enviado**: o link fica só no log da Vercel. Para enviar de verdade é preciso um provedor (SMTP/API); isso ainda não está implementado.
* **Banco**: a Vercel abre uma conexão por requisição; em plano gratuito de banco, atenção ao limite de conexões.
* **Latência**: cada requisição à API faz algumas consultas ao banco em outra região; escolha a região da função (`vercel.json` → `regions`) próxima à do banco.

## Limitações e o que ainda falta

**Funciona e está testado:** tudo que está nas seções 5 e 6, com dados temporários.

**Alinhamento pendente entre o front-end e o back-end** (o front já foi atualizado; o back-end ainda segue o modelo anterior):
* **Horários por minuto e intervalos:** o front agora oferece ao responsável qualquer minuto dentro dos períodos da orientadora (fora dos até 5 intervalos por período). O back-end ainda calcula blocos de 30 min e não conhece intervalos — falta ajustar `DisponibilidadeService` (campo `intervalos`, validação sem sobreposição) e a resposta de `GET /orientadores/{id}/horarios` (devolver faixas livres em vez de blocos).
* **Vários responsáveis por aluno (N:N):** o front usa vínculos aluno ⇄ responsável (modelo da tabela `responsavel_aluno`). O back-end ainda guarda um único `responsavelId` por aluno — falta a tabela/coleção de vínculos, `AlunoService` e as regras de visibilidade e notificação por vínculo.
* **Motivo "Outro":** adicionar `Outro` à lista `motivos` de `config/app.php` e exigir `descricao` nesse caso.
* **Troca de senha:** a tela do front só valida os campos; o back-end já tem a rota (`PUT /api/perfil/senha`) esperando a integração.

**Não implementado / pendente:**
* **Sessões de atendimento**: o front mostra as "sessões" de um atendimento em andamento, mas a API ainda não tem campo para elas; o que persiste é descrição, observações e resultado. As sessões somem ao recarregar a página.
* **Front-end/API**: a interface PHP ainda não está ligada à API; as operações são simuladas no navegador. A API exige a extensão `mbstring` do PHP para funcionar neste ambiente.
* **E-mail**: só há envio de recuperação/definição de senha (`log` em desenvolvimento, `native` em produção). O envio de e-mail das demais notificações e o SMTP autenticado **não** foram implementados (a preferência `notifEmail` é guardada, mas ainda não usada).
* **Relatórios**: resumo e exportação **CSV e SVG**. PDF e XLSX ainda não foram implementados.
* **Modelo de dados**: solicitação, agendamento e atendimento compartilham um registro (como no front); a separação em 3 tabelas do DER fica para a modelagem do banco. Multi-instituição (RN013) não foi feito: há uma instituição só.
* **Importação de alunos** (planilha) e o perfil **Suporte** não foram feitos: o pedido listou três perfis e o cadastro de alunos é manual (só administrador).
* **Reunião** é uma entidade própria (como no front). Na monografia ela aparece como um Agendamento sem aluno e com "tipo"; unifique na modelagem do banco, se preferir.
* **Padrões adotados que você pode mudar:** só se inicia atendimento no dia marcado (ou depois); responsável só altera solicitação ainda Pendente; observações do orientador nunca vão ao responsável.
* **Sessões em arquivo** e bloqueio de login no armazenamento temporário: com o banco, mova o controle de tentativas para a tabela `login_attempts`.
* Auditoria é "append-only" por convenção (a interface não tem alterar/apagar), mas nada impede um administrador de banco de editar linhas — avalie proteção adicional em produção.

### Impressão
O layout de impressão oculta a navegação e ajusta as tabelas e textos longos para respeitar as margens. Para não imprimir `localhost` no cabeçalho/rodapé, abra as opções de impressão do Chrome e desmarque **Cabeçalhos e rodapés**; esse texto é inserido pelo próprio navegador e não pode ser removido pelo CSS da página.
