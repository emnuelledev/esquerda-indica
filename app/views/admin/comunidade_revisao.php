<?php
/**
 * @var array $rev @var string $tipo @var array $item @var ?array $autor @var ?array $moderador @var bool $edicao
 * @var array $campos @var ?string $imagem @var bool $precisaVinculo @var ?array $membroVinculo @var ?array $representacao
 * @var array $historico @var string $acao
 */
$t = comunidade_tipo($tipo);
$pendente = $rev['status'] === 'pendente';
?>
<section class="secao" style="padding-top:16px">
  <div class="vaga-meta" style="margin:0 0 10px">
    <span class="etiqueta etiqueta-preta"><?= e($t['rotulo']) ?></span>
    <span class="etiqueta"><?= $rev['primeiro_envio'] ? 'Novo envio' : 'Alteração de conteúdo no ar' ?></span>
    <span class="etiqueta<?= $rev['status'] === 'aprovada' ? ' etiqueta-verde' : ($rev['status'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(COMUNIDADE_REVISAO_STATUS[$rev['status']]) ?></span>
  </div>
  <h1 class="vaga-titulo"><?= e($rev['dados']['nome'] ?? $item['nome']) ?></h1>
  <div class="cartao" style="margin-top:14px">
    <p class="texto-pequeno texto-fraco">Dados visíveis só para a moderação</p>
    <p style="margin-top:6px"><strong>Enviado por:</strong> <?= $autor ? e($autor['responsavel']) . ' (' . e($autor['email']) . ')' : 'conta excluída' ?>
      <?php if ($autor): ?> <a class="link" href="<?= e(url('admin/usuarios/' . $autor['id'])) ?>">ver conta</a><?php endif; ?></p>
    <p><strong>Enviado em:</strong> <?= e(data_br($rev['enviado_em'], true)) ?></p>
    <?php if (!$pendente && $rev['decidido_em']): ?>
      <p><strong>Decidido em:</strong> <?= e(data_br($rev['decidido_em'], true)) ?><?= $moderador ? ' por ' . e($moderador['responsavel']) : ' (publicação automática)' ?></p>
    <?php endif; ?>
    <?php if ($edicao): ?><p class="texto-pequeno" style="margin-top:6px">A versão atual continua no ar até esta alteração ser aprovada. <a class="link" href="<?= e(comunidade_url($tipo, (int)$item['id'])) ?>" target="_blank" rel="noopener">Ver versão no ar</a></p><?php endif; ?>
  </div>
</section>

<?php if ($rev['status'] === 'rejeitada' && $rev['justificativa']): ?>
<section class="secao"><h2 class="secao-titulo" style="margin-bottom:8px">Motivo da rejeição</h2><p class="solicitacao-motivo"><?= e($rev['justificativa']) ?></p></section>
<?php endif; ?>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:8px"><?= $edicao ? 'O que muda' : 'Conteúdo enviado' ?></h2>
  <?php if (!$campos): ?>
    <p class="texto-fraco">Nenhum campo foi alterado em relação à versão no ar.</p>
  <?php else: ?>
    <table class="tabela-dif">
      <?php foreach ($campos as $c): ?>
        <tr><th><?= e($c['rotulo']) ?></th><td>
          <?php if ($c['campo'] === 'imagem' && $imagem): ?>
            <img src="<?= e($imagem) ?>" alt="Imagem enviada" style="width:100%;border-radius:12px;aspect-ratio:16/9;object-fit:cover">
          <?php else: ?>
            <?php if ($edicao && $c['antes'] !== ''): ?><del><?= nl2br(e($c['antes'])) ?></del><br><?php endif; ?>
            <ins><?= $c['depois'] !== '' ? nl2br(e($c['depois'])) : '<em>vazio</em>' ?></ins>
          <?php endif; ?>
        </td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
  <p class="campo-ajuda" style="margin-top:8px">Confira se o texto, os links e a imagem respeitam as regras da Comunidade e não expõem dados pessoais (endereço de casa, telefone ou e-mail pessoal, pessoas identificáveis sem autorização).</p>
</section>

<?php if ($pendente): ?>
<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:12px">Decisão</h2>
  <form method="post" action="<?= e($acao) ?>" class="form" style="gap:14px">
    <?= csrf_field() ?>
    <input type="hidden" name="voltar_tipo" value="<?= e((string)input('voltar_tipo')) ?>">

    <?php if ($precisaVinculo): ?>
      <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p>Quem enviou indicou a organização <strong><?= e(comunidade_valor_legivel('organizacao_id', $rev['dados']['organizacao_id'])) ?></strong>, mas ainda não é representante confirmado dela. Para aprovar, escolha uma opção.</p></div>
      <div class="opcoes opcoes-2">
        <?php if ($membroVinculo && $membroVinculo['status'] === 'pendente'): ?>
          <label class="opcao"><input type="radio" name="vinculo" value="confirmar"<?= old('vinculo') === 'confirmar' ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo">Confirmar a representação</span><span class="opcao-texto">e publicar com a organização</span></span></label>
        <?php endif; ?>
        <label class="opcao"><input type="radio" name="vinculo" value="remover"<?= old('vinculo') === 'remover' ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo">Publicar sem a organização</span><span class="opcao-texto">o vínculo é retirado</span></span></label>
      </div>
    <?php endif; ?>

    <?php if ($representacao && $representacao['status'] === 'pendente'): ?>
      <?= marcar('representacao', '<strong>Confirmar quem enviou como representante desta organização.</strong> Deixe desmarcado se não houver indicação de que a pessoa fala pela organização.', old('representacao') === '1') ?>
    <?php endif; ?>

    <div class="campo">
      <label class="campo-rotulo" for="c-nota">Observação interna <small>(opcional, só para aprovação)</small></label>
      <input class="entrada" id="c-nota" name="nota" maxlength="1000" value="<?= e(old('nota')) ?>">
    </div>
    <button type="submit" name="decisao" value="aprovar" class="botao botao-primario botao-bloco"><?= icon('check') ?> Aprovar e publicar</button>

    <div class="campo" style="margin-top:10px">
      <label class="campo-rotulo" for="c-just">Motivo da rejeição <small>(quem enviou vai ver)</small></label>
      <textarea class="entrada" id="c-just" name="justificativa" rows="3" maxlength="1000" placeholder="Explique o que precisa mudar para a publicação ser aprovada."><?= e(old('justificativa')) ?></textarea>
    </div>
    <button type="submit" name="decisao" value="rejeitar" class="botao botao-secundario botao-bloco"><?= icon('fechar') ?> Rejeitar com este motivo</button>
  </form>
</section>
<?php endif; ?>

<section class="secao">
  <div class="secao-cabeca">
    <h2 class="secao-titulo">Histórico de análises</h2>
    <a class="secao-link" href="<?= e(url('admin/comunidade/item', ['tipo' => $tipo, 'id' => $item['id']])) ?>">Gerenciar</a>
  </div>
  <?php partial('admin/comunidade_historico', ['historico' => $historico, 'atual' => (int)$rev['id']]); ?>
</section>
