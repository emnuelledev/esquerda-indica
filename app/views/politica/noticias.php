<?php
/** @var array $f @var int $total @var array $noticias @var int $pagina @var int $porPagina @var array $categorias @var array $fontes */
$opc = fn(array $l) => array_map(fn($r) => ['v' => (string)$r['id'], 't' => $r['nome']], $l);
$rot = fn(array $l, int $id) => (string)(array_values(array_filter($l, fn($r) => (int)$r['id'] === $id))[0]['nome'] ?? '');
echo dados_js(['categorias' => $opc($categorias), 'fontes' => $opc($fontes)]);
?>
<form method="get" action="<?= e(url('politica/noticias')) ?>" class="busca-topo" role="search">
  <div class="entrada-grupo"><?= icon('buscar') ?><input class="entrada" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar nas notícias" aria-label="Buscar nas notícias" enterkeyhint="search"></div>
  <div class="filtros">
    <?= seletor('categoria', ['estilo' => 'filtro', 'titulo' => 'Categoria', 'vazio' => 'Categoria', 'fonte' => 'categorias', 'limpar' => 'Todas', 'enviar' => true, 'valor' => $f['categoria'] ?: '', 'rotulo' => $rot($categorias, $f['categoria']), 'icone' => 'etiqueta']) ?>
    <?= seletor('fonte', ['estilo' => 'filtro', 'titulo' => 'Fonte', 'vazio' => 'Fonte', 'fonte' => 'fontes', 'limpar' => 'Todas', 'enviar' => true, 'valor' => $f['fonte'] ?: '', 'rotulo' => $rot($fontes, $f['fonte']), 'icone' => 'globo']) ?>
  </div>
  <button type="submit" hidden>Buscar</button>
</form>

<div class="resultado-cabeca">
  <p class="resultado-total"><?= $total === 1 ? '1 notícia' : numero($total) . ' notícias' ?></p>
  <?php if (array_filter($f)): ?><a class="limpar" href="<?= e(url('politica/noticias')) ?>">Limpar filtros</a><?php endif; ?>
</div>

<?php if (!$noticias): ?>
  <div class="vazio-estado"><?= icon('globo') ?>
    <h2><?= array_filter($f) ? 'Nada com esses filtros' : 'Nenhuma notícia publicada ainda' ?></h2>
    <p><?= array_filter($f) ? 'Tente outra palavra ou tire um filtro.' : 'Cada notícia coletada passa pela curadoria antes de aparecer aqui.' ?></p>
  </div>
<?php else: ?>
  <div class="lista-busca cp-lista"><?php foreach ($noticias as $n) partial('politica/cartao_noticia', ['n' => $n]); ?></div>
  <?php if ($total > $porPagina): $qs = array_filter($f); ?>
    <nav class="paginacao">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url('politica/noticias', $qs + ['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Anteriores</a><?php endif; ?>
      <?php if ($pagina * $porPagina < $total): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('politica/noticias', $qs + ['pagina' => $pagina + 1])) ?>">Mais notícias <?= icon('seta') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<p class="campo-ajuda" style="padding:16px">Mostramos título, data e um trecho curto, com link para o texto completo no site do veículo. Os textos pertencem aos veículos.</p>
