<?php
/** @var ?array $u @var string $q @var array $secoes */
$rotulos = [
    'evento' => ['Próximos eventos', 'Atos, encontros, oficinas e transmissões', 'relogio'],
    'iniciativa' => ['Iniciativas', 'Projetos e ações da comunidade', 'comunidade'],
    'organizacao' => ['Organizações', 'Associações, movimentos e coletivos', 'predio'],
];
?>
<section class="com-capa-intro">
  <h1 class="secao-titulo">Comunidade</h1>
  <p>Iniciativas, organizações e eventos da nossa rede. Tudo o que aparece aqui passou pela análise da equipe.</p>
  <form method="get" action="<?= e(url('comunidade')) ?>" role="search" style="margin-top:14px">
    <div class="entrada-grupo">
      <?= icon('buscar') ?>
      <input class="entrada" type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, tema ou palavra" enterkeyhint="search" aria-label="Buscar na Comunidade">
      <?php if ($q !== ''): ?><a class="entrada-botao" href="<?= e(url('comunidade')) ?>" aria-label="Limpar busca"><?= icon('fechar') ?></a><?php endif; ?>
    </div>
  </form>
</section>

<?php if ($q === ''): ?>
<section class="secao" style="padding-top:18px">
  <nav class="com-tipos" aria-label="Seções da Comunidade">
    <?php foreach ($rotulos as $tipo => [$nome, $desc, $ic]): ?>
      <a class="com-tipo" href="<?= e(url(comunidade_tipo($tipo)['rota'])) ?>">
        <?= icon($ic) ?>
        <span><strong><?= e($nome) ?></strong><small><?= e($desc) ?></small></span>
        <b><?= numero($secoes[$tipo]['total']) ?></b>
      </a>
    <?php endforeach; ?>
    <?php if (voluntariado_ativo()): ?>
      <a class="com-tipo" href="<?= e(url('voluntariado')) ?>">
        <?= icon('maos') ?>
        <span><strong>Mutirões e voluntariado</strong><small>Onde a rede precisa de mãos agora</small></span>
        <b><?= numero($chamadasAbertas) ?></b>
      </a>
    <?php endif; ?>
    <a class="com-tipo" href="<?= e(url('comunidade/agenda')) ?>">
      <?= icon('calendario') ?>
      <span><strong>Agenda do mês</strong><small>Calendário com os eventos por cidade e tema</small></span>
      <?= icon('seta') ?>
    </a>
  </nav>
</section>
<?php endif; ?>

<section class="secao" style="padding-top:18px">
  <?php if ($u): ?>
    <a class="botao botao-primario botao-bloco" href="<?= e(url('conta/publicacoes/nova')) ?>"><?= icon('mais') ?> Cadastrar uma publicação</a>
  <?php else: ?>
    <a class="botao botao-secundario botao-bloco" href="<?= e(url('entrar')) ?>"><?= icon('conta') ?> Entre para publicar</a>
  <?php endif; ?>
</section>

<?php $nada = true; foreach ($secoes as $tipo => $s): if (!$s['itens']) continue; $nada = false; ?>
  <section class="secao">
    <div class="secao-cabeca">
      <h2 class="secao-titulo"><?= e($rotulos[$tipo][0]) ?></h2>
      <?php if ($s['total'] > count($s['itens'])): ?>
        <a class="secao-link" href="<?= e(url(comunidade_tipo($tipo)['rota'], ['q' => $q])) ?>">Ver <?= $q !== '' ? 'os ' . numero($s['total']) : ($tipo === 'evento' ? 'todos' : 'todas') ?></a>
      <?php endif; ?>
    </div>
    <div class="com-lista">
      <?php foreach ($s['itens'] as $x) partial('comunidade/cartao', ['tipo' => $tipo, 'x' => $x]); ?>
    </div>
  </section>
<?php endforeach; ?>

<?php if ($nada): ?>
  <div class="vazio-estado">
    <?= icon('comunidade') ?>
    <?php if ($q !== ''): ?>
      <h2>Nada encontrado</h2>
      <p>Nenhum evento, iniciativa ou organização com "<?= e($q) ?>". Tente outra palavra.</p>
    <?php else: ?>
      <h2>A Comunidade está começando</h2>
      <p>Cadastre a sua iniciativa ou organização. Depois da análise da equipe, ela aparece aqui.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>
