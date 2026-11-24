<?php
/**
 * @var string $tipo @var array $x @var string $status @var ?string $arquivadoMotivo @var bool $podeEditar
 * @var bool $moderacao @var ?array $ultima @var array $analises @var ?array $organizacao @var ?array $iniciativa @var array $iniciativas @var array $eventos
 */
$t = comunidade_tipo($tipo);
$img = comunidade_imagem_url($x);
$externo = 'target="_blank" rel="noopener nofollow ugc"';
$evento = $tipo === 'evento';
$encerrado = $evento && evento_encerrado($x);
$contatos = [];
if (!empty($x['link_inscricao'])) $contatos[] = ['link', $x['modalidade'] === 'presencial' ? 'Inscrição' : 'Inscrição ou participação online', $x['link_inscricao']];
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
    <?php if ($encerrado): ?><span class="etiqueta etiqueta-preta">Evento encerrado</span><?php endif; ?>
    <?php if ($evento): ?><span class="etiqueta"><?= e(EVENTO_MODALIDADES[$x['modalidade']] ?? '') ?></span><?php endif; ?>
    <span class="etiqueta etiqueta-vermelha"><?= e($x['categoria_nome']) ?></span>
    <?php if ($tipo === 'organizacao'): ?><span class="etiqueta"><?= e(ORGANIZACAO_NATUREZAS[$x['natureza']] ?? '') ?></span><?php endif; ?>
    <?php if (($x['verificacao'] ?? '') === 'verificada'): ?><span class="etiqueta etiqueta-verde"><?= icon('check') ?> Organização verificada</span><?php endif; ?>
  </div>
  <h1 class="vaga-titulo"><?= e($x['nome']) ?></h1>
  <?php if (!empty($x['resumo'])): ?><p class="com-resumo"><?= e($x['resumo']) ?></p><?php endif; ?>
</header>

<?php if ($evento): ?>
<div class="vaga-fatos">
  <div class="vaga-fato" style="grid-column:1 / -1"><small>Quando</small><span><?= e(evento_quando($x)) ?></span></div>
  <div class="vaga-fato"><small>Onde</small><span><?= e(comunidade_local($x)) ?></span></div>
  <div class="vaga-fato"><small>Área</small><span><?= e($x['categoria_nome']) ?></span></div>
  <?php if (!empty($x['local_publico'])): ?><div class="vaga-fato" style="grid-column:1 / -1"><small>Local</small><span><?= e($x['local_publico']) ?></span></div><?php endif; ?>
</div>
<?php if ($encerrado): ?>
  <div class="secao" style="padding-top:16px"><div class="aviso"><?= icon('relogio') ?><p>Este evento já aconteceu. A página fica como registro.</p></div></div>
<?php elseif ($status === 'publicado'): ?>
  <div class="secao" style="padding-top:16px">
    <div class="botoes">
      <?php partial('salvar', ['u' => $u, 'tipo' => 'evento', 'id' => (int)$x['id']]); ?>
      <a class="botao botao-secundario" href="<?= e(url($t['rota'] . '/' . $x['id'] . '/agenda.ics')) ?>" download><?= icon('calendario') ?>Pôr na agenda</a>
    </div>
    <?php if ($u): ?><p class="campo-ajuda" style="margin-top:8px">Salvo, o evento gera um lembrete no sino um dia antes.</p><?php endif; ?>
  </div>
<?php endif; ?>
<?php else: ?>
<div class="vaga-fatos">
  <div class="vaga-fato"><small>Onde atua</small><span><?= e(comunidade_local($x)) ?></span></div>
  <div class="vaga-fato"><small>Área</small><span><?= e($x['categoria_nome']) ?></span></div>
  <?php if ($x['publicado_em']): ?><div class="vaga-fato"><small>Na Comunidade desde</small><span><?= e(data_br($x['publicado_em'])) ?></span></div><?php endif; ?>
</div>
<?php endif; ?>

<section class="bloco-info"><h2>Sobre</h2><p><?= e($x['descricao']) ?></p></section>

<?php if (!empty($chamadas)): ?>
  <section class="bloco-info">
    <h2>Precisa de ajuda</h2>
    <div class="com-lista"><?php foreach ($chamadas as $c) partial('voluntariado/cartao', ['c' => $c]); ?></div>
  </section>
