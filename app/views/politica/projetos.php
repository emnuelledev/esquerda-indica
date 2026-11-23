<?php
/** @var array $f @var bool $buscou @var array $resultados @var ?string $erro */
echo dados_js([
    'casas' => [['v' => 'camara', 't' => 'Câmara dos Deputados'], ['v' => 'senado', 't' => 'Senado Federal']],
    'tipos' => array_map(fn($k, $t) => ['v' => $k, 't' => "$k: $t"], array_keys(CENTRAL_TIPOS_PROPOSICAO), CENTRAL_TIPOS_PROPOSICAO),
]);
?>
<form method="get" action="<?= e(url('politica/projetos')) ?>" class="form busca-topo" style="gap:12px" role="search">
  <div class="entrada-grupo"><?= icon('buscar') ?><input class="entrada" type="search" name="termo" value="<?= e($f['termo']) ?>" maxlength="80" placeholder="Assunto, como aposentadoria" aria-label="Assunto" enterkeyhint="search"></div>
  <div class="filtros">
    <?= seletor('casa', ['estilo' => 'filtro', 'titulo' => 'Casa', 'vazio' => 'As duas Casas', 'fonte' => 'casas', 'limpar' => 'As duas Casas', 'valor' => $f['casa'], 'rotulo' => $f['casa'] ? central_casa_nome($f['casa']) : '', 'icone' => 'predio']) ?>
    <?= seletor('tipo', ['estilo' => 'filtro', 'titulo' => 'Tipo', 'vazio' => 'Tipo', 'fonte' => 'tipos', 'limpar' => 'Todos', 'valor' => $f['tipo'], 'rotulo' => $f['tipo']]) ?>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
    <div class="campo"><label class="campo-rotulo" for="c-num">Número</label><input class="entrada" id="c-num" name="numero" value="<?= e($f['numero']) ?>" inputmode="numeric" maxlength="5" placeholder="2338"></div>
    <div class="campo"><label class="campo-rotulo" for="c-ano">Ano</label><input class="entrada" id="c-ano" name="ano" value="<?= e($f['ano']) ?>" inputmode="numeric" maxlength="4" placeholder="2023"></div>
  </div>
  <button type="submit" class="botao botao-primario botao-bloco"><?= icon('buscar') ?> Buscar nas bases oficiais</button>
</form>

<?php if ($erro): ?><div class="secao"><div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><?= e($erro) ?></p></div></div><?php endif; ?>

<?php if (!$buscou): ?>
  <div class="vazio-estado"><?= icon('caixa') ?><h2>Busque por número, ano ou assunto</h2><p>Os dados vêm das APIs oficiais da Câmara dos Deputados e do Senado Federal.</p></div>
<?php endif; ?>

<?php foreach ($resultados as $casa => $r): ?>
  <section class="secao">
    <h2 class="secao-titulo" style="margin-bottom:6px"><?= e(central_casa_nome($casa)) ?></h2>
    <?php if (isset($r['erro'])): ?>
      <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><?= e($r['erro']) ?></p></div>
    <?php else: ?>
      <p class="campo-ajuda">Dados de <?= e(data_br($r['buscado_em'], true)) ?><?= $r['desatualizado'] ? '. A API não respondeu agora: mostrando a última consulta guardada' : '' ?>.<?= isset($r['total']) && $r['total'] > count($r['itens']) ? ' Mostrando os ' . count($r['itens']) . ' mais recentes de ' . numero($r['total']) . '.' : '' ?></p>
      <?php if (!$r['itens']): ?><p class="texto-fraco" style="margin-top:8px">Nada encontrado nesta Casa.</p><?php endif; ?>
      <div class="cp-lista">
        <?php foreach ($r['itens'] as $p): ?>
          <a class="cp-votacao" href="<?= e(url('politica/projeto', ['casa' => $casa, 'id' => $p['id']])) ?>">
            <span class="vaga-meta" style="margin:0 0 6px"><span class="etiqueta etiqueta-preta"><?= e($p['identificacao']) ?></span><?php if ($p['situacao']): ?><span class="etiqueta"><?= e($p['situacao']) ?></span><?php endif; ?></span>
            <span class="cp-votacao-desc"><?= e(mb_strimwidth($p['ementa'], 0, 260, '…')) ?></span>
            <span class="cp-noticia-meta"><?= $p['apresentacao'] ? 'Apresentado em ' . e(data_br($p['apresentacao'])) : 'Data de apresentação não informada' ?><?= $p['autoria'] ? '. ' . e($p['autoria']) : '' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<p class="campo-ajuda" style="padding:16px">A mesma proposta pode ter números diferentes em cada Casa. A situação mostrada é a informada por cada API.</p>
