# Desfaz a migração 0006 (só em desenvolvimento). Apaga favoritos, recomendações, preferências,
# visitas e chamadas de voluntariado. Rodar à mão: mysql banco < database/reverter/0006_engajamento.sql

DROP TABLE IF EXISTS chamada_inscricoes;
DROP TABLE IF EXISTS chamadas;
DROP TABLE IF EXISTS perfil_visitas;
DROP TABLE IF EXISTS avisos_preferencias;
DROP TABLE IF EXISTS recomendacoes;
DROP TABLE IF EXISTS favoritos;
DELETE FROM migracoes WHERE nome = '0006_engajamento.sql';
