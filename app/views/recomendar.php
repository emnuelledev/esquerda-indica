<?php
/** @var array $p @var ?array $minha */
$nome = nome_exibicao($p);
?>
<section class="secao">
  <a class="cartao cartao-perfil" href="<?= e(url('p/' . $p['id'])) ?>">
    <?= avatar($p) ?>
    <div style="flex:1;min-width:0">
      <p class="item-nome"><?= e($nome) ?></p>
      <p class="item-linha"><?= e(servico_label($p)) ?></p>
    </div>
  </a>
</section>

<form method="post" action="<?= e(url('p/' . $p['id'] . '/recomendar')) ?>" class="form secao">
  <?= csrf_field() ?>
  <div class="campo<?= tem_erro('texto') ?>">
    <label class="campo-rotulo" for="r-texto">Como foi o serviço?</label>
    <textarea class="entrada" id="r-texto" name="texto" rows="6" maxlength="600" data-obrigatorio data-contador><?= e(old('texto', $minha['texto'] ?? '')) ?></textarea>
    <?= erro('texto') ?>
    <p class="campo-ajuda">De 20 a 600 caracteres, sem links. Conte o que foi feito e como foi o atendimento. Seu nome aparece junto, com link para o seu perfil.</p>
  </div>
  <div class="aviso"><?= icon('info') ?><p>A equipe lê antes de publicar. <?= $minha ? 'Editar manda de novo para a análise, e a versão publicada sai do ar até lá.' : '' ?> Você pode apagar a sua recomendação quando quiser.</p></div>
  <button type="submit" class="botao botao-primario botao-bloco"><?= icon('enviar') ?> Enviar para análise</button>
</form>

<?php if ($minha): ?>
<form method="post" action="<?= e(url('p/' . $p['id'] . '/recomendar')) ?>" class="secao">
  <?= csrf_field() ?>
  <input type="hidden" name="acao" value="apagar">
  <button type="submit" class="botao botao-secundario botao-bloco perigo"><?= icon('lixeira') ?> Apagar minha recomendação</button>
</form>
<?php endif; ?>
