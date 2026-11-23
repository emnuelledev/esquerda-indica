<?php /** @var array $noticias @var array $votacoes @var array $sinc */ ?>
<section class="com-capa-intro">
  <h1 class="secao-titulo">Central Política</h1>
  <p>Notícias de fontes verificáveis selecionadas pela curadoria, projetos de lei e votações com dados oficiais da Câmara dos Deputados e do Senado Federal.</p>
</section>

<section class="secao" style="padding-top:18px">
  <nav class="com-tipos" aria-label="Seções da Central Política">
    <a class="com-tipo" href="<?= e(url('politica/noticias')) ?>"><?= icon('globo') ?><span><strong>Notícias</strong><small>Agências públicas e fontes cadastradas, com link para o original</small></span><?= icon('seta') ?></a>
    <a class="com-tipo" href="<?= e(url('politica/projetos')) ?>"><?= icon('caixa') ?><span><strong>Projetos de lei</strong><small>Busca por número, ano ou assunto nas duas Casas</small></span><?= icon('seta') ?></a>
    <a class="com-tipo" href="<?= e(url('politica/votacoes')) ?>"><?= icon('check') ?><span><strong>Votações</strong><small>Resultados oficiais da Câmara e do Senado</small></span><?= icon('seta') ?></a>
  </nav>
</section>

<section class="secao">
  <form method="get" action="<?= e(url('politica/projetos')) ?>" role="search">
    <label class="campo-rotulo" for="c-termo">Buscar projeto de lei</label>
    <div class="entrada-grupo" style="margin-top:6px"><?= icon('buscar') ?><input class="entrada" type="search" id="c-termo" name="termo" maxlength="80" placeholder="Assunto, como aposentadoria" enterkeyhint="search"></div>
  </form>
</section>

<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Notícias</h2><a class="secao-link" href="<?= e(url('politica/noticias')) ?>">Ver todas</a></div>
  <?php if (!$noticias): ?>
    <p class="texto-fraco">Nenhuma notícia publicada ainda. A curadoria analisa cada notícia coletada antes de publicar.</p>
  <?php endif; ?>
  <div class="cp-lista"><?php foreach ($noticias as $n) partial('politica/cartao_noticia', ['n' => $n]); ?></div>
</section>

<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Votações recentes</h2><a class="secao-link" href="<?= e(url('politica/votacoes')) ?>">Ver todas</a></div>
  <?php if (!$votacoes): ?><p class="texto-fraco">As votações aparecem aqui depois da primeira sincronização com as APIs oficiais.</p><?php endif; ?>
  <div class="cp-lista"><?php foreach ($votacoes as $v) partial('politica/cartao_votacao', ['v' => $v]); ?></div>
  <p class="campo-ajuda" style="margin-top:8px">Dados atualizados em: Câmara <?= e($sinc['camara'] ? data_br($sinc['camara'], true) : 'ainda não sincronizado') ?>; Senado <?= e($sinc['senado'] ? data_br($sinc['senado'], true) : 'ainda não sincronizado') ?>.</p>
</section>
