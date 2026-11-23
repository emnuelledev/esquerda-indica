<?php
/**
 * Notícias publicadas pela curadoria, com filtros de categoria, fonte e texto.
 */
$u = central_acesso();
$f = [
    'q' => mb_substr(trim((string)input('q')), 0, 80),
    'categoria' => (int)input('categoria', 0),
    'fonte' => (int)input('fonte', 0),
];
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 20;
[$w, $p] = central_where_publicas($f);
$total = (int)val("SELECT COUNT(*) FROM cp_noticias n WHERE $w", $p);
$categorias = all('SELECT id, nome FROM cp_categorias WHERE ativo = 1 ORDER BY ordem, nome');
$fontes = all("SELECT DISTINCT fo.id, fo.nome FROM cp_fontes fo JOIN cp_noticias n ON n.fonte_id = fo.id AND n.status = 'publicada' ORDER BY fo.nome");

render('politica/noticias', [
    'titulo' => 'Notícias',
    'voltar' => url('politica'),
    'aba' => 'politica',
    'f' => $f,
    'total' => $total,
    'noticias' => central_noticias_publicadas($f, $porPagina, ($pagina - 1) * $porPagina),
    'pagina' => $pagina,
    'porPagina' => $porPagina,
    'categorias' => $categorias,
    'fontes' => $fontes,
]);
