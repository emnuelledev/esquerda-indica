<?php
/** @var array $f @var array $lista @var bool $temMais @var int $pagina @var array $contagem @var array $categorias @var array $fontes @var array $falhas */
$opc = fn(array $l) => array_map(fn($r) => ['v' => (string)$r['id'], 't' => $r['nome']], $l);
$rot = fn(array $l, int $id) => (string)(array_values(array_filter($l, fn($r) => (int)$r['id'] === $id))[0]['nome'] ?? '');
echo dados_js(['categorias' => $opc($categorias), 'fontes' => $opc($fontes)]);
?>
<section class="secao" style="padding-top:14px">
  <nav class="menu">
    <a class="menu-item" href="<?= e(url('midia/fontes')) ?>"><?= icon('globo') ?><span>Fontes de notícias</span><?= icon('seta') ?></a>
    <a class="menu-item" href="<?= e(url('midia/categorias')) ?>"><?= icon('etiqueta') ?><span>Categorias</span><?= icon('seta') ?></a>
    <a class="menu-item" href="<?= e(url('midia/historico')) ?>"><?= icon('historico') ?><span>Histórico de decisões</span><?= icon('seta') ?></a>
    <a class="menu-item" href="<?= e(url('politica')) ?>"><?= icon('olho') ?><span>Ver a Central Política</span><?= icon('seta') ?></a>
  </nav>
</section>

<?php if ($falhas): ?>
<section class="secao" style="padding-top:16px">
  <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><strong>Fontes com problema:</strong>
    <?php foreach ($falhas as $x): ?><br><?= e($x['nome']) ?>: <?= e($x['ultimo_erro'] ?: 'pausada') ?><?= $x['falhas_seguidas'] ? ' (' . (int)$x['falhas_seguidas'] . ' falha(s) seguida(s))' : '' ?><?php endforeach; ?>
  </p></div>
</section>
<?php endif; ?>

<section class="secao" style="padding-top:16px">
  <nav class="chips chips-rolagem" aria-label="Situação">
    <?php foreach (CP_STATUS as $k => $t): ?>
      <a class="chip<?= $f['status'] === $k ? ' ativo' : '' ?>" href="<?= e(url('midia', ['status' => $k])) ?>"<?= $f['status'] === $k ? ' aria-current="page"' : '' ?>><?= e($t) ?><?php if (!empty($contagem[$k])): ?> <b><?= (int)$contagem[$k] ?></b><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" action="<?= e(url('midia')) ?>" class="busca-topo" style="padding:12px 0 0" role="search">
    <input type="hidden" name="status" value="<?= e($f['status']) ?>">
    <div class="entrada-grupo"><?= icon('buscar') ?><input class="entrada" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar pelo título" aria-label="Buscar pelo título"></div>
    <div class="filtros">
      <?= seletor('categoria', ['estilo' => 'filtro', 'titulo' => 'Categoria', 'vazio' => 'Categoria', 'fonte' => 'categorias', 'limpar' => 'Todas', 'enviar' => true, 'valor' => $f['categoria'] ?: '', 'rotulo' => $rot($categorias, $f['categoria']), 'icone' => 'etiqueta']) ?>
      <?= seletor('fonte', ['estilo' => 'filtro', 'titulo' => 'Fonte', 'vazio' => 'Fonte', 'fonte' => 'fontes', 'limpar' => 'Todas', 'enviar' => true, 'valor' => $f['fonte'] ?: '', 'rotulo' => $rot($fontes, $f['fonte']), 'icone' => 'globo']) ?>
    </div>
  </form>
</section>

<section class="secao" style="padding-top:16px">
  <?php if (!$lista): ?>
    <div class="vazio-estado"><?= icon('caixa') ?><h2>Nada nesta situação</h2><p>Mude a situação ou os filtros. A coleta roda a cada 15 minutos.</p></div>
  <?php endif; ?>
  <?php foreach ($lista as $n): $d = json_decode((string)$n['indice_detalhes'], true) ?: []; $sit = $d['situacao'] ?? null; ?>
    <article class="solicitacao">
      <div class="vaga-meta" style="margin:0">
        <?php if ($n['contradicao']): ?><span class="etiqueta etiqueta-vermelha"><?= icon('alerta') ?> Contradição</span><?php endif; ?>
        <?php if ($sit === 'elegivel'): ?><span class="etiqueta etiqueta-verde">Elegível</span><?php elseif ($sit === 'evidencias_insuficientes'): ?><span class="etiqueta">Evidências insuficientes</span><?php endif; ?>
        <span class="etiqueta"><?= e($n['categoria'] ?? 'Sem categoria') ?></span>
      </div>
      <div>
        <p class="item-nome"><?= e($n['titulo']) ?></p>
        <p class="item-linha"><?= e($n['fonte']) ?>, <?= e(data_br($n['publicado_original_em'] ?: $n['coletado_em'], true)) ?>. <?= (int)$n['evidencias'] ?> evidência(s). Índice interno: <?= $n['indice'] !== null ? (int)$n['indice'] : 'não calculado' ?>.</p>
      </div>
      <div class="botoes"><a class="botao botao-primario botao-pequeno" href="<?= e(url('midia/noticia', ['id' => $n['id']])) ?>"><?= icon('olho') ?> Revisar</a></div>
    </article>
  <?php endforeach; ?>
  <?php if ($pagina > 1 || $temMais): ?>
    <nav class="paginacao">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url('midia', array_filter($f) + ['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Anteriores</a><?php endif; ?>
      <?php if ($temMais): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('midia', array_filter($f) + ['pagina' => $pagina + 1])) ?>">Mais <?= icon('seta') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
