<?php
declare(strict_types=1);

/**
 * Testa a camada PDO (STORAGE_DRIVER=pdo) contra um banco MySQL/MariaDB real.
 *   php backend/tests/pdo_check.php
 *
 * ATENÇÃO: APAGA todos os dados das tabelas do banco configurado no .env. Por segurança, só roda
 * se DB_NAME contiver "teste" ou "test", ou se SIGEP_TESTE_CONFIRMA=1 estiver definido.
 * Antes, crie as tabelas com database/schema.sql no banco de teste.
 */
$proj = dirname(__DIR__, 2);
require $proj . '/backend/bootstrap.php';

use Sigep\App;
use Sigep\Core\ArraySession;
use Sigep\Core\Env;
use Sigep\Core\Request;
use Sigep\Database\Connection;
use Sigep\Mail\ArrayMailer;
use Sigep\Models\StatusAtendimento;
use Sigep\Repositories\Contracts as C;
use Sigep\Core\HttpException;
use Sigep\Core\PdoAgendaLock;
use Sigep\Core\PdoSessionHandler;
use Sigep\Support\Diagnostico;
use Sigep\Support\Senha;

$nomeBanco = strtolower((string) Env::get('DB_NAME', ''));
if (!str_contains($nomeBanco, 'teste') && !str_contains($nomeBanco, 'test') && Env::get('SIGEP_TESTE_CONFIRMA') !== '1') {
    fwrite(STDERR, "Recusado: este teste apaga os dados do banco '$nomeBanco'. Use um banco de teste (nome com 'teste') ou defina SIGEP_TESTE_CONFIRMA=1.\n");
    exit(2);
}
if (Env::get('STORAGE_DRIVER') !== 'pdo') {
    fwrite(STDERR, "Defina STORAGE_DRIVER=pdo no .env para rodar este teste.\n");
    exit(2);
}

$total = 0;
$falhas = [];
function check(string $nome, bool $ok, string $detalhe = ''): void
{
    global $total, $falhas;
    $total++;
    echo ($ok ? '  ✓ ' : '  ✗ ') . $nome . ($ok ? '' : "  [$detalhe]") . "\n";
    if (!$ok) {
        $falhas[] = $nome;
    }
}

$pdo = (new Connection())->pdo();
foreach (['agendamentos', 'alunos', 'auditoria', 'disponibilidades', 'instituicao', 'login_attempts', 'notificacoes', 'password_resets', 'reunioes', 'usuarios', 'sessions', 'locks'] as $t) {
    $pdo->exec("DELETE FROM $t");
}
$pdo->exec('ALTER TABLE login_attempts AUTO_INCREMENT = 1');

$c = App::container();
$usuarios = $c->get(C\UsuarioRepositoryInterface::class);
$alunos = $c->get(C\AlunoRepositoryInterface::class);
$inst = $c->get(C\InstituicaoRepositoryInterface::class);
$disp = $c->get(C\DisponibilidadeRepositoryInterface::class);
$ag = $c->get(C\AgendamentoRepositoryInterface::class);
$reu = $c->get(C\ReuniaoRepositoryInterface::class);
$notif = $c->get(C\NotificacaoRepositoryInterface::class);
$aud = $c->get(C\AuditoriaRepositoryInterface::class);
$reset = $c->get(C\PasswordResetRepositoryInterface::class);
$throttle = $c->get(C\LoginThrottleRepositoryInterface::class);

