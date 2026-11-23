<?php /** @var string $casa @var ?array $v @var ?string $erro @var array $contagem */ ?>
<?php if ($erro): ?>
  <div class="vazio-estado"><?= icon('alerta') ?><h2>Não foi possível carregar</h2><p><?= e($erro) ?></p>
    <a class="botao botao-secundario" href="<?= e(url('politica/votacoes')) ?>" style="margin-top:8px">Voltar para as votações</a></div>
<?php else: ?>
<header class="vaga-cabeca">
  <div class="vaga-meta" style="margin:0 0 12px">
    <span class="etiqueta etiqueta-preta"><?= e(central_casa_nome($casa)) ?></span>
    <span class="etiqueta<?= $v['resultado'] === 'aprovada' ? ' etiqueta-verde' : ($v['resultado'] === 'rejeitada' ? ' etiqueta-vermelha' : '') ?>"><?= e(CENTRAL_RESULTADOS[$v['resultado']]) ?></span>
  </div>
  <h1 class="vaga-titulo" style="font-size:20px"><?= e($v['descricao'] ?: 'Descrição não informada pela API.') ?></h1>
</header>

<div class="vaga-fatos">
  <div class="vaga-fato"><small>Data</small><span><?= e($v['data'] ? data_br($v['data'], true) : 'Não informada') ?></span></div>
  <div class="vaga-fato"><small>Órgão</small><span><?= e($v['orgao'] ?: 'Não informado') ?></span></div>
  <div class="vaga-fato" style="grid-column:1 / -1"><small>Proposição</small><span>
    <?php if ($v['proposicao'] && $v['proposicao_id']): ?><a class="link" href="<?= e(url('politica/projeto', ['casa' => $casa, 'id' => $v['proposicao_id']])) ?>"><?= e($v['proposicao']) ?></a>
    <?php else: ?><?= e($v['proposicao'] ?: 'Não informada') ?><?php endif; ?></span></div>
  <?php if ($v['totais']): ?>
    <div class="vaga-fato" style="grid-column:1 / -1"><small>Placar oficial</small><span>Sim: <?= e((string)($v['totais']['sim'] ?? 'não informado')) ?>. Não: <?= e((string)($v['totais']['nao'] ?? 'não informado')) ?>. Abstenção: <?= e((string)($v['totais']['abstencao'] ?? 'não informado')) ?>.</span></div>
  <?php endif; ?>
</div>
<p class="campo-ajuda" style="padding:8px 16px 0">O resultado vale para esta votação. Ele não é a situação final do projeto.</p>

<section class="secao" style="padding-top:16px">
  <a class="botao botao-secundario botao-bloco" href="<?= e($v['url_oficial']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link') ?> Ver o registro oficial</a>
  <p class="campo-ajuda" style="margin-top:8px">Dados de <?= e(data_br($v['buscado_em'], true)) ?><?= $v['desatualizado'] ? '. A API não respondeu agora: mostrando a última consulta guardada' : '' ?>.</p>
</section>

<?php if ($v['votos']): ?>
<section class="bloco-info">
  <h2>Votos nominais (<?= count($v['votos']) ?>)</h2>
  <p class="campo-ajuda" style="margin-bottom:8px">Contagem feita a partir da lista oficial: <?= e(implode(', ', array_map(fn($k, $n) => "$k: $n", array_keys($contagem), $contagem))) ?>.</p>
  <div class="cp-tabela">
    <table class="tabela-dif">
      <thead><tr><th>Parlamentar</th><th>Partido/UF</th><th>Voto</th></tr></thead>
      <tbody>
        <?php foreach ($v['votos'] as $x): ?><tr><td><?= e($x['nome']) ?></td><td><?= e(trim($x['partido'] . '/' . $x['uf'], '/')) ?></td><td><?= e($x['voto'] ?: 'Não informado') ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($v['limitacoes']): ?>
<section class="secao">
  <div class="aviso"><?= icon('info') ?><p><strong>Limitações dos dados:</strong><?php foreach ($v['limitacoes'] as $l): ?><br><?= e($l) ?><?php endforeach; ?></p></div>
</section>
<?php endif; ?>
<?php endif; ?>
