<?php
/** @var string $tipo @var array $x */
$img = comunidade_imagem_url($x);
$evento = $tipo === 'evento';
$encerrado = $evento && evento_encerrado($x);
?>
<a class="com-cartao<?= $encerrado ? ' encerrado' : '' ?>" href="<?= e(comunidade_url($tipo, (int)$x['id'])) ?>">
  <?php if ($evento): [$dia] = evento_no_fuso($x['inicio_em'], (string)$x['fuso']); ?>
    <span class="com-data" aria-hidden="true">
      <small><?= e(DIAS_SEMANA[(int)date('w', strtotime($dia))]) ?></small>
      <strong><?= e(date('d', strtotime($dia))) ?></strong>
      <small><?= e(['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][(int)date('n', strtotime($dia)) - 1]) ?></small>
    </span>
  <?php else: ?>
    <span class="com-cartao-img<?= $img ? '' : ' vazia' ?>" aria-hidden="true">
      <?php if ($img): ?><img src="<?= e($img) ?>" alt="" loading="lazy" width="112" height="63"><?php else: ?><?= icon($tipo === 'organizacao' ? 'predio' : 'comunidade') ?><?php endif; ?>
    </span>
  <?php endif; ?>
  <span class="com-cartao-corpo">
    <span class="com-cartao-nome"><?= e($x['nome']) ?><?php if (($x['verificacao'] ?? '') === 'verificada'): ?> <span class="etiqueta etiqueta-verde"><?= icon('check') ?> Verificada</span><?php endif; ?></span>
    <?php if ($evento): ?>
      <span class="com-cartao-resumo"><?= icon('relogio') ?> <?= e(evento_horario_curto($x)) ?></span>
    <?php elseif (!empty($x['resumo'])): ?>
      <span class="com-cartao-resumo"><?= e($x['resumo']) ?></span>
    <?php endif; ?>
    <span class="vaga-meta" style="margin:8px 0 0">
      <?php if ($encerrado): ?><span class="etiqueta etiqueta-preta">Encerrado</span><?php endif; ?>
      <?php if ($evento): ?><span class="etiqueta"><?= e(EVENTO_MODALIDADES[$x['modalidade']] ?? '') ?></span><?php endif; ?>
      <span class="etiqueta etiqueta-vermelha"><?= e($x['categoria_nome']) ?></span>
      <?php if ($tipo === 'organizacao'): ?><span class="etiqueta"><?= e(ORGANIZACAO_NATUREZAS[$x['natureza']] ?? '') ?></span><?php endif; ?>
      <?php if (($x['modalidade'] ?? '') !== 'online'): ?><span class="etiqueta"><?= icon('local') ?> <?= e(comunidade_local($x)) ?></span><?php endif; ?>
    </span>
  </span>
</a>
