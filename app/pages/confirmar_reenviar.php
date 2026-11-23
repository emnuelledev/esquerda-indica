<?php
/**
 * Pedir um novo link de confirmação. A resposta é sempre a mesma, exista ou não um cadastro
 * aguardando confirmação com o e-mail informado.
 */
if (usuario_atual()) redirect('/');

if (is_post()) {
    $email = mb_strtolower(trim((string)input('email')));
    $okIp = limite_consumir('reenviar_confirmacao_ip', ip(), 10, 60);
    $okEmail = $okIp && filter_var($email, FILTER_VALIDATE_EMAIL) && limite_consumir('reenviar_confirmacao', $email, 3, 60);
    if (!$okIp) {
        flash('erro', 'Muitos pedidos a partir desta conexão. Tente de novo em uma hora.');
        redirect('confirmar-email/reenviar');
    }
    if ($okEmail) {
        $u = one("SELECT * FROM usuarios WHERE email = ? AND status = 'pendente'", [$email]);
        if ($u) enviar_confirmacao_email($u);
    }
    $_SESSION['cadastro_email'] = $email;
    flash('sucesso', 'Se houver um cadastro aguardando confirmação com este e-mail, enviamos um novo link.');
    redirect('cadastro/enviado');
}

render('confirmar_reenviar', [
    'titulo' => 'Novo link de confirmação',
    'voltar' => url('entrar'),
    'semAbas' => true,
    'email' => (string)($_SESSION['cadastro_email'] ?? ''),
]);
