<?php
/**
 * @var string $tipo @var array $x @var string $status @var ?string $arquivadoMotivo @var bool $podeEditar
 * @var bool $moderacao @var ?array $ultima @var ?array $organizacao @var array $iniciativas
 */
$t = comunidade_tipo($tipo);
$img = comunidade_imagem_url($x);
$externo = 'target="_blank" rel="noopener nofollow ugc"';
$contatos = [];
if (!empty($x['link_participacao'])) $contatos[] = ['link', 'Como participar', $x['link_participacao']];
if (!empty($x['site'])) $contatos[] = ['globo', 'Site', $x['site']];
if (!empty($x['link_extra'])) $contatos[] = ['link', 'Mais informações', $x['link_extra']];
if (!empty($x['instagram'])) $contatos[] = ['instagram', '@' . $x['instagram'], link_instagram($x['instagram'])];
if (!empty($x['email_publico'])) $contatos[] = ['email', $x['email_publico'], 'mailto:' . $x['email_publico']];
if (!empty($x['telefone_publico'])) $contatos[] = ['telefone', fmt_telefone($x['telefone_publico']), 'tel:+55' . $x['telefone_publico']];
?>
<?php if ($podeEditar || $moderacao): ?>
  <?php [$sit, $cls, $texto] = comunidade_situacao(['status' => $status, 'publicado_em' => $x['publicado_em'], 'arquivado_motivo' => $arquivadoMotivo,
      'rev_status' => $ultima['status'] ?? null, 'rev_justificativa' => $ultima['justificativa'] ?? null]); ?>
  <?php if ($status !== 'publicado' || in_array($ultima['status'] ?? '', ['pendente', 'rascunho', 'rejeitada'], true)): ?>
  <div class="secao" style="padding-top:16px">
    <div class="aviso<?= $status === 'rejeitado' ? ' aviso-vermelho' : '' ?>"><?= icon('info') ?><p>
      <span class="<?= e($cls) ?>"><?= e($sit) ?></span> <?= e($texto) ?>
      <?php if ($status !== 'publicado'): ?><br><small>Só você e a equipe de moderação veem esta página.</small><?php endif; ?>
    </p></div>
  </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($img): ?>
  <figure class="com-capa"><img src="<?= e($img) ?>" alt="" width="1200" height="675"></figure>
<?php endif; ?>

<header class="vaga-cabeca">
  <div class="vaga-meta" style="margin:0 0 12px">
    <span class="etiqueta etiqueta-vermelha"><?= e($x['categoria_nome']) ?></span>
    <?php if ($tipo === 'organizacao'): ?><span class="etiqueta"><?= e(ORGANIZACAO_NATUREZAS[$x['natureza']] ?? '') ?></span><?php endif; ?>
    <?php if (($x['verificacao'] ?? '') === 'verificada'): ?><span class="etiqueta etiqueta-verde"><?= icon('check') ?> Organização verificada</span><?php endif; ?>
  </div>
  <h1 class="vaga-titulo"><?= e($x['nome']) ?></h1>
  <?php if (!empty($x['resumo'])): ?><p class="com-resumo"><?= e($x['resumo']) ?></p><?php endif; ?>
</header>

<div class="vaga-fatos">
  <div class="vaga-fato"><small>Onde atua</small><span><?= e(comunidade_local($x)) ?></span></div>
  <div class="vaga-fato"><small>Área</small><span><?= e($x['categoria_nome']) ?></span></div>
  <?php if ($x['publicado_em']): ?><div class="vaga-fato"><small>Na Comunidade desde</small><span><?= e(data_br($x['publicado_em'])) ?></span></div><?php endif; ?>
</div>

<section class="bloco-info"><h2>Sobre</h2><p><?= e($x['descricao']) ?></p></section>

<?php if ($organizacao): ?>
  <section class="bloco-info">
    <h2>Organização responsável</h2>
    <div class="com-lista"><?php partial('comunidade/cartao', ['tipo' => 'organizacao', 'x' => $organizacao]); ?></div>
  </section>
<?php endif; ?>

<?php if ($iniciativas): ?>
  <section class="bloco-info">
    <h2>Iniciativas</h2>
    <div class="com-lista"><?php foreach ($iniciativas as $i) partial('comunidade/cartao', ['tipo' => 'iniciativa', 'x' => $i]); ?></div>
  </section>
<?php endif; ?>

<?php if ($contatos): ?>
  <section class="bloco-info">
    <h2>Contatos e participação</h2>
    <nav class="menu" style="margin-top:4px">
      <?php foreach ($contatos as [$ic, $rot, $href]): ?>
        <a class="menu-item" href="<?= e($href) ?>" <?= $externo ?>><?= icon($ic) ?><span style="overflow-wrap:anywhere"><?= e($rot) ?></span><?= icon('seta') ?></a>
      <?php endforeach; ?>
    </nav>
    <p class="campo-ajuda" style="margin-top:8px">Links e contatos informados por quem cadastrou. Eles levam para fora da plataforma.</p>
  </section>
<?php endif; ?>

<div class="secao">
  <div class="botoes">
    <?php if ($podeEditar): ?>
      <a class="botao botao-secundario" href="<?= e(comunidade_url_edicao($tipo, (int)$x['id'])) ?>"><?= icon('editar') ?> Editar</a>
      <a class="botao botao-secundario" href="<?= e(url('conta/publicacoes', ['ver' => $tipo])) ?>"><?= icon('caixa') ?> Minhas publicações</a>
    <?php endif; ?>
    <?php if ($status === 'publicado'): ?>
      <button type="button" class="botao botao-secundario" aria-label="Compartilhar" data-compartilhar="<?= e(url_absoluta($t['rota'] . '/' . $x['id'])) ?>" data-titulo="<?= e($x['nome']) ?>" data-texto="<?= e($x['nome'] . ' na Comunidade do Esquerda Indica:') ?>"><?= icon('compartilhar') ?> Compartilhar</button>
    <?php endif; ?>
  </div>
</div>
