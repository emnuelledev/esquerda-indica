<?php
/**
 * Botão Salvar / Salvo. Sem login, leva para entrar.
 * @var ?array $u @var string $tipo @var int $id @var string $classe (opcional)
 */
$classe = $classe ?? 'botao botao-secundario';
$salvo = favorito_salvo($u, $tipo, (int)$id);
?>
<?php if ($u): ?>
  <form method="post" action="<?= e(url('salvos')) ?>" class="form-salvar">
    <?= csrf_field() ?>
    <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <button type="submit" class="<?= e($classe) ?><?= $salvo ? ' salvo' : '' ?>" aria-pressed="<?= $salvo ? 'true' : 'false' ?>"><?= icon($salvo ? 'salvo' : 'salvar') ?><?= $salvo ? 'Salvo' : 'Salvar' ?></button>
  </form>
<?php else: ?>
  <a class="<?= e($classe) ?>" href="<?= e(url('entrar')) ?>"><?= icon('salvar') ?>Salvar</a>
<?php endif; ?>
