<?php
/**
 * Formulário de iniciativa ou organização.
 * @var string $tipo @var ?array $item @var array $atual @var bool $nova @var ?array $ultima @var ?string $imagemPrevia
 * @var string $acao @var array $eu
 */
$org = $tipo === 'organizacao';
$val = fn(string $k, $padrao = '') => old($k, $atual[$k] ?? $padrao);
$categorias = comunidade_categorias($tipo);
$categoria = (string)$val('categoria_id');
$rotuloCat = '';
foreach ($categorias as $c) if ($c['v'] === $categoria) $rotuloCat = $c['t'];
$natureza = (string)$val('natureza');
$abrangencia = (string)$val('abrangencia', 'local');
$estadoId = (string)$val('estado_id', $nova ? (string)$eu['estado_id'] : '');
$cidadeId = (string)$val('cidade_id', $nova ? (string)$eu['cidade_id'] : '');
$estadoRotulo = $estadoId ? (string)val('SELECT nome FROM estados WHERE id = ?', [(int)$estadoId]) : '';
$cidadeRotulo = $cidadeId ? (string)val('SELECT nome FROM cidades WHERE id = ?', [(int)$cidadeId]) : '';
$organizacoes = $org ? [] : comunidade_organizacoes_da_pessoa($eu);
$orgId = (string)$val('organizacao_id');
$orgRotulo = '';
foreach ($organizacoes as $o) if ($o['v'] === $orgId) $orgRotulo = $o['t'];
// Nome fora da lista da pessoa: só o da ligação já salva no próprio item (nunca um id vindo do formulário)
if ($orgId !== '' && $orgRotulo === '' && $orgId === (string)($atual['organizacao_id'] ?? '')) {
    $orgRotulo = (string)val('SELECT nome FROM organizacoes WHERE id = ?', [(int)$orgId]);
}

echo dados_js([
    'estados' => dados_estados_js(),
    'categorias' => $categorias,
    'naturezas' => array_map(fn($k, $t) => ['v' => $k, 't' => $t], array_keys(ORGANIZACAO_NATUREZAS), ORGANIZACAO_NATUREZAS),
    'organizacoes' => $organizacoes,
]);
?>
<div class="secao" style="padding-bottom:4px">
  <?php if ($item && $item['status'] === 'rejeitado' && $ultima && $ultima['justificativa']): ?>
    <div class="aviso aviso-vermelho"><?= icon('alerta') ?><p><strong>Não aprovado.</strong> Motivo: <?= e($ultima['justificativa']) ?> Corrija e envie de novo.</p></div>
  <?php elseif ($item && !empty($item['publicado_em']) && $item['status'] === 'publicado'): ?>
    <div class="aviso"><?= icon('info') ?><p>Esta publicação está no ar. As alterações passam por nova análise, e a versão atual continua no ar até serem aprovadas.</p></div>
  <?php else: ?>
    <div class="aviso"><?= icon('info') ?><p>Toda publicação passa pela análise da equipe antes de aparecer na Comunidade. Seu nome não aparece na publicação.</p></div>
  <?php endif; ?>
</div>