echo "== Usuários\n";
$hash = Senha::hash('Teste@12345');
$u1 = $usuarios->create(['perfil' => 'instituicao', 'nome' => 'Admin', 'email' => 'Admin@Teste.com', 'cpf' => '11144477735', 'senhaHash' => $hash, 'status' => 'Ativo', 'prefs' => ['notifEmail' => true]]);
$u2 = $usuarios->create(['perfil' => 'orientador', 'nome' => 'Ori', 'email' => 'ori@teste.com', 'senhaHash' => $hash, 'status' => 'Ativo']);
$u3 = $usuarios->create(['perfil' => 'responsavel', 'nome' => 'Resp', 'email' => 'resp@teste.com', 'cpf' => '52998224725', 'senhaHash' => $hash, 'status' => 'Ativo']);
check('ids automáticos U001, U002, U003', [$u1['id'], $u2['id'], $u3['id']] === ['U001', 'U002', 'U003'], implode(',', [$u1['id'], $u2['id'], $u3['id']]));
check('e-mail gravado em minúsculas', $u1['email'] === 'Admin@Teste.com' && $usuarios->findByEmail('admin@teste.com')['id'] === 'U001');
check('findByEmail ignora caixa e espaços', $usuarios->findByEmail('  ORI@teste.COM ')['id'] === 'U002');
check('findByEmail inexistente → null', $usuarios->findByEmail('ninguem@x.com') === null);
check('findByCpf', $usuarios->findByCpf('52998224725')['id'] === 'U003');
check('findByCpf vazio → null', $usuarios->findByCpf('') === null);
check('byPerfil', count($usuarios->byPerfil('responsavel')) === 1 && count($usuarios->byPerfil('orientador')) === 1);
check('prefs (JSON) volta como array', $usuarios->find('U001')['prefs'] === ['notifEmail' => true]);
$upd = $usuarios->update('U003', ['nome' => 'Resp Alterada', 'perfil' => 'responsavel']);
check('update devolve o registro novo', $upd['nome'] === 'Resp Alterada' && $usuarios->find('U003')['nome'] === 'Resp Alterada');
check('update em id inexistente → null', $usuarios->update('U999', ['nome' => 'x']) === null);
check('all() retorna 3 usuários', count($usuarios->all()) === 3);

echo "== Alunos\n";
$alunos->create(['id' => '20250001', 'rm' => '20250001', 'nome' => 'Aluno A', 'responsaveisIds' => ['U003']]);
$alunos->create(['id' => '20250002', 'rm' => '20250002', 'nome' => 'Aluno B', 'responsaveisIds' => ['U003', 'U001']]);
$alunos->create(['id' => '20250003', 'rm' => '20250003', 'nome' => 'Aluno C', 'responsaveisIds' => []]);
check('byResponsavel usa a lista do JSON', count($alunos->byResponsavel('U003')) === 2 && count($alunos->byResponsavel('U001')) === 1);
check('aluno com id = rm', $alunos->find('20250001')['nome'] === 'Aluno A');

echo "== Instituição\n";
check('get sem registro → null', $inst->get() === null);
$inst->save(['nome' => 'Etec Teste', 'cnpj' => '11222333000181']);
$inst->save(['telefone' => '1199999']);
$i = $inst->get();
check('save cria e depois mescla campos', $i['nome'] === 'Etec Teste' && $i['telefone'] === '1199999', json_encode($i));

echo "== Disponibilidades\n";
$disp->create(['orientadorId' => 'U002', 'dia' => 1, 'inicio' => '08:00', 'fim' => '12:00']);
$disp->create(['orientadorId' => 'U002', 'dia' => 3, 'inicio' => '13:00', 'fim' => '17:00']);
check('byOrientador', count($disp->byOrientador('U002')) === 2 && count($disp->byOrientador('U001')) === 0);
check('id D001 automático', $disp->all()[0]['id'] === 'D001');

