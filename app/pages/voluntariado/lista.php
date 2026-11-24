<?php
// Mutirões e vagas de voluntariado abertos, com filtros de tipo e região.
if (!voluntariado_ativo()) nao_encontrado();
$u = comunidade_acesso();

$f = [
    'tipo'   => isset(CHAMADA_TIPOS[(string)input('tipo')]) ? (string)input('tipo') : '',
    'estado' => (int)input('estado', 0),
    'cidade' => (int)input('cidade', 0),
];
if ($f['cidade'] && !$f['estado']) $f['estado'] = (int)val('SELECT estado_id FROM cidades WHERE id = ?', [$f['cidade']]);
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 20;

[$w, $p] = chamadas_where($f);
$total = (int)val('SELECT COUNT(*) FROM (' . CHAMADA_SELECT . " WHERE $w) t", $p);
$itens = all(CHAMADA_SELECT . " WHERE $w ORDER BY ch.quando_em IS NULL, ch.quando_em, ch.decidido_em DESC
    LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina), $p);

render('voluntariado/lista', [
    'titulo' => 'Mutirões e voluntariado',
    'voltar' => url('comunidade'),
    'aba' => 'comunidade',
    'u' => $u,
    'f' => $f,
    'total' => $total,
    'itens' => $itens,
    'pagina' => $pagina,
    'porPagina' => $porPagina,
    'opcoes' => [
        'tipos' => array_map(fn($k, $v) => ['v' => $k, 't' => $v['rotulo']], array_keys(CHAMADA_TIPOS), CHAMADA_TIPOS),
        'estados' => dados_estados_js(),
    ],
    'rotulos' => [
        'tipo' => CHAMADA_TIPOS[$f['tipo']]['rotulo'] ?? '',
        'estado' => $f['estado'] ? (string)val('SELECT nome FROM estados WHERE id = ?', [$f['estado']]) : '',
        'cidade' => $f['cidade'] ? (string)val('SELECT nome FROM cidades WHERE id = ?', [$f['cidade']]) : '',
    ],
]);
