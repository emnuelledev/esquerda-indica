<?php
/** @var array $eu @var ?array $c @var string $donoNome @var string $acao */
$val = fn(string $k, $padrao = '') => old($k, $c[$k] ?? $padrao);
$tipo = (string)$val('tipo', 'mutirao');
$modalidade = (string)$val('modalidade', 'presencial');
$data = old('data', $c && $c['quando_em'] ? date('Y-m-d', strtotime($c['quando_em'])) : '');
$hora = old('hora', $c && $c['quando_em'] ? date('H:i', strtotime($c['quando_em'])) : '');
$estadoId = (string)$val('estado_id', $c ? '' : (string)$eu['estado_id']);
$cidadeId = (string)$val('cidade_id', $c ? '' : (string)$eu['cidade_id']);
$estadoRotulo = $estadoId ? (string)val('SELECT nome FROM estados WHERE id = ?', [(int)$estadoId]) : '';
$cidadeRotulo = $cidadeId ? (string)val('SELECT nome FROM cidades WHERE id = ?', [(int)$cidadeId]) : '';
echo dados_js(['estados' => dados_estados_js()]);
?>
<div class="secao" style="padding-bottom:4px">
  <?php if ($c && $c['status'] === 'rejeitada' && $c['motivo']): ?>
    <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><strong>Não aprovada.</strong> Motivo: <?= e($c['motivo']) ?> Corrija e envie de novo.</p></div>
  <?php elseif ($c && $c['status'] === 'aberta'): ?>
    <div class="aviso"><?= icon('info') ?><p>Esta chamada está aberta. Ao salvar, ela sai do ar até a equipe aprovar a nova versão. As inscrições feitas continuam valendo.</p></div>
  <?php else: ?>
    <div class="aviso"><?= icon('info') ?><p>Chamada de <strong><?= e($donoNome) ?></strong>. A equipe analisa antes de abrir as inscrições.</p></div>
  <?php endif; ?>
</div>

<form method="post" action="<?= e($acao) ?>" class="form" style="gap:0" novalidate>
  <?= csrf_field() ?>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">O que é</h2>
    <div class="opcoes">
      <?php foreach (CHAMADA_TIPOS as $k => $t): ?>
        <label class="opcao"><input type="radio" name="tipo" value="<?= $k ?>"<?= $tipo === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($t['rotulo']) ?></span><span class="opcao-texto"><?= e($t['ajuda']) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <?= erro('tipo') ?>
    <div class="campo<?= tem_erro('titulo') ?>">
      <label class="campo-rotulo" for="v-titulo">Título</label>
      <input class="entrada" id="v-titulo" name="titulo" value="<?= e($val('titulo')) ?>" maxlength="120" data-obrigatorio placeholder="Ex.: Mutirão de plantio na horta da praça">
      <?= erro('titulo') ?>
    </div>
    <div class="campo<?= tem_erro('descricao') ?>">
      <label class="campo-rotulo" for="v-desc">O que a pessoa vai fazer</label>
      <textarea class="entrada" id="v-desc" name="descricao" rows="6" maxlength="3100" data-contador="3000" data-obrigatorio
        placeholder="Tarefas, o que levar, se precisa de experiência, quanto tempo leva."><?= e($val('descricao')) ?></textarea>
      <?= erro('descricao') ?>
    </div>
    <div class="campo<?= tem_erro('vagas') ?>">
      <label class="campo-rotulo" for="v-vagas">Quantas pessoas <small>(opcional)</small></label>
      <input class="entrada" id="v-vagas" name="vagas" value="<?= e((string)$val('vagas')) ?>" inputmode="numeric" maxlength="3" style="max-width:140px">
      <p class="campo-ajuda">Quando as vagas enchem, as inscrições fecham sozinhas. Em branco, sem limite.</p>
      <?= erro('vagas') ?>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Quando</h2>
    <div class="com-data-hora">
      <div class="campo<?= tem_erro('data') ?>">
        <label class="campo-rotulo" for="v-data">Dia <small data-se="tipo=voluntariado">(opcional)</small></label>
        <input class="entrada" type="date" id="v-data" name="data" value="<?= e($data) ?>">
      </div>
      <div class="campo<?= tem_erro('data') ?>">
        <label class="campo-rotulo" for="v-hora">Horário</label>
        <input class="entrada" type="time" id="v-hora" name="hora" value="<?= e($hora) ?>">
      </div>
    </div>
    <?= erro('data') ?>
    <p class="campo-ajuda">Horário de Brasília. A chamada sai do ar sozinha quando a data passa.</p>
    <div class="campo<?= tem_erro('inscricoes_ate') ?>">
      <label class="campo-rotulo" for="v-ate">Inscrições até <small>(opcional)</small></label>
      <input class="entrada" type="date" id="v-ate" name="inscricoes_ate" value="<?= e((string)$val('inscricoes_ate')) ?>" style="max-width:220px">
      <?= erro('inscricoes_ate') ?>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Onde</h2>
    <div class="opcoes opcoes-3">
      <?php foreach (EVENTO_MODALIDADES as $k => $tx): ?>
        <label class="opcao"><input type="radio" name="modalidade" value="<?= $k ?>"<?= $modalidade === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($tx) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <div data-se="modalidade=presencial|hibrido">
      <div class="campo<?= tem_erro('estado_id') ?>">
        <span class="campo-rotulo">Estado</span>
        <?= seletor('estado_id', ['titulo' => 'Estado', 'vazio' => 'Escolha o estado', 'fonte' => 'estados', 'valor' => $estadoId, 'rotulo' => $estadoRotulo]) ?>
      </div>
      <div class="campo<?= tem_erro('cidade_id') ?>">
        <span class="campo-rotulo">Cidade</span>
        <?= seletor('cidade_id', ['titulo' => 'Cidade', 'vazio' => 'Escolha a cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado_id', 'valor' => $cidadeId, 'rotulo' => $cidadeRotulo, 'icone' => 'local']) ?>
        <?= erro('cidade_id') ?>
      </div>
      <div class="campo<?= tem_erro('local_publico') ?>">
        <label class="campo-rotulo" for="v-local">Ponto de encontro <small>(opcional)</small></label>
        <input class="entrada" id="v-local" name="local_publico" value="<?= e((string)$val('local_publico')) ?>" maxlength="200" placeholder="Ex.: Praça da Matriz, em frente à biblioteca">
        <p class="campo-ajuda">Um lugar público. Nunca informe o endereço de uma casa.</p>
      </div>
    </div>
  </section>

  <div class="secao">
    <button type="submit" class="botao botao-primario botao-bloco"><?= icon('enviar') ?> Enviar para análise</button>
  </div>
</form>
