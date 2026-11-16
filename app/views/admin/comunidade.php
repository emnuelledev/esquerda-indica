<?php
/**
 * @var array $abas @var string $ver @var string $tipo @var string $status @var string $q @var array $lista
 * @var bool $temMais @var int $pagina @var int $nFila @var int $nRep
 */
$contagens = ['fila' => $nFila, 'representacoes' => $nRep];
$base = fn(array $extra = []) => url('admin/comunidade', array_merge(['ver' => $ver, 'tipo' => $tipo], $extra));
?>
<section class="secao" style="padding-top:14px">
  <nav class="chips chips-rolagem" aria-label="Seções da moderação">
    <?php foreach ($abas as $k => $rot): ?>
      <a class="chip<?= $ver === $k ? ' ativo' : '' ?>" href="<?= e(url('admin/comunidade', ['ver' => $k])) ?>"<?= $ver === $k ? ' aria-current="page"' : '' ?>><?= e($rot) ?><?php if (!empty($contagens[$k])): ?> <b><?= (int)$contagens[$k] ?></b><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($ver !== 'representacoes'): ?>
  <nav class="chips chips-rolagem" style="margin-top:10px" aria-label="Tipo de conteúdo">
    <?php if ($ver !== 'conteudos'): ?><a class="chip<?= $tipo === '' ? ' ativo' : '' ?>" href="<?= e(url('admin/comunidade', ['ver' => $ver])) ?>">Todos</a><?php endif; ?>
    <?php foreach (COMUNIDADE_TIPOS as $k => $tp): ?>
      <a class="chip<?= $tipo === $k ? ' ativo' : '' ?>" href="<?= e(url('admin/comunidade', ['ver' => $ver, 'tipo' => $k, 'status' => $status])) ?>"><?= e($tp['plural']) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</section>

<?php if ($ver === 'conteudos'): ?>
<section class="secao" style="padding-top:12px">
  <form method="get" action="<?= e(url('admin/comunidade')) ?>" role="search">
    <input type="hidden" name="ver" value="conteudos"><input type="hidden" name="tipo" value="<?= e($tipo) ?>"><input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="entrada-grupo"><?= icon('buscar') ?><input class="entrada" type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar pelo nome" aria-label="Buscar pelo nome"></div>
  </form>
  <nav class="chips chips-rolagem" style="margin-top:10px" aria-label="Situação">
    <?php foreach (COMUNIDADE_STATUS as $k => $rot): ?>
      <a class="chip<?= $status === $k ? ' ativo' : '' ?>" href="<?= e($base(['status' => $k, 'q' => $q])) ?>"><?= e($rot) ?></a>
    <?php endforeach; ?>
  </nav>
</section>
<?php endif; ?>

