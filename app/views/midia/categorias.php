<?php
/** @var array $categorias */
$form = function (array $c) { ?>
  <form method="post" action="<?= e(url('midia/categorias')) ?>" class="form" style="gap:10px">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($c['id'] ?? 0) ?>">
    <div class="campo"><label class="campo-rotulo" for="n-<?= (int)($c['id'] ?? 0) ?>">Nome</label><input class="entrada" id="n-<?= (int)($c['id'] ?? 0) ?>" name="nome" maxlength="80" value="<?= e($c['nome'] ?? '') ?>"></div>
    <div class="campo"><label class="campo-rotulo" for="p-<?= (int)($c['id'] ?? 0) ?>">Palavras-chave <small>(separadas por vírgula)</small></label>
      <textarea class="entrada" id="p-<?= (int)($c['id'] ?? 0) ?>" name="palavras_chave" rows="3"><?= e($c['palavras_chave'] ?? '') ?></textarea></div>
    <div class="campo"><label class="campo-rotulo" for="o-<?= (int)($c['id'] ?? 0) ?>">Ordem</label><input class="entrada" id="o-<?= (int)($c['id'] ?? 0) ?>" name="ordem" value="<?= (int)($c['ordem'] ?? 100) ?>" inputmode="numeric" style="max-width:120px"></div>
    <?= marcar('ativo', 'Categoria ativa (usada na classificação e nos filtros)', !isset($c['ativo']) || (int)$c['ativo'] === 1) ?>
    <button type="submit" class="botao botao-secundario botao-pequeno"><?= icon('check') ?> Salvar</button>
  </form>
<?php };
?>
<section class="secao" style="padding-top:16px">
  <p class="campo-ajuda">A classificação automática procura as palavras-chave no título (vale 2) e no trecho (vale 1), sem diferenciar acentos. Empate ou nenhuma palavra encontrada: vale a categoria padrão da fonte. A curadoria pode corrigir a categoria de cada notícia.</p>
</section>
<section class="secao">
  <?php foreach ($categorias as $c): ?>
    <article class="solicitacao">
      <div style="display:flex;justify-content:space-between;gap:10px"><p class="item-nome"><?= e($c['nome']) ?></p><span class="etiqueta<?= $c['ativo'] ? ' etiqueta-verde' : '' ?>"><?= $c['ativo'] ? 'Ativa' : 'Inativa' ?></span></div>
      <p class="item-linha"><?= (int)$c['total'] ?> notícia(s).</p>
      <?php $form($c); ?>
    </article>
  <?php endforeach; ?>
  <article class="solicitacao" style="margin-top:16px"><p class="item-nome">Nova categoria</p><?php $form([]); ?></article>
</section>
