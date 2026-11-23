<?php /** @var string $casa @var ?array $p @var ?string $erro */ ?>
<?php if ($erro): ?>
  <div class="vazio-estado"><?= icon('alerta') ?><h2>Não foi possível carregar</h2><p><?= e($erro) ?></p>
    <a class="botao botao-secundario" href="<?= e(url('politica/projetos')) ?>" style="margin-top:8px">Voltar para a busca</a></div>
<?php else: ?>
<header class="vaga-cabeca">
  <div class="vaga-meta" style="margin:0 0 12px">
    <span class="etiqueta etiqueta-preta"><?= e(central_casa_nome($casa)) ?></span>
    <?php if ($p['tipo']): ?><span class="etiqueta"><?= e($p['tipo']) ?></span><?php endif; ?>
  </div>
  <h1 class="vaga-titulo"><?= e($p['identificacao']) ?><?= $p['apelido'] ? ': ' . e($p['apelido']) : '' ?></h1>
  <p class="com-resumo"><?= e($p['ementa'] ?: 'Ementa não informada pela API.') ?></p>
</header>

<div class="vaga-fatos">
  <div class="vaga-fato" style="grid-column:1 / -1"><small>Situação atual informada <?= $casa === 'camara' ? 'pela Câmara' : 'pelo Senado' ?></small><span><?= e($p['situacao'] ?? 'Não informada') ?><?= $p['situacao_data'] ? ' (' . e(data_br($p['situacao_data'])) . ')' : '' ?></span></div>
  <div class="vaga-fato"><small>Apresentação</small><span><?= e($p['apresentacao'] ? data_br($p['apresentacao']) : 'Não informada') ?></span></div>
  <div class="vaga-fato"><small>Autoria</small><span><?= e($p['autores'] ? implode(', ', array_slice($p['autores'], 0, 4)) . (count($p['autores']) > 4 ? ' e outros' : '') : 'Não informada') ?></span></div>
  <?php foreach ($p['detalhes'] as $rot => $val): ?><div class="vaga-fato"><small><?= e($rot) ?></small><span><?= e((string)$val) ?></span></div><?php endforeach; ?>
</div>

<section class="secao" style="padding-top:16px">
  <a class="botao botao-secundario botao-bloco" href="<?= e($p['url_oficial']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link') ?> Ver no site oficial <?= $casa === 'camara' ? 'da Câmara' : 'do Senado' ?></a>
  <p class="campo-ajuda" style="margin-top:8px">Dados de <?= e(data_br($p['buscado_em'], true)) ?><?= $p['desatualizado'] ? '. A API não respondeu agora: mostrando a última consulta guardada' : '' ?>.</p>
</section>

<section class="bloco-info">
  <h2>Votações</h2>
  <p class="campo-ajuda" style="margin-bottom:8px">O resultado de uma votação vale para aquela etapa. Ele não é a situação final do projeto.</p>
  <?php if (!$p['votacoes']): ?><p class="texto-fraco">Nenhuma votação registrada na API para este projeto.</p><?php endif; ?>
  <div class="cp-lista">
    <?php foreach ($p['votacoes'] as $v): $q = ['casa' => $v['casa'], 'id' => $v['id']] + ($v['casa'] === 'senado' ? ['data' => substr((string)$v['data'], 0, 10)] : []); ?>
      <a class="cp-votacao" href="<?= e(url('politica/votacao', $q)) ?>">
        <span class="vaga-meta" style="margin:0 0 6px"><span class="etiqueta<?= $v['resultado'] === 'aprovada' ? ' etiqueta-verde' : ($v['resultado'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(CENTRAL_RESULTADOS[$v['resultado']]) ?></span></span>
        <span class="cp-votacao-desc"><?= e(mb_strimwidth((string)$v['descricao'], 0, 220, '…')) ?></span>
        <span class="cp-noticia-meta"><?= e($v['data'] ? data_br($v['data']) : 'Data não informada') ?><?= $v['orgao'] ? ', ' . e($v['orgao']) : '' ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="bloco-info">
  <h2>Tramitação</h2>
  <?php if (!$p['tramitacoes']): ?><p class="texto-fraco">Tramitação não informada pela API.</p><?php endif; ?>
  <?php foreach ($p['tramitacoes'] as $t): ?>
    <div class="registro">
      <div class="registro-topo"><span class="registro-titulo"><?= e($t['orgao'] ?: 'Órgão não informado') ?></span><span class="registro-data"><?= e($t['data'] ? data_br($t['data']) : '') ?></span></div>
      <p class="registro-texto"><?= e($t['descricao']) ?></p>
    </div>
  <?php endforeach; ?>
</section>

<?php if ($p['limitacoes']): ?>
<section class="secao">
  <div class="aviso"><?= icon('info') ?><p><strong>Limitações dos dados:</strong><?php foreach ($p['limitacoes'] as $l): ?><br><?= e($l) ?><?php endforeach; ?></p></div>
</section>
<?php endif; ?>
<?php endif; ?>
