<?php /** @var array $fontes @var array $coletas */ ?>
<section class="secao" style="padding-top:16px">
  <a class="botao botao-primario botao-bloco" href="<?= e(url('midia/fonte')) ?>"><?= icon('mais') ?> Cadastrar fonte</a>
  <p class="campo-ajuda" style="margin-top:8px">Prefira RSS e APIs oficiais e gratuitas. Antes de cadastrar, confira as condições de uso do veículo e anote no campo próprio. Guardamos só título, data, link e um trecho curto.</p>
</section>

<section class="secao">
  <?php foreach ($fontes as $f): ?>
    <article class="vaga-gestao<?= $f['status'] === 'ativa' ? '' : ' apagada' ?>">
      <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
        <a href="<?= e(url('midia/fonte', ['id' => $f['id']])) ?>" style="text-decoration:none;color:inherit;min-width:0">
          <p class="vaga-titulo"><?= e($f['nome']) ?></p>
          <p class="vaga-empresa" style="overflow-wrap:anywhere"><?= e(strtoupper($f['tipo'])) ?>, <?= e($f['dominio']) ?>, a cada <?= (int)$f['frequencia_min'] ?> min</p>
        </a>
        <span class="etiqueta<?= $f['status'] === 'ativa' ? ' etiqueta-verde' : ($f['status'] === 'bloqueada' ? ' etiqueta-vermelha' : '') ?>"><?= e(['ativa' => 'Ativa', 'pausada' => 'Pausada', 'bloqueada' => 'Bloqueada'][$f['status']]) ?></span>
      </div>
      <p class="registro-texto" style="margin-top:6px">
        <?= (int)$f['total'] ?> notícia(s) coletada(s). Última coleta: <?= e($f['ultima_coleta_em'] ? data_br($f['ultima_coleta_em'], true) : 'nunca') ?>.
        <?= $f['ultimo_erro'] ? '<br><strong style="color:var(--vermelho-escuro)">Último erro:</strong> ' . e($f['ultimo_erro']) : '' ?>
      </p>
      <form method="post" action="<?= e(url('midia/fontes')) ?>" class="botoes">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
        <?php if ($f['status'] !== 'bloqueada'): ?><button type="submit" name="acao" value="coletar" class="botao botao-secundario botao-pequeno"><?= icon('reiniciar') ?> Coletar agora</button><?php endif; ?>
        <?php if ($f['status'] !== 'ativa'): ?><button type="submit" name="acao" value="ativa" class="botao botao-claro botao-pequeno"><?= icon('play') ?> Ativar</button><?php endif; ?>
        <?php if ($f['status'] === 'ativa'): ?><button type="submit" name="acao" value="pausada" class="botao botao-claro botao-pequeno"><?= icon('pausa') ?> Pausar</button><?php endif; ?>
        <?php if ($f['status'] !== 'bloqueada'): ?><button type="submit" name="acao" value="bloqueada" class="botao botao-claro botao-pequeno"><?= icon('bloquear') ?> Bloquear</button><?php endif; ?>
      </form>
    </article>
  <?php endforeach; ?>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Últimas coletas e sincronizações</h2>
  <?php if (!$coletas): ?><p class="texto-fraco">Nenhuma coleta registrada ainda.</p><?php endif; ?>
  <?php foreach ($coletas as $c): ?>
    <div class="registro">
      <div class="registro-topo">
        <span class="registro-titulo"><span class="etiqueta<?= $c['status'] === 'ok' ? ' etiqueta-verde' : ' etiqueta-vermelha' ?>"><?= $c['status'] === 'ok' ? 'OK' : 'Erro' ?></span> <?= e($c['tipo'] === 'votacoes' ? 'Votações: ' . central_casa_nome((string)$c['alvo']) : (string)$c['alvo']) ?></span>
        <span class="registro-data"><?= e(data_br($c['inicio'], true)) ?></span>
      </div>
      <p class="registro-texto"><?= (int)$c['itens'] ?> item(ns)<?= $c['mensagem'] ? '. ' . e($c['mensagem']) : '' ?></p>
    </div>
  <?php endforeach; ?>
</section>
