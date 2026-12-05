-- ============================================================
-- SIGEP — esquema do banco para STORAGE_DRIVER=pdo (MySQL 8 / MariaDB 10.4+).
--
-- Modelo: cada tabela tem `id` (texto, ex.: U001, A0001, 20250000), algumas colunas
-- de consulta (usadas em filtros e conflitos) e `dados` (JSON com o registro COMPLETO
-- que a aplicação grava). Assim nenhum campo se perde quando o sistema evoluir.
--
-- Este é o único esquema do projeto. O dump antigo (tabelas no singular, ids numéricos) foi removido.
-- Aplicar:  mysql -u USUARIO -p NOME_DO_BANCO < database/schema.sql
-- Verificar: php backend/bin/db-check.php
-- ============================================================

CREATE TABLE IF NOT EXISTS usuarios (
  id VARCHAR(16) NOT NULL,
  email VARCHAR(190) NULL,
  cpf VARCHAR(14) NULL,
  perfil VARCHAR(20) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuarios_email (email),
  KEY ix_usuarios_cpf (cpf),
  KEY ix_usuarios_perfil (perfil)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alunos (
  id VARCHAR(16) NOT NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS instituicao (
  id VARCHAR(16) NOT NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS disponibilidades (
  id VARCHAR(16) NOT NULL,
  orientador_id VARCHAR(16) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  KEY ix_disp_orientador (orientador_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agendamentos (
  id VARCHAR(16) NOT NULL,
  orientador_id VARCHAR(16) NULL,
  responsavel_id VARCHAR(16) NULL,
  aluno_rm VARCHAR(16) NULL,
  data_ref DATE NULL,
  status VARCHAR(30) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  KEY ix_ag_orientador_data (orientador_id, data_ref),
  KEY ix_ag_aluno_data (aluno_rm, data_ref),
  KEY ix_ag_responsavel (responsavel_id),
  KEY ix_ag_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reunioes (
  id VARCHAR(16) NOT NULL,
  criado_por VARCHAR(16) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  KEY ix_reunioes_criador (criado_por)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes (
  id VARCHAR(16) NOT NULL,
  usuario_id VARCHAR(16) NULL,
  lida TINYINT(1) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  KEY ix_notif_usuario (usuario_id, lida)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auditoria (
  id VARCHAR(16) NOT NULL,
  usuario_id VARCHAR(16) NULL,
  cat VARCHAR(60) NULL,
  quando VARCHAR(40) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  KEY ix_aud_usuario (usuario_id),
  KEY ix_aud_quando (quando)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recuperação de senha: só o HASH do token é guardado (nunca o token).
CREATE TABLE IF NOT EXISTS password_resets (
  id VARCHAR(16) NOT NULL,
  usuario_id VARCHAR(16) NULL,
  token_hash CHAR(64) NULL,
  dados JSON NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_reset_hash (token_hash),
  KEY ix_reset_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sessões de login (guardadas no banco: necessário na Vercel, onde o disco é só de leitura). id = SHA-256 do ID da sessão.
CREATE TABLE IF NOT EXISTS sessions (
  id CHAR(64) NOT NULL,
  dados MEDIUMTEXT NOT NULL,
  expira INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY ix_sessions_expira (expira)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trava da agenda: a linha 'agenda' é segurada (SELECT ... FOR UPDATE) enquanto alguém reserva horário.
CREATE TABLE IF NOT EXISTS locks (
  nome VARCHAR(40) NOT NULL,
  PRIMARY KEY (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO locks (nome) VALUES ('agenda');

-- Limitação de tentativas de login (chave = e-mail + IP).
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  chave VARCHAR(255) NOT NULL,
  quando INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY ix_login_chave (chave, quando)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
