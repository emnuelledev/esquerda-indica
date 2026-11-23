<?php
/** Cartão de votação sincronizada. @var array $v */
$q = ['casa' => $v['casa'], 'id' => $v['id_externo']] + ($v['casa'] === 'senado' ? ['data' => $v['data']] : []);
?>
<a class="cp-votacao" href="<?= e(url('politica/votacao', $q)) ?>">
  <span class="vaga-meta" style="margin:0 0 6px">
    <span class="etiqueta etiqueta-preta"><?= e(central_casa_nome($v['casa'])) ?></span>
    <span class="etiqueta<?= $v['resultado'] === 'aprovada' ? ' etiqueta-verde' : ($v['resultado'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(CENTRAL_RESULTADOS[$v['resultado']]) ?></span>
    <?php if ($v['proposicao']): ?><span class="etiqueta"><?= e($v['proposicao']) ?></span><?php endif; ?>
  </span>
  <span class="cp-votacao-desc"><?= e(mb_strimwidth((string)$v['descricao'], 0, 220, '…')) ?></span>
  <span class="cp-noticia-meta"><?= e(data_br($v['data'])) ?><?= $v['orgao'] ? ', ' . e($v['orgao']) : '' ?></span>
</a>
