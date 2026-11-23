<?php
/**
 * @var array $n @var array $afirmacoes @var array $evidencias @var array $decisoes @var array $indice @var array $categorias
 * @var array $repetidas @var ?array $original @var string $acao
 */
$transicoes = array_values(array_filter(CP_TRANSICOES[$n['status']] ?? [], fn($para) => !in_array([$n['status'], $para], CP_TRANSICOES_SISTEMA, true)));
$rotAcao = ['aprovada' => ['Aprovar', 'check', 'botao-primario'], 'publicada' => ['Publicar', 'enviar', 'botao-primario'], 'rejeitada' => ['Rejeitar', 'fechar', 'botao-secundario'],
    'arquivada' => ['Arquivar', 'caixa', 'botao-claro'], 'triagem' => ['Pedir nova análise', 'reiniciar', 'botao-claro'],
    'atualizar' => ['Marcar: necessita atualização', 'alerta', 'botao-claro'], 'aguardando_revisao' => ['Voltar para revisão', 'voltar', 'botao-claro']];
$catAtual = '';
foreach ($categorias as $c) if ((int)$c['id'] === (int)$n['categoria_id']) $catAtual = $c['nome'];
$afOpc = array_map(fn($a) => ['v' => (string)$a['id'], 't' => mb_strimwidth($a['texto'], 0, 90, '…')], $afirmacoes);
echo dados_js([
    'relacoes' => array_map(fn($k, $t) => ['v' => $k, 't' => $t], array_keys(CP_RELACOES), CP_RELACOES),
    'tipos' => array_map(fn($k, $t) => ['v' => $k, 't' => $t], array_keys(CP_TIPOS_EVIDENCIA), CP_TIPOS_EVIDENCIA),
    'afirmacoes' => $afOpc,
    'categorias' => array_map(fn($c) => ['v' => (string)$c['id'], 't' => $c['nome']], $categorias),
]);
$sit = $indice['situacao'] ?? null;
$acoesDecisao = ['aprovar' => 'Aprovou', 'publicar' => 'Publicou', 'rejeitar' => 'Rejeitou', 'arquivar' => 'Arquivou', 'nova_analise' => 'Pediu nova análise',
    'pedir_atualizacao' => 'Marcou que precisa de atualização', 'reabrir' => 'Voltou para revisão', 'triagem' => 'Triagem automática iniciada',
    'triagem_concluida' => 'Triagem automática concluída', 'repetida' => 'Arquivada como repetida', 'afirmacao_adicionada' => 'Acrescentou afirmação',
    'afirmacao_removida' => 'Removeu afirmação', 'evidencia_adicionada' => 'Registrou evidência', 'evidencia_avaliada' => 'Avaliou evidência',
    'metadados_corrigidos' => 'Corrigiu dados'];
?>
<section class="secao" style="padding-top:16px">
  <div class="vaga-meta" style="margin:0 0 10px">
    <span class="etiqueta etiqueta-preta"><?= e(CP_STATUS[$n['status']]) ?></span>
    <?php if ($n['contradicao']): ?><span class="etiqueta etiqueta-vermelha"><?= icon('alerta') ?> Contradição registrada</span><?php endif; ?>
    <span class="etiqueta"><?= e($catAtual ?: 'Sem categoria') ?><?= $n['categoria_auto'] ? ' (automática)' : '' ?></span>
  </div>
  <h1 class="vaga-titulo"><?= e($n['titulo']) ?></h1>
  <?php if ($n['resumo']): ?><p class="com-resumo"><?= e($n['resumo']) ?></p><?php endif; ?>
  <p class="registro-texto" style="margin-top:8px"><?= e($n['fonte_nome']) ?>. Publicada em <?= e($n['publicado_original_em'] ? data_br($n['publicado_original_em'], true) : 'data não informada') ?>. Coletada em <?= e(data_br($n['coletado_em'], true)) ?>.</p>
  <div class="botoes" style="margin-top:12px">
    <a class="botao botao-secundario botao-pequeno" href="<?= e($n['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= icon('link') ?> Abrir a notícia original</a>
  </div>
  <?php if ($original): ?><p class="campo-ajuda" style="margin-top:8px">Repetida de <a class="link" href="<?= e(url('midia/noticia', ['id' => $original['id']])) ?>"><?= e($original['titulo']) ?></a>.</p><?php endif; ?>
  <?php if ($repetidas): ?><p class="campo-ajuda" style="margin-top:8px"><?= count($repetidas) ?> outra(s) fonte(s) publicaram a mesma notícia (arquivadas como repetidas).</p><?php endif; ?>
