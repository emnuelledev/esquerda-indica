<?php
$nome = nome_exibicao($p);
$linkPerfil = url_absoluta('p/' . $p['id']);
$msgWhats = 'Olá! Encontrei seu contato no app Esquerda Indica.';
?>
<?php if ($admin && $p['status'] === 'bloqueado'): ?>
  <div class="secao" style="padding-top:16px"><div class="aviso aviso-vermelho"><?= icon('bloquear') ?><p><strong>Perfil bloqueado.</strong> Só a administração vê esta página.</p></div></div>
<?php endif; ?>

<header class="perfil-cabeca">
  <?= avatar($p, 'avatar-g') ?>
  <h1 class="perfil-nome"><?= e($nome) ?></h1>
  <?php if (mb_strtolower($p['responsavel']) !== mb_strtolower($nome)): ?>
    <p class="perfil-resp">Responsável: <?= e($p['responsavel']) ?></p>
  <?php endif; ?>
  <div class="perfil-meta">
    <span class="etiqueta etiqueta-vermelha"><?= icon('ferramenta') ?> <?= e(servico_label($p)) ?></span>
    <span class="perfil-local"><?= icon('local') ?><?= e(local_label($p)) ?></span>
  </div>
</header>

<div class="acoes">
  <a class="acao acao-principal<?= $p['whatsapp'] ? '' : ' desligada' ?>" href="<?= $p['whatsapp'] ? e(link_whatsapp($p['whatsapp'], $msgWhats)) : '#' ?>" target="_blank" rel="noopener"<?= $p['whatsapp'] ? '' : ' aria-disabled="true"' ?>><?= icon('whatsapp') ?>WhatsApp</a>
  <a class="acao<?= $p['telefone'] ? '' : ' desligada' ?>" href="tel:+55<?= e($p['telefone']) ?>"><?= icon('telefone') ?>Ligar</a>
  <a class="acao<?= $p['instagram'] ? '' : ' desligada' ?>" href="<?= $p['instagram'] ? e(link_instagram($p['instagram'])) : '#' ?>" target="_blank" rel="noopener"<?= $p['instagram'] ? '' : ' aria-disabled="true"' ?>><?= icon('instagram') ?>Instagram</a>
  <button type="button" class="acao" data-compartilhar="<?= e($linkPerfil) ?>" data-titulo="<?= e($nome) ?>" data-texto="<?= e($nome . ', ' . servico_label($p) . ' em ' . local_label($p) . '. Veja no app Esquerda Indica:') ?>"><?= icon('compartilhar') ?>Compartilhar</button>
</div>

<?php if ($meu): ?>
  <div class="secao" style="padding-top:16px">
    <a class="botao botao-secundario botao-bloco" href="<?= e(url('conta')) ?>"><?= icon('editar') ?> Este é o seu perfil. Gerenciar</a>
    <p class="centro texto-pequeno texto-fraco" style="margin-top:10px"><?= icon('olho') ?> <?= $visitas === 1 ? '1 visita' : numero($visitas) . ' visitas' ?> nos últimos 30 dias. Só você vê este número.</p>
  </div>
<?php elseif ($admin): ?>
  <div class="secao" style="padding-top:16px">
    <a class="botao botao-secundario botao-bloco" href="<?= e(url('admin/usuarios/' . $p['id'])) ?>"><?= icon('admin') ?> Gerenciar no painel</a>
  </div>
<?php endif; ?>

<?php if (!$meu && $p['status'] === 'ativo'): ?>
  <div class="secao" style="padding-top:16px">
    <div class="botoes botoes-indicar">
      <?php partial('salvar', ['u' => $u, 'tipo' => 'perfil', 'id' => (int)$p['id']]); ?>
      <?php partial('compartilhar', ['texto' => 'Indico ' . $nome . ', ' . servico_label($p) . ' em ' . local_label($p) . '. Contato no Esquerda Indica:', 'endereco' => $linkPerfil, 'titulo' => $nome, 'mais' => false]); ?>
    </div>
  </div>
<?php endif; ?>

<?php if ($vagas): ?>
<section class="bloco-info">
  <h2><?= count($vagas) === 1 ? 'Vaga aberta' : count($vagas) . ' vagas abertas' ?></h2>
  <div>
    <?php foreach ($vagas as $vg): ?>
      <a class="dado" href="<?= e(url('vagas/' . $vg['id'])) ?>"><?= icon('vaga') ?><div style="flex:1;min-width:0"><small><?= e(VAGA_CONTRATOS[$vg['contrato']]) ?>, <?= e(VAGA_MODALIDADES[$vg['modalidade']]) ?></small><span><?= e($vg['titulo']) ?></span></div><?= icon('seta') ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="bloco-info">
  <h2>Sobre</h2>
  <p><?= e($p['descricao']) ?></p>
</section>

<section class="bloco-info">
  <h2>Onde atende</h2>
  <p><?= e(atendimento_texto($p)) ?>.</p>
</section>

