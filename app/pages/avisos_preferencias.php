<?php
// O que aparece no sino: a pessoa liga e desliga os canais opcionais.
$eu = exigir_login();
$canais = avisos_canais_da_pessoa($eu);

if (is_post()) {
    $marcados = array_values(array_filter((array)($_POST['canais'] ?? []), 'is_string'));
    try {
        avisos_salvar_preferencias($eu, $marcados);
        flash('sucesso', 'Preferências salvas.');
    } catch (Throwable $e) {
        flash('erro', 'Não foi possível salvar agora. Tente de novo em instantes.');
    }
    redirect('avisos/preferencias');
}

render('avisos_preferencias', [
    'titulo' => 'O que aparece no sino',
    'voltar' => url('avisos'),
    'canais' => $canais,
    'desligados' => avisos_desligados((int)$eu['id']),
]);
