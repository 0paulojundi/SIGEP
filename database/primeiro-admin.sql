-- ============================================================
-- SIGEP — cria o PRIMEIRO administrador (perfil "Instituição").
-- Use quando não houver terminal (hospedagem gratuita): cole no phpMyAdmin DEPOIS de importar schema.sql.
--
-- 1) Gere o hash da sua senha (no seu computador, com PHP instalado):
--      php -r "echo password_hash('SuaSenhaForte123', PASSWORD_DEFAULT);"
--    A senha precisa ter 8+ caracteres, com letras e números. NUNCA grave a senha em texto aqui: só o hash.
-- 2) Troque abaixo SEU_EMAIL, SEU_NOME e COLE_O_HASH_AQUI (mantenha as aspas) e execute.
-- 3) Entre no sistema com esse e-mail e a senha. Depois, cadastre os demais usuários pela tela.
-- 4) Por segurança, apague este arquivo do servidor depois de usar.
-- ============================================================

INSERT INTO usuarios (id, email, cpf, perfil, dados) VALUES (
  'INST',
  'SEU_EMAIL',
  NULL,
  'instituicao',
  '{"id":"INST","perfil":"instituicao","nome":"SEU_NOME","email":"SEU_EMAIL","cpf":"","telefone":"","senhaHash":"COLE_O_HASH_AQUI","status":"Ativo","prefs":{"notifEmail":true,"notifSistema":true,"confirmarExclusao":true,"conflitoHorario":true},"criadoEm":"2026-01-01T00:00:00-03:00","atualizadoEm":"2026-01-01T00:00:00-03:00","ultimoLogin":null}'
);

-- Dados da instituição (também podem ser preenchidos depois, na tela "Instituição"):
-- INSERT INTO instituicao (id, dados) VALUES ('1', '{"id":"1","nome":"Nome da escola","cnpj":"","endereco":"","telefone":"","email":""}');
