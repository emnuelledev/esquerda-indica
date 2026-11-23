<?php
/** @var array $fonte @var array $categorias @var string $acao */
$val = fn(string $k, $p = '') => old($k, $fonte[$k] ?? $p);
$cat = (string)$val('categoria_padrao_id');
$catRot = '';
foreach ($categorias as $c) if ((string)$c['id'] === $cat) $catRot = $c['nome'];
$tipo = (string)$val('tipo', 'rss');
echo dados_js(['categorias' => array_map(fn($c) => ['v' => (string)$c['id'], 't' => $c['nome']], $categorias)]);
?>
<form method="post" action="<?= e($acao) ?>" class="form" style="gap:0">
  <?= csrf_field() ?>
  <section class="form-bloco">
    <h2 class="form-bloco-titulo">A fonte</h2>
    <div class="campo<?= tem_erro('nome') ?>"><label class="campo-rotulo" for="c-nome">Nome</label><input class="entrada" id="c-nome" name="nome" maxlength="120" value="<?= e($val('nome')) ?>" placeholder="Ex.: Agência Brasil: Economia"><?= erro('nome') ?></div>
    <div class="opcoes opcoes-2">
      <?php foreach (['rss' => 'RSS ou Atom', 'gdelt' => 'GDELT (descoberta)'] as $k => $t): ?>
        <label class="opcao"><input type="radio" name="tipo" value="<?= $k ?>"<?= $tipo === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($t) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <div class="campo<?= tem_erro('dominio') ?>"><label class="campo-rotulo" for="c-dom">Domínio</label><input class="entrada" id="c-dom" name="dominio" maxlength="120" value="<?= e($val('dominio')) ?>" autocapitalize="none" placeholder="agenciabrasil.ebc.com.br">
      <p class="campo-ajuda">Só são guardadas notícias com link neste domínio (ou em subdomínios dele). Isso evita links de propaganda ou de outros sites dentro do feed.</p><?= erro('dominio') ?></div>
    <div class="campo<?= tem_erro('endpoint') ?>"><label class="campo-rotulo" for="c-end">Endereço do feed ou da API</label><input class="entrada" id="c-end" name="endpoint" maxlength="500" value="<?= e($val('endpoint')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"><?= erro('endpoint') ?></div>
    <div class="campo<?= tem_erro('url_site') ?>"><label class="campo-rotulo" for="c-site">Site</label><input class="entrada" id="c-site" name="url_site" maxlength="255" value="<?= e($val('url_site')) ?>" inputmode="url" autocapitalize="none" placeholder="https://"><?= erro('url_site') ?></div>
    <div class="campo"><span class="campo-rotulo">Categoria padrão <small>(opcional)</small></span>
      <?= seletor('categoria_padrao_id', ['titulo' => 'Categoria padrão', 'vazio' => 'Nenhuma', 'fonte' => 'categorias', 'limpar' => 'Nenhuma', 'valor' => $cat, 'rotulo' => $catRot, 'icone' => 'etiqueta']) ?>
      <p class="campo-ajuda">Usada quando as palavras-chave das categorias não decidem.</p></div>
    <div class="campo"><label class="campo-rotulo" for="c-freq">Coletar a cada (minutos)</label><input class="entrada" id="c-freq" name="frequencia_min" value="<?= (int)$val('frequencia_min', 60) ?>" inputmode="numeric" style="max-width:140px"><p class="campo-ajuda">De 15 a 1440. Para o GDELT, use 360 ou mais.</p></div>
  </section>
  <section class="form-bloco">
    <h2 class="form-bloco-titulo">Uso do conteúdo</h2>
    <div class="campo<?= tem_erro('condicoes_uso') ?>"><label class="campo-rotulo" for="c-cond">Condições de uso</label><textarea class="entrada" id="c-cond" name="condicoes_uso" rows="3" maxlength="2000" placeholder="O que a licença do veículo permite, ou que ainda precisa ser conferido."><?= e($val('condicoes_uso')) ?></textarea><?= erro('condicoes_uso') ?></div>
    <div class="campo"><label class="campo-rotulo" for="c-obs">Observações editoriais <small>(opcional)</small></label><textarea class="entrada" id="c-obs" name="observacoes" rows="3" maxlength="2000"><?= e($val('observacoes')) ?></textarea></div>
    <div class="botoes-coluna">
      <button type="submit" class="botao botao-primario botao-bloco"><?= icon('check') ?> <?= $fonte ? 'Salvar alterações' : 'Cadastrar fonte' ?></button>
      <a class="botao botao-secundario botao-bloco" href="<?= e(url('midia/fontes')) ?>">Cancelar</a>
    </div>
  </section>
</form>
