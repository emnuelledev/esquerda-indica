<?php
/**
 * Comunidade: apresentação, busca em todos os tipos e os conteúdos publicados mais recentes.
 */
$u = comunidade_acesso();
$q = mb_substr(trim((string)input('q')), 0, 80);

$secoes = [];
foreach (['iniciativa', 'organizacao'] as $tipo) {
    $t = comunidade_tipo($tipo);
    [$w, $p] = comunidade_where($tipo, ['q' => $q]);
    $secoes[$tipo] = [
        'total' => (int)val("SELECT COUNT(*) FROM {$t['tabela']} x WHERE $w", $p),
        'itens' => all(comunidade_select($tipo) . " WHERE $w ORDER BY x.publicado_em DESC, x.id DESC LIMIT 4", $p),
    ];
}

render('comunidade/inicio', [
    'titulo' => 'Comunidade',
    'aba' => 'comunidade',
    'u' => $u,
    'q' => $q,
    'secoes' => $secoes,
]);
