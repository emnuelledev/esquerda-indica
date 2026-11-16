<section class="secao" style="padding-top:16px">
  <div class="aviso"><?= icon('info') ?><p>Toda publicação passa pela análise da equipe antes de aparecer na Comunidade. Seu nome não aparece na publicação.</p></div>
</section>

<section class="secao" style="padding-top:18px">
  <h2 class="secao-titulo" style="margin-bottom:14px">O que você quer cadastrar?</h2>
  <nav class="com-tipos">
    <a class="com-tipo" href="<?= e(comunidade_url_edicao('iniciativa')) ?>">
      <?= icon('comunidade') ?>
      <span><strong>Iniciativa</strong><small>Projeto, campanha ou ação comunitária</small></span>
      <?= icon('seta') ?>
    </a>
    <a class="com-tipo" href="<?= e(comunidade_url_edicao('organizacao')) ?>">
      <?= icon('predio') ?>
      <span><strong>Organização</strong><small>Associação, movimento, coletivo, sindicato ou ONG</small></span>
      <?= icon('seta') ?>
    </a>
    <a class="com-tipo" href="<?= e(comunidade_url_edicao('evento')) ?>">
      <?= icon('relogio') ?>
      <span><strong>Evento</strong><small>Ato, roda de conversa, oficina, festa ou transmissão</small></span>
      <?= icon('seta') ?>
    </a>
  </nav>
  <p class="campo-ajuda" style="margin-top:12px">Cadastrar uma organização não comprova que você a representa. A equipe confirma a representação antes de você poder ligar iniciativas e eventos a ela.</p>
</section>
