<?php
/**
 * Depois do cadastro com confirmação de e-mail. A mesma tela aparece para e-mail novo e para
 * e-mail que já tem conta, para não revelar quem faz parte da rede.
 */
if (usuario_atual()) redirect('/');
$email = (string)($_SESSION['cadastro_email'] ?? '');

render('cadastro_enviado', [
    'titulo' => 'Confirme seu e-mail',
    'semAbas' => true,
    'email' => $email,
]);