<section class="bloco-info">
  <h2>Contatos</h2>
  <div class="dados">
    <?php if ($p['telefone']): ?>
      <a class="dado" href="tel:+55<?= e($p['telefone']) ?>"><?= icon('telefone') ?><div><small>Telefone</small><span><?= e(fmt_telefone($p['telefone'])) ?></span></div></a>
    <?php endif; ?>
    <?php if ($p['whatsapp']): ?>
      <a class="dado" href="<?= e(link_whatsapp($p['whatsapp'], $msgWhats)) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><div><small>WhatsApp</small><span><?= e(fmt_telefone($p['whatsapp'])) ?></span></div></a>
    <?php endif; ?>
    <?php if ($p['instagram']): ?>
      <a class="dado" href="<?= e(link_instagram($p['instagram'])) ?>" target="_blank" rel="noopener"><?= icon('instagram') ?><div><small>Instagram</small><span>@<?= e($p['instagram']) ?></span></div></a>
    <?php endif; ?>
    <?php if (!empty($p['cnpj'])): ?>
      <div class="dado"><?= icon('predio') ?><div><small>CNPJ</small><span><?= e(fmt_cnpj($p['cnpj'])) ?></span><?php if ($p['razao_social']): ?><small style="margin-top:2px"><?= e($p['razao_social']) ?></small><?php endif; ?></div></div>
    <?php endif; ?>
    <a class="dado" href="<?= e(url('p/' . $p['id'] . '/contato.vcf')) ?>"><?= icon('contato') ?><div><small>Agenda do celular</small><span>Salvar contato</span></div></a>
  </div>
</section>

<?php if (recomendacoes_ativas() && ($recomendacoes || $podeRecomendar || $minhaRecomendacao)): ?>
<section class="bloco-info" id="recomendacoes">
  <h2><?= $recomendacoes ? (count($recomendacoes) === 1 ? '1 recomendação' : count($recomendacoes) . ' recomendações') : 'Recomendações' ?></h2>
  <?php foreach ($recomendacoes as $r): ?>
    <figure class="recomendacao">
      <blockquote><?= nl2br(e($r['texto'])) ?></blockquote>
      <figcaption>
        <a class="link" href="<?= e(url('p/' . $r['autor_id'])) ?>"><?= e(nome_exibicao(['empresa' => $r['autor_empresa'], 'responsavel' => $r['autor_nome']])) ?></a>,
        <?= e(data_br($r['atualizado_em'] ?: $r['criado_em'])) ?>
      </figcaption>
      <?php if ($meu): ?>
        <?php if ($r['denunciada_em']): ?>
          <p class="campo-ajuda">Você pediu para a equipe rever esta recomendação.</p>
        <?php else: ?>
          <details class="recomendacao-denunciar">
            <summary>Pedir para a equipe rever</summary>
            <form method="post" action="<?= e(url('recomendacoes/denunciar')) ?>" class="form">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <div class="campo">
                <label class="campo-rotulo" for="den-<?= (int)$r['id'] ?>">O que está errado?</label>
                <textarea class="entrada" id="den-<?= (int)$r['id'] ?>" name="motivo" rows="3" maxlength="300" data-obrigatorio></textarea>
              </div>
              <button type="submit" class="botao botao-secundario botao-pequeno">Enviar para a equipe</button>
            </form>
          </details>
        <?php endif; ?>
      <?php endif; ?>
    </figure>
  <?php endforeach; ?>
  <?php if (!$recomendacoes && !$meu): ?>
    <p class="texto-fraco">Ninguém recomendou este perfil ainda.</p>
  <?php endif; ?>
  <?php if ($minhaRecomendacao && $minhaRecomendacao['status'] !== 'publicada'): ?>
    <div class="aviso<?= $minhaRecomendacao['status'] === 'rejeitada' || $minhaRecomendacao['status'] === 'removida' ? ' aviso-vermelho' : '' ?>" style="margin-top:12px"><?= icon('info') ?><p>
      <strong>Sua recomendação: <?= e(RECOMENDACAO_STATUS[$minhaRecomendacao['status']]) ?>.</strong>
      <?php if ($minhaRecomendacao['status'] === 'pendente'): ?>A equipe confere antes de publicar.<?php endif; ?>
      <?php if ($minhaRecomendacao['motivo']): ?>Motivo: <?= e($minhaRecomendacao['motivo']) ?><?php endif; ?>
    </p></div>
  <?php endif; ?>
  <?php if ($podeRecomendar && ($minhaRecomendacao['status'] ?? '') !== 'removida'): ?>
    <a class="botao botao-secundario botao-bloco" style="margin-top:12px" href="<?= e(url('p/' . $p['id'] . '/recomendar')) ?>"><?= icon('recomendar') ?> <?= $minhaRecomendacao ? 'Editar minha recomendação' : 'Recomendar este perfil' ?></a>
  <?php endif; ?>
</section>
<?php endif; ?>

<p class="centro texto-pequeno texto-fraco" style="padding:26px 16px 0">Na rede desde <?= e(data_br($p['criado_em'])) ?></p>
