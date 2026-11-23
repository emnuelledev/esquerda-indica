# Correções da auditoria preliminar de segurança de 03/11/2026.
#
# - Conta nova fica 'pendente' até a pessoa confirmar o e-mail (quando a confirmação está ligada).
#   O novo valor entra no fim do ENUM para não mudar os valores que já existem.
# - sessao_versao encerra as sessões em todos os aparelhos quando a senha muda.
# - Contas que já existiam passam a contar como confirmadas, com a data do cadastro.

ALTER TABLE usuarios
  MODIFY COLUMN status ENUM('ativo','bloqueado','pendente') NOT NULL DEFAULT 'ativo',
  ADD COLUMN email_confirmado_em DATETIME NULL AFTER email,
  ADD COLUMN sessao_versao INT UNSIGNED NOT NULL DEFAULT 1 AFTER senha_hash;

UPDATE usuarios SET email_confirmado_em = criado_em WHERE email_confirmado_em IS NULL;

# Links de confirmação de e-mail. Como em senha_tokens, só o hash do token é guardado.
CREATE TABLE IF NOT EXISTS email_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  usado TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_token (token_hash),
  CONSTRAINT fk_email_token_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Limite de requisições por ação. A chave (IP, e-mail ou conta) é guardada só como hash.
CREATE TABLE IF NOT EXISTS limites_taxa (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  acao VARCHAR(40) NOT NULL,
  chave CHAR(64) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_limite (acao, chave, criado_em),
  KEY idx_limite_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO configuracoes (chave, valor) VALUES
  ('cadastro_confirmar_email', '1'),
  ('sessao_inatividade_dias', '14'),
  ('retencao_excluidos_dias', '180');
