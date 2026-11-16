<?php
/** @var string $tipo @var array $x */
$img = comunidade_imagem_url($x);
?>
<a class="com-cartao" href="<?= e(comunidade_url($tipo, (int)$x['id'])) ?>">
  <span class="com-cartao-img<?= $img ? '' : ' vazia' ?>" aria-hidden="true">
    <?php if ($img): ?><img src="<?= e($img) ?>" alt="" loading="lazy" width="112" height="63"><?php else: ?><?= icon($tipo === 'organizacao' ? 'predio' : 'comunidade') ?><?php endif; ?>
  </span>
  <span class="com-cartao-corpo">
    <span class="com-cartao-nome"><?= e($x['nome']) ?><?php if (($x['verificacao'] ?? '') === 'verificada'): ?> <span class="etiqueta etiqueta-verde"><?= icon('check') ?> Verificada</span><?php endif; ?></span>
    <?php if (!empty($x['resumo'])): ?><span class="com-cartao-resumo"><?= e($x['resumo']) ?></span><?php endif; ?>
    <span class="vaga-meta" style="margin:8px 0 0">
      <span class="etiqueta etiqueta-vermelha"><?= e($x['categoria_nome']) ?></span>
      <?php if ($tipo === 'organizacao'): ?><span class="etiqueta"><?= e(ORGANIZACAO_NATUREZAS[$x['natureza']] ?? '') ?></span><?php endif; ?>
      <span class="etiqueta"><?= icon('local') ?> <?= e(comunidade_local($x)) ?></span>
    </span>
  </span>
</a>