</section>

<section class="secao">
  <div class="cartao">
    <p class="texto-pequeno texto-fraco">Índice de Suficiência de Evidências: uso interno e experimental. Mede se há evidências documentadas, não a probabilidade de a notícia ser verdadeira. Nunca aparece em público.</p>
    <p style="margin-top:8px"><strong style="font-size:28px"><?= $n['indice'] !== null ? (int)$n['indice'] : 'sem cálculo' ?></strong> de 100 <span class="texto-fraco">(versão <?= e($n['indice_versao'] ?? '') ?>)</span></p>
    <?php if ($sit): ?><p style="margin-top:4px"><strong><?= e(CP_SITUACOES_INDICE[$sit] ?? $sit) ?></strong></p><?php endif; ?>
    <?php if (!empty($indice['criterios'])): ?>
      <table class="tabela-dif" style="margin-top:10px">
        <?php foreach ($indice['criterios'] as $nome => [$pts, $max, $motivo]): ?>
          <tr><th><?= e(['rastreabilidade' => 'Rastreabilidade', 'evidencia_primaria' => 'Evidência primária', 'correspondencia' => 'Correspondência', 'atualidade' => 'Atualidade', 'checagem' => 'Checagem independente'][$nome] ?? $nome) ?></th>
            <td><?= (int)$pts ?> de <?= (int)$max ?>. <?= e($motivo) ?></td></tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
    <?php if (!empty($indice['limitacoes'])): ?>
      <p class="texto-pequeno" style="margin-top:10px"><strong>Limitações da triagem automática:</strong></p>
      <ul class="texto-pequeno texto-fraco" style="margin:4px 0 0 18px"><?php foreach ($indice['limitacoes'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Afirmações verificáveis</h2>
  <?php if (!$afirmacoes): ?><p class="texto-fraco">Nenhuma afirmação registrada. Sem afirmações, a notícia fica com evidências insuficientes.</p><?php endif; ?>
  <?php foreach ($afirmacoes as $a): ?>
    <div class="registro">
      <div class="registro-topo">
        <span class="registro-titulo"><?= e($a['texto']) ?></span>
        <span class="etiqueta"><?= $a['origem'] === 'heuristica' ? 'Automática (regras)' : ($a['origem'] === 'ia' ? 'IA' : 'Curadoria') ?></span>
      </div>
      <form method="post" action="<?= e($acao) ?>" style="margin-top:6px"><?= csrf_field() ?><input type="hidden" name="acao" value="remover_afirmacao"><input type="hidden" name="afirmacao_id" value="<?= (int)$a['id'] ?>">
        <button type="submit" class="botao botao-texto botao-pequeno" style="padding:0">Remover</button></form>
    </div>
  <?php endforeach; ?>
  <form method="post" action="<?= e($acao) ?>" class="form" style="gap:10px;margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="acao" value="afirmacao">
    <div class="campo"><label class="campo-rotulo" for="c-af">Nova afirmação</label>
      <textarea class="entrada" id="c-af" name="texto" rows="2" maxlength="600" placeholder="Uma frase que possa ser conferida em uma fonte, como um número, um ato oficial ou uma votação."></textarea></div>
    <button type="submit" class="botao botao-secundario botao-pequeno"><?= icon('mais') ?> Registrar afirmação</button>
  </form>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Evidências</h2>
  <?php if (!$evidencias): ?><p class="texto-fraco">Nenhuma evidência registrada.</p><?php endif; ?>
  <?php foreach ($evidencias as $ev): $afRot = ''; foreach ($afOpc as $o) if ((int)$o['v'] === (int)$ev['afirmacao_id']) $afRot = $o['t']; ?>
    <article class="solicitacao">
      <div class="vaga-meta" style="margin:0">
        <span class="etiqueta"><?= e(CP_TIPOS_EVIDENCIA[$ev['tipo']]) ?></span>
        <span class="etiqueta<?= $ev['relacao'] === 'confirma' ? ' etiqueta-verde' : ($ev['relacao'] === 'contradiz' ? ' etiqueta-vermelha' : '') ?>"><?= e(CP_RELACOES[$ev['relacao']]) ?></span>
        <span class="etiqueta"><?= $ev['origem'] === 'automatica' ? 'Triagem automática' : 'Curadoria' ?></span>
      </div>
      <div>
        <p class="item-nome"><a class="link" href="<?= e($ev['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($ev['titulo']) ?></a></p>
        <p class="item-linha"><?= e($ev['dominio']) ?>, consultada em <?= e(data_br($ev['consultado_em'], true)) ?>.<?= $afRot ? ' Afirmação: ' . e($afRot) : '' ?></p>
        <?php if ($ev['detalhes']): ?><p class="registro-texto" style="margin-top:4px"><?= e($ev['detalhes']) ?></p><?php endif; ?>
      </div>
      <form method="post" action="<?= e($acao) ?>" class="form" style="gap:10px">
        <?= csrf_field() ?><input type="hidden" name="acao" value="avaliar"><input type="hidden" name="evidencia_id" value="<?= (int)$ev['id'] ?>">
        <div class="filtros" style="padding:0">
          <?= seletor('relacao', ['estilo' => 'filtro', 'titulo' => 'Esta evidência', 'vazio' => 'Relação', 'fonte' => 'relacoes', 'valor' => $ev['relacao'], 'rotulo' => CP_RELACOES[$ev['relacao']]]) ?>
          <?php if ($afOpc): ?><?= seletor('afirmacao_id', ['estilo' => 'filtro', 'titulo' => 'Afirmação', 'vazio' => 'Afirmação', 'fonte' => 'afirmacoes', 'limpar' => 'Nenhuma', 'valor' => $ev['afirmacao_id'] ?: '', 'rotulo' => $afRot]) ?><?php endif; ?>
        </div>
        <button type="submit" class="botao botao-claro botao-pequeno"><?= icon('check') ?> Salvar avaliação</button>
      </form>
    </article>
  <?php endforeach; ?>

  <form method="post" action="<?= e($acao) ?>" class="form cartao" style="gap:12px;margin-top:14px">
    <?= csrf_field() ?><input type="hidden" name="acao" value="evidencia">
    <h3 style="font-weight:800">Registrar evidência</h3>
    <div class="campo"><label class="campo-rotulo" for="c-evt">Descrição</label><input class="entrada" id="c-evt" name="titulo" maxlength="300" placeholder="Ex.: Resultado da votação no site da Câmara"></div>
    <div class="campo"><label class="campo-rotulo" for="c-evu">Link</label><input class="entrada" id="c-evu" name="url" inputmode="url" autocapitalize="none" placeholder="https://"></div>
    <div class="filtros" style="padding:0">
      <?= seletor('tipo', ['estilo' => 'filtro', 'titulo' => 'Tipo', 'vazio' => 'Tipo', 'fonte' => 'tipos', 'valor' => 'oficial', 'rotulo' => CP_TIPOS_EVIDENCIA['oficial']]) ?>
      <?= seletor('relacao', ['estilo' => 'filtro', 'titulo' => 'Relação', 'vazio' => 'Relação', 'fonte' => 'relacoes', 'valor' => 'relacionada', 'rotulo' => CP_RELACOES['relacionada']]) ?>
      <?php if ($afOpc): ?><?= seletor('afirmacao_id', ['estilo' => 'filtro', 'titulo' => 'Afirmação', 'vazio' => 'Afirmação', 'fonte' => 'afirmacoes', 'limpar' => 'Nenhuma', 'valor' => '', 'rotulo' => '']) ?><?php endif; ?>
    </div>
    <div class="campo"><label class="campo-rotulo" for="c-evd">Observações <small>(opcional)</small></label><textarea class="entrada" id="c-evd" name="detalhes" rows="2" maxlength="1000"></textarea></div>
    <button type="submit" class="botao botao-secundario botao-pequeno"><?= icon('mais') ?> Registrar evidência</button>
  </form>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Decisão</h2>
  <?php if ($transicoes): ?>
  <form method="post" action="<?= e($acao) ?>" class="form" style="gap:12px">
    <?= csrf_field() ?><input type="hidden" name="acao" value="status">
    <div class="campo">
      <label class="campo-rotulo" for="c-just">Justificativa</label>
      <textarea class="entrada" id="c-just" name="justificativa" rows="3" maxlength="1000" placeholder="Obrigatória para rejeitar, arquivar e pedir atualização, e para aprovar quando as evidências não bastam."><?= e(old('justificativa')) ?></textarea>
    </div>
    <div class="botoes">
      <?php foreach ($transicoes as $para): [$t, $ic, $cls] = $rotAcao[$para] ?? [CP_STATUS[$para], 'seta', 'botao-claro']; ?>
        <button type="submit" name="para" value="<?= e($para) ?>" class="botao <?= $cls ?> botao-pequeno"><?= icon($ic) ?> <?= e($t) ?></button>
      <?php endforeach; ?>
    </div>
  </form>
  <?php else: ?><p class="texto-fraco">Nenhuma ação disponível nesta situação.</p><?php endif; ?>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Corrigir dados</h2>
  <form method="post" action="<?= e($acao) ?>" class="form" style="gap:12px">
    <?= csrf_field() ?><input type="hidden" name="acao" value="metadados">
    <div class="campo"><label class="campo-rotulo" for="c-tit">Título</label><input class="entrada" id="c-tit" name="titulo" maxlength="300" value="<?= e($n['titulo']) ?>"></div>
    <div class="campo"><label class="campo-rotulo" for="c-res">Trecho</label><textarea class="entrada" id="c-res" name="resumo" rows="3" maxlength="300"><?= e((string)$n['resumo']) ?></textarea></div>
    <div class="campo"><span class="campo-rotulo">Categoria</span>
      <?= seletor('categoria_id', ['titulo' => 'Categoria', 'vazio' => 'Sem categoria', 'fonte' => 'categorias', 'limpar' => 'Sem categoria', 'valor' => (string)($n['categoria_id'] ?? ''), 'rotulo' => $catAtual, 'icone' => 'etiqueta']) ?></div>
    <div class="campo"><label class="campo-rotulo" for="c-jm">Motivo da correção</label><input class="entrada" id="c-jm" name="justificativa" maxlength="1000"></div>
    <button type="submit" class="botao botao-secundario botao-pequeno"><?= icon('editar') ?> Salvar correção</button>
  </form>
</section>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:10px">Histórico</h2>
  <?php foreach ($decisoes as $d): $alt = json_decode((string)$d['alteracoes'], true); ?>
    <div class="registro">
      <div class="registro-topo">
        <span class="registro-titulo"><?= e($acoesDecisao[$d['acao']] ?? $d['acao']) ?><?= $d['para_status'] && isset(CP_STATUS[$d['para_status']]) ? ': ' . e(CP_STATUS[$d['para_status']]) : '' ?></span>
        <span class="registro-data"><?= e(data_br($d['criado_em'], true)) ?></span>
      </div>
      <p class="registro-texto"><?= $d['usuario_id'] ? e($d['usuario_nome'] ?? 'Conta excluída') : 'Sistema' ?><?= $d['justificativa'] ? '. ' . e($d['justificativa']) : '' ?></p>
      <?php if (is_array($alt) && $d['acao'] === 'metadados_corrigidos'): ?>
        <table class="tabela-dif" style="margin-top:6px"><?php foreach ($alt as $campo => [$antes, $depois]): ?><tr><th><?= e($campo) ?></th><td><del><?= e((string)$antes) ?></del><br><ins><?= e((string)$depois) ?></ins></td></tr><?php endforeach; ?></table>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
