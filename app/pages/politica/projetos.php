<?php
/**
 * Busca de projetos de lei nas APIs oficiais da Câmara e do Senado, com cache.
 * Entradas validadas antes de qualquer consulta; limite de buscas por conexão.
 */
$u = central_acesso();
$f = [
    'casa' => in_array(input('casa'), ['camara', 'senado'], true) ? (string)input('casa') : '',
    'tipo' => isset(CENTRAL_TIPOS_PROPOSICAO[strtoupper((string)input('tipo'))]) ? strtoupper((string)input('tipo')) : '',
    'numero' => preg_match('/^\d{1,5}$/', (string)input('numero')) ? (string)(int)input('numero') : '',
    'ano' => preg_match('/^(19|20)\d{2}$/', (string)input('ano')) ? (string)input('ano') : '',
    'termo' => mb_substr(trim(preg_replace('/[^\p{L}\p{N} \-]/u', ' ', (string)input('termo'))), 0, 80),
];
$buscou = $f['numero'] !== '' || $f['ano'] !== '' || $f['termo'] !== '';
$resultados = [];
$erro = null;
if ($buscou) {
    if ($f['numero'] !== '' && $f['tipo'] === '') $f['tipo'] = 'PL';
    if (!limite_consumir('central_busca', ip(), 60, 10)) {
        $erro = 'Muitas buscas em pouco tempo a partir desta conexão. Aguarde alguns minutos.';
    } else {
        foreach (['camara' => 'camara_buscar', 'senado' => 'senado_buscar'] as $casa => $fn) {
            if ($f['casa'] !== '' && $f['casa'] !== $casa) continue;
            try {
                $resultados[$casa] = $fn($f);
            } catch (CentralHttpErro $e) {
                $resultados[$casa] = ['erro' => 'A API do ' . ($casa === 'camara' ? 'Câmara' : 'Senado') . ' não respondeu agora. Tente de novo em alguns minutos.'];
            }
        }
    }
}

render('politica/projetos', [
    'titulo' => 'Projetos de lei',
    'voltar' => url('politica'),
    'aba' => 'politica',
    'f' => $f,
    'buscou' => $buscou,
    'resultados' => $resultados,
    'erro' => $erro,
]);
