<?php
/** @var string $inicio @var array $f @var array $porDia @var int $total @var array $opcoes @var array $rotulos @var ?array $u */
$meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$t0 = strtotime($inicio);
$mes = date('Y-m', $t0);
$filtros = array_filter(['categoria' => $f['categoria'] ?: '', 'estado' => $f['estado'] ?: '', 'cidade' => $f['cidade'] ?: '']);
$anterior = date('Y-m', strtotime("$inicio -1 month"));
$proximo = date('Y-m', strtotime("$inicio +1 month"));
$diasNoMes = (int)date('t', $t0);
$primeiroDiaSemana = (int)date('w', $t0);
$hoje = date('Y-m-d');
$nomeMes = $meses[(int)date('n', $t0) - 1] . ' de ' . date('Y', $t0);
?>
<?= dados_js($opcoes) ?>
<form method="get" action="<?= e(url('comunidade/agenda')) ?>" class="busca-topo">
  <input type="hidden" name="mes" value="<?= e($mes) ?>">
  <div class="filtros">
    <?= seletor('categoria', ['estilo' => 'filtro', 'titulo' => 'Tema', 'vazio' => 'Tema', 'fonte' => 'categorias', 'limpar' => 'Todos os temas', 'enviar' => true, 'valor' => $f['categoria'] ?: '', 'rotulo' => $rotulos['categoria'], 'icone' => 'etiqueta']) ?>
    <?= seletor('estado', ['estilo' => 'filtro', 'titulo' => 'Estado', 'vazio' => 'Estado', 'fonte' => 'estados', 'limpar' => 'Todos os estados', 'enviar' => true, 'valor' => $f['estado'] ?: '', 'rotulo' => $rotulos['estado'], 'icone' => 'local']) ?>
    <?= seletor('cidade', ['estilo' => 'filtro', 'titulo' => 'Cidade', 'vazio' => 'Cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado', 'limpar' => 'Todas as cidades', 'enviar' => true, 'valor' => $f['cidade'] ?: '', 'rotulo' => $rotulos['cidade']]) ?>
  </div>
  <button type="submit" hidden>Filtrar</button>
</form>

<section class="secao agenda">
  <div class="agenda-cabeca">
    <a class="botao-icone" href="<?= e(url('comunidade/agenda', ['mes' => $anterior] + $filtros)) ?>" aria-label="Mês anterior"><?= icon('voltar') ?></a>
    <h2 class="agenda-mes"><?= e(mb_strtoupper(mb_substr($nomeMes, 0, 1)) . mb_substr($nomeMes, 1)) ?></h2>
    <a class="botao-icone agenda-proximo" href="<?= e(url('comunidade/agenda', ['mes' => $proximo] + $filtros)) ?>" aria-label="Próximo mês"><?= icon('voltar') ?></a>
  </div>

  <table class="agenda-grade">
    <caption class="sr-only"><?= e($nomeMes) ?>: <?= $total === 1 ? '1 evento' : $total . ' eventos' ?></caption>
    <thead><tr><?php foreach (['D', 'S', 'T', 'Q', 'Q', 'S', 'S'] as $i => $d): ?><th scope="col" abbr="<?= e(DIAS_SEMANA[$i]) ?>"><?= $d ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <tr>
      <?php for ($i = 0; $i < $primeiroDiaSemana; $i++): ?><td></td><?php endfor; ?>
      <?php for ($d = 1; $d <= $diasNoMes; $d++):
          $dia = $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
          $n = count($porDia[$dia] ?? []);
          $col = ($primeiroDiaSemana + $d - 1) % 7;
          if ($col === 0 && $d > 1) echo '</tr><tr>'; ?>
        <td class="<?= $dia === $hoje ? 'hoje' : '' ?><?= $dia < $hoje ? ' passado' : '' ?>">
          <?php if ($n): ?>
            <a href="#dia-<?= e($dia) ?>" class="agenda-dia com-evento" aria-label="<?= $d ?>: <?= $n === 1 ? '1 evento' : "$n eventos" ?>"><span><?= $d ?></span><b><?= $n > 9 ? '9+' : $n ?></b></a>
          <?php else: ?>
            <span class="agenda-dia"><span><?= $d ?></span></span>
          <?php endif; ?>
        </td>
      <?php endfor; ?>
      <?php for ($i = ($primeiroDiaSemana + $diasNoMes) % 7; $i && $i < 7; $i++): ?><td></td><?php endfor; ?>
      </tr>
    </tbody>
  </table>
  <p class="campo-ajuda" style="margin-top:8px"><?= $total === 1 ? '1 evento' : numero($total) . ' eventos' ?> neste mês<?= $filtros ? ' com esses filtros' : '' ?>.<?= ($f['estado'] || $f['cidade']) ? ' Inclui eventos online.' : '' ?>
    <?php if ($filtros): ?><a class="link" href="<?= e(url('comunidade/agenda', ['mes' => $mes])) ?>">Limpar filtros</a><?php endif; ?></p>
</section>

<?php foreach ($porDia as $dia => $evs): $t = strtotime($dia); ?>
  <section class="secao agenda-dia-lista" id="dia-<?= e($dia) ?>">
    <h3 class="agenda-dia-titulo"><?= e(DIAS_SEMANA[(int)date('w', $t)]) ?> <?= date('d', $t) ?> de <?= e($meses[(int)date('n', $t) - 1]) ?><?= $dia === $hoje ? ' <span class="etiqueta etiqueta-vermelha">Hoje</span>' : '' ?></h3>
    <div class="com-lista"><?php foreach ($evs as $x) partial('comunidade/cartao', ['tipo' => 'evento', 'x' => $x]); ?></div>
  </section>
<?php endforeach; ?>

<?php if (!$porDia): ?>
  <div class="vazio-estado">
    <?= icon('calendario') ?>
    <h2>Nenhum evento neste mês</h2>
    <p><?= $filtros ? 'Tente tirar um dos filtros ou olhar outro mês.' : 'Veja o próximo mês ou cadastre um evento.' ?></p>
    <?php if ($u): ?><a class="botao botao-primario" href="<?= e(comunidade_url_edicao('evento')) ?>"><?= icon('mais') ?> Cadastrar evento</a><?php endif; ?>
  </div>
<?php endif; ?>
