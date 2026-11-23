<?php
/**
 * Central Política: apresentação, últimas notícias publicadas, votações recentes e busca de projetos.
 */
$u = central_acesso();

render('politica/inicio', [
    'titulo' => 'Central Política',
    'aba' => 'politica',
    'noticias' => central_noticias_publicadas([], 5),
    'votacoes' => all('SELECT * FROM cp_votacoes ORDER BY data DESC, id DESC LIMIT 5'),
    'sinc' => ['camara' => central_ultima_sincronizacao('camara'), 'senado' => central_ultima_sincronizacao('senado')],
]);
