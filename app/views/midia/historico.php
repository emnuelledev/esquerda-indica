<?php /** @var array $lista @var bool $temMais @var int $pagina @var bool $sistema */ ?>
<section class="secao" style="padding-top:14px">
  <nav class="chips chips-rolagem">
    <a class="chip<?= $sistema ? '' : ' ativo' ?>" href="<?= e(url('midia/historico')) ?>">Decisões da curadoria</a>
    <a class="chip<?= $sistema ? ' ativo' : '' ?>" href="<?= e(url('midia/historico', ['sistema' => '1'])) ?>">Incluir ações automáticas</a>
  </nav>
</section>
<section class="secao" style="padding-top:16px">
  <?php if (!$lista): ?><p class="texto-fraco">Nenhuma decisão registrada ainda.</p><?php endif; ?>
  <?php foreach ($lista as $d): ?>
    <div class="registro">
      <div class="registro-topo">
        <span class="registro-titulo"><?= e(str_replace('_', ' ', $d['acao'])) ?><?= $d['para_status'] && isset(CP_STATUS[$d['para_status']]) ? ': ' . e(CP_STATUS[$d['para_status']]) : '' ?></span>
        <span class="registro-data"><?= e(data_br($d['criado_em'], true)) ?></span>
      </div>
      <p class="registro-texto">
        <?= $d['usuario_id'] ? e($d['usuario_nome'] ?? 'Conta excluída') : 'Sistema' ?>.
        <?php if ($d['noticia_id']): ?><a class="link" href="<?= e(url('midia/noticia', ['id' => $d['noticia_id']])) ?>"><?= e(mb_strimwidth((string)$d['noticia'], 0, 90, '…')) ?></a><?php elseif ($d['fonte']): ?>Fonte: <?= e($d['fonte']) ?><?php endif; ?>
        <?= $d['justificativa'] ? '<br>' . e($d['justificativa']) : '' ?>
      </p>
    </div>
  <?php endforeach; ?>
  <?php if ($pagina > 1 || $temMais): ?>
    <nav class="paginacao">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url('midia/historico', ['pagina' => $pagina - 1, 'sistema' => $sistema ? '1' : ''])) ?>"><?= icon('voltar') ?> Mais recentes</a><?php endif; ?>
      <?php if ($temMais): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('midia/historico', ['pagina' => $pagina + 1, 'sistema' => $sistema ? '1' : ''])) ?>">Mais antigas <?= icon('seta') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
