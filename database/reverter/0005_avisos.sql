# Desfaz a migração 0005_avisos.sql, SÓ em desenvolvimento ou depois de backup.
# Apaga as duas tabelas de avisos e tira o registro da tabela migracoes. Rodar manualmente:
#   mysql nome_do_banco < database/reverter/0005_avisos.sql

DROP TABLE IF EXISTS avisos_vistos;
DROP TABLE IF EXISTS avisos;
DELETE FROM migracoes WHERE nome = '0005_avisos.sql';