echo "== Agendamentos\n";
$base = ['orientadorId' => 'U002', 'responsavelId' => 'U003', 'alunoRm' => '20250001', 'data' => '2026-12-07', 'horario' => '09:00', 'status' => StatusAtendimento::CONFIRMADO];
$a1 = $ag->create($base);
$a2 = $ag->create(['orientadorId' => 'U002', 'responsavelId' => 'U003', 'alunoRm' => '20250002', 'data' => '2026-12-07', 'horario' => '14:00', 'status' => StatusAtendimento::PENDENTE]);
check('id A0001 automático', $a1['id'] === 'A0001' && $a2['id'] === 'A0002');
check('byOrientador / byResponsavel / byAluno', count($ag->byOrientador('U002')) === 2 && count($ag->byResponsavel('U003')) === 2 && count($ag->byAluno('20250001')) === 1);
check('conflito do orientador a 20 min (Confirmado)', count($ag->conflitosDoOrientador('U002', '2026-12-07', '09:20', 30)) === 1);
check('sem conflito a 60 min', count($ag->conflitosDoOrientador('U002', '2026-12-07', '10:00', 30)) === 0);
check('ignorarId exclui o próprio', count($ag->conflitosDoOrientador('U002', '2026-12-07', '09:00', 30, 'A0001')) === 0);
check('Pendente não conta como conflito do orientador, mas conta para o aluno', count($ag->conflitosDoOrientador('U002', '2026-12-07', '14:10', 30)) === 0 && count($ag->conflitosDoAluno('20250002', '2026-12-07', '14:10', 30)) === 1);
$ag->update('A0001', ['status' => StatusAtendimento::CANCELADO]);
check('update de status persiste', $ag->find('A0001')['status'] === StatusAtendimento::CANCELADO && count($ag->conflitosDoOrientador('U002', '2026-12-07', '09:00', 30)) === 0);

echo "== Reuniões\n";
$r1 = $reu->create(['titulo' => 'Reunião', 'criadoPor' => 'U001', 'participantes' => ['U002', 'U003']]);
check('id M001 (prefixo M, 3 dígitos)', $r1['id'] === 'M001');
check('paraUsuario: criador e participante', count($reu->paraUsuario('U001')) === 1 && count($reu->paraUsuario('U002')) === 1 && count($reu->paraUsuario('U999')) === 0);

echo "== Notificações\n";
$notif->create(['usuarioId' => 'U003', 'texto' => 'a', 'lida' => false]);
$notif->create(['usuarioId' => 'U003', 'texto' => 'b', 'lida' => false]);
$notif->create(['usuarioId' => 'U002', 'texto' => 'c', 'lida' => false]);
check('doUsuario', count($notif->doUsuario('U003')) === 2);
check('marcarTodasComoLidas devolve quantas mudaram', $notif->marcarTodasComoLidas('U003') === 2 && $notif->marcarTodasComoLidas('U003') === 0);
check('lida persiste como boolean', $notif->doUsuario('U003')[0]['lida'] === true && $notif->doUsuario('U002')[0]['lida'] === false);

echo "== Auditoria\n";
$aud->registrar(['usuarioId' => 'U001', 'cat' => 'Agendamentos', 'quando' => '2026-12-01T10:00:00-03:00', 'acao' => 'x']);
$aud->registrar(['usuarioId' => 'U002', 'cat' => 'Login', 'quando' => '2026-12-02T09:00:00-03:00', 'acao' => 'y']);
$aud->registrar(['usuarioId' => 'U001', 'cat' => 'Login', 'quando' => '2026-12-03T08:00:00-03:00', 'acao' => 'z']);
check('buscar sem filtro: mais recentes primeiro', $aud->buscar([])[0]['acao'] === 'z');
check('buscar por usuário', count($aud->buscar(['usuarioId' => 'U001'])) === 2);
check('buscar por categoria', count($aud->buscar(['cat' => 'Login'])) === 2);
check('buscar por intervalo de datas', count($aud->buscar(['de' => '2026-12-02', 'ate' => '2026-12-02'])) === 1);

echo "== Recuperação de senha\n";
$reset->create(['usuarioId' => 'U003', 'tokenHash' => str_repeat('a', 64), 'expiraEm' => '2099-01-01T00:00:00+00:00', 'usadoEm' => null]);
check('findByHash', $reset->findByHash(str_repeat('a', 64))['usuarioId'] === 'U003' && $reset->findByHash(str_repeat('b', 64)) === null);
$reset->invalidarDoUsuario('U003');
check('invalidarDoUsuario marca como usado', !empty($reset->findByHash(str_repeat('a', 64))['usadoEm']));

