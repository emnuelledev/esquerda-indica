# Desfaz a migração 0004_central_politica.sql, SÓ em desenvolvimento ou depois de backup.
# Apaga as tabelas e as configurações criadas por ela e tira o registro da tabela migracoes.
# Não mexe em nenhuma tabela que existia antes. Rodar manualmente:
#   mysql nome_do_banco < database/reverter/0004_central_politica.sql

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS cp_sincronizacoes;
DROP TABLE IF EXISTS cp_votacoes;
DROP TABLE IF EXISTS cp_api_cache;
DROP TABLE IF EXISTS cp_decisoes;
DROP TABLE IF EXISTS cp_evidencias;
DROP TABLE IF EXISTS cp_afirmacoes;
DROP TABLE IF EXISTS cp_noticias;
DROP TABLE IF EXISTS cp_fontes;
DROP TABLE IF EXISTS cp_categorias;
DROP TABLE IF EXISTS usuario_permissoes;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM configuracoes WHERE chave IN ('central_ativa', 'central_publica', 'central_retencao_dias');
DELETE FROM migracoes WHERE nome = '0004_central_politica.sql';
