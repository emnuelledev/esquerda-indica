<?php
/**
 * Avisos da pessoa: o que aconteceu com as publicações e pedidos dela, notícias novas da Central
 * e, para a equipe, o que chegou nas filas. Abrir esta página marca tudo como visto.
 */
$eu = exigir_login();
$uid = (int)$eu['id'];

// Tudo é lido antes de marcar como visto, para a tela ainda mostrar o que é novo
$resumo = avisos_resumo($eu);
$lista = avisos_lista($uid);

$noticias = [];
if (central_ativa() && $resumo['central'] > 0) {
    $noticias = all("SELECT n.id, n.titulo, n.url, n.publicado_em, fo.nome AS fonte FROM cp_noticias n JOIN cp_fontes fo ON fo.id = n.fonte_id
        WHERE n.status = 'publicada' AND n.publicado_em > ? ORDER BY n.publicado_em DESC LIMIT 3", [avisos_desde($uid, 'central')]);
}

$filas = [];
if ($equipe = avisos_equipe($eu)) {
    try {
        $filas = avisos_filas($equipe, avisos_desde($uid, 'equipe'));
    } catch (Throwable $e) {
        $filas = [];
    }
}

avisos_marcar_vistos($uid);

render('avisos', [
    'titulo' => 'Avisos',
    'voltar' => url('/'),
    'resumo' => $resumo,
    'lista' => $lista,
    'noticias' => $noticias,
    'filas' => $filas,
]);