<form method="post" action="<?= e($acao) ?>" enctype="multipart/form-data" class="form" style="gap:0" novalidate>
  <?= csrf_field() ?>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo"><?= $org ? 'A organização' : 'A iniciativa' ?></h2>
    <div class="campo<?= tem_erro('nome') ?>">
      <label class="campo-rotulo" for="c-nome">Nome</label>
      <input class="entrada" id="c-nome" name="nome" value="<?= e($val('nome')) ?>" maxlength="120" data-obrigatorio
        placeholder="<?= $org ? 'Ex.: Associação de Moradores do Bairro Alto' : 'Ex.: Horta comunitária da praça' ?>">
      <?= erro('nome') ?>
    </div>
    <?php if ($org): ?>
    <div class="campo<?= tem_erro('natureza') ?>">
      <span class="campo-rotulo">Tipo de organização</span>
      <?= seletor('natureza', ['titulo' => 'Tipo de organização', 'vazio' => 'Escolha', 'fonte' => 'naturezas', 'valor' => $natureza, 'rotulo' => ORGANIZACAO_NATUREZAS[$natureza] ?? '', 'icone' => 'predio']) ?>
      <?= erro('natureza') ?>
    </div>
    <?php endif; ?>
    <div class="campo<?= tem_erro('categoria_id') ?>">
      <span class="campo-rotulo">Área de atuação</span>
      <?= seletor('categoria_id', ['titulo' => 'Área de atuação', 'vazio' => 'Escolha a área', 'fonte' => 'categorias', 'valor' => $categoria, 'rotulo' => $rotuloCat, 'icone' => 'etiqueta']) ?>
      <?= erro('categoria_id') ?>
    </div>
    <div class="campo<?= tem_erro('resumo') ?>">
      <label class="campo-rotulo" for="c-resumo">Resumo</label>
      <input class="entrada" id="c-resumo" name="resumo" value="<?= e($val('resumo')) ?>" maxlength="200" data-contador="200" data-obrigatorio placeholder="Uma frase sobre o que faz">
      <p class="campo-ajuda">Aparece nos cartões da lista.</p>
      <?= erro('resumo') ?>
    </div>
    <div class="campo<?= tem_erro('descricao') ?>">
      <label class="campo-rotulo" for="c-desc">Descrição completa</label>
      <textarea class="entrada" id="c-desc" name="descricao" rows="6" maxlength="4100" data-contador="4000" data-obrigatorio
        placeholder="O que faz, para quem, desde quando e como participar."><?= e($val('descricao')) ?></textarea>
      <?= erro('descricao') ?>
    </div>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo"><?= $org ? 'Logo ou imagem' : 'Imagem de apresentação' ?> <small class="texto-fraco">(opcional)</small></h2>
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
    <p class="campo-ajuda">JPG, PNG ou WEBP de até 8 MB. A imagem é cortada no formato 16:9. Evite fotos em que pessoas possam ser identificadas sem autorização.</p>
    <?= erro('imagem') ?>
  </section>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Onde atua</h2>
    <div class="opcoes opcoes-3">
      <?php foreach (COMUNIDADE_ABRANGENCIAS as $k => $tx): ?>
        <label class="opcao"><input type="radio" name="abrangencia" value="<?= $k ?>"<?= $abrangencia === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($tx) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <?= erro('abrangencia') ?>
    <div class="campo<?= tem_erro('estado_id') ?>" data-se="abrangencia=local|estadual">
      <span class="campo-rotulo">Estado</span>
      <?= seletor('estado_id', ['titulo' => 'Estado', 'vazio' => 'Escolha o estado', 'fonte' => 'estados', 'valor' => $estadoId, 'rotulo' => $estadoRotulo]) ?>
      <?= erro('estado_id') ?>
    </div>
    <div class="campo<?= tem_erro('cidade_id') ?>" data-se="abrangencia=local">
      <span class="campo-rotulo">Cidade</span>
      <?= seletor('cidade_id', ['titulo' => 'Cidade', 'vazio' => 'Escolha a cidade', 'url' => '/api/cidades?estado=', 'depende' => 'estado_id', 'valor' => $cidadeId, 'rotulo' => $cidadeRotulo, 'icone' => 'local']) ?>
      <?= erro('cidade_id') ?>
    </div>
    <p class="campo-ajuda" data-se="abrangencia=nacional">Aparece para quem busca em qualquer estado.</p>
  </section>

  <?php if (!$org): ?>
  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Organização responsável <small class="texto-fraco">(opcional)</small></h2>
    <?php if ($organizacoes): ?>
      <div class="campo<?= tem_erro('organizacao_id') ?>">
        <?= seletor('organizacao_id', ['titulo' => 'Organização responsável', 'vazio' => 'Nenhuma', 'fonte' => 'organizacoes', 'limpar' => 'Nenhuma', 'valor' => $orgId, 'rotulo' => $orgRotulo, 'icone' => 'predio']) ?>
        <?= erro('organizacao_id') ?>
      </div>
      <p class="campo-ajuda">Só aparecem organizações que você representa. Se a sua representação ainda está em análise, a equipe confirma junto com esta publicação.</p>
    <?php else: ?>
      <?php if ($orgId !== '' && $orgRotulo !== ''): ?><input type="hidden" name="organizacao_id" value="<?= e($orgId) ?>"><p class="texto-fraco">Ligada a: <strong><?= e($orgRotulo) ?></strong></p><?php endif; ?>
      <p class="campo-ajuda">Para ligar esta iniciativa a uma organização, você precisa representá-la. <a class="link" href="<?= e(comunidade_url_edicao('organizacao')) ?>">Cadastre a organização</a> e aguarde a confirmação da equipe.</p>
      <?= erro('organizacao_id') ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Contatos públicos</h2>
    <p class="texto-fraco">Use contatos institucionais. Não informe telefone, e-mail ou endereço pessoal: tudo aqui fica visível na Comunidade.</p>
    <?php if (!$org): ?>
    <div class="campo<?= tem_erro('link_participacao') ?>">
      <label class="campo-rotulo" for="c-part">Link para participar <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('link') ?><input class="entrada" id="c-part" name="link_participacao" value="<?= e($val('link_participacao')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"></div>
      <p class="campo-ajuda">Formulário, grupo ou página para quem quer participar ou ajudar.</p>
      <?= erro('link_participacao') ?>
    </div>
    <?php endif; ?>
    <div class="campo<?= tem_erro('site') ?>">
      <label class="campo-rotulo" for="c-site">Site <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('globo') ?><input class="entrada" id="c-site" name="site" value="<?= e($val('site')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"></div>
      <?= erro('site') ?>
    </div>
    <div class="campo<?= tem_erro('instagram') ?>">
      <label class="campo-rotulo" for="c-insta">Instagram <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('instagram') ?><input class="entrada" id="c-insta" name="instagram" value="<?= e($val('instagram')) ?>" autocapitalize="none" placeholder="nome do perfil"></div>
      <?= erro('instagram') ?>
    </div>
    <div class="campo<?= tem_erro('email_publico') ?>">
      <label class="campo-rotulo" for="c-email">E-mail de contato <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('email') ?><input class="entrada" type="email" id="c-email" name="email_publico" value="<?= e($val('email_publico')) ?>" inputmode="email" autocapitalize="none"></div>
      <?= erro('email_publico') ?>
    </div>
    <?php if ($org): ?>
    <div class="campo<?= tem_erro('telefone_publico') ?>">
      <label class="campo-rotulo" for="c-tel">Telefone da organização <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('telefone') ?><input class="entrada" id="c-tel" name="telefone_publico" value="<?= e(fmt_telefone((string)$val('telefone_publico'))) ?>" inputmode="tel" data-mascara="telefone" placeholder="(00) 0000-0000"></div>
      <?= erro('telefone_publico') ?>
    </div>
    <div class="campo<?= tem_erro('link_extra') ?>">
      <label class="campo-rotulo" for="c-extra">Outro link <small>(opcional)</small></label>
      <div class="entrada-grupo"><?= icon('link') ?><input class="entrada" id="c-extra" name="link_extra" value="<?= e($val('link_extra')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"></div>
      <?= erro('link_extra') ?>
    </div>
    <?php endif; ?>
    <?= erro('contatos') ?>

    <div class="botoes-coluna">
      <button type="submit" name="acao" value="enviar" class="botao botao-primario botao-bloco"><?= icon('enviar') ?> Enviar para análise</button>
      <button type="submit" name="acao" value="rascunho" class="botao botao-secundario botao-bloco"><?= icon('caixa') ?> Guardar rascunho</button>
      <a class="botao botao-texto botao-bloco" href="<?= e(url('conta/publicacoes', ['ver' => $tipo])) ?>">Cancelar</a>
    </div>
  </section>
</form>
