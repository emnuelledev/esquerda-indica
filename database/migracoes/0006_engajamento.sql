# Engajamento: favoritos, lembretes, recomendações, preferências do sino, visitas aos perfis e voluntariado.
#
# - favoritos: o que cada pessoa salvou (perfil, iniciativa, organização, evento ou chamada).
#   lembrado_em marca o lembrete de evento já enviado, para não avisar duas vezes.
# - recomendacoes: texto curto de um membro sobre o perfil de outro. Só aparece depois da moderação.
# - avisos_preferencias: o que a pessoa desligou no sino. Sem linha, o canal fica ligado.
# - perfil_visitas: total de visitas por perfil e por dia, sem guardar quem visitou.
# - chamadas e chamada_inscricoes: mutirões e vagas de voluntariado abertos por quem mantém uma
#   iniciativa ou organização publicada, com análise da equipe antes de aparecer.
#
# Só cria tabelas. Nenhuma tabela existente é alterada.
# Para desfazer em desenvolvimento: database/reverter/0006_engajamento.sql.

CREATE TABLE IF NOT EXISTS favoritos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  alvo_id INT UNSIGNED NOT NULL,
  lembrado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_favorito (usuario_id, tipo, alvo_id),
  KEY idx_favorito_alvo (tipo, alvo_id),
  CONSTRAINT fk_favorito_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recomendacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  perfil_id INT UNSIGNED NOT NULL,
  autor_id INT UNSIGNED NOT NULL,
  texto VARCHAR(600) NOT NULL,
  status ENUM('pendente','publicada','rejeitada','removida') NOT NULL DEFAULT 'pendente',
  motivo VARCHAR(255) NULL,
  denuncia VARCHAR(300) NULL,
  denunciada_em DATETIME NULL,
  decidido_por INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  UNIQUE KEY uq_recomendacao (perfil_id, autor_id),
  KEY idx_recomendacao_perfil (perfil_id, status, criado_em),
  KEY idx_recomendacao_fila (status, criado_em),
  KEY idx_recomendacao_denuncia (denunciada_em),
  CONSTRAINT fk_recomendacao_perfil FOREIGN KEY (perfil_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_recomendacao_autor FOREIGN KEY (autor_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_recomendacao_decisor FOREIGN KEY (decidido_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avisos_preferencias (
  usuario_id INT UNSIGNED NOT NULL,
  canal VARCHAR(30) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (usuario_id, canal),
  CONSTRAINT fk_aviso_pref_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS perfil_visitas (
  perfil_id INT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (perfil_id, dia),
  KEY idx_visitas_dia (dia),
  CONSTRAINT fk_visitas_perfil FOREIGN KEY (perfil_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# quando_em fica no fuso da plataforma (como inicio_em dos eventos). Chamada sem data é contínua.
# Chamada vencida (data passada ou inscrições encerradas) é calculada, não é um status.
CREATE TABLE IF NOT EXISTS chamadas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo ENUM('mutirao','voluntariado') NOT NULL,
  titulo VARCHAR(120) NOT NULL,
  descricao TEXT NOT NULL,
  iniciativa_id INT UNSIGNED NULL,
  organizacao_id INT UNSIGNED NULL,
  modalidade ENUM('presencial','online','hibrido') NOT NULL DEFAULT 'presencial',
  estado_id TINYINT UNSIGNED NULL,
  cidade_id INT UNSIGNED NULL,
  local_publico VARCHAR(200) NULL,
  quando_em DATETIME NULL,
  inscricoes_ate DATE NULL,
  vagas SMALLINT UNSIGNED NULL,
  status ENUM('pendente','aberta','rejeitada','encerrada','removida') NOT NULL DEFAULT 'pendente',
  motivo VARCHAR(255) NULL,
  criado_por INT UNSIGNED NULL,
  decidido_por INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  enviado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  KEY idx_chamada_lista (status, quando_em),
  KEY idx_chamada_fila (status, enviado_em),
  KEY idx_chamada_local (status, estado_id, cidade_id),
  KEY idx_chamada_ini (iniciativa_id, status),
  KEY idx_chamada_org (organizacao_id, status),
  KEY idx_chamada_autor (criado_por),
  CONSTRAINT fk_chamada_ini FOREIGN KEY (iniciativa_id) REFERENCES iniciativas(id) ON DELETE SET NULL,
  CONSTRAINT fk_chamada_org FOREIGN KEY (organizacao_id) REFERENCES organizacoes(id) ON DELETE SET NULL,
  CONSTRAINT fk_chamada_estado FOREIGN KEY (estado_id) REFERENCES estados(id),
  CONSTRAINT fk_chamada_cidade FOREIGN KEY (cidade_id) REFERENCES cidades(id),
  CONSTRAINT fk_chamada_autor FOREIGN KEY (criado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_chamada_decisor FOREIGN KEY (decidido_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chamada_inscricoes (
  chamada_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  mensagem VARCHAR(300) NULL,
  lembrado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (chamada_id, usuario_id),
  KEY idx_inscricao_usuario (usuario_id, criado_em),
  CONSTRAINT fk_inscricao_chamada FOREIGN KEY (chamada_id) REFERENCES chamadas(id) ON DELETE CASCADE,
  CONSTRAINT fk_inscricao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
