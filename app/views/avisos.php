<?php
/**
 * Avisos da pessoa.
 * @var array $resumo @var array $lista @var array $noticias @var array $filas
 */
$nada = !$lista && !$noticias && !array_filter($filas, fn($f) => $f['total'] > 0);
?>
<?php if ($filas): ?>
<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Para a equipe</h2></div>
  <div class="avisos-filas">
    <?php foreach ($filas as $f): ?>
      <a class="avisos-fila" href="<?= e($f['link']) ?>">
        <?= icon($f['icone']) ?>
        <span class="avisos-fila-texto">
          <strong><?= e($f['rotulo']) ?></strong>
          <small><?= $f['total'] ? numero($f['total']) . ' esperando' : 'Nada esperando' ?><?= $f['novos'] ? ', ' . numero($f['novos']) . ($f['novos'] === 1 ? ' novo' : ' novos') : '' ?></small>
        </span>
        <?php if ($f['novos']): ?><b class="avisos-numero"><?= e(avisos_selo($f['novos'])) ?></b><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($noticias): ?>
<section class="secao">
  <div class="secao-cabeca">
    <h2 class="secao-titulo">Central Política</h2>
    <a class="secao-link" href="<?= e(url('politica/noticias')) ?>">Ver todas</a>
  </div>
  <p class="texto-fraco" style="margin-bottom:6px"><?= $resumo['central'] === 1 ? '1 notícia nova' : numero($resumo['central']) . ' notícias novas' ?> desde a sua última visita.</p>
  <?php foreach ($noticias as $n): ?>
    <a class="registro" href="<?= e($n['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">
      <span class="registro-topo">
        <span class="registro-titulo"><?= e($n['titulo']) ?></span>
        <span class="registro-data"><?= e(tempo_relativo($n['publicado_em'])) ?></span>
      </span>
      <span class="registro-texto"><?= e($n['fonte']) ?></span>
    </a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($lista): ?>
<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Seus avisos</h2></div>
  <?php foreach ($lista as $a): $tipo = AVISOS_TIPOS[$a['tipo']] ?? ['icone' => 'info', 'rotulo' => 'Aviso']; $tag = $a['link'] ? 'a' : 'div'; ?>
    <<?= $tag ?> class="aviso<?= $a['lido_em'] ? '' : ' aviso-novo' ?>"<?= $a['link'] ? ' href="' . e(url($a['link'])) . '"' : '' ?>>
      <span class="aviso-icone"><?= icon($tipo['icone']) ?></span>
      <span class="aviso-corpo">
        <span class="aviso-rotulo"><?= e($tipo['rotulo']) ?><?= $a['lido_em'] ? '' : ' <b class="aviso-ponto" aria-label="novo"></b>' ?></span>
        <span class="aviso-texto"><?= e($a['texto']) ?></span>
        <span class="registro-data"><?= e(tempo_relativo($a['criado_em'])) ?></span>
      </span>
    </<?= $tag ?>>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($nada): ?>
<section class="vazio-estado">
  <?= icon('sino') ?>
  <h2>Tudo em dia</h2>
  <p>Quando uma publicação sua for analisada ou um pedido for respondido, o aviso aparece aqui.</p>
</section>
<?php endif; ?>

<section class="secao">
  <a class="botao botao-secundario botao-bloco" href="<?= e(url('avisos/preferencias')) ?>"><?= icon('ajustes') ?> Escolher o que aparece no sino</a>
</section>
