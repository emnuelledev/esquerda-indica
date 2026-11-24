<?php
// Escrever, editar ou apagar a própria recomendação para um perfil.
$eu = exigir_login();
$p = carregar_perfil((int)$param);
if (!$p || $p['papel'] !== 'usuario' || $p['status'] !== 'ativo' || !recomendacoes_ativas()) nao_encontrado();
$minha = recomendacao_da_pessoa((int)$p['id'], (int)$eu['id']);
if (!recomendacao_pode_escrever($eu, $p) || ($minha['status'] ?? '') === 'removida') redirect('p/' . $p['id']);

if (is_post()) {
    if (input('acao') === 'apagar') {
        recomendacao_apagar($eu, (int)$p['id']);
        flash('sucesso', 'Sua recomendação foi apagada.');
        redirect('p/' . $p['id']);
    }
    $texto = (string)input('texto');
    try {
        recomendacao_salvar($eu, $p, $texto);
        flash('sucesso', 'Recomendação enviada. Ela aparece no perfil depois da análise da equipe.');
        redirect('p/' . $p['id']);
    } catch (DomainException $e) {
        guardar_form(['texto' => $texto], ['texto' => $e->getMessage()]);
        redirect('p/' . $p['id'] . '/recomendar');
    }
}

render('recomendar', [
    'titulo' => 'Recomendar',
    'voltar' => url('p/' . $p['id']),
    'aba' => 'buscar',
    'p' => $p,
    'minha' => $minha,
]);
