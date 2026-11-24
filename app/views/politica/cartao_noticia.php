<?php
/** Cartão de notícia publicada: só metadados e o link para o veículo. @var array $n */
$ev = central_evidencias_publicas((int)$n['id']);
?>
<article class="cp-noticia">
  <p class="cp-noticia-meta"><span class="etiqueta etiqueta-vermelha"><?= e($n['categoria'] ?? 'Geral') ?></span> <?= e($n['fonte']) ?>, <?= e(data_br($n['publicado_original_em'] ?: $n['publicado_em'])) ?></p>
  <h3 class="cp-noticia-titulo"><a href="<?= e($n['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($n['titulo']) ?></a></h3>
  <?php if (!empty($n['resumo'])): ?><p class="cp-noticia-resumo"><?= e($n['resumo']) ?></p><?php endif; ?>
  <p class="cp-noticia-link">
    <a class="link" href="<?= e($n['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">Ler no site de <?= e($n['fonte']) ?> <?= icon('seta') ?></a>
    <a class="cp-noticia-whats" href="<?= e(link_whatsapp_compartilhar($n['titulo'] . ' (' . $n['fonte'] . ')', $n['url'])) ?>" target="_blank" rel="noopener noreferrer" aria-label="Enviar no WhatsApp: <?= e($n['titulo']) ?>"><?= icon('whatsapp') ?> Enviar</a>
  </p>
  <?php if ($ev): ?>
    <details class="cp-verificacao">
      <summary>Evidências consultadas pela curadoria (<?= count($ev) ?>)</summary>
      <ul>
        <?php foreach ($ev as $x): ?>
          <li><?= $x['relacao'] === 'confirma' ? 'Confirma' : 'Diverge' ?>: <a class="link" href="<?= e($x['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($x['titulo']) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <p class="campo-ajuda">Registro das fontes que a curadoria conferiu. Não é uma nota de veracidade.</p>
    </details>
  <?php endif; ?>
</article>