<?php endif; ?>

<?php if ($organizacao): ?>
  <section class="bloco-info">
    <h2>Organização responsável</h2>
    <div class="com-lista"><?php partial('comunidade/cartao', ['tipo' => 'organizacao', 'x' => $organizacao]); ?></div>
  </section>
<?php endif; ?>

<?php if (!empty($iniciativa)): ?>
  <section class="bloco-info">
    <h2>Iniciativa</h2>
    <div class="com-lista"><?php partial('comunidade/cartao', ['tipo' => 'iniciativa', 'x' => $iniciativa]); ?></div>
  </section>
<?php endif; ?>

<?php if ($iniciativas): ?>
  <section class="bloco-info">
    <h2>Iniciativas</h2>
    <div class="com-lista"><?php foreach ($iniciativas as $i) partial('comunidade/cartao', ['tipo' => 'iniciativa', 'x' => $i]); ?></div>
  </section>
<?php endif; ?>

<?php if (!empty($eventos)): ?>
  <section class="bloco-info">
    <h2>Próximos eventos</h2>
    <div class="com-lista"><?php foreach ($eventos as $ev) partial('comunidade/cartao', ['tipo' => 'evento', 'x' => $ev]); ?></div>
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

<?php if (!empty($analises)): ?>
  <section class="bloco-info">
    <h2>Histórico de análises</h2>
    <p class="campo-ajuda">Só quem mantém esta publicação e a equipe veem este histórico.</p>
    <?php foreach ($analises as $h): ?>
      <div class="registro">
        <div class="registro-topo">
          <span class="registro-titulo"><span class="etiqueta<?= $h['status'] === 'aprovada' ? ' etiqueta-verde' : ($h['status'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(COMUNIDADE_REVISAO_STATUS[$h['status']] ?? $h['status']) ?></span> <?= $h['primeiro_envio'] ? 'Envio' : 'Alteração' ?></span>
          <span class="registro-data"><?= e(data_br($h['enviado_em'] ?: $h['criado_em'])) ?></span>
        </div>
        <?php if ($h['status'] === 'rejeitada' && $h['justificativa']): ?><p class="registro-texto">Motivo: <?= e($h['justificativa']) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<div class="secao">
  <div class="botoes">
    <?php if ($moderacao): ?>
      <a class="botao botao-secundario" href="<?= e(url('admin/comunidade/item', ['tipo' => $tipo, 'id' => $x['id']])) ?>"><?= icon('admin') ?> Gerenciar no painel</a>
    <?php endif; ?>
    <?php if ($podeEditar): ?>
      <a class="botao botao-secundario" href="<?= e(comunidade_url_edicao($tipo, (int)$x['id'])) ?>"><?= icon('editar') ?> Editar</a>
      <a class="botao botao-secundario" href="<?= e(url('conta/publicacoes', ['ver' => $tipo])) ?>"><?= icon('caixa') ?> Minhas publicações</a>
    <?php endif; ?>
    <?php if ($podeEditar && $status === 'publicado' && !$evento && voluntariado_ativo()): ?>
      <a class="botao botao-secundario" href="<?= e(url('conta/voluntariado/nova', [$tipo => $x['id']])) ?>"><?= icon('maos') ?> Pedir voluntários</a>
    <?php endif; ?>
    <?php if ($status === 'publicado'): ?>
      <?php if (!$evento): partial('salvar', ['u' => $u, 'tipo' => $tipo, 'id' => (int)$x['id']]); endif; ?>
      <?php partial('compartilhar', [
          'texto' => $evento && !$encerrado ? $x['nome'] . ', ' . evento_horario_curto($x) . ' em ' . date('d/m', strtotime(evento_no_fuso($x['inicio_em'], (string)$x['fuso'])[0])) . '. Veja no Esquerda Indica:' : $x['nome'] . ' na Comunidade do Esquerda Indica:',
          'endereco' => url_absoluta($t['rota'] . '/' . $x['id']), 'titulo' => $x['nome']]); ?>
    <?php endif; ?>
  </div>
</div>
