<?php
/**
 * Agenda do mês: calendário com os eventos publicados, filtros por cidade e por tema (categoria).
 * Cada evento aparece no dia em que começa, no fuso em que foi informado.
 */
$u = comunidade_acesso();

$mesIn = (string)input('mes');
$inicio = preg_match('/^(\d{4})-(\d{2})$/', $mesIn, $m) && checkdate((int)$m[2], 1, (int)$m[1]) && (int)$m[1] >= 2020 && (int)$m[1] <= 2100
    ? "{$m[1]}-{$m[2]}-01" : date('Y-m-01');
$fim = date('Y-m-d', strtotime("$inicio +1 month"));

$f = [
    'categoria' => (int)input('categoria', 0),
    'estado'    => (int)input('estado', 0),
    'cidade'    => (int)input('cidade', 0),
    'ver'       => 'todos',
];
if ($f['cidade'] && !$f['estado']) $f['estado'] = (int)val('SELECT estado_id FROM cidades WHERE id = ?', [$f['cidade']]);

[$w, $p] = comunidade_where('evento', $f);
// Um dia de folga nas pontas cobre eventos em fusos diferentes do da plataforma
$eventos = all(comunidade_select('evento') . " WHERE $w AND x.inicio_em >= ? - INTERVAL 1 DAY AND x.inicio_em < ? + INTERVAL 1 DAY
    ORDER BY x.inicio_em, x.id LIMIT 500", [...$p, $inicio, $fim]);

$porDia = [];
foreach ($eventos as $ev) {
    [$dia] = evento_no_fuso($ev['inicio_em'], (string)$ev['fuso']);
    if ($dia < $inicio || $dia >= $fim) continue;
    $porDia[$dia][] = $ev;
}

$categorias = comunidade_categorias('evento');
$rotuloCat = '';
foreach ($categorias as $c) if ((int)$c['v'] === $f['categoria']) $rotuloCat = $c['t'];

render('comunidade/agenda', [
    'titulo' => 'Agenda',
    'voltar' => url('comunidade'),
    'aba' => 'comunidade',
    'u' => $u,
    'inicio' => $inicio,
    'f' => $f,
    'porDia' => $porDia,
    'total' => array_sum(array_map('count', $porDia)),
    'opcoes' => ['categorias' => $categorias, 'estados' => dados_estados_js()],
    'rotulos' => [
        'categoria' => $rotuloCat,
        'estado' => $f['estado'] ? (string)val('SELECT nome FROM estados WHERE id = ?', [$f['estado']]) : '',
        'cidade' => $f['cidade'] ? (string)val('SELECT nome FROM cidades WHERE id = ?', [$f['cidade']]) : '',
    ],
]);
