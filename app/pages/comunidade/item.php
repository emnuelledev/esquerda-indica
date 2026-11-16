<?php
/**
 * Página de um item da Comunidade. Incluída pelas páginas item_*.php, que definem $tipo.
 * Conteúdo não publicado só abre para quem edita e para a moderação (404 para os demais,
 * para não revelar que existe).
 * @var string $tipo
 * @var int $param
 */
$u = comunidade_acesso();
$t = comunidade_tipo($tipo);

$item = comunidade_item($tipo, (int)$param);
if (!$item || !comunidade_pode_ver($u, $tipo, $item)) nao_encontrado();
$x = one(comunidade_select($tipo) . ' WHERE x.id = ?', [(int)$param]);

$podeEditar = comunidade_pode_editar($u, $tipo, $item);
$ultima = null;
if ($podeEditar || pode_moderar($u)) {
    $ultima = comunidade_revisoes($tipo, (int)$item['id'])[0] ?? null;
}

// Relações: só conteúdo publicado aparece
$organizacao = null;
$iniciativas = [];
if ($tipo === 'iniciativa' && $x['organizacao_id']) {
    $organizacao = one(comunidade_select('organizacao', 'x') . ' WHERE x.id = ? AND ' . comunidade_sql_visivel('x'), [$x['organizacao_id']]);
}
if ($tipo === 'organizacao') {
    $iniciativas = all(comunidade_select('iniciativa', 'x') . ' WHERE x.organizacao_id = ? AND ' . comunidade_sql_visivel('x') . ' ORDER BY x.nome LIMIT 50', [$x['id']]);
}

render('comunidade/item', [
    'titulo' => $x['nome'],
    'voltar' => url($t['rota']),
    'aba' => 'comunidade',
    'u' => $u,
    'tipo' => $tipo,
    'x' => $x,
    'status' => $item['status'],
    'arquivadoMotivo' => $item['arquivado_motivo'],
    'podeEditar' => $podeEditar,
    'moderacao' => pode_moderar($u),
    'ultima' => $ultima,
    'organizacao' => $organizacao,
    'iniciativas' => $iniciativas,
]);
