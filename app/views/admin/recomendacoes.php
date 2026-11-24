<?php
/** @var array $fila @var bool $ativas */
?>
<section class="secao">
  <p class="texto-fraco">Recomendações novas ou editadas esperam aqui antes de aparecer no perfil. As denunciadas pela dona do perfil voltam para cá, e continuam no ar até a decisão.</p>
  <?php if (!$ativas): ?><div class="aviso" style="margin-top:12px"><?= icon('info') ?><p>As recomendações estão desligadas em Configurações. Nada aparece nos perfis.</p></div><?php endif; ?>
</section>

<section class="secao" style="padding-top:8px">
  <?php if (!$fila): ?>
    <div class="vazio-estado"><?= icon('recomendar') ?><h2>Nada para revisar</h2><p>Quando alguém recomendar um perfil, a recomendação aparece aqui.</p></div>
  <?php endif; ?>

  <?php foreach ($fila as $r): $denuncia = $r['status'] === 'publicada'; $perfil = nome_exibicao(['empresa' => $r['perfil_empresa'], 'responsavel' => $r['perfil_nome']]); ?>
    <article class="solicitacao">
      <p class="registro-topo">
        <span class="registro-titulo"><?php if ($denuncia): ?><span class="etiqueta etiqueta-vermelha">Denunciada</span><?php else: ?><span class="etiqueta etiqueta-preta"><?= $r['atualizado_em'] ? 'Editada' : 'Nova' ?></span><?php endif; ?></span>
        <span class="registro-data"><?= e(tempo_relativo($denuncia ? $r['denunciada_em'] : ($r['atualizado_em'] ?: $r['criado_em']))) ?></span>
      </p>
      <p class="registro-texto">De <a class="link" href="<?= e(url('admin/usuarios/' . $r['autor_id'])) ?>"><?= e($r['autor_nome']) ?></a> para <a class="link" href="<?= e(url('p/' . $r['perfil_id'])) ?>"><?= e($perfil) ?></a></p>
      <blockquote class="solicitacao-motivo"><?= nl2br(e($r['texto'])) ?></blockquote>
      <?php if ($denuncia): ?><p class="registro-texto"><strong>Motivo da denúncia:</strong> <?= e($r['denuncia']) ?></p><?php endif; ?>
      <form method="post" action="<?= e(url('admin/recomendacoes')) ?>" class="form" style="gap:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <div class="campo">
          <label class="campo-rotulo" for="m-<?= (int)$r['id'] ?>">Motivo <small>(obrigatório para <?= $denuncia ? 'remover' : 'recusar' ?>; quem escreveu vê)</small></label>
          <input class="entrada" id="m-<?= (int)$r['id'] ?>" name="motivo" maxlength="255">
        </div>
        <div class="botoes">
          <?php if ($denuncia): ?>
            <button type="submit" name="decisao" value="manter" class="botao botao-secundario botao-pequeno"><?= icon('check') ?> Manter no ar</button>
            <button type="submit" name="decisao" value="remover" class="botao botao-primario botao-pequeno"><?= icon('lixeira') ?> Remover</button>
          <?php else: ?>
            <button type="submit" name="decisao" value="aprovar" class="botao botao-primario botao-pequeno"><?= icon('check') ?> Publicar</button>
            <button type="submit" name="decisao" value="rejeitar" class="botao botao-secundario botao-pequeno"><?= icon('fechar') ?> Recusar</button>
          <?php endif; ?>
        </div>
      </form>
    </article>
  <?php endforeach; ?>
</section>
