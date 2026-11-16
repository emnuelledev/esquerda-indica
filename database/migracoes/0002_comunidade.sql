# Versão 0.5.0: módulo Comunidade (iniciativas, organizações e eventos) com moderação prévia.
#
# Desenho:
# - Cada tipo tem a sua tabela, com colunas, chaves e índices próprios para as listagens e filtros.
# - A linha de cada tabela guarda a versão que o público vê. Enquanto o conteúdo nunca foi aprovado,
#   ela guarda o envio mais recente, mas só aparece com status = 'publicado'.
# - Toda proposta de conteúdo (primeiro envio ou edição) é uma linha em comunidade_revisoes.
#   Edição de conteúdo publicado não toca a linha principal: só a aprovação copia os dados.
# - As revisões também são o histórico de decisões (quem decidiu, quando e por quê).
# - Nenhuma tabela existente é alterada. Só são incluídas chaves novas em configuracoes.

CREATE TABLE IF NOT EXISTS comunidade_categorias (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  tipos SET('iniciativa','organizacao','evento') NOT NULL DEFAULT 'iniciativa,organizacao,evento',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  ordem SMALLINT NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_com_categoria_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO comunidade_categorias (nome, ordem) VALUES
  ('Educação e formação política', 10),
  ('Saúde', 20),
  ('Moradia e direito à cidade', 30),
  ('Trabalho e sindicalismo', 40),
  ('Meio ambiente e clima', 50),
  ('Cultura e arte', 60),
  ('Direitos humanos', 70),
  ('Feminismo e igualdade de gênero', 80),
  ('Antirracismo', 90),
  ('Diversidade LGBTQIA+', 100),
  ('Povos indígenas e comunidades tradicionais', 110),
  ('Juventude', 120),
  ('Economia solidária e cooperativismo', 130),
  ('Agroecologia e segurança alimentar', 140),
  ('Comunicação popular', 150),
  ('Solidariedade e assistência', 160),
  ('Esporte e lazer', 170),
  ('Outros temas', 999);

# Organizações, associações, movimentos e coletivos.
# cadastrado_por é quem fez o cadastro. Isso não prova representação: os representantes
# autorizados ficam em organizacao_membros. A verificação oficial fica só preparada.
CREATE TABLE IF NOT EXISTS organizacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  natureza ENUM('associacao','movimento','coletivo','sindicato','cooperativa','ong','outra') NOT NULL DEFAULT 'outra',
  resumo VARCHAR(200) NOT NULL,
  descricao TEXT NOT NULL,
  categoria_id SMALLINT UNSIGNED NOT NULL,
  abrangencia ENUM('local','estadual','nacional') NOT NULL DEFAULT 'local',
  estado_id TINYINT UNSIGNED NULL,
  cidade_id INT UNSIGNED NULL,
  imagem VARCHAR(80) NULL,
  site VARCHAR(255) NULL,
  instagram VARCHAR(30) NULL,
  email_publico VARCHAR(190) NULL,
  telefone_publico VARCHAR(11) NULL,
  link_extra VARCHAR(255) NULL,
  status ENUM('rascunho','pendente','publicado','rejeitado','arquivado') NOT NULL DEFAULT 'rascunho',
  verificacao ENUM('nao_verificada','verificada') NOT NULL DEFAULT 'nao_verificada',
  verificada_em DATETIME NULL,
  verificada_por INT UNSIGNED NULL,
  cadastrado_por INT UNSIGNED NULL,
  publicado_em DATETIME NULL,
  arquivado_em DATETIME NULL,
  arquivado_motivo VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  KEY idx_org_lista (status, publicado_em),
  KEY idx_org_categoria (status, categoria_id),
  KEY idx_org_local (status, estado_id, cidade_id),
  KEY idx_org_cadastro (cadastrado_por, status),
  CONSTRAINT fk_org_categoria FOREIGN KEY (categoria_id) REFERENCES comunidade_categorias(id),
  CONSTRAINT fk_org_estado FOREIGN KEY (estado_id) REFERENCES estados(id),
  CONSTRAINT fk_org_cidade FOREIGN KEY (cidade_id) REFERENCES cidades(id),
  CONSTRAINT fk_org_cadastro FOREIGN KEY (cadastrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Representantes de uma organização. Nunca aparece em tela pública (LGPD: vínculo político).
CREATE TABLE IF NOT EXISTS organizacao_membros (
  organizacao_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  papel ENUM('responsavel','editor') NOT NULL DEFAULT 'editor',
  status ENUM('pendente','ativo','recusado','revogado') NOT NULL DEFAULT 'pendente',
  solicitado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decidido_por INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  PRIMARY KEY (organizacao_id, usuario_id),
  KEY idx_membro_usuario (usuario_id, status),
  KEY idx_membro_status (status, solicitado_em),
  CONSTRAINT fk_membro_org FOREIGN KEY (organizacao_id) REFERENCES organizacoes(id),
  CONSTRAINT fk_membro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS iniciativas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  resumo VARCHAR(200) NOT NULL,
  descricao TEXT NOT NULL,
  categoria_id SMALLINT UNSIGNED NOT NULL,
  abrangencia ENUM('local','estadual','nacional') NOT NULL DEFAULT 'local',
  estado_id TINYINT UNSIGNED NULL,
  cidade_id INT UNSIGNED NULL,
  imagem VARCHAR(80) NULL,
  organizacao_id INT UNSIGNED NULL,
  site VARCHAR(255) NULL,
  instagram VARCHAR(30) NULL,
  email_publico VARCHAR(190) NULL,
  link_participacao VARCHAR(255) NULL,
  status ENUM('rascunho','pendente','publicado','rejeitado','arquivado') NOT NULL DEFAULT 'rascunho',
  cadastrado_por INT UNSIGNED NULL,
  publicado_em DATETIME NULL,
  arquivado_em DATETIME NULL,
  arquivado_motivo VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  KEY idx_ini_lista (status, publicado_em),
  KEY idx_ini_categoria (status, categoria_id),
  KEY idx_ini_local (status, estado_id, cidade_id),
  KEY idx_ini_org (organizacao_id, status),
  KEY idx_ini_cadastro (cadastrado_por, status),
  CONSTRAINT fk_ini_categoria FOREIGN KEY (categoria_id) REFERENCES comunidade_categorias(id),
  CONSTRAINT fk_ini_estado FOREIGN KEY (estado_id) REFERENCES estados(id),
  CONSTRAINT fk_ini_cidade FOREIGN KEY (cidade_id) REFERENCES cidades(id),
  CONSTRAINT fk_ini_org FOREIGN KEY (organizacao_id) REFERENCES organizacoes(id) ON DELETE SET NULL,
  CONSTRAINT fk_ini_cadastro FOREIGN KEY (cadastrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Eventos. inicio_em e fim_em ficam no fuso da plataforma (config timezone), para comparar com NOW().
# fuso guarda o fuso do local do evento, usado só para exibir o horário como foi informado.
# Evento encerrado é calculado (COALESCE(fim_em, inicio_em) < NOW()), não é um status.
CREATE TABLE IF NOT EXISTS eventos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  descricao TEXT NOT NULL,
  categoria_id SMALLINT UNSIGNED NOT NULL,
  inicio_em DATETIME NOT NULL,
  fim_em DATETIME NULL,
  fuso VARCHAR(40) NOT NULL DEFAULT 'America/Sao_Paulo',
  modalidade ENUM('presencial','online','hibrido') NOT NULL,
  estado_id TINYINT UNSIGNED NULL,
  cidade_id INT UNSIGNED NULL,
  local_publico VARCHAR(200) NULL,
  link_inscricao VARCHAR(255) NULL,
  imagem VARCHAR(80) NULL,
  organizacao_id INT UNSIGNED NULL,
  iniciativa_id INT UNSIGNED NULL,
  status ENUM('rascunho','pendente','publicado','rejeitado','arquivado') NOT NULL DEFAULT 'rascunho',
  cadastrado_por INT UNSIGNED NULL,
  publicado_em DATETIME NULL,
  arquivado_em DATETIME NULL,
  arquivado_motivo VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  KEY idx_evento_agenda (status, inicio_em),
  KEY idx_evento_fim (status, fim_em),
  KEY idx_evento_categoria (status, categoria_id),
  KEY idx_evento_local (status, estado_id, cidade_id),
  KEY idx_evento_org (organizacao_id, status),
  KEY idx_evento_ini (iniciativa_id, status),
  KEY idx_evento_cadastro (cadastrado_por, status),
  CONSTRAINT fk_evento_categoria FOREIGN KEY (categoria_id) REFERENCES comunidade_categorias(id),
  CONSTRAINT fk_evento_estado FOREIGN KEY (estado_id) REFERENCES estados(id),
  CONSTRAINT fk_evento_cidade FOREIGN KEY (cidade_id) REFERENCES cidades(id),
  CONSTRAINT fk_evento_org FOREIGN KEY (organizacao_id) REFERENCES organizacoes(id) ON DELETE SET NULL,
  CONSTRAINT fk_evento_ini FOREIGN KEY (iniciativa_id) REFERENCES iniciativas(id) ON DELETE SET NULL,
  CONSTRAINT fk_evento_cadastro FOREIGN KEY (cadastrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Revisões: cada envio para análise e cada decisão. Exatamente uma das três chaves é preenchida.
# As chaves não têm ação em cascata porque o MySQL não permite isso em colunas usadas em CHECK,
# e o conteúdo da Comunidade nunca é apagado de vez (é arquivado).
CREATE TABLE IF NOT EXISTS comunidade_revisoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo ENUM('iniciativa','organizacao','evento') NOT NULL,
  organizacao_id INT UNSIGNED NULL,
  iniciativa_id INT UNSIGNED NULL,
  evento_id INT UNSIGNED NULL,
  autor_id INT UNSIGNED NULL,
  dados LONGTEXT NOT NULL,
  status ENUM('rascunho','pendente','aprovada','rejeitada','descartada') NOT NULL DEFAULT 'pendente',
  primeiro_envio TINYINT(1) NOT NULL DEFAULT 0,
  justificativa VARCHAR(1000) NULL,
  decidido_por INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  enviado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  KEY idx_rev_fila (status, tipo, enviado_em),
  KEY idx_rev_org (organizacao_id, id),
  KEY idx_rev_ini (iniciativa_id, id),
  KEY idx_rev_evento (evento_id, id),
  KEY idx_rev_autor (autor_id, status),
  CONSTRAINT fk_rev_org FOREIGN KEY (organizacao_id) REFERENCES organizacoes(id),
  CONSTRAINT fk_rev_ini FOREIGN KEY (iniciativa_id) REFERENCES iniciativas(id),
  CONSTRAINT fk_rev_evento FOREIGN KEY (evento_id) REFERENCES eventos(id),
  CONSTRAINT fk_rev_autor FOREIGN KEY (autor_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT ck_rev_alvo CHECK (
    (tipo = 'organizacao' AND organizacao_id IS NOT NULL AND iniciativa_id IS NULL AND evento_id IS NULL)
    OR (tipo = 'iniciativa' AND iniciativa_id IS NOT NULL AND organizacao_id IS NULL AND evento_id IS NULL)
    OR (tipo = 'evento' AND evento_id IS NOT NULL AND organizacao_id IS NULL AND iniciativa_id IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Política de publicação. 'previa' = aprovação obrigatória (padrão do MVP). 'automatica' fica preparada.
INSERT IGNORE INTO configuracoes (chave, valor) VALUES
  ('comunidade_ativa', '1'),
  ('comunidade_publica', '1'),
  ('comunidade_moderacao_iniciativa', 'previa'),
  ('comunidade_moderacao_organizacao', 'previa'),
  ('comunidade_moderacao_evento', 'previa');
