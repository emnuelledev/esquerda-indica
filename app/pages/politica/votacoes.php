<?php
/**
 * Votações sincronizadas da Câmara e do Senado, em ordem cronológica, com filtros de Casa, período e proposição.
 */
$u = central_acesso();
$data = fn($s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$s) && strtotime((string)$s) ? (string)$s : '';
$f = [
    'casa' => in_array(input('casa'), ['camara', 'senado'], true) ? (string)input('casa') : '',
    'de' => $data(input('de')),
    'ate' => $data(input('ate')),
    'resultado' => isset(CENTRAL_RESULTADOS[(string)input('resultado')]) ? (string)input('resultado') : '',
    'proposicao' => mb_substr(trim(preg_replace('/[^\p{L}\p{N} \/\-]/u', ' ', (string)input('proposicao'))), 0, 40),
];
$w = ['1'];
$p = [];
if ($f['casa']) { $w[] = 'casa = ?'; $p[] = $f['casa']; }
if ($f['de']) { $w[] = 'data >= ?'; $p[] = $f['de']; }
if ($f['ate']) { $w[] = 'data <= ?'; $p[] = $f['ate']; }
if ($f['resultado']) { $w[] = 'resultado = ?'; $p[] = $f['resultado']; }
if ($f['proposicao'] !== '') { $w[] = 'proposicao LIKE ?'; $p[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['proposicao']) . '%'; }
$where = implode(' AND ', $w);
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 30;

render('politica/votacoes', [
    'titulo' => 'Votações',
    'voltar' => url('politica'),
    'aba' => 'politica',
    'f' => $f,
    'total' => (int)val("SELECT COUNT(*) FROM cp_votacoes WHERE $where", $p),
    'votacoes' => all("SELECT * FROM cp_votacoes WHERE $where ORDER BY data DESC, id DESC LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina), $p),
    'pagina' => $pagina,
    'porPagina' => $porPagina,
    'sinc' => ['camara' => central_ultima_sincronizacao('camara'), 'senado' => central_ultima_sincronizacao('senado')],
]);
