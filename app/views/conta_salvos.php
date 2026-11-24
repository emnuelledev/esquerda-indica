<?php
/** @var array $u @var array $grupos @var int $fora */
?>
<section class="secao">
  <h1 class="secao-titulo">Salvos</h1>
  <p class="texto-fraco texto-pequeno" style="margin-top:4px">Perfis, eventos e chamadas que você guardou para ver depois. Só você vê esta lista.
    <?php if (comunidade_ativa()): ?>Eventos salvos geram um lembrete no sino um dia antes.<?php endif; ?></p>
</section>

<?php foreach ($grupos as $tipo => $itens): $t = FAVORITOS_TIPOS[$tipo]; ?>
  <section class="secao">
    <div class="secao-cabeca"><h2 class="secao-titulo" style="font-size:19px"><?= e($t['rotulo']) ?> <small class="texto-fraco"><?= count($itens) ?></small></h2></div>
    <div class="<?= $tipo === 'perfil' ? 'lista' : 'com-lista' ?>">
      <?php foreach ($itens as $x): ?>
        <div class="salvo-linha">
          <?php if ($tipo === 'perfil'): partial('item_profissional', ['r' => $x]);
          elseif ($tipo === 'chamada'): partial('voluntariado/cartao', ['c' => $x]);
          else: partial('comunidade/cartao', ['tipo' => $tipo, 'x' => $x]); endif; ?>
          <form method="post" action="<?= e(url('salvos')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <input type="hidden" name="voltar" value="lista">
            <button type="submit" class="botao-icone" aria-label="Tirar dos salvos: <?= e($tipo === 'perfil' ? nome_exibicao($x) : ($x['nome'] ?? $x['titulo'])) ?>"><?= icon('fechar') ?></button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

<?php if ($fora): ?>
  <div class="secao"><div class="aviso"><?= icon('info') ?><p><?= $fora === 1 ? '1 item salvo saiu do ar' : "$fora itens salvos saíram do ar" ?> e não aparece mais aqui. Se voltar, ele aparece de novo.</p></div></div>
<?php endif; ?>

<?php if (!$grupos): ?>
  <div class="vazio-estado">
    <?= icon('salvar') ?>
    <h2>Nada salvo ainda</h2>
    <p>Toque em Salvar num perfil, evento ou chamada de voluntariado para guardar aqui.</p>
    <a class="botao botao-primario" href="<?= e(url('buscar')) ?>"><?= icon('buscar') ?> Buscar profissionais</a>
  </div>
<?php endif; ?>
