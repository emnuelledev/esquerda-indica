<?php /** @var string $email */ ?>
<div class="acesso">
  <h1 class="acesso-titulo">Confira seu e-mail</h1>
  <p class="acesso-sub">
    Enviamos uma mensagem para <?= $email !== '' ? '<strong>' . e($email) . '</strong>' : 'o e-mail informado' ?>.
    Clique no link dela para confirmar e entrar. Ele vale por 48 horas. Olhe também a caixa de spam.
  </p>
  <p class="acesso-sub">Se este e-mail já tiver uma conta, a mensagem explica como entrar.</p>
  <div class="form">
    <a class="botao botao-primario botao-bloco" href="<?= e(url('entrar')) ?>">Ir para entrar</a>
    <a class="botao botao-secundario botao-bloco" href="<?= e(url('confirmar-email/reenviar')) ?>"><?= icon('enviar') ?> Não chegou? Pedir novo link</a>
  </div>
  <p class="acesso-rodape texto-pequeno">Seu perfil só aparece nas buscas depois da confirmação. Cadastros não confirmados são apagados em 7 dias.</p>
</div>
