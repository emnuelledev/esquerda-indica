<?php
$eu = exigir_admin();

if (is_post()) {
    try {
        recomendacao_decidir($eu, (int)input('id'), (string)input('decisao'), (string)input('motivo'));
        flash('sucesso', ['aprovar' => 'Recomendação publicada.', 'rejeitar' => 'Recomendação recusada.', 'manter' => 'Recomendação mantida.', 'remover' => 'Recomendação removida.'][(string)input('decisao')] ?? 'Feito.');
    } catch (DomainException $e) {
        flash('erro', $e->getMessage());
    }
    redirect('admin/recomendacoes');
}

render('admin/recomendacoes', [
    'titulo' => 'Recomendações',
    'voltar' => url('admin'),
    'aba' => 'admin',
    'fila' => recomendacoes_fila(),
    'ativas' => recomendacoes_ativas(),
]);
