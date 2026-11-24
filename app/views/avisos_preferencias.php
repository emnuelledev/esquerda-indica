<?php
/** @var array $canais @var array $desligados */
?>
<section class="secao">
  <p class="texto-fraco">Desligue o que você não quer ver no sino. Avisos sobre o que você publicou, pediu ou enviou para análise sempre aparecem.</p>
</section>

<form method="post" action="<?= e(url('avisos/preferencias')) ?>" class="form secao">
  <?= csrf_field() ?>
  <div class="form-bloco">
    <?php foreach ($canais as $k => $c): ?>
      <label class="chave-linha">
        <span><strong><?= e($c['rotulo']) ?></strong><br><span class="texto-fraco texto-pequeno"><?= e($c['ajuda']) ?></span></span>
        <input type="checkbox" name="canais[]" value="<?= e($k) ?>"<?= in_array($k, $desligados, true) ? '' : ' checked' ?>>
        <span class="chave" aria-hidden="true"></span>
      </label>
    <?php endforeach; ?>
  </div>
  <button type="submit" class="botao botao-primario botao-bloco"><?= icon('check') ?> Salvar</button>
</form>
