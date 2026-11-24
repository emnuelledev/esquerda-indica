<?php
/** @var ?array $u @var array $f @var int $total @var array $itens @var int $pagina @var int $porPagina @var array $opcoes @var array $rotulos */
$filtrado = array_filter($f);
$qs = array_filter($f);
?>
<?= dados_js($opcoes) ?>
<section class="com-capa-intro">
  <p>Iniciativas e organizações da rede pedindo ajuda. Escolha uma, inscreva-se, e quem organiza entra em contato. Cada chamada passou pela análise da equipe.</p>
</section>

<form method="get" action="<?= e(url('voluntariado')) ?>" class="busca-topo">
  <div class="filtros">
    <?= seletor('tipo', ['estilo' => 'filtro', 'titulo' => 'Tipo', 'vazio' => 'Tipo', 'fonte' => 'tipos', 'limpar' => 'Todos', 'enviar' => true, 'valor' => $f['tipo'], 'rotulo' => $rotulos['tipo'], 'icone' => 'maos']) ?>
    <?= seletor('estado', ['estilo' => 'filtro', 'titulo' => 'Estado', 'vazio' => 'Estado', 'fonte' => 'estados', 'limpar' => 'Todos os estados', 'enviar' => true, 'valor' => $f['estado'] ?: '', 'rotulo' => $rotulos['estado'], 'icone' => 'local']) ?>
    <?= seletor('cidade', ['estilo' => 'filtro', 'titulo' => 'Cidade', 'vazio' => 'Cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado', 'limpar' => 'Todas as cidades', 'enviar' => true, 'valor' => $f['cidade'] ?: '', 'rotulo' => $rotulos['cidade']]) ?>
  </div>
  <button type="submit" hidden>Filtrar</button>
</form>

<div class="resultado-cabeca">
  <p class="resultado-total"><?= $total === 1 ? '1 chamada aberta' : numero($total) . ' chamadas abertas' ?></p>
  <?php if ($filtrado): ?><a class="limpar" href="<?= e(url('voluntariado')) ?>">Limpar filtros</a><?php endif; ?>
</div>
<?php if ($f['estado'] || $f['cidade']): ?><p class="campo-ajuda" style="padding:0 16px">Inclui chamadas online.</p><?php endif; ?>

<?php if (!$itens): ?>
  <div class="vazio-estado">
    <?= icon('maos') ?>
    <h2><?= $filtrado ? 'Nada com esses filtros' : 'Nenhuma chamada aberta agora' ?></h2>
    <p><?= $filtrado ? 'Tente tirar um dos filtros.' : 'Quem mantém uma iniciativa ou organização pode pedir voluntários pela página dela.' ?></p>
  </div>
<?php else: ?>
  <div class="lista-busca com-lista">
    <?php foreach ($itens as $c) partial('voluntariado/cartao', ['c' => $c]); ?>
  </div>
  <?php if ($total > $porPagina): ?>
    <div class="secao botoes">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e(url('voluntariado', $qs + ['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Anteriores</a><?php endif; ?>
      <?php if ($pagina * $porPagina < $total): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('voluntariado', $qs + ['pagina' => $pagina + 1])) ?>">Mais chamadas <?= icon('seta') ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($u): ?>
  <section class="secao">
    <a class="botao botao-secundario botao-bloco" href="<?= e(url('conta/voluntariado')) ?>"><?= icon('maos') ?> Minhas inscrições e chamadas</a>
  </section>
<?php endif; ?>
