<?php
/** @var array $f @var int $total @var array $votacoes @var int $pagina @var int $porPagina @var array $sinc */
echo dados_js([
    'casas' => [['v' => 'camara', 't' => 'Câmara dos Deputados'], ['v' => 'senado', 't' => 'Senado Federal']],
    'resultados' => array_map(fn($k, $t) => ['v' => $k, 't' => $t], array_keys(CENTRAL_RESULTADOS), CENTRAL_RESULTADOS),
]);
?>
<form method="get" action="<?= e(url('politica/votacoes')) ?>" class="form busca-topo" style="gap:12px" role="search">
  <div class="entrada-grupo"><?= icon('buscar') ?><input class="entrada" type="search" name="proposicao" value="<?= e($f['proposicao']) ?>" maxlength="40" placeholder="Proposição, como PL 2338/2023" aria-label="Proposição"></div>
  <div class="filtros">
    <?= seletor('casa', ['estilo' => 'filtro', 'titulo' => 'Casa', 'vazio' => 'As duas Casas', 'fonte' => 'casas', 'limpar' => 'As duas Casas', 'enviar' => true, 'valor' => $f['casa'], 'rotulo' => $f['casa'] ? central_casa_nome($f['casa']) : '', 'icone' => 'predio']) ?>
    <?= seletor('resultado', ['estilo' => 'filtro', 'titulo' => 'Resultado', 'vazio' => 'Resultado', 'fonte' => 'resultados', 'limpar' => 'Todos', 'enviar' => true, 'valor' => $f['resultado'], 'rotulo' => CENTRAL_RESULTADOS[$f['resultado']] ?? '']) ?>
  </div>
  <div class="com-data-hora" style="grid-template-columns:1fr 1fr">
    <div class="campo"><label class="campo-rotulo" for="c-de">De</label><input class="entrada" type="date" id="c-de" name="de" value="<?= e($f['de']) ?>"></div>
    <div class="campo"><label class="campo-rotulo" for="c-ate">Até</label><input class="entrada" type="date" id="c-ate" name="ate" value="<?= e($f['ate']) ?>"></div>
  </div>
  <button type="submit" class="botao botao-secundario botao-bloco"><?= icon('buscar') ?> Filtrar</button>
</form>

<div class="resultado-cabeca">
  <p class="resultado-total"><?= $total === 1 ? '1 votação' : numero($total) . ' votações' ?></p>
  <?php if (array_filter($f)): ?><a class="limpar" href="<?= e(url('politica/votacoes')) ?>">Limpar filtros</a><?php endif; ?>
</div>

<?php if (!$votacoes): ?>
  <div class="vazio-estado"><?= icon('check') ?>
    <h2><?= array_filter($f) ? 'Nada com esses filtros' : 'Nenhuma votação sincronizada ainda' ?></h2>
    <p><?= array_filter($f) ? 'Tente outro período ou tire um filtro.' : 'As votações dos últimos 30 dias são atualizadas uma vez por dia a partir das APIs oficiais.' ?></p>
  </div>
<?php else: ?>
  <div class="lista-busca cp-lista"><?php foreach ($votacoes as $v) partial('politica/cartao_votacao', ['v' => $v]); ?></div>
  <?php if ($total > $porPagina): $qs = array_filter($f); ?>
    <nav class="paginacao">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url('politica/votacoes', $qs + ['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Mais recentes</a><?php endif; ?>
      <?php if ($pagina * $porPagina < $total): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('politica/votacoes', $qs + ['pagina' => $pagina + 1])) ?>">Mais antigas <?= icon('seta') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<p class="campo-ajuda" style="padding:16px">Dados atualizados em: Câmara <?= e($sinc['camara'] ? data_br($sinc['camara'], true) : 'ainda não sincronizado') ?>; Senado <?= e($sinc['senado'] ? data_br($sinc['senado'], true) : 'ainda não sincronizado') ?>. O resultado de uma votação não é a situação final do projeto.</p>
