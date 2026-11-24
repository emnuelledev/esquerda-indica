<?php
/**
 * @var ?array $u @var array $c @var bool $visivel @var bool $gerir @var bool $moderacao @var bool $inscrito
 * @var array $inscricoes @var string $tipoDono @var ?array $dono
 */
$restam = chamada_vagas_restantes($c);
$endereco = url_absoluta('voluntariado/' . $c['id']);
[$sit, $cls] = chamada_situacao($c);
?>
<?php if (($gerir || $moderacao) && (!$visivel || $c['motivo'])): ?>
  <div class="secao" style="padding-top:16px">
    <div class="aviso<?= in_array($c['status'], ['rejeitada', 'removida'], true) ? ' aviso-vermelho' : '' ?>"><?= icon('info') ?><p>
      <span class="<?= e($cls) ?>"><?= e($sit) ?></span>
      <?php if ($c['status'] === 'pendente'): ?>A equipe vai analisar antes de abrir as inscrições.<?php endif; ?>
      <?php if ($c['motivo']): ?>Motivo: <?= e($c['motivo']) ?><?php endif; ?>
      <?php if (!$visivel): ?><br><small>Só quem organiza e a equipe veem esta página agora.</small><?php endif; ?>
    </p></div>
  </div>
<?php endif; ?>

<header class="vaga-cabeca">
  <div class="vaga-meta" style="margin:0 0 12px">
    <span class="etiqueta etiqueta-vermelha"><?= e(CHAMADA_TIPOS[$c['tipo']]['rotulo']) ?></span>
    <span class="etiqueta"><?= e(EVENTO_MODALIDADES[$c['modalidade']] ?? '') ?></span>
  </div>
  <h1 class="vaga-titulo"><?= e($c['titulo']) ?></h1>
</header>

<div class="vaga-fatos">
  <div class="vaga-fato" style="grid-column:1 / -1"><small>Quando</small><span><?= e(chamada_quando($c)) ?><?= $c['quando_em'] ? ' (horário de Brasília)' : '' ?></span></div>
  <div class="vaga-fato"><small>Onde</small><span><?= e(chamada_local($c)) ?></span></div>
  <div class="vaga-fato"><small>Vagas</small><span><?= $restam === null ? 'Sem limite' : ($restam === 0 ? 'Preenchidas' : $restam . ' de ' . (int)$c['vagas']) ?></span></div>
  <?php if ($c['local_publico']): ?><div class="vaga-fato" style="grid-column:1 / -1"><small>Local</small><span><?= e($c['local_publico']) ?></span></div><?php endif; ?>
  <?php if ($c['quando_em'] && $c['inscricoes_ate']): ?><div class="vaga-fato" style="grid-column:1 / -1"><small>Inscrições até</small><span><?= e(date('d/m/Y', strtotime($c['inscricoes_ate']))) ?></span></div><?php endif; ?>
</div>

<section class="bloco-info"><h2>O que vamos fazer</h2><p><?= nl2br(e($c['descricao'])) ?></p></section>

<?php if ($dono): ?>
  <section class="bloco-info">
    <h2>Quem organiza</h2>
    <div class="com-lista"><?php partial('comunidade/cartao', ['tipo' => $tipoDono, 'x' => $dono]); ?></div>
  </section>
<?php endif; ?>

<?php if ($visivel): ?>
<section class="secao">
  <?php if (!$u): ?>
    <a class="botao botao-primario botao-bloco" href="<?= e(url('entrar')) ?>"><?= icon('conta') ?> Entre para se inscrever</a>
  <?php elseif ($inscrito): ?>
    <div class="aviso aviso-verde"><?= icon('check') ?><p><strong>Sua inscrição está feita.</strong> Quem organiza vê seu nome, seu perfil e seu WhatsApp para combinar os detalhes.</p></div>
    <form method="post" action="<?= e(url('voluntariado/' . $c['id'])) ?>" style="margin-top:12px">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="cancelar">
      <button type="submit" class="botao botao-secundario botao-bloco"><?= icon('fechar') ?> Cancelar minha inscrição</button>
    </form>
  <?php elseif ($restam === 0): ?>
    <div class="aviso"><?= icon('info') ?><p>As vagas já foram preenchidas. Salve a chamada para acompanhar.</p></div>
  <?php else: ?>
    <form method="post" action="<?= e(url('voluntariado/' . $c['id'])) ?>" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="inscrever">
      <div class="campo">
        <label class="campo-rotulo" for="ins-msg">Recado para quem organiza <small>(opcional)</small></label>
        <textarea class="entrada" id="ins-msg" name="mensagem" rows="3" maxlength="300" placeholder="Ex.: posso levar ferramentas, tenho tarde livre."></textarea>
      </div>
      <p class="campo-ajuda">Ao se inscrever, quem organiza vê seu nome, seu perfil e o WhatsApp que está nele.</p>
      <button type="submit" class="botao botao-primario botao-bloco"><?= icon('maos') ?> Quero participar</button>
    </form>
  <?php endif; ?>
