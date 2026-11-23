<?php
/**
 * Página de uma votação (?casa=camara&id=N-N ou ?casa=senado&id=N&data=AAAA-MM-DD), com os votos nominais quando a API traz.
 */
$u = central_acesso();
$casa = (string)input('casa');
$id = (string)input('id');
if ($casa === 'camara' ? !preg_match('/^\d{1,10}-\d{1,6}$/', $id) : ($casa !== 'senado' || !preg_match('/^\d{1,10}$/', $id))) nao_encontrado();

$v = null;
$erro = null;
if (!limite_consumir('central_busca', ip(), 60, 10)) {
    $erro = 'Muitas consultas em pouco tempo a partir desta conexão. Aguarde alguns minutos.';
} else {
    try {
        $v = $casa === 'camara' ? camara_votacao($id) : senado_votacao($id, (string)input('data'));
    } catch (CentralHttpErro $e) {
        $erro = str_contains($e->getMessage(), 'não encontrad') || str_contains($e->getMessage(), 'inválido') ? 'Votação não encontrada na base oficial.' : 'A API oficial não respondeu agora. Tente de novo em alguns minutos.';
    }
}

// Contagem a partir da lista oficial de votos nominais (quando existe). Não substitui o placar oficial.
$contagem = [];
foreach ($v['votos'] ?? [] as $x) {
    $k = $x['voto'] !== '' ? $x['voto'] : 'Não informado';
    $contagem[$k] = ($contagem[$k] ?? 0) + 1;
}
arsort($contagem);

render('politica/votacao', [
    'titulo' => 'Votação',
    'voltar' => url('politica/votacoes'),
    'aba' => 'politica',
    'casa' => $casa,
    'v' => $v,
    'erro' => $erro,
    'contagem' => $contagem,
]);
