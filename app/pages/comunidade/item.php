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
$analises = [];
if ($podeEditar || pode_moderar($u)) {
    // Histórico de envios e decisões, para quem mantém o conteúdo (sem o nome de quem moderou)
    $analises = array_values(array_filter(comunidade_revisoes($tipo, (int)$item['id']), fn($r) => $r['status'] !== 'rascunho'));
    $ultima = comunidade_revisoes($tipo, (int)$item['id'])[0] ?? null;
}

// Relações: só conteúdo publicado aparece
$organizacao = null;
$iniciativa = null;
$iniciativas = [];
$eventos = [];
if ($tipo !== 'organizacao' && $x['organizacao_id']) {
    $organizacao = one(comunidade_select('organizacao', 'x') . ' WHERE x.id = ? AND ' . comunidade_sql_visivel('x'), [$x['organizacao_id']]);
}
if ($tipo === 'evento' && $x['iniciativa_id']) {
    $iniciativa = one(comunidade_select('iniciativa', 'x') . ' WHERE x.id = ? AND ' . comunidade_sql_visivel('x'), [$x['iniciativa_id']]);
}
if ($tipo === 'organizacao') {
    $iniciativas = all(comunidade_select('iniciativa', 'x') . ' WHERE x.organizacao_id = ? AND ' . comunidade_sql_visivel('x') . ' ORDER BY x.nome LIMIT 50', [$x['id']]);
}
if ($tipo !== 'evento') {
    // Próximos eventos ligados a esta organização ou iniciativa
    $eventos = all(comunidade_select('evento', 'x') . ' WHERE x.' . comunidade_tipo($tipo)['coluna'] . ' = ? AND ' . comunidade_sql_visivel('x')
        . ' AND NOT ' . evento_sql_encerrado('x') . ' ORDER BY x.inicio_em LIMIT 20', [$x['id']]);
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
    'analises' => $analises,
    'organizacao' => $organizacao,
    'iniciativa' => $iniciativa,
    'iniciativas' => $iniciativas,
    'eventos' => $eventos,
    'chamadas' => $item['status'] === 'publicado' ? chamadas_do_item($tipo, (int)$x['id']) : [],
]);
