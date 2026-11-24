<?php
// A dona do perfil pede para a equipe rever uma recomendação publicada nele.
$eu = exigir_login();
if (!is_post()) redirect('p/' . $eu['id']);
try {
    recomendacao_denunciar($eu, (int)input('id'), (string)input('motivo'));
    flash('sucesso', 'Enviado. A equipe vai rever esta recomendação.');
} catch (DomainException $e) {
    flash('erro', $e->getMessage());
}
header('Location: ' . url('p/' . $eu['id']) . '#recomendacoes', true, 303);
exit;
