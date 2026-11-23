<?php
/**
 * Link de confirmação enviado por e-mail (/confirmar-email?t=...). Confirma, ativa a conta e já entra.
 */
$u = confirmar_email_token((string)input('t'));
if (!$u) {
    render('erro', ['titulo' => 'Link expirado', 'texto' => 'Este link de confirmação não vale mais. Peça um novo e use o mais recente que chegar.', 'semAbas' => true,
        'acao' => ['Pedir novo link', url('confirmar-email/reenviar')]]);
}

unset($_SESSION['cadastro_email']);
historico((int)$u['id'], label_usuario($u), 'cadastro', 'Confirmou o e-mail', null, 'usuario');
fazer_login($u);
flash('sucesso', 'E-mail confirmado. Seu perfil já aparece nas buscas.');
redirect('/');
