# Central Política: notícias de fontes verificáveis, curadoria editorial, projetos de lei e votações.
#
# - Notícias: só metadados (título, link, data, trecho curto). O texto do veículo nunca é copiado.
# - Curadoria: estados explícitos, afirmações, evidências com URL e um índice interno e experimental.
# - Dados legislativos: cache das respostas das APIs oficiais e votações sincronizadas para filtros.
# - Permissões: tabela própria, para dar o papel de editor de mídia sem mudar o papel da conta.
#
# Para desfazer em desenvolvimento: database/reverter/0004_central_politica.sql (apaga só o que esta migração criou).

CREATE TABLE IF NOT EXISTS usuario_permissoes (
  usuario_id INT UNSIGNED NOT NULL,
  permissao VARCHAR(40) NOT NULL,
  concedida_por INT UNSIGNED NULL,
  concedida_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, permissao),
  KEY idx_permissao (permissao),
  CONSTRAINT fk_permissao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cp_categorias (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  palavras_chave TEXT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  ordem SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_cp_categoria (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO cp_categorias (nome, ordem, palavras_chave) VALUES
  ('Política nacional', 10, 'governo federal, presidente, presidência, ministro, ministra, ministério, planalto, eleição, eleições, partido, stf, supremo, tse'),
  ('Congresso Nacional', 20, 'câmara dos deputados, senado, deputado, deputada, senador, senadora, comissão, plenário, projeto de lei, pec, medida provisória, votação, relator, relatora'),
  ('Economia', 30, 'economia, inflação, juros, selic, pib, imposto, tributária, arrecadação, orçamento, dívida, mercado, banco central, fiscal'),
  ('Trabalho', 40, 'trabalho, trabalhador, trabalhadora, emprego, desemprego, salário, salário mínimo, sindicato, clt, greve, aposentadoria, previdência'),
  ('Educação', 50, 'educação, escola, ensino, professor, professora, universidade, enem, estudante, mec, creche'),
  ('Saúde', 60, 'saúde, sus, hospital, vacina, vacinação, médico, médica, anvisa, doença, epidemia'),
  ('Direitos Humanos', 70, 'direitos humanos, racismo, violência contra a mulher, feminicídio, indígena, indígenas, quilombola, lgbt, deficiência, igualdade, discriminação'),
  ('Meio Ambiente', 80, 'meio ambiente, clima, climática, desmatamento, amazônia, ibama, queimadas, emissões, sustentável, cop30, poluição'),
  ('Relações Internacionais', 90, 'internacional, itamaraty, diplomacia, mercosul, onu, embaixada, acordo comercial, relações exteriores, brics');

CREATE TABLE IF NOT EXISTS cp_fontes (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  tipo ENUM('rss','gdelt') NOT NULL DEFAULT 'rss',
  url_site VARCHAR(255) NOT NULL,
  dominio VARCHAR(120) NOT NULL,
  endpoint VARCHAR(500) NOT NULL,
  categoria_padrao_id SMALLINT UNSIGNED NULL,
  status ENUM('ativa','pausada','bloqueada') NOT NULL DEFAULT 'ativa',
  frequencia_min SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  ultima_coleta_em DATETIME NULL,
  ultima_coleta_ok_em DATETIME NULL,
  proxima_coleta_em DATETIME NULL,
  falhas_seguidas TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_erro VARCHAR(255) NULL,
  condicoes_uso TEXT NULL,
  observacoes TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  UNIQUE KEY uq_cp_fonte_endpoint (endpoint(255)),
  KEY idx_cp_fonte_coleta (status, proxima_coleta_em),
  CONSTRAINT fk_cp_fonte_categoria FOREIGN KEY (categoria_padrao_id) REFERENCES cp_categorias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO cp_fontes (nome, tipo, url_site, dominio, endpoint, categoria_padrao_id, status, frequencia_min, condicoes_uso) VALUES
  ('Agência Brasil: Política', 'rss', 'https://agenciabrasil.ebc.com.br', 'agenciabrasil.ebc.com.br',
   'https://agenciabrasil.ebc.com.br/rss/politica/feed.xml', (SELECT id FROM cp_categorias WHERE nome = 'Política nacional'), 'ativa', 60,
   'Guardamos só título, data, link e um trecho curto, com crédito à Agência Brasil. Conferir a licença de reprodução antes de usar mais que isso.'),
  ('Agência Brasil: Últimas notícias', 'rss', 'https://agenciabrasil.ebc.com.br', 'agenciabrasil.ebc.com.br',
   'https://agenciabrasil.ebc.com.br/rss/ultimasnoticias/feed.xml', NULL, 'ativa', 60,
   'Guardamos só título, data, link e um trecho curto, com crédito à Agência Brasil. Conferir a licença de reprodução antes de usar mais que isso.'),
  ('Agência Câmara de Notícias', 'rss', 'https://www.camara.leg.br/noticias', 'camara.leg.br',
   'https://www.camara.leg.br/noticias/rss/ultimas-noticias', (SELECT id FROM cp_categorias WHERE nome = 'Congresso Nacional'), 'ativa', 60,
   'O feed declara "Copyright Câmara dos Deputados". Guardamos só metadados e o link para a notícia original.'),
  ('Agência Senado', 'rss', 'https://www12.senado.leg.br/noticias', 'senado.leg.br',
   'https://www12.senado.leg.br/noticias/rss', (SELECT id FROM cp_categorias WHERE nome = 'Congresso Nacional'), 'ativa', 60,
   'Guardamos só metadados e o link para a notícia original, com crédito à Agência Senado.'),
  ('GDELT (descoberta complementar)', 'gdelt', 'https://www.gdeltproject.org', 'gdeltproject.org',
   'https://api.gdeltproject.org/api/v2/doc/doc?query=congresso%20sourcecountry:brazil&mode=artlist&format=json&maxrecords=50', NULL, 'pausada', 360,
   'API pública sem chave, com limite de 1 consulta a cada 5 segundos. Os links levam a veículos variados: cada notícia passa pela curadoria como qualquer outra.');

CREATE TABLE IF NOT EXISTS cp_noticias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fonte_id SMALLINT UNSIGNED NOT NULL,
  url VARCHAR(700) NOT NULL,
  url_hash CHAR(64) NOT NULL,
  titulo VARCHAR(300) NOT NULL,
  titulo_hash CHAR(64) NOT NULL,
  resumo VARCHAR(400) NULL,
  publicado_original_em DATETIME NULL,
  categoria_id SMALLINT UNSIGNED NULL,
  categoria_auto TINYINT(1) NOT NULL DEFAULT 1,
  status ENUM('coletada','triagem','aguardando_revisao','aprovada','publicada','rejeitada','arquivada','atualizar') NOT NULL DEFAULT 'coletada',
  duplicada_de INT UNSIGNED NULL,
  indice TINYINT UNSIGNED NULL,
  indice_versao VARCHAR(20) NULL,
  indice_detalhes LONGTEXT NULL,
  contradicao TINYINT(1) NOT NULL DEFAULT 0,
  coletado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  triado_em DATETIME NULL,
  atualizado_em DATETIME NULL,
  publicado_em DATETIME NULL,
  UNIQUE KEY uq_cp_noticia_url (url_hash),
  KEY idx_cp_noticia_fila (status, coletado_em),
  KEY idx_cp_noticia_publica (status, publicado_original_em),
  KEY idx_cp_noticia_titulo (titulo_hash, publicado_original_em),
  KEY idx_cp_noticia_categoria (categoria_id, status),
  CONSTRAINT fk_cp_noticia_fonte FOREIGN KEY (fonte_id) REFERENCES cp_fontes(id),
  CONSTRAINT fk_cp_noticia_categoria FOREIGN KEY (categoria_id) REFERENCES cp_categorias(id) ON DELETE SET NULL,
  CONSTRAINT fk_cp_noticia_duplicada FOREIGN KEY (duplicada_de) REFERENCES cp_noticias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cp_afirmacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  noticia_id INT UNSIGNED NOT NULL,
  texto VARCHAR(600) NOT NULL,
  origem ENUM('heuristica','editor','ia') NOT NULL DEFAULT 'heuristica',
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cp_afirmacao_noticia (noticia_id),
  CONSTRAINT fk_cp_afirmacao_noticia FOREIGN KEY (noticia_id) REFERENCES cp_noticias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cp_evidencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  noticia_id INT UNSIGNED NOT NULL,
  afirmacao_id INT UNSIGNED NULL,
  tipo ENUM('oficial','checagem','outra') NOT NULL,
  titulo VARCHAR(300) NOT NULL,
  url VARCHAR(700) NOT NULL,
  dominio VARCHAR(120) NOT NULL,
  relacao ENUM('relacionada','confirma','contradiz','inconclusiva') NOT NULL DEFAULT 'relacionada',
  origem ENUM('automatica','editor') NOT NULL DEFAULT 'automatica',
  detalhes VARCHAR(1000) NULL,
  consultado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  criado_por INT UNSIGNED NULL,
  KEY idx_cp_evidencia_noticia (noticia_id),
  CONSTRAINT fk_cp_evidencia_noticia FOREIGN KEY (noticia_id) REFERENCES cp_noticias(id) ON DELETE CASCADE,
  CONSTRAINT fk_cp_evidencia_afirmacao FOREIGN KEY (afirmacao_id) REFERENCES cp_afirmacoes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Histórico editorial. Guarda só o número da conta: o nome é buscado na hora de mostrar.
CREATE TABLE IF NOT EXISTS cp_decisoes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  noticia_id INT UNSIGNED NULL,
  fonte_id SMALLINT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  acao VARCHAR(40) NOT NULL,
  de_status VARCHAR(30) NULL,
  para_status VARCHAR(30) NULL,
  justificativa VARCHAR(1000) NULL,
  alteracoes LONGTEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cp_decisao_noticia (noticia_id, id),
  KEY idx_cp_decisao_data (criado_em),
  CONSTRAINT fk_cp_decisao_noticia FOREIGN KEY (noticia_id) REFERENCES cp_noticias(id) ON DELETE SET NULL,
  CONSTRAINT fk_cp_decisao_fonte FOREIGN KEY (fonte_id) REFERENCES cp_fontes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Cache das respostas das APIs oficiais (Câmara e Senado)
CREATE TABLE IF NOT EXISTS cp_api_cache (
  chave CHAR(64) NOT NULL PRIMARY KEY,
  url VARCHAR(700) NOT NULL,
  resposta LONGTEXT NOT NULL,
  buscado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_em DATETIME NOT NULL,
  KEY idx_cp_cache_expira (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Votações sincronizadas das duas Casas, para listar e filtrar sem depender da API a cada acesso
CREATE TABLE IF NOT EXISTS cp_votacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  casa ENUM('camara','senado') NOT NULL,
  id_externo VARCHAR(40) NOT NULL,
  data DATE NOT NULL,
  orgao VARCHAR(120) NULL,
  descricao TEXT NULL,
  proposicao VARCHAR(80) NULL,
  proposicao_id_externo VARCHAR(40) NULL,
  resultado ENUM('aprovada','rejeitada','sem_informacao') NOT NULL DEFAULT 'sem_informacao',
  resultado_texto VARCHAR(120) NULL,
  total_sim SMALLINT UNSIGNED NULL,
  total_nao SMALLINT UNSIGNED NULL,
  total_abstencao SMALLINT UNSIGNED NULL,
  tem_votos_nominais TINYINT(1) NOT NULL DEFAULT 0,
  url_oficial VARCHAR(500) NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cp_votacao (casa, id_externo),
  KEY idx_cp_votacao_data (data),
  KEY idx_cp_votacao_casa (casa, data),
  KEY idx_cp_votacao_proposicao (proposicao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

# Registro de cada coleta e sincronização (equivalente a sync_jobs)
CREATE TABLE IF NOT EXISTS cp_sincronizacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(40) NOT NULL,
  alvo VARCHAR(160) NULL,
  inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fim DATETIME NULL,
  status ENUM('ok','erro','parcial') NOT NULL DEFAULT 'ok',
  itens INT UNSIGNED NOT NULL DEFAULT 0,
  mensagem VARCHAR(500) NULL,
  KEY idx_cp_sinc (tipo, inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO configuracoes (chave, valor) VALUES
  ('central_ativa', '1'),
  ('central_publica', '1'),
  ('central_retencao_dias', '365');
