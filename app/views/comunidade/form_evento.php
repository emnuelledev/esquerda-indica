<?php
/**
 * Formulário de evento.
 * @var ?array $item @var array $atual @var bool $nova @var ?array $ultima @var ?string $imagemPrevia @var string $acao @var array $eu
 */
$val = fn(string $k, $padrao = '') => old($k, $atual[$k] ?? $padrao);
$categorias = comunidade_categorias('evento');
$categoria = (string)$val('categoria_id');
$rotuloCat = '';
foreach ($categorias as $c) if ($c['v'] === $categoria) $rotuloCat = $c['t'];
$modalidade = (string)$val('modalidade', 'presencial');
$fuso = (string)$val('fuso', 'America/Sao_Paulo');
[$iniData, $iniHora] = evento_no_fuso($atual['inicio_em'] ?? null, $fuso);
[$fimData, $fimHora] = evento_no_fuso($atual['fim_em'] ?? null, $fuso);
$estadoId = (string)$val('estado_id', $nova ? (string)$eu['estado_id'] : '');
$cidadeId = (string)$val('cidade_id', $nova ? (string)$eu['cidade_id'] : '');
$estadoRotulo = $estadoId ? (string)val('SELECT nome FROM estados WHERE id = ?', [(int)$estadoId]) : '';
$cidadeRotulo = $cidadeId ? (string)val('SELECT nome FROM cidades WHERE id = ?', [(int)$cidadeId]) : '';
$organizacoes = comunidade_organizacoes_da_pessoa($eu);
$orgId = (string)$val('organizacao_id');
$orgRotulo = '';
foreach ($organizacoes as $o) if ($o['v'] === $orgId) $orgRotulo = $o['t'];
// Nomes fora da lista da pessoa: só os das ligações já salvas no próprio item (nunca um id vindo do formulário)
if ($orgId !== '' && $orgRotulo === '' && $orgId === (string)($atual['organizacao_id'] ?? '')) {
    $orgRotulo = (string)val('SELECT nome FROM organizacoes WHERE id = ?', [(int)$orgId]);
}
$iniciativas = comunidade_iniciativas_da_pessoa($eu);
$iniId = (string)$val('iniciativa_id');
$iniRotulo = '';
foreach ($iniciativas as $i) if ($i['v'] === $iniId) $iniRotulo = $i['t'];
if ($iniId !== '' && $iniRotulo === '' && $iniId === (string)($atual['iniciativa_id'] ?? '')) {
    $iniRotulo = (string)val('SELECT nome FROM iniciativas WHERE id = ?', [(int)$iniId]);
}

echo dados_js([
    'estados' => dados_estados_js(),
    'categorias' => $categorias,
    'fusos' => array_map(fn($k, $t) => ['v' => $k, 't' => $t], array_keys(EVENTO_FUSOS), EVENTO_FUSOS),
    'organizacoes' => $organizacoes,
    'iniciativas' => $iniciativas,
]);
?>
<div class="secao" style="padding-bottom:4px">
  <?php if ($item && $item['status'] === 'rejeitado' && $ultima && $ultima['justificativa']): ?>
    <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><strong>Não aprovado.</strong> Motivo: <?= e($ultima['justificativa']) ?> Corrija e envie de novo.</p></div>
  <?php elseif ($item && $item['status'] === 'publicado'): ?>
    <div class="aviso"><?= icon('info') ?><p>Este evento está no ar. As alterações passam por nova análise, e a versão atual continua no ar até serem aprovadas.</p></div>
  <?php else: ?>
    <div class="aviso"><?= icon('info') ?><p>Todo evento passa pela análise da equipe antes de aparecer na Comunidade. Inscrições e pagamentos acontecem fora da plataforma, pelo link que você informar.</p></div>
  <?php endif; ?>
</div>

