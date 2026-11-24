<?php
/** @var string $ver @var array $lista @var int $nPend */
?>
<section class="secao" style="padding-top:16px">
  <nav class="abas-internas">
    <a href="<?= e(url('admin/voluntariado')) ?>" class="<?= $ver === 'pendentes' ? 'ativa' : '' ?>">Em análise<?= $nPend ? " ($nPend)" : '' ?></a>
    <a href="<?= e(url('admin/voluntariado', ['ver' => 'abertas'])) ?>" class="<?= $ver === 'abertas' ? 'ativa' : '' ?>">Abertas</a>
  </nav>
</section>

<section class="secao" style="padding-top:16px">
  <?php if (!$lista): ?>
    <div class="vazio-estado"><?= icon('maos') ?><h2><?= $ver === 'pendentes' ? 'Nada esperando análise' : 'Nenhuma chamada aberta' ?></h2><p>Chamadas de mutirão e voluntariado das iniciativas e organizações aparecem aqui.</p></div>
  <?php endif; ?>

  <?php foreach ($lista as $c): [$sit, $cls] = chamada_situacao($c); ?>
    <article class="solicitacao">
      <p class="registro-topo">
        <span class="registro-titulo"><span class="etiqueta etiqueta-vermelha"><?= e(CHAMADA_TIPOS[$c['tipo']]['rotulo']) ?></span> <a class="link" href="<?= e(url('voluntariado/' . $c['id'])) ?>"><?= e($c['titulo']) ?></a></span>
        <span class="registro-data"><?= e(tempo_relativo($c['enviado_em'])) ?></span>
      </p>
      <p class="registro-texto"><?= e($c['iniciativa_nome'] ?: $c['organizacao_nome']) ?>. <?= e(chamada_quando($c)) ?>, <?= e(chamada_local($c)) ?>.<?= $ver === 'abertas' ? ' ' . ((int)$c['inscritos'] === 1 ? '1 inscrição.' : (int)$c['inscritos'] . ' inscrições.') : '' ?></p>
      <?php if ($ver === 'pendentes'): ?><p class="solicitacao-motivo"><?= nl2br(e(mb_strimwidth($c['descricao'], 0, 600, '...'))) ?></p><?php endif; ?>
      <form method="post" action="<?= e(url('admin/voluntariado')) ?>" class="form" style="gap:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="hidden" name="ver" value="<?= e($ver) ?>">
        <div class="campo">
          <label class="campo-rotulo" for="m-<?= (int)$c['id'] ?>">Motivo <small>(obrigatório para <?= $ver === 'abertas' ? 'remover' : 'recusar' ?>; quem enviou vê)</small></label>
          <input class="entrada" id="m-<?= (int)$c['id'] ?>" name="motivo" maxlength="255">
        </div>
        <div class="botoes">
          <?php if ($ver === 'pendentes'): ?>
            <button type="submit" name="decisao" value="aprovar" class="botao botao-primario botao-pequeno"><?= icon('check') ?> Aprovar</button>
            <button type="submit" name="decisao" value="rejeitar" class="botao botao-secundario botao-pequeno"><?= icon('fechar') ?> Recusar</button>
          <?php else: ?>
            <button type="submit" name="decisao" value="remover" class="botao botao-secundario botao-pequeno"><?= icon('lixeira') ?> Remover</button>
          <?php endif; ?>
        </div>
      </form>
    </article>
  <?php endforeach; ?>
</section>
