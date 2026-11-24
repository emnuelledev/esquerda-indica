<?php
$eu = exigir_admin();

if (is_post()) {
    try {
        chamada_decidir($eu, (int)input('id'), (string)input('decisao'), (string)input('motivo'));
        flash('sucesso', ['aprovar' => 'Chamada aprovada e aberta.', 'rejeitar' => 'Chamada recusada.', 'remover' => 'Chamada removida. As pessoas inscritas foram avisadas.'][(string)input('decisao')] ?? 'Feito.');
    } catch (DomainException $e) {
        flash('erro', $e->getMessage());
    }
    redirect('admin/voluntariado', input('ver') === 'abertas' ? ['ver' => 'abertas'] : []);
}

$ver = input('ver') === 'abertas' ? 'abertas' : 'pendentes';
render('admin/voluntariado', [
    'titulo' => 'Mutirões e voluntariado',
    'voltar' => url('admin'),
    'aba' => 'admin',
    'ver' => $ver,
    'lista' => chamadas_fila($ver === 'abertas' ? 'aberta' : 'pendente'),
    'nPend' => chamadas_pendencias(),
]);
