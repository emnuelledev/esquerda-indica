<?php
/** Cartão de uma chamada de voluntariado. @var array $c */
$restam = chamada_vagas_restantes($c);
?>
<a class="com-cartao" href="<?= e(url('voluntariado/' . $c['id'])) ?>">
  <span class="com-cartao-img vazia" aria-hidden="true"><?= icon('maos') ?></span>
  <span class="com-cartao-corpo">
    <span class="com-cartao-nome"><?= e($c['titulo']) ?></span>
    <span class="com-cartao-resumo"><?= icon($c['quando_em'] ? 'calendario' : 'relogio') ?> <?= e(chamada_quando($c)) ?></span>
    <span class="vaga-meta" style="margin:8px 0 0">
      <span class="etiqueta etiqueta-vermelha"><?= e(CHAMADA_TIPOS[$c['tipo']]['rotulo']) ?></span>
      <span class="etiqueta"><?= icon('local') ?> <?= e(chamada_local($c)) ?></span>
      <?php if ($restam !== null): ?><span class="etiqueta<?= $restam === 0 ? ' etiqueta-preta' : '' ?>"><?= $restam === 0 ? 'Vagas preenchidas' : ($restam === 1 ? '1 vaga' : "$restam vagas") ?></span><?php endif; ?>
    </span>
    <span class="com-cartao-resumo" style="margin-top:6px"><?= e($c['iniciativa_nome'] ?: $c['organizacao_nome']) ?></span>
  </span>
</a>
