<?php
/** @var string $tipo @var array $f @var int $total @var array $itens @var int $pagina @var int $porPagina @var array $opcoes @var array $rotulos @var ?array $u */
$t = comunidade_tipo($tipo);
$rota = $t['rota'];
$plural = mb_strtolower($t['plural']);
$fem = $t['artigo'] === 'a';
?>
<?= dados_js($opcoes) ?>
<form method="get" action="<?= e(url($rota)) ?>" class="busca-topo" role="search">
  <div class="entrada-grupo">
    <?= icon('buscar') ?>
    <input class="entrada" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Nome, tema ou palavra" enterkeyhint="search" aria-label="Buscar <?= e($plural) ?>">
    <?php if ($f['q'] !== ''): ?><a class="entrada-botao" href="<?= e(url($rota, array_merge($f, ['q' => '']))) ?>" aria-label="Limpar texto"><?= icon('fechar') ?></a><?php endif; ?>
  </div>
  <?php if ($tipo === 'evento'): ?>
    <input type="hidden" name="ver" value="<?= e($f['ver']) ?>">
    <nav class="abas-internas" style="margin-top:12px" aria-label="Próximos ou encerrados">
      <a href="<?= e(url($rota, array_merge($f, ['ver' => '', 'pagina' => '']))) ?>" class="<?= $f['ver'] === '' ? 'ativa' : '' ?>"<?= $f['ver'] === '' ? ' aria-current="page"' : '' ?>>Próximos</a>
      <a href="<?= e(url($rota, array_merge($f, ['ver' => 'encerrados', 'periodo' => '', 'pagina' => '']))) ?>" class="<?= $f['ver'] === 'encerrados' ? 'ativa' : '' ?>"<?= $f['ver'] === 'encerrados' ? ' aria-current="page"' : '' ?>>Encerrados</a>
    </nav>
  <?php endif; ?>
  <div class="filtros">
    <?php if ($tipo === 'evento'): ?>
      <?php if ($f['ver'] === ''): ?><?= seletor('periodo', ['estilo' => 'filtro', 'titulo' => 'Quando', 'vazio' => 'Quando', 'fonte' => 'periodos', 'limpar' => 'Qualquer data', 'enviar' => true, 'valor' => $f['periodo'], 'rotulo' => $rotulos['periodo'], 'icone' => 'relogio']) ?><?php endif; ?>
      <?= seletor('modalidade', ['estilo' => 'filtro', 'titulo' => 'Modalidade', 'vazio' => 'Modalidade', 'fonte' => 'modalidades', 'limpar' => 'Todas', 'enviar' => true, 'valor' => $f['modalidade'], 'rotulo' => $rotulos['modalidade']]) ?>
    <?php endif; ?>
    <?= seletor('categoria', ['estilo' => 'filtro', 'titulo' => 'Área de atuação', 'vazio' => 'Área', 'fonte' => 'categorias', 'limpar' => 'Todas as áreas', 'enviar' => true, 'valor' => $f['categoria'] ?: '', 'rotulo' => $rotulos['categoria'], 'icone' => 'etiqueta']) ?>
    <?= seletor('estado', ['estilo' => 'filtro', 'titulo' => 'Estado', 'vazio' => 'Estado', 'fonte' => 'estados', 'limpar' => 'Todos os estados', 'enviar' => true, 'valor' => $f['estado'] ?: '', 'rotulo' => $rotulos['estado'], 'icone' => 'local']) ?>
    <?= seletor('cidade', ['estilo' => 'filtro', 'titulo' => 'Cidade', 'vazio' => 'Cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado', 'limpar' => 'Todas as cidades', 'enviar' => true, 'valor' => $f['cidade'] ?: '', 'rotulo' => $rotulos['cidade']]) ?>
  </div>
  <button type="submit" hidden>Buscar</button>
</form>

<div class="resultado-cabeca">
  <p class="resultado-total"><?= $total === 1 ? '1 ' . mb_strtolower($t['rotulo']) : numero($total) . ' ' . $plural ?><?= $tipo === 'evento' ? ($f['ver'] === 'encerrados' ? ' encerrados' : ' por vir') : '' ?></p>
  <?php $filtrado = array_filter(array_diff_key($f, ['ver' => 1])); if ($filtrado): ?><a class="limpar" href="<?= e(url($rota, ['ver' => $f['ver'] ?? ''])) ?>">Limpar filtros</a><?php endif; ?>
</div>
<?php if ($f['estado'] || $f['cidade']): ?>
  <p class="campo-ajuda" style="padding:0 16px"><?= $tipo === 'evento' ? 'Inclui eventos online.' : 'Inclui quem atua em todo o Brasil' . ($f['cidade'] ? ' ou em todo o estado' : '') . '.' ?></p>
<?php endif; ?>

<?php if (!$itens): ?>
  <div class="vazio-estado">
    <?= icon($tipo === 'organizacao' ? 'predio' : 'comunidade') ?>
    <?php if ($tipo === 'evento' && $f['ver'] === 'encerrados' && !$filtrado): ?>
      <h2>Nenhum evento encerrado</h2>
      <p>Os eventos que já aconteceram ficam aqui como histórico.</p>
    <?php elseif ($filtrado): ?>
      <h2>Nada com esses filtros</h2>
      <p>Tente tirar um dos filtros ou buscar por outra palavra.</p>
      <a class="botao botao-secundario" href="<?= e(url($rota)) ?>" style="margin-top:8px">Ver <?= $fem ? 'todas' : 'todos' ?></a>
    <?php else: ?>
      <h2><?= $fem ? 'Nenhuma ' : 'Nenhum ' ?><?= e(mb_strtolower($t['rotulo'])) ?> publicad<?= $t['artigo'] ?> ainda</h2>
      <p>Depois da análise da equipe, as publicações aparecem aqui.</p>
    <?php endif; ?>
    <?php if ($u): ?><a class="botao botao-primario" href="<?= e(comunidade_url_edicao($tipo)) ?>" style="margin-top:8px"><?= icon('mais') ?> Cadastrar <?= e(mb_strtolower($t['rotulo'])) ?></a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="lista-busca">
    <?php foreach ($itens as $x) partial('comunidade/cartao', ['tipo' => $tipo, 'x' => $x]); ?>
  </div>
  <?php if ($total > $porPagina): $qs = array_filter($f, fn($v) => $v !== '' && $v !== 0); ?>
    <nav class="paginacao">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url($rota, $qs + ['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Anteriores</a><?php endif; ?>
      <?php if ($pagina * $porPagina < $total): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url($rota, $qs + ['pagina' => $pagina + 1])) ?>">Mais <?= e($plural) ?> <?= icon('seta') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
