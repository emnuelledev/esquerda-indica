<?php
/**
 * Comunidade: apresentação, busca em todos os tipos e os conteúdos publicados mais recentes.
 */
$u = comunidade_acesso();
$q = mb_substr(trim((string)input('q')), 0, 80);

$secoes = [];
foreach (['evento', 'iniciativa', 'organizacao'] as $tipo) {
    $t = comunidade_tipo($tipo);
    [$w, $p] = comunidade_where($tipo, ['q' => $q]);
    // Eventos: só os próximos, do mais perto para o mais longe
    $ordem = $tipo === 'evento' ? 'x.inicio_em ASC, x.id ASC' : 'x.publicado_em DESC, x.id DESC';
    $secoes[$tipo] = [
        'total' => (int)val("SELECT COUNT(*) FROM {$t['tabela']} x WHERE $w", $p),
        'itens' => all(comunidade_select($tipo) . " WHERE $w ORDER BY $ordem LIMIT 4", $p),
    ];
}

$chamadasAbertas = 0;
if (voluntariado_ativo()) {
    try {
        [$w, $p] = chamadas_where([]);
        $chamadasAbertas = (int)val('SELECT COUNT(*) FROM (' . CHAMADA_SELECT . " WHERE $w) t", $p);
    } catch (Throwable $e) {
        $chamadasAbertas = 0;
    }
}

render('comunidade/inicio', [
    'chamadasAbertas' => $chamadasAbertas,
    'titulo' => 'Comunidade',
    'aba' => 'comunidade',
    'u' => $u,
    'q' => $q,
    'secoes' => $secoes,
]);