<form method="post" action="<?= e($acao) ?>" enctype="multipart/form-data" class="form" style="gap:0" novalidate>
  <?= csrf_field() ?>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">O evento</h2>
    <div class="campo<?= tem_erro('nome') ?>">
      <label class="campo-rotulo" for="c-nome">Nome do evento</label>
      <input class="entrada" id="c-nome" name="nome" value="<?= e($val('nome')) ?>" maxlength="120" data-obrigatorio placeholder="Ex.: Roda de conversa sobre moradia">
      <?= erro('nome') ?>
    </div>
    <div class="campo<?= tem_erro('categoria_id') ?>">
      <span class="campo-rotulo">Área</span>
      <?= seletor('categoria_id', ['titulo' => 'Área', 'vazio' => 'Escolha a área', 'fonte' => 'categorias', 'valor' => $categoria, 'rotulo' => $rotuloCat, 'icone' => 'etiqueta']) ?>
      <?= erro('categoria_id') ?>
    </div>
    <div class="campo<?= tem_erro('descricao') ?>">
      <label class="campo-rotulo" for="c-desc">Descrição</label>
      <textarea class="entrada" id="c-desc" name="descricao" rows="6" maxlength="4100" data-contador="4000" data-obrigatorio
        placeholder="Programação, para quem é, o que levar e como participar."><?= e($val('descricao')) ?></textarea>
      <?= erro('descricao') ?>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Quando</h2>
    <div class="com-data-hora">
      <div class="campo<?= tem_erro('inicio_data') ?>">
        <label class="campo-rotulo" for="c-idata">Data de início</label>
        <input class="entrada" type="date" id="c-idata" name="inicio_data" value="<?= e(old('inicio_data', $iniData)) ?>" data-obrigatorio>
      </div>
      <div class="campo<?= tem_erro('inicio_data') ?>">
        <label class="campo-rotulo" for="c-ihora">Horário</label>
        <input class="entrada" type="time" id="c-ihora" name="inicio_hora" value="<?= e(old('inicio_hora', $iniHora)) ?>" data-obrigatorio>
      </div>
    </div>
    <?= erro('inicio_data') ?>
    <div class="com-data-hora">
      <div class="campo<?= tem_erro('fim_data') ?>">
        <label class="campo-rotulo" for="c-fdata">Data de término <small>(opcional)</small></label>
        <input class="entrada" type="date" id="c-fdata" name="fim_data" value="<?= e(old('fim_data', $fimData)) ?>">
      </div>
      <div class="campo<?= tem_erro('fim_data') ?>">
        <label class="campo-rotulo" for="c-fhora">Horário <small>(opcional)</small></label>
        <input class="entrada" type="time" id="c-fhora" name="fim_hora" value="<?= e(old('fim_hora', $fimHora)) ?>">
      </div>
    </div>
    <p class="campo-ajuda">Sem término, o evento fica em "Próximos" até o fim do dia em que começa.</p>
    <?= erro('fim_data') ?>
    <div class="campo">
      <span class="campo-rotulo">Fuso horário</span>
      <?= seletor('fuso', ['titulo' => 'Fuso horário', 'vazio' => 'Horário de Brasília', 'fonte' => 'fusos', 'valor' => $fuso, 'rotulo' => EVENTO_FUSOS[$fuso] ?? '', 'icone' => 'relogio']) ?>
      <p class="campo-ajuda">Os horários acima estão neste fuso.</p>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Onde</h2>
    <div class="opcoes opcoes-3">
      <?php foreach (EVENTO_MODALIDADES as $k => $tx): ?>
        <label class="opcao"><input type="radio" name="modalidade" value="<?= $k ?>"<?= $modalidade === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($tx) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <?= erro('modalidade') ?>
    <div data-se="modalidade=presencial|hibrido">
      <div class="campo<?= tem_erro('estado_id') ?>">
        <span class="campo-rotulo">Estado</span>
        <?= seletor('estado_id', ['titulo' => 'Estado', 'vazio' => 'Escolha o estado', 'fonte' => 'estados', 'valor' => $estadoId, 'rotulo' => $estadoRotulo]) ?>
        <?= erro('estado_id') ?>
      </div>
      <div class="campo<?= tem_erro('cidade_id') ?>">
        <span class="campo-rotulo">Cidade</span>
        <?= seletor('cidade_id', ['titulo' => 'Cidade', 'vazio' => 'Escolha a cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado_id', 'valor' => $cidadeId, 'rotulo' => $cidadeRotulo, 'icone' => 'local']) ?>
        <?= erro('cidade_id') ?>
      </div>
      <div class="campo<?= tem_erro('local_publico') ?>">
        <label class="campo-rotulo" for="c-local">Local</label>
        <input class="entrada" id="c-local" name="local_publico" value="<?= e($val('local_publico')) ?>" maxlength="200" placeholder="Ex.: Centro Cultural da Praça, Rua das Flores, 100">
        <p class="campo-ajuda">Nome do espaço ou endereço público. Nunca informe o endereço de uma casa.</p>
        <?= erro('local_publico') ?>
      </div>
    </div>
    <div class="campo<?= tem_erro('link_inscricao') ?>">
      <label class="campo-rotulo" for="c-link">Link de inscrição ou participação <small data-se="modalidade=presencial">(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('link') ?><input class="entrada" id="c-link" name="link_inscricao" value="<?= e($val('link_inscricao')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"></div>
      <p class="campo-ajuda">Formulário de inscrição, página do evento ou sala da transmissão.</p>
      <?= erro('link_inscricao') ?>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Imagem de divulgação <small class="texto-fraco">(opcional)</small></h2>
    <div class="foto-envio com-imagem-envio<?= tem_erro('imagem') ?>">
      <span class="com-imagem-previa<?= $imagemPrevia ? '' : ' avatar-vazio' ?>" data-foto-preview>
        <?php if ($imagemPrevia): ?><img src="<?= e($imagemPrevia) ?>" alt=""><?php else: ?><?= icon('camera') ?><?php endif; ?>
      </span>
      <div class="foto-envio-acoes">
        <label class="botao botao-secundario botao-pequeno" for="c-imagem"><?= icon('camera') ?> <?= $imagemPrevia ? 'Trocar imagem' : 'Escolher imagem' ?></label>
        <input type="file" id="c-imagem" name="imagem" accept="image/jpeg,image/png,image/webp" data-foto>
        <button type="button" class="botao botao-texto botao-pequeno" data-foto-remover<?= $imagemPrevia ? '' : ' hidden' ?>>Remover imagem</button>
        <input type="hidden" name="remover_foto" value="">
      </div>
    </div>
    <p class="campo-ajuda">JPG, PNG ou WEBP de até 8 MB, cortada em 16:9. Evite fotos em que pessoas possam ser identificadas sem autorização.</p>
    <?= erro('imagem') ?>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Quem organiza <small class="texto-fraco">(opcional)</small></h2>
    <?php if ($organizacoes): ?>
      <div class="campo<?= tem_erro('organizacao_id') ?>">
        <span class="campo-rotulo">Organização</span>
        <?= seletor('organizacao_id', ['titulo' => 'Organização', 'vazio' => 'Nenhuma', 'fonte' => 'organizacoes', 'limpar' => 'Nenhuma', 'valor' => $orgId, 'rotulo' => $orgRotulo, 'icone' => 'predio']) ?>
        <?= erro('organizacao_id') ?>
      </div>
    <?php elseif ($orgId !== '' && $orgRotulo !== ''): ?>
      <input type="hidden" name="organizacao_id" value="<?= e($orgId) ?>"><p class="texto-fraco">Organização: <strong><?= e($orgRotulo) ?></strong></p>
    <?php endif; ?>
    <?php if ($iniciativas): ?>
      <div class="campo<?= tem_erro('iniciativa_id') ?>">
        <span class="campo-rotulo">Iniciativa</span>
        <?= seletor('iniciativa_id', ['titulo' => 'Iniciativa', 'vazio' => 'Nenhuma', 'fonte' => 'iniciativas', 'limpar' => 'Nenhuma', 'valor' => $iniId, 'rotulo' => $iniRotulo, 'icone' => 'comunidade']) ?>
        <?= erro('iniciativa_id') ?>
      </div>
    <?php elseif ($iniId !== '' && $iniRotulo !== ''): ?>
      <input type="hidden" name="iniciativa_id" value="<?= e($iniId) ?>"><p class="texto-fraco">Iniciativa: <strong><?= e($iniRotulo) ?></strong></p>
    <?php endif; ?>
    <p class="campo-ajuda">Só aparecem organizações que você representa e iniciativas que você mantém.</p>

    <div class="botoes-coluna">
      <button type="submit" name="acao" value="enviar" class="botao botao-primario botao-bloco"><?= icon('enviar') ?> Enviar para análise</button>
      <button type="submit" name="acao" value="rascunho" class="botao botao-secundario botao-bloco"><?= icon('caixa') ?> Guardar rascunho</button>
      <a class="botao botao-texto botao-bloco" href="<?= e(url('conta/publicacoes', ['ver' => 'evento'])) ?>">Cancelar</a>
    </div>
  </section>
</form>
