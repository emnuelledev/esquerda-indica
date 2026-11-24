<?php
$eu = exigir_login();
$r = favoritos_da_pessoa($eu);

render('conta_salvos', [
    'titulo' => 'Salvos',
    'voltar' => url($eu['papel'] === 'admin' ? 'admin' : 'conta'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'u' => $eu,
    'grupos' => $r['grupos'],
    'fora' => $r['fora'],
]);
