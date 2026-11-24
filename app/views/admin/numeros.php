<?php
/** @var array $tiles @var array $semanas @var array $moderacao @var array $maisVistos @var array $fontes */
$maxSemana = max(1, max($semanas));
$totalSemanas = array_sum($semanas);
$horas = function (?float $h): string {
    if ($h === null) return 'sem decisões';
    if ($h < 1) return 'menos de 1 hora';
    if ($h < 48) return str_replace('.', ',', (string)$h) . ' h';
    return str_replace('.', ',', (string)round($h / 24, 1)) . ' dias';
};
?>
<section class="secao">
  <p class="texto-fraco">Retrato da rede, calculado na hora com os dados do próprio site. Visitas não contam a pessoa dona do perfil nem a administração, e não guardam quem visitou.</p>
</section>

<section class="secao" style="padding-top:8px">
  <div class="painel-grade">
    <?php foreach ($tiles as [$rot, $n, $link]): $tag = $link ? 'a' : 'div'; ?>
      <<?= $tag ?> class="indicador"<?= $link ? ' href="' . e($link) . '"' : '' ?>><strong><?= numero($n) ?></strong><span><?= e($rot) ?></span></<?= $tag ?>>
    <?php endforeach; ?>
  </div>
</section>

<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Cadastros por semana</h2></div>
  <p class="texto-fraco texto-pequeno"><?= numero($totalSemanas) ?> nas últimas 12 semanas. Contas excluídas não entram.</p>
  <div class="grafico-colunas" role="img" aria-label="Cadastros por semana nas últimas 12 semanas. Maior semana: <?= $maxSemana ?>. Tabela com os valores logo abaixo.">
    <?php $i = 0; foreach ($semanas as $ini => $n): $i++; $ultima = $i === count($semanas); ?>
      <div class="grafico-coluna" tabindex="0" data-dica="Semana de <?= e(date('d/m', strtotime($ini))) ?>: <?= $n === 1 ? '1 cadastro' : "$n cadastros" ?>">
        <?php $alt = $n ? max(4, round($n / $maxSemana * 100)) : 0; ?>
        <span class="grafico-area">
          <span class="grafico-barra" style="height:<?= $alt ?>%"></span>
          <?php if ($ultima || $n === max($semanas)): ?><b class="grafico-valor" style="bottom:calc(<?= $alt ?>% + 3px)"><?= $n ?></b><?php endif; ?>
        </span>
        <small><?= $i % 2 === 0 || $ultima ? e(date('d/m', strtotime($ini))) : '' ?></small>
      </div>
    <?php endforeach; ?>
  </div>
  <details class="grafico-tabela">
    <summary>Ver como tabela</summary>
    <table>
      <thead><tr><th scope="col">Semana que começa em</th><th scope="col">Cadastros</th></tr></thead>
      <tbody><?php foreach ($semanas as $ini => $n): ?><tr><td><?= e(date('d/m/Y', strtotime($ini))) ?></td><td><?= $n ?></td></tr><?php endforeach; ?></tbody>
    </table>
  </details>
</section>

<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo">Tempo da moderação</h2></div>
  <p class="texto-fraco texto-pequeno">Média entre o envio e a decisão, nos últimos 90 dias.</p>
  <div class="painel-grade">
    <?php foreach ($moderacao as $rot => $m): ?>
      <div class="indicador"><strong style="font-size:24px"><?= e($horas($m['horas'])) ?></strong><span><?= e($rot) ?><?= $m['n'] ? ', ' . ($m['n'] === 1 ? '1 decisão' : numero($m['n']) . ' decisões') : '' ?></span></div>
    <?php endforeach; ?>
  </div>
</section>

<?php foreach ([['Perfis mais vistos', 'Últimos 30 dias.', $maisVistos, 'visitas'], ['Fontes mais publicadas na Central', 'Notícias publicadas nos últimos 30 dias.', $fontes, 'notícias']] as [$tituloSecao, $sub, $linhas, $unidade]):
    if ($tituloSecao !== 'Perfis mais vistos' && !central_ativa()) continue;
    $max = $linhas ? max(1, (int)max(array_column($linhas, 'n'))) : 1; ?>
<section class="secao">
  <div class="secao-cabeca"><h2 class="secao-titulo"><?= e($tituloSecao) ?></h2></div>
  <p class="texto-fraco texto-pequeno"><?= e($sub) ?></p>
  <?php if (!$linhas): ?>
    <p class="texto-fraco" style="margin-top:8px">Nada para mostrar ainda.</p>
  <?php else: ?>
    <table class="grafico-ranking">
      <caption class="sr-only"><?= e($tituloSecao) ?>, em <?= e($unidade) ?></caption>
      <thead class="sr-only"><tr><th scope="col">Nome</th><th scope="col"><?= e(ucfirst($unidade)) ?></th></tr></thead>
      <tbody>
        <?php foreach ($linhas as $r): $nome = isset($r['responsavel']) ? nome_exibicao($r) : $r['nome']; ?>
          <tr>
            <th scope="row"><?php if (isset($r['id'])): ?><a class="link" href="<?= e(url('p/' . $r['id'])) ?>"><?= e($nome) ?></a><?php else: ?><?= e($nome) ?><?php endif; ?></th>
            <td><span class="grafico-celula"><span class="grafico-trilho"><span class="grafico-barra" style="width:<?= max(2, round((int)$r['n'] / $max * 100)) ?>%"></span></span><b><?= numero((int)$r['n']) ?></b></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
<?php endforeach; ?>
