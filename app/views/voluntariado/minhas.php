<?php
/** @var array $inscricoes @var array $chamadas @var array $donos */
?>
<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Minhas inscrições</h2><a class="secao-link" href="<?= e(url('voluntariado')) ?>">Ver chamadas</a></div>
  <?php if (!$inscricoes): ?>
    <p class="texto-fraco">Você ainda não se inscreveu em nenhum mutirão ou voluntariado.</p>
  <?php else: ?>
    <div class="com-lista">
      <?php foreach ($inscricoes as $c): ?>
        <div>
          <?php partial('voluntariado/cartao', ['c' => $c]); ?>
          <?php if (!chamada_visivel($c)): [$sit] = chamada_situacao($c); ?><p class="campo-ajuda" style="margin:4px 0 0 4px"><?= e($c['status'] === 'aberta' ? $sit : CHAMADA_STATUS[$c['status']]) ?>.</p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Chamadas que organizo</h2></div>
  <?php if (!$chamadas): ?>
    <p class="texto-fraco">Nenhuma chamada aberta por você ou pelas organizações que você representa.</p>
  <?php endif; ?>
  <?php foreach ($chamadas as $c): [$sit, $cls] = chamada_situacao($c); ?>
    <a class="registro" href="<?= e(url('voluntariado/' . $c['id'])) ?>">
      <span class="registro-topo">
        <span class="registro-titulo"><span class="<?= e($cls) ?>"><?= e($sit) ?></span> <?= e($c['titulo']) ?></span>
        <span class="registro-data"><?= (int)$c['inscritos'] === 1 ? '1 inscrição' : (int)$c['inscritos'] . ' inscrições' ?></span>
      </span>
      <span class="registro-texto"><?= e($c['iniciativa_nome'] ?: $c['organizacao_nome']) ?>, <?= e(chamada_quando($c)) ?></span>
    </a>
  <?php endforeach; ?>

  <?php if ($donos): ?>
    <h3 class="campo-rotulo" style="margin-top:18px">Pedir voluntários para</h3>
    <nav class="menu">
      <?php foreach ($donos as $d): ?>
        <a class="menu-item" href="<?= e(url('conta/voluntariado/nova', [$d['tipo'] => $d['id']])) ?>"><?= icon($d['tipo'] === 'organizacao' ? 'predio' : 'comunidade') ?><span><?= e($d['nome']) ?></span><?= icon('mais') ?></a>
      <?php endforeach; ?>
    </nav>
  <?php else: ?>
    <p class="campo-ajuda" style="margin-top:12px">Para pedir voluntários, você precisa manter uma iniciativa ou organização publicada na Comunidade.</p>
  <?php endif; ?>
</section>
