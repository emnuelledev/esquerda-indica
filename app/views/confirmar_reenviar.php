<?php /** @var string $email */ ?>
<div class="acesso">
  <h1 class="acesso-titulo">Novo link de confirmação</h1>
  <p class="acesso-sub">Informe o e-mail usado no cadastro. Se ele estiver aguardando confirmação, enviamos um novo link.</p>
  <form method="post" action="<?= e(url('confirmar-email/reenviar')) ?>" class="form">
    <?= csrf_field() ?>
    <div class="campo">
      <label class="campo-rotulo" for="c-email">E-mail</label>
      <div class="entrada-grupo"><?= icon('email') ?><input class="entrada" type="email" id="c-email" name="email" value="<?= e($email) ?>" autocomplete="email" inputmode="email" autocapitalize="none" placeholder="voce@email.com" data-obrigatorio></div>
    </div>
    <button type="submit" class="botao botao-primario botao-bloco"><?= icon('enviar') ?> Enviar novo link</button>
  </form>
  <p class="acesso-rodape texto-pequeno">Não chegou de jeito nenhum? A administração também pode confirmar seu cadastro.</p>
</div>
