<?php
/** Histórico de análises de um item, para a moderação. @var array $historico @var int $atual */
?>
<?php if (!$historico): ?>
  <p class="texto-fraco">Nenhum envio ainda.</p>
<?php endif; ?>
<?php foreach ($historico as $h): $mod = $h['decidido_por'] ? (string)val('SELECT responsavel FROM usuarios WHERE id = ?', [$h['decidido_por']]) : ''; ?>
  <div class="registro">
    <div class="registro-topo">
      <span class="registro-titulo">
        <span class="etiqueta<?= $h['status'] === 'aprovada' ? ' etiqueta-verde' : ($h['status'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(COMUNIDADE_REVISAO_STATUS[$h['status']] ?? $h['status']) ?></span>
        <?= $h['primeiro_envio'] ? 'Envio' : 'Alteração' ?><?= (int)$h['id'] === $atual ? ' (esta)' : '' ?>
      </span>
      <span class="registro-data"><?= e(data_br($h['enviado_em'] ?: $h['criado_em'], true)) ?></span>
    </div>
    <p class="registro-texto">
      <?php if ($h['decidido_em']): ?>Decidido em <?= e(data_br($h['decidido_em'], true)) ?><?= $mod !== '' ? ' por ' . e($mod) : '' ?>.<?php endif; ?>
      <?php if ($h['justificativa']): ?> <?= $h['status'] === 'rejeitada' ? 'Motivo' : 'Observação' ?>: <?= e($h['justificativa']) ?><?php endif; ?>
      <?php if ((int)$h['id'] !== $atual && $h['status'] !== 'rascunho'): ?> <a class="link" href="<?= e(url('admin/comunidade/revisoes/' . $h['id'])) ?>">Abrir</a><?php endif; ?>
    </p>
  </div>
<?php endforeach; ?>