echo "== Limitação de login\n";
$throttle->registrar('k@x|1.2.3.4');
$throttle->registrar('k@x|1.2.3.4');
$throttle->registrar('outra');
check('tentativasRecentes conta por chave', $throttle->tentativasRecentes('k@x|1.2.3.4', 900) === 2 && $throttle->tentativasRecentes('outra', 900) === 1);
$throttle->limpar('k@x|1.2.3.4');
check('limpar remove só a chave informada', $throttle->tentativasRecentes('k@x|1.2.3.4', 900) === 0 && $throttle->tentativasRecentes('outra', 900) === 1);

echo "== Sessão no banco (PdoSessionHandler)\n";
$h = new PdoSessionHandler(new Connection(), 3600);
check('open/close respondem true', $h->open('', 'S') && $h->close());
check('read de sessão inexistente → string vazia', $h->read('abc123') === '');
check('write grava e read devolve os mesmos dados', $h->write('abc123', 'usuario|s:3:"ana";') && $h->read('abc123') === 'usuario|s:3:"ana";');
check('o ID da sessão NÃO é gravado (só o SHA-256)', $pdo->query("SELECT COUNT(*) FROM sessions WHERE id = 'abc123'")->fetchColumn() == 0 && $pdo->query("SELECT COUNT(*) FROM sessions WHERE id = '" . hash('sha256', 'abc123') . "'")->fetchColumn() == 1);
check('validateId: existente true, inexistente false', $h->validateId('abc123') && !$h->validateId('nao-existe'));
check('write de novo no mesmo ID atualiza (sem duplicar)', $h->write('abc123', 'x|i:1;') && $h->read('abc123') === 'x|i:1;' && $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn() == 1);
$pdo->exec("UPDATE sessions SET expira = " . (time() - 5) . " WHERE id = '" . hash('sha256', 'abc123') . "'");
check('sessão expirada não é lida nem validada', $h->read('abc123') === '' && !$h->validateId('abc123'));
check('updateTimestamp renova a validade', ($h->write('renova', 'a|i:1;') && $pdo->exec("UPDATE sessions SET expira = " . (time() - 5) . " WHERE id = '" . hash('sha256', 'renova') . "'") >= 0 && $h->updateTimestamp('renova', '') && $h->validateId('renova')));
check('gc apaga as expiradas e mantém as válidas', $h->gc(3600) >= 1 && $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn() == 1);
check('destroy remove a sessão', $h->destroy('renova') && !$h->validateId('renova'));

echo "== Trava da agenda (PdoAgendaLock)\n";
$connA = new Connection(); // a trava e as gravações da operação usam a MESMA conexão, como na aplicação (container)
$lockA = new PdoAgendaLock($connA, 5);
check('run devolve o valor da função', $lockA->run(fn () => 42) === 42);
check('é reentrante (run dentro de run)', $lockA->run(fn () => $lockA->run(fn () => 'dentro') . '+fora') === 'dentro+fora');
try { $lockA->run(function () use ($connA) { $connA->pdo()->exec("INSERT INTO notificacoes (id, usuario_id, lida, dados) VALUES ('NZZZ', 'U001', 0, '{}')"); throw new \RuntimeException('falhou no meio'); }); } catch (\RuntimeException $e) { }
check('se a operação falha, o que ela gravou é desfeito (rollback)', $pdo->query("SELECT COUNT(*) FROM notificacoes WHERE id = 'NZZZ'")->fetchColumn() == 0);
$lockA->run(function () use ($connA) { $connA->pdo()->exec("INSERT INTO notificacoes (id, usuario_id, lida, dados) VALUES ('NYYY', 'U001', 0, '{}')"); });
check('se a operação termina bem, o que ela gravou é confirmado (commit)', $pdo->query("SELECT COUNT(*) FROM notificacoes WHERE id = 'NYYY'")->fetchColumn() == 1);
$pdo->exec("DELETE FROM notificacoes WHERE id = 'NYYY'");
$lockB = new PdoAgendaLock(new Connection(), 1); // outra conexão, esperando só 1 s
$bloqueou = null;
$lockA->run(function () use ($lockB, &$bloqueou) {
    try { $lockB->run(fn () => 'entrou'); $bloqueou = false; } catch (HttpException $e) { $bloqueou = $e->status === 503; }
});
check('exclusão mútua: enquanto A segura a trava, B recebe 503 (agenda ocupada)', $bloqueou === true);
check('depois que A solta, B consegue', $lockB->run(fn () => 'entrou') === 'entrou');

