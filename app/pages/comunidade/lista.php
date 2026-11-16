<?php
/**
 * Lista pública de um tipo da Comunidade, com busca e filtros. Incluída pelas páginas lista_*.php,
 * que definem $tipo.
 * @var string $tipo
 */
$u = comunidade_acesso();
$t = comunidade_tipo($tipo);

$f = [
    'q'         => mb_substr(trim((string)input('q')), 0, 80),
    'categoria' => (int)input('categoria', 0),
    'estado'    => (int)input('estado', 0),
    'cidade'    => (int)input('cidade', 0),
];
if ($tipo === 'evento') {
    $f['ver'] = input('ver') === 'encerrados' ? 'encerrados' : '';
    $f['modalidade'] = isset(EVENTO_MODALIDADES[(string)input('modalidade')]) ? (string)input('modalidade') : '';
    $f['periodo'] = in_array(input('periodo'), ['hoje', 'semana', 'mes'], true) ? (string)input('periodo') : '';
}
if ($f['cidade'] && !$f['estado']) $f['estado'] = (int)val('SELECT estado_id FROM cidades WHERE id = ?', [$f['cidade']]);
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 20;

[$w, $p] = comunidade_where($tipo, $f);
$ordem = $tipo !== 'evento' ? 'x.publicado_em DESC, x.id DESC' : ($f['ver'] === 'encerrados' ? 'x.inicio_em DESC, x.id DESC' : 'x.inicio_em ASC, x.id ASC');
$total = (int)val("SELECT COUNT(*) FROM {$t['tabela']} x WHERE $w", $p);
$itens = all(comunidade_select($tipo) . " WHERE $w ORDER BY $ordem LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina), $p);

$categorias = comunidade_categorias($tipo);
$rotuloCat = '';
foreach ($categorias as $c) if ((int)$c['v'] === $f['categoria']) $rotuloCat = $c['t'];

render('comunidade/lista', [
    'titulo' => $t['plural'],
    'voltar' => url('comunidade'),
    'aba' => 'comunidade',
    'u' => $u,
    'tipo' => $tipo,
    'f' => $f,
    'total' => $total,
    'itens' => $itens,
    'pagina' => $pagina,
    'porPagina' => $porPagina,
    'opcoes' => [
        'categorias' => $categorias,
        'estados' => dados_estados_js(),
        'modalidades' => array_map(fn($k, $v) => ['v' => $k, 't' => $v], array_keys(EVENTO_MODALIDADES), EVENTO_MODALIDADES),
        'periodos' => [['v' => 'hoje', 't' => 'Hoje'], ['v' => 'semana', 't' => 'Próximos 7 dias'], ['v' => 'mes', 't' => 'Próximos 30 dias']],
    ],
    'rotulos' => [
        'modalidade' => EVENTO_MODALIDADES[$f['modalidade'] ?? ''] ?? '',
        'periodo' => ['hoje' => 'Hoje', 'semana' => 'Próximos 7 dias', 'mes' => 'Próximos 30 dias'][$f['periodo'] ?? ''] ?? '',
        'categoria' => $rotuloCat,
        'estado' => $f['estado'] ? (string)val('SELECT nome FROM estados WHERE id = ?', [$f['estado']]) : '',
        'cidade' => $f['cidade'] ? (string)val('SELECT nome FROM cidades WHERE id = ?', [$f['cidade']]) : '',
    ],
]);