</section>

<div class="secao">
  <div class="botoes">
    <?php partial('salvar', ['u' => $u, 'tipo' => 'chamada', 'id' => (int)$c['id']]); ?>
    <?php if ($c['quando_em']): ?><a class="botao botao-secundario" href="<?= e(url('voluntariado/' . $c['id'] . '/agenda.ics')) ?>" download><?= icon('calendario') ?>Pôr na agenda</a><?php endif; ?>
    <?php partial('compartilhar', ['texto' => CHAMADA_TIPOS[$c['tipo']]['rotulo'] . ': ' . $c['titulo'] . ' (' . chamada_local($c) . '). Precisa de gente! Veja no Esquerda Indica:', 'endereco' => $endereco, 'titulo' => $c['titulo']]); ?>
  </div>
</div>
<?php endif; ?>

<?php if ($gerir || $moderacao): ?>
<section class="bloco-info" id="inscricoes">
  <h2><?= count($inscricoes) === 1 ? '1 inscrição' : count($inscricoes) . ' inscrições' ?></h2>
  <?php if (!$inscricoes): ?><p class="texto-fraco">Ninguém se inscreveu ainda.</p><?php endif; ?>
  <?php foreach ($inscricoes as $i): ?>
    <div class="inscricao">
      <a class="cartao-perfil" href="<?= e(url('p/' . $i['id'])) ?>" style="color:inherit">
        <?= avatar($i, 'avatar-m avatar-quadrado') ?>
        <div style="flex:1;min-width:0">
          <p class="item-nome"><?= e(nome_exibicao($i)) ?></p>
          <p class="item-linha">Inscrição <?= e(tempo_relativo($i['criado_em'])) ?></p>
        </div>
      </a>
      <?php if ($i['mensagem']): ?><p class="registro-texto">"<?= e($i['mensagem']) ?>"</p><?php endif; ?>
      <?php if ($i['whatsapp']): ?>
        <a class="botao botao-secundario botao-pequeno botao-whatsapp" href="<?= e(link_whatsapp($i['whatsapp'], 'Olá! Vi sua inscrição em "' . $c['titulo'] . '" no Esquerda Indica.')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?> <?= e(fmt_telefone($i['whatsapp'])) ?></a>
      <?php elseif ($i['telefone']): ?>
        <a class="botao botao-secundario botao-pequeno" href="tel:+55<?= e($i['telefone']) ?>"><?= icon('telefone') ?> <?= e(fmt_telefone($i['telefone'])) ?></a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($gerir || $moderacao): ?>
<div class="secao">
  <div class="botoes">
    <?php if ($moderacao): ?><a class="botao botao-secundario" href="<?= e(url('admin/voluntariado')) ?>"><?= icon('admin') ?> Moderação</a><?php endif; ?>
    <?php if ($gerir && in_array($c['status'], ['pendente', 'aberta', 'rejeitada'], true)): ?>
      <a class="botao botao-secundario" href="<?= e(url('conta/voluntariado/' . $c['id'])) ?>"><?= icon('editar') ?> Editar</a>
    <?php endif; ?>
    <?php if ($gerir && in_array($c['status'], ['pendente', 'aberta'], true)): ?>
      <form method="post" action="<?= e(url('voluntariado/' . $c['id'])) ?>" data-confirmar="Encerrar a chamada? As inscrições fecham e as pessoas inscritas são avisadas.">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="encerrar">
        <button type="submit" class="botao botao-secundario"><?= icon('pausa') ?> Encerrar</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