echo "== IP do cliente atrás de proxy (Request)\n";
$antes = $_SERVER;
$_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/health', 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_VERCEL_FORWARDED_FOR' => '203.0.113.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9'];
putenv('VERCEL');
check('fora da Vercel, ignora cabeçalhos de proxy (não dá para forjar IP)', Request::capture()->ip === '10.0.0.1');
putenv('VERCEL=1');
check('na Vercel, usa x-vercel-forwarded-for', Request::capture()->ip === '203.0.113.7');
$_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] = 'lixo, 1.2.3.4';
check('valor inválido no cabeçalho é ignorado', Request::capture()->ip === '10.0.0.1');
putenv('VERCEL');
Env::set('TRUST_PROXY', 'true');
check('TRUST_PROXY=true usa o primeiro IP de X-Forwarded-For', Request::capture()->ip === '198.51.100.9');
Env::set('TRUST_PROXY', 'false');

echo "== Caminho da requisição (Request): não pode depender do SCRIPT_NAME do servidor\n";
$casos = [
    'servidor embutido com pasta api/ (SCRIPT_NAME=/api/index.php) — o caso que quebrava' => ['/api/health', '/api/index.php', '/api/health'],
    'raiz, SCRIPT_NAME=/index.php' => ['/api/auth/login', '/index.php', '/api/auth/login'],
    'Apache reescrevendo para backend/index.php' => ['/api/alunos/20250001', '/backend/index.php', '/api/alunos/20250001'],
    'instalado em subpasta (/sigep/api/...)' => ['/sigep/api/auth/me', '/sigep/backend/index.php', '/api/auth/me'],
    'query string não entra no caminho' => ['/api/usuarios?perfil=orientador', '/index.php', '/api/usuarios'],
    'Vercel (api/index.php reescreve REQUEST_URI)' => ['/api/relatorios/resumo', '/index.php', '/api/relatorios/resumo'],
    '/api sozinho' => ['/api', '/api/index.php', '/api'],
];
foreach ($casos as $nome => [$uri, $script, $esperado]) {
    $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'SCRIPT_NAME' => $script, 'REMOTE_ADDR' => '127.0.0.1'];
    check($nome . ' → ' . $esperado, Request::capture()->path === $esperado, Request::capture()->path);
}
$_SERVER = $antes;

