<?php
/**
 * Escolha do tipo de publicação a cadastrar.
 */
$eu = exigir_login();
if (!comunidade_pode_criar($eu)) {
    flash('erro', 'Cadastrar publicações não está disponível agora.');
    redirect('conta/publicacoes');
}

render('comunidade/nova', [
    'titulo' => 'Nova publicação',
    'voltar' => url('conta/publicacoes'),
    'aba' => 'conta',
]);
