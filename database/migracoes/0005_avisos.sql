# Avisos: o sino ao lado da foto do perfil.
#
# - avisos: avisos pessoais (publicação aprovada ou rejeitada, representação decidida, pedido de alteração respondido).
#   Saem junto com a conta (ON DELETE CASCADE) e a limpeza diária apaga os antigos.
# - avisos_vistos: quando a pessoa abriu os avisos pela última vez. Serve para contar o que é novo nas
#   notícias da Central e nas filas da equipe sem gravar uma linha por pessoa a cada notícia.
#
# Só cria tabelas. Para desfazer em desenvolvimento: database/reverter/0005_avisos.sql.

CREATE TABLE IF NOT EXISTS avisos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  texto VARCHAR(500) NOT NULL,
  link VARCHAR(255) NULL,
  lido_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aviso_usuario (usuario_id, lido_em, criado_em),
  KEY idx_aviso_criado (criado_em),
  CONSTRAINT fk_aviso_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avisos_vistos (
  usuario_id INT UNSIGNED NOT NULL,
  canal VARCHAR(20) NOT NULL,
  visto_em DATETIME NOT NULL,
  PRIMARY KEY (usuario_id, canal),
  CONSTRAINT fk_aviso_visto_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
