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
if ($f['cidade'] && !$f['estado']) $f['estado'] = (int)val('SELECT estado_id FROM cidades WHERE id = ?', [$f['cidade']]);
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 20;

[$w, $p] = comunidade_where($tipo, $f);
$total = (int)val("SELECT COUNT(*) FROM {$t['tabela']} x WHERE $w", $p);
$itens = all(comunidade_select($tipo) . " WHERE $w ORDER BY x.publicado_em DESC, x.id DESC LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina), $p);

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
    'opcoes' => ['categorias' => $categorias, 'estados' => dados_estados_js()],
    'rotulos' => [
        'categoria' => $rotuloCat,
        'estado' => $f['estado'] ? (string)val('SELECT nome FROM estados WHERE id = ?', [$f['estado']]) : '',
        'cidade' => $f['cidade'] ? (string)val('SELECT nome FROM cidades WHERE id = ?', [$f['cidade']]) : '',
    ],
]);
