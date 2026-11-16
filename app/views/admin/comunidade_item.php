<?php
/**
 * @var string $tipo @var array $item @var ?array $cadastro @var array $membros @var array $historico @var ?array $aberta @var string $acao
 */
[$sit, $cls, $texto] = comunidade_situacao($item + ['rev_status' => $historico[0]['status'] ?? null, 'rev_justificativa' => $historico[0]['justificativa'] ?? null]);
$statusMembro = ['pendente' => 'Pedido em análise', 'ativo' => 'Representante', 'recusado' => 'Recusado', 'revogado' => 'Revogado'];
?>
<section class="secao" style="padding-top:16px">
  <div class="vaga-meta" style="margin:0 0 10px"><span class="<?= e($cls) ?>"><?= e($sit) ?></span>
    <?php if ($tipo === 'organizacao' && $item['verificacao'] === 'verificada'): ?><span class="etiqueta etiqueta-verde">Verificada</span><?php endif; ?></div>
  <h1 class="vaga-titulo"><?= e($item['nome']) ?></h1>
  <p class="registro-texto" style="margin-top:6px"><?= e($texto) ?></p>
  <div class="cartao" style="margin-top:14px">
    <p class="texto-pequeno texto-fraco">Dados visíveis só para a moderação</p>
    <p style="margin-top:6px"><strong>Cadastrado por:</strong> <?= $cadastro ? e($cadastro['responsavel']) . ' (' . e($cadastro['email']) . ') <a class="link" href="' . e(url('admin/usuarios/' . $cadastro['id'])) . '">ver conta</a>' : 'conta excluída' ?></p>
    <p><strong>Criado em:</strong> <?= e(data_br($item['criado_em'], true)) ?></p>
    <?php if ($item['publicado_em']): ?><p><strong>Publicado desde:</strong> <?= e(data_br($item['publicado_em'], true)) ?></p><?php endif; ?>
    <?php if ($item['arquivado_em']): ?><p><strong>Arquivado em:</strong> <?= e(data_br($item['arquivado_em'], true)) ?></p><?php endif; ?>
  </div>
  <div class="botoes" style="margin-top:14px">
    <a class="botao botao-secundario botao-pequeno" href="<?= e(comunidade_url($tipo, (int)$item['id'])) ?>"><?= icon('olho') ?> Ver página</a>
    <?php if ($aberta && $aberta['status'] === 'pendente'): ?><a class="botao botao-primario botao-pequeno" href="<?= e(url('admin/comunidade/revisoes/' . $aberta['id'])) ?>"><?= icon('check') ?> Analisar envio</a><?php endif; ?>
  </div>
</section>

<?php if ($tipo === 'organizacao'): ?>
<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:6px">Representantes</h2>
  <p class="campo-ajuda" style="margin-bottom:10px">Nunca aparecem em telas públicas. Representantes ativos podem editar a organização e ligar iniciativas e eventos a ela.</p>
  <?php if (!$membros): ?><p class="texto-fraco">Ninguém representa esta organização ainda.</p><?php endif; ?>
  <?php foreach ($membros as $m): ?>
    <div class="registro">
      <div class="registro-topo">
        <span class="registro-titulo"><?= e($m['responsavel']) ?> <span class="texto-fraco" style="font-weight:400">(<?= e($m['email']) ?>)</span></span>
        <span class="etiqueta<?= $m['status'] === 'ativo' ? ' etiqueta-verde' : '' ?>"><?= e($statusMembro[$m['status']] ?? $m['status']) ?></span>
      </div>
      <p class="registro-texto"><?= (int)$m['usuario_id'] === (int)$item['cadastrado_por'] ? 'Cadastrou a organização. ' : '' ?>Pedido em <?= e(data_br($m['solicitado_em'])) ?><?= $m['decidido_em'] ? ', decidido em ' . e(data_br($m['decidido_em'])) : '' ?>.</p>
      <?php if (in_array($m['status'], ['pendente', 'ativo'], true)): ?>
      <form method="post" action="<?= e($acao) ?>" class="botoes" style="margin-top:8px">
        <?= csrf_field() ?><input type="hidden" name="usuario_id" value="<?= (int)$m['usuario_id'] ?>">
        <?php if ($m['status'] === 'pendente'): ?>
          <button type="submit" name="acao" value="confirmar" class="botao botao-primario botao-pequeno"><?= icon('check') ?> Confirmar</button>
          <button type="submit" name="acao" value="recusar" class="botao botao-secundario botao-pequeno"><?= icon('fechar') ?> Recusar</button>
        <?php else: ?>
          <button type="submit" name="acao" value="revogar" class="botao botao-claro botao-pequeno"><?= icon('bloquear') ?> Revogar</button>
        <?php endif; ?>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Histórico de análises</h2>
  <?php partial('admin/comunidade_historico', ['historico' => $historico, 'atual' => 0]); ?>
</section>

<section class="secao">
  <?php if ($item['status'] === 'arquivado'): ?>
    <?php if (!empty($item['publicado_em'])): ?>
      <form method="post" action="<?= e($acao) ?>"><?= csrf_field() ?>
        <button type="submit" name="acao" value="restaurar" class="botao botao-secundario botao-bloco"><?= icon('reiniciar') ?> Restaurar com a última versão aprovada</button>
      </form>
    <?php else: ?>
      <p class="campo-ajuda">Este conteúdo nunca foi aprovado. Ele só volta se quem cadastrou enviar de novo para análise.</p>
    <?php endif; ?>
  <?php else: ?>
    <button type="button" class="botao botao-secundario botao-bloco" data-abrir="#dialogo-arquivar"><?= icon('caixa') ?> Arquivar</button>
    <p class="campo-ajuda centro" style="margin-top:8px">Nada é apagado. O conteúdo sai do ar e quem cadastrou vê o motivo.</p>
  <?php endif; ?>
</section>

<div class="dialogo" id="dialogo-arquivar" hidden>
  <div class="dialogo-fundo" data-fechar></div>
  <div class="dialogo-caixa" role="alertdialog" aria-modal="true" aria-labelledby="t-arq">
    <div class="dialogo-icone"><?= icon('caixa') ?></div>
    <h2 id="t-arq">Arquivar “<?= e($item['nome']) ?>”?</h2>
    <p>Sai do ar na hora. Envios em análise são descartados. Dá para restaurar depois se já tiver sido aprovado.</p>
    <form method="post" action="<?= e($acao) ?>" class="form">
      <?= csrf_field() ?><input type="hidden" name="acao" value="arquivar">
      <div class="campo">
        <label class="campo-rotulo" for="c-motivo">Motivo <small>(quem cadastrou vai ver)</small></label>
        <input class="entrada" id="c-motivo" name="motivo" maxlength="255" data-obrigatorio>
      </div>
      <div class="botoes-coluna">
        <button type="submit" class="botao botao-primario botao-bloco">Arquivar</button>
        <button type="button" class="botao botao-secundario botao-bloco" data-fechar>Cancelar</button>
      </div>
    </form>
  </div>
</div>
