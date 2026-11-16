<?php
/** @var string $ver @var array $tipos @var array $contagem @var array $itens @var bool $podeCriar @var array $eu */
$t = comunidade_tipo($ver);
$aqui = url('conta/publicacoes');
?>
<section class="secao" style="padding-top:16px">
  <nav class="abas-internas">
    <?php foreach ($tipos as $tp): ?>
      <a href="<?= e(url('conta/publicacoes', ['ver' => $tp])) ?>" class="<?= $ver === $tp ? 'ativa' : '' ?>"<?= $ver === $tp ? ' aria-current="page"' : '' ?>><?= e(comunidade_tipo($tp)['plural']) ?><?= $contagem[$tp] ? ' (' . $contagem[$tp] . ')' : '' ?></a>
    <?php endforeach; ?>
  </nav>
</section>

<?php if ($podeCriar): ?>
<section class="secao" style="padding-top:16px">
  <a class="botao botao-primario botao-bloco" href="<?= e(comunidade_url_edicao($ver)) ?>"><?= icon('mais') ?> Cadastrar <?= e(mb_strtolower($t['rotulo'])) ?></a>
</section>
<?php endif; ?>

<section class="secao">
  <?php if (!$itens): ?>
    <div class="vazio-estado" style="padding-top:24px">
      <?= icon($ver === 'organizacao' ? 'predio' : 'comunidade') ?>
      <h2>Nada por aqui ainda</h2>
      <p>O que você cadastrar aparece aqui, com a situação da análise.</p>
    </div>
  <?php else: ?>
    <?php foreach ($itens as $x): [$sit, $cls, $texto] = comunidade_situacao($x); ?>
      <article class="vaga-gestao<?= in_array($x['status'], ['arquivado', 'rejeitado'], true) ? ' apagada' : '' ?>">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
          <a href="<?= e(comunidade_url($ver, (int)$x['id'])) ?>" style="text-decoration:none;color:inherit;min-width:0">
            <p class="vaga-titulo"><?= e($x['nome']) ?></p>
          </a>
          <span class="<?= e($cls) ?>"><?= e($sit) ?></span>
        </div>
        <p class="registro-texto" style="margin-top:6px"><?= e($texto) ?></p>
        <?php if ($ver === 'organizacao' && (int)$x['cadastrado_por'] === (int)$eu['id']): ?>
          <p class="registro-texto" style="margin-top:4px">
            <?php if ($x['representacao'] === 'ativo'): ?>Sua representação foi confirmada pela equipe.
            <?php elseif ($x['representacao'] === 'pendente'): ?>Sua representação ainda não foi confirmada. Até lá, você não pode ligar iniciativas e eventos a esta organização.
            <?php else: ?>Você cadastrou esta organização, mas não é representante dela.<?php endif; ?>
          </p>
        <?php endif; ?>
        <div class="botoes">
          <a class="botao botao-secundario botao-pequeno" href="<?= e(comunidade_url_edicao($ver, (int)$x['id'])) ?>"><?= icon('editar') ?> <?= $x['status'] === 'rejeitado' ? 'Corrigir' : 'Editar' ?></a>
          <form method="post" action="<?= e($aqui) ?>" style="display:contents">
            <?= csrf_field() ?>
            <input type="hidden" name="tipo" value="<?= e($ver) ?>">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <?php if ($x['rev_status'] === 'rascunho'): ?>
              <button type="submit" name="acao" value="enviar" class="botao botao-claro botao-pequeno"><?= icon('enviar') ?> Enviar para análise</button>
            <?php endif; ?>
          </form>
          <?php if ($x['status'] !== 'arquivado'): ?>
            <button type="button" class="botao botao-claro botao-pequeno" data-abrir="#dialogo-arquivar" data-campos="<?= e(json_encode(['id' => (int)$x['id'], 'nome' => $x['nome']], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('caixa') ?> Arquivar</button>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<div class="dialogo" id="dialogo-arquivar" hidden>
  <div class="dialogo-fundo" data-fechar></div>
  <div class="dialogo-caixa" role="alertdialog" aria-modal="true" aria-labelledby="t-arq">
    <div class="dialogo-icone"><?= icon('caixa') ?></div>
    <h2 id="t-arq">Arquivar “<span data-texto="nome"></span>”?</h2>
    <p>A publicação sai do ar na hora e continua guardada aqui. Para voltar ao ar, ela passa por uma nova análise.</p>
    <form method="post" action="<?= e($aqui) ?>" class="form">
      <?= csrf_field() ?><input type="hidden" name="acao" value="arquivar"><input type="hidden" name="tipo" value="<?= e($ver) ?>"><input type="hidden" name="id" value="">
      <div class="botoes-coluna">
        <button type="submit" class="botao botao-primario botao-bloco">Arquivar publicação</button>
        <button type="button" class="botao botao-secundario botao-bloco" data-fechar>Cancelar</button>
      </div>
    </form>
  </div>
</div>
