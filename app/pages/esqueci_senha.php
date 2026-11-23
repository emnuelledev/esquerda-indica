<?php
if (usuario_atual()) redirect('conta/senha');

$enviado = false;
if (is_post()) {
    $email = mb_strtolower(trim((string)input('email')));
    // Limite próprio, separado do login: pedir link de senha não deve bloquear a entrada de ninguém
    if (!limite_consumir('esqueci_senha_ip', ip(), 10, 60)) {
        flash('erro', 'Muitos pedidos a partir desta conexão. Tente de novo em uma hora.');
        redirect('esqueci-senha');
    }
    // Por e-mail, o excesso é ignorado em silêncio: a resposta continua a mesma
    $dentroDoLimite = limite_consumir('esqueci_senha', $email, 3, 60);
    $u = $dentroDoLimite && filter_var($email, FILTER_VALIDATE_EMAIL) ? one("SELECT * FROM usuarios WHERE email = ? AND status = 'ativo'", [$email]) : null;
    if ($u) {
        $token = bin2hex(random_bytes(32));
        q('UPDATE senha_tokens SET usado = 1 WHERE usuario_id = ?', [$u['id']]);
        q('INSERT INTO senha_tokens (usuario_id, token_hash, expira_em) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)', [$u['id'], hash('sha256', $token)]);
        $link = url_absoluta('redefinir-senha') . '?t=' . $token;
        $html = email_modelo(
            'Crie uma nova senha',
            'Recebemos um pedido para trocar a senha da sua conta. O link abaixo vale por 1 hora. Se não foi você, ignore este e-mail.',
            'Criar nova senha',
            $link
        );
        enviar_email($u['email'], 'Nova senha | Esquerda Indica', $html);
        historico((int)$u['id'], label_usuario($u), 'senha_pedido', 'Pediu link para criar nova senha', null, 'usuario');
    }
    $enviado = true;
}

render('esqueci_senha', ['titulo' => 'Recuperar senha', 'voltar' => url('entrar'), 'semAbas' => true, 'enviado' => $enviado]);
