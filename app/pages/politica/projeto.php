<?php
/**
 * Página de um projeto (?casa=camara|senado&id=N): identificação, ementa, autoria, situação, tramitação e votações.
 */
$u = central_acesso();
$casa = (string)input('casa');
$id = (string)input('id');
if (!in_array($casa, ['camara', 'senado'], true) || !preg_match('/^\d{1,10}$/', $id)) nao_encontrado();

$p = null;
$erro = null;
if (!limite_consumir('central_busca', ip(), 60, 10)) {
    $erro = 'Muitas consultas em pouco tempo a partir desta conexão. Aguarde alguns minutos.';
} else {
    try {
        $p = $casa === 'camara' ? camara_proposicao($id) : senado_processo($id);
    } catch (CentralHttpErro $e) {
        $erro = str_contains($e->getMessage(), 'não encontrad') ? 'Projeto não encontrado na base oficial.' : 'A API oficial não respondeu agora. Tente de novo em alguns minutos.';
    }
}

render('politica/projeto', [
    'titulo' => $p['identificacao'] ?? 'Projeto de lei',
    'voltar' => url('politica/projetos'),
    'aba' => 'politica',
    'casa' => $casa,
    'p' => $p,
    'erro' => $erro,
]);