<section class="secao" style="padding-top:16px">
  <?php if (!$lista): ?>
    <div class="vazio-estado">
      <?= icon('comunidade') ?>
      <?php if ($ver === 'fila'): ?><h2>Nada esperando análise</h2><p>Quando alguém enviar uma publicação ou uma alteração, ela aparece aqui.</p>
      <?php elseif ($ver === 'representacoes'): ?><h2>Nenhum pedido de representação</h2><p>Quem cadastra uma organização pede para representá-la. Os pedidos aparecem aqui.</p>
      <?php elseif ($ver === 'decisoes'): ?><h2>Nenhuma decisão ainda</h2><p>Aprovações e rejeições ficam registradas aqui.</p>
      <?php else: ?><h2>Nada nesta situação</h2><p>Mude o tipo, a situação ou a busca.</p><?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($ver === 'fila' || $ver === 'decisoes'): ?>
    <?php foreach ($lista as $r): $tp = comunidade_tipo($r['tipo']); ?>
      <article class="solicitacao">
        <div class="vaga-meta" style="margin:0">
          <span class="etiqueta etiqueta-preta"><?= e($tp['rotulo']) ?></span>
          <span class="etiqueta"><?= $r['primeiro_envio'] ? 'Novo envio' : 'Alteração de conteúdo no ar' ?></span>
          <?php if ($ver === 'decisoes'): ?>
            <span class="etiqueta <?= $r['status'] === 'aprovada' ? 'etiqueta-verde' : 'etiqueta-vermelha' ?>"><?= $r['status'] === 'aprovada' ? 'Aprovada' : 'Rejeitada' ?></span>
          <?php endif; ?>
        </div>
        <div>
          <p class="item-nome"><?= e($r['item_nome']) ?></p>
          <p class="item-linha">
            Enviado por <?= $r['autor_nome'] !== null ? e($r['autor_nome']) . ' (' . e($r['autor_email']) . ')' : 'conta excluída' ?>, <?= e(tempo_relativo($r['enviado_em'])) ?>.
            <?php if ($ver === 'decisoes'): ?><br>Decidido por <?= $r['moderador_nome'] !== null ? e($r['moderador_nome']) : 'publicação automática' ?> em <?= e(data_br($r['decidido_em'], true)) ?>.<?php endif; ?>
          </p>
        </div>
        <?php if ($ver === 'decisoes' && $r['status'] === 'rejeitada' && $r['justificativa']): ?><p class="solicitacao-motivo"><?= e($r['justificativa']) ?></p><?php endif; ?>
        <div class="botoes">
          <a class="botao <?= $ver === 'fila' ? 'botao-primario' : 'botao-secundario' ?> botao-pequeno" href="<?= e(url('admin/comunidade/revisoes/' . $r['id'], ['voltar_tipo' => $tipo])) ?>"><?= icon($ver === 'fila' ? 'olho' : 'historico') ?> <?= $ver === 'fila' ? 'Analisar' : 'Ver detalhes' ?></a>
          <a class="botao botao-claro botao-pequeno" href="<?= e(url('admin/comunidade/item', ['tipo' => $r['tipo'], 'id' => $r['item_id']])) ?>"><?= icon('ajustes') ?> Gerenciar</a>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if ($ver === 'decisoes' && ($pagina > 1 || $temMais)): ?>
      <nav class="paginacao">
        <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?= e($base(['pagina' => $pagina - 1])) ?>"><?= icon('voltar') ?> Mais recentes</a><?php endif; ?>
        <?php if ($temMais): ?><a class="botao botao-primario botao-pequeno" href="<?= e($base(['pagina' => $pagina + 1])) ?>">Mais antigas <?= icon('seta') ?></a><?php endif; ?>
      </nav>
    <?php endif; ?>

  <?php elseif ($ver === 'representacoes'): ?>
    <p class="campo-ajuda" style="margin-bottom:12px">Confirme só quando houver indicação de que a pessoa fala pela organização. Representantes podem editar a organização e ligar iniciativas e eventos a ela. Esses vínculos nunca aparecem em telas públicas.</p>
    <?php foreach ($lista as $m): ?>
      <article class="solicitacao">
        <div>
          <p class="item-nome"><?= e($m['usuario_nome']) ?> <span class="texto-fraco" style="font-weight:400">(<?= e($m['usuario_email']) ?>)</span></p>
          <p class="item-linha">Pede para representar <a class="link" href="<?= e(url('admin/comunidade/item', ['tipo' => 'organizacao', 'id' => $m['organizacao_id']])) ?>"><?= e($m['org_nome']) ?></a>, <?= e(tempo_relativo($m['solicitado_em'])) ?>.
            <?= (int)$m['cadastrado_por'] === (int)$m['usuario_id'] ? 'Foi quem cadastrou a organização.' : '' ?></p>
          <?php if ($m['org_status'] !== 'publicado'): ?><p class="item-linha"><strong>A organização ainda não está no ar.</strong> Você pode decidir junto com a análise do envio.</p><?php endif; ?>
        </div>
        <form method="post" action="<?= e(url('admin/comunidade')) ?>" class="botoes">
          <?= csrf_field() ?>
          <input type="hidden" name="organizacao_id" value="<?= (int)$m['organizacao_id'] ?>"><input type="hidden" name="usuario_id" value="<?= (int)$m['usuario_id'] ?>">
          <button type="submit" name="decisao" value="confirmar" class="botao botao-primario botao-pequeno"><?= icon('check') ?> Confirmar</button>
          <button type="submit" name="decisao" value="recusar" class="botao botao-secundario botao-pequeno"><?= icon('fechar') ?> Recusar</button>
        </form>
      </article>
    <?php endforeach; ?>

  <?php else: ?>
    <?php foreach ($lista as $x): [$sit, $cls] = comunidade_situacao($x + ['rev_status' => null]); ?>
      <article class="vaga-gestao<?= $x['status'] === 'publicado' ? '' : ' apagada' ?>">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
          <a href="<?= e(url('admin/comunidade/item', ['tipo' => $tipo, 'id' => $x['id']])) ?>" style="text-decoration:none;color:inherit;min-width:0">
            <p class="vaga-titulo"><?= e($x['nome']) ?></p>
          </a>
          <span class="<?= e($cls) ?>"><?= e($sit) ?></span>
        </div>
        <p class="registro-texto" style="margin-top:6px">Atualizado <?= e(tempo_relativo($x['atualizado_em'] ?: $x['criado_em'])) ?>.<?= $x['arquivado_motivo'] ? ' Motivo do arquivamento: ' . e($x['arquivado_motivo']) : '' ?></p>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