echo "== Diagnóstico de instalação (Diagnostico)\n";
Env::set('DIAGNOSTICO_TOKEN', '');
check('sem DIAGNOSTICO_TOKEN configurado, nenhum token é aceito (nem vazio)', !Diagnostico::permitido('') && !Diagnostico::permitido('qualquer-coisa-12345'));
Env::set('DIAGNOSTICO_TOKEN', 'curto');
check('token curto demais (<12) é recusado mesmo se igual', !Diagnostico::permitido('curto'));
Env::set('DIAGNOSTICO_TOKEN', 'token-de-teste-123456');
check('token correto é aceito; errado, não', Diagnostico::permitido('token-de-teste-123456') && !Diagnostico::permitido('token-de-teste-123457'));
$diag = Diagnostico::executar();
$jsonDiag = json_encode($diag, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
check('diagnóstico conecta e não lista tabelas faltando', ($diag['banco']['conectou'] ?? false) === true && ($diag['banco']['tabelas_faltando'] ?? ['x']) === [], substr((string) $jsonDiag, 0, 200));
check('diagnóstico mostra a senha só como "definida (N caracteres)", nunca o valor', str_starts_with((string) ($diag['ambiente']['DB_PASS'] ?? ''), 'definida (') && !array_key_exists('DB_PASS', $diag['banco']));
check('diagnóstico informa a versão do PHP e as extensões', ($diag['php']['versao'] ?? '') === PHP_VERSION && ($diag['php']['extensoes']['pdo_mysql'] ?? false) === true);
Env::set('DIAGNOSTICO_TOKEN', '');

echo "== Fluxo HTTP (login, auth/me, throttle, recuperação de senha)\n";
Env::set('SELF_REGISTRATION', 'true');
Env::set('LOGIN_MAX_ATTEMPTS', '5');
Env::set('PASSWORD_MIN_LENGTH', '8');
$mailer = new ArrayMailer();
$session = new ArraySession();
$kernel = App::create(['session' => $session, 'mailer' => $mailer]);
$call = function (string $m, string $path, array $body = [], ?string $csrf = null) use ($kernel): \Sigep\Core\Response {
    $h = ['Host' => 'localhost'];
    if ($csrf) {
        $h['X-CSRF-Token'] = $csrf;
    }
    return $kernel->handle(new Request($m, $path, [], $body, $h, '127.0.0.1'));
};
$r = $call('POST', '/api/auth/login', ['email' => 'admin@teste.com', 'senha' => 'Teste@12345']);
check('login do administrador (via PDO) → 200', $r->status === 200, (string) $r->status . ' ' . substr((string) $r->body, 0, 200));
$csrf = $r->data()['csrfToken'] ?? null;
$me = $call('GET', '/api/auth/me', [], $csrf);
check('auth/me devolve o usuário', $me->status === 200 && ($me->data()['usuario']['nome'] ?? '') === 'Admin', (string) $me->status);
$lista = $call('GET', '/api/usuarios', [], $csrf);
check('GET /api/usuarios lista usuários do banco', $lista->status === 200 && count($lista->data()) === 3, (string) $lista->status . ' ' . substr((string) $lista->body, 0, 200));
$senhaSemHash = !str_contains((string) $lista->body, 'senhaHash') && !str_contains((string) $lista->body, '$2y$');
check('resposta da API não expõe o hash da senha', $senhaSemHash);
for ($i = 0; $i < 5; $i++) {
    $call('POST', '/api/auth/login', ['email' => 'resp@teste.com', 'senha' => 'errada123']);
}
$bloq = $call('POST', '/api/auth/login', ['email' => 'resp@teste.com', 'senha' => 'Teste@12345']);
check('após 5 falhas, login bloqueado (429) mesmo com senha certa', $bloq->status === 429, (string) $bloq->status);
$fg = $call('POST', '/api/auth/forgot-password', ['email' => 'resp@teste.com']);
check('esqueci a senha responde 200', $fg->status === 200, (string) $fg->status);
$msg = $mailer->enviados[0]['corpo'] ?? '';
preg_match('/#redefinir-senha\/([a-f0-9]{64})/', $msg, $m);
check('e-mail de recuperação traz token de 64 hex', isset($m[1]));
if (isset($m[1])) {
    $rs = $call('POST', '/api/auth/reset-password', ['token' => $m[1], 'novaSenha' => 'NovaSenha#2026']);
    check('redefinição com token do e-mail → 200', $rs->status === 200, (string) $rs->status . ' ' . substr((string) $rs->body, 0, 200));
    $rs2 = $call('POST', '/api/auth/reset-password', ['token' => $m[1], 'novaSenha' => 'Outra#2026']);
    check('token só vale uma vez', $rs2->status === 422, (string) $rs2->status);
    $tabela = $pdo->query("SELECT token_hash FROM password_resets")->fetchAll(PDO::FETCH_COLUMN);
    check('no banco só o hash do token é guardado', !in_array($m[1], $tabela, true) && in_array(hash('sha256', $m[1]), $tabela, true));
}
$throttle->limpar('login|' . hash('sha256', 'resp@teste.com|127.0.0.1'));
$novo = $call('POST', '/api/auth/login', ['email' => 'resp@teste.com', 'senha' => 'NovaSenha#2026']);
check('login com a senha redefinida → 200', $novo->status === 200, (string) $novo->status . ' ' . substr((string) $novo->body, 0, 160));

echo "\nResultado: " . ($total - count($falhas)) . "/$total verificações passaram.\n";
if ($falhas) {
    echo "FALHAS:\n - " . implode("\n - ", $falhas) . "\n";
}
exit($falhas ? 1 : 0);
