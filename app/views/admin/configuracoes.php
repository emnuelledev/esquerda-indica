<?php $modo = cfg('edicao_modo'); ?>
<form method="post" action="<?= e(url('admin/configuracoes')) ?>" class="form" style="gap:0">
  <?= csrf_field() ?>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Alterações do perfil</h2>
    <p class="texto-fraco">Como os membros podem editar o próprio perfil. Dados da empresa, senha e vagas nunca contam.</p>
    <div class="opcoes">
      <label class="opcao"><input type="radio" name="edicao_modo" value="intervalo"<?= $modo !== 'limite' ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo">Uma alteração a cada período</span><span class="opcao-texto">Sem limite total. Depois de editar, a pessoa espera o intervalo para editar de novo.</span></span></label>
      <label class="opcao"><input type="radio" name="edicao_modo" value="limite"<?= $modo === 'limite' ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo">Quantidade fixa de alterações</span><span class="opcao-texto">Quando acabarem, a pessoa pede uma nova alteração à administração.</span></span></label>
    </div>
    <div class="campo" data-se="edicao_modo=intervalo">
      <label class="campo-rotulo" for="c-horas">Intervalo entre alterações, em horas</label>
      <input class="entrada" id="c-horas" name="edicao_intervalo_horas" value="<?= (int)cfg('edicao_intervalo_horas') ?>" inputmode="numeric" style="max-width:140px">
    </div>
    <div class="campo" data-se="edicao_modo=limite">
      <label class="campo-rotulo" for="c-ed">Alterações para cada nova conta</label>
      <input class="entrada" id="c-ed" name="edicoes_padrao" value="<?= (int)cfg('edicoes_padrao') ?>" inputmode="numeric" style="max-width:140px">
      <p class="campo-ajuda">Contas já existentes mantêm o limite que têm. Ajuste individualmente na ficha do usuário.</p>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Participação dos membros</h2>
    <label class="chave-linha">
      <span><strong>Recomendações nos perfis</strong><br><span class="texto-fraco texto-pequeno">Membros escrevem sobre o serviço de outros. Cada recomendação passa pela moderação antes de aparecer. Desligado, nada aparece e as já publicadas ficam guardadas.</span></span>
      <input type="checkbox" name="recomendacoes_ativas" value="1"<?= cfg('recomendacoes_ativas') === '1' ? ' checked' : '' ?>>
      <span class="chave" aria-hidden="true"></span>
    </label>
    <label class="chave-linha">
      <span><strong>Mutirões e voluntariado</strong><br><span class="texto-fraco texto-pequeno">Iniciativas e organizações pedem voluntários, com análise da equipe. Só funciona com a Comunidade ligada.</span></span>
      <input type="checkbox" name="voluntariado_ativo" value="1"<?= cfg('voluntariado_ativo') === '1' ? ' checked' : '' ?>>
      <span class="chave" aria-hidden="true"></span>
    </label>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Vagas de emprego</h2>
    <label class="chave-linha">
      <span><strong>Vagas ligadas no site</strong><br><span class="texto-fraco texto-pequeno">Desligado, a aba Vagas some e ninguém publica. As vagas ficam guardadas.</span></span>
      <input type="checkbox" name="vagas_ativas" value="1"<?= cfg('vagas_ativas') === '1' ? ' checked' : '' ?>>
      <span class="chave" aria-hidden="true"></span>
    </label>
    <div class="campo">
      <label class="campo-rotulo" for="c-lim">Limite padrão de vagas ativas por empresa</label>
      <input class="entrada" id="c-lim" name="vagas_limite_padrao" value="<?= (int)cfg('vagas_limite_padrao') ?>" inputmode="numeric" style="max-width:140px">
      <p class="campo-ajuda">Vale para quem não tem plano nem limite próprio definido na ficha.</p>
    </div>
    <div class="campo">
      <label class="campo-rotulo" for="c-val">Dias que cada vaga fica no ar</label>
      <input class="entrada" id="c-val" name="vagas_validade_dias" value="<?= (int)cfg('vagas_validade_dias') ?>" inputmode="numeric" style="max-width:140px">
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Segurança e privacidade</h2>
    <label class="chave-linha">
      <span><strong>Confirmar e-mail no cadastro</strong><br><span class="texto-fraco texto-pequeno">Conta nova só entra e aparece nas buscas depois de clicar no link do e-mail. Desligue só se o envio de e-mails do servidor não estiver funcionando: sem confirmação, qualquer pessoa vê os contatos da rede logo após se cadastrar.</span></span>
      <input type="checkbox" name="cadastro_confirmar_email" value="1"<?= cfg('cadastro_confirmar_email') === '1' ? ' checked' : '' ?>>
      <span class="chave" aria-hidden="true"></span>
    </label>
    <div class="campo">
      <label class="campo-rotulo" for="c-inat">Dias sem uso até pedir login de novo</label>
      <input class="entrada" id="c-inat" name="sessao_inatividade_dias" value="<?= (int)cfg('sessao_inatividade_dias') ?>" inputmode="numeric" style="max-width:140px">
      <p class="campo-ajuda">De 1 a 30. A sessão também acaba em 30 dias, e trocar a senha desconecta os outros aparelhos.</p>
    </div>
    <div class="campo">
      <label class="campo-rotulo" for="c-ret">Dias que os dados de contas excluídas ficam guardados</label>
      <input class="entrada" id="c-ret" name="retencao_excluidos_dias" value="<?= (int)cfg('retencao_excluidos_dias') ?>" inputmode="numeric" style="max-width:140px">
      <p class="campo-ajuda">De 30 a 1825. Depois disso, a limpeza diária apaga a foto e tira os dados pessoais do histórico. O prazo precisa bater com a política de privacidade.</p>
    </div>
    <button type="submit" class="botao botao-primario botao-bloco"><?= icon('check') ?> Salvar configurações</button>
  </section>
</form>
