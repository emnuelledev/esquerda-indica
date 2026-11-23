<?php
/**
 * Cadastro (/conta/{tipo}/nova) e edição (/conta/{tipo}/{id}) de iniciativa ou organização.
 * Incluída pelas páginas form_*.php, que definem $tipo. Toda gravação passa por comunidade_salvar().
 * @var string $tipo
 * @var int|null $param
 */
$eu = exigir_login();
$t = comunidade_tipo($tipo);
if (!comunidade_pode_criar($eu)) {
    flash('erro', 'Cadastrar publicações não está disponível agora.');
    redirect('conta/publicacoes');
}

$item = null;
if ($param) {
    $item = comunidade_item($tipo, (int)$param);
    if (!$item || !comunidade_pode_editar($eu, $tipo, $item)) nao_encontrado();
}
$nova = $item === null;
$atual = $item ? comunidade_dados_edicao($tipo, $item) : [];
$aberta = $item ? comunidade_revisao_aberta($tipo, (int)$item['id']) : null;
$volta = comunidade_caminho_edicao($tipo, $item ? (int)$item['id'] : null);

if (is_post()) {
    if (!limite_consumir('comunidade_envio', (string)$eu['id'], 30, 60)) {
        guardar_form($_POST, []);
        flash('erro', 'Você enviou muitas publicações na última hora. Tente de novo mais tarde.');
        redirect($volta);
    }
    $in = $_POST;
    $in['imagem'] = $atual['imagem'] ?? null;
    [$img, $erroImg] = processar_imagem_comunidade($_FILES['imagem'] ?? null);
    if ($img) $in['imagem'] = $img;
    elseif (input('remover_foto') === '1') $in['imagem'] = null;

    [$d, $erros] = validar_comunidade($tipo, $in, $eu, $item);
    if ($erroImg) $erros['imagem'] = $erroImg;
    if ($erros) {
        if ($img) @unlink(COMUNIDADE_IMG_PENDENTE . '/' . $img);
        guardar_form($_POST, $erros);
        flash('erro', 'Revise os campos destacados.');
        redirect($volta);
    }

    $enviar = input('acao') !== 'rascunho';
    try {
        $r = comunidade_salvar($eu, $tipo, $item ? (int)$item['id'] : null, $d, $enviar);
    } catch (ComunidadeErro $ex) {
        if ($img) @unlink(COMUNIDADE_IMG_PENDENTE . '/' . $img);
        guardar_form($_POST, []);
        flash('erro', $ex->getMessage());
        redirect($volta);
    }

    if ($r['status'] === 'publicado' && $r['revisao_status'] === 'aprovada') {
        flash('sucesso', 'Publicação no ar.');
    } elseif ($enviar) {
        flash('sucesso', 'Sua publicação foi enviada com sucesso! Nossa equipe realizará uma análise antes de disponibilizá-la na plataforma. Você poderá acompanhar o andamento em suas publicações.');
    } else {
        flash('sucesso', 'Rascunho guardado. Ele só vai para análise quando você enviar.');
    }
    redirect('conta/publicacoes', ['ver' => $tipo]);
}

$ultima = $item ? (comunidade_revisoes($tipo, (int)$item['id'])[0] ?? null) : null;
$imagemPrevia = null;
if (!empty($atual['imagem'])) {
    $imagemPrevia = $item && $atual['imagem'] === $item['imagem'] ? comunidade_imagem_url($item) : ($aberta ? url('comunidade/imagem/' . $aberta['id']) : null);
}

render($tipo === 'evento' ? 'comunidade/form_evento' : 'comunidade/form', [
    'titulo' => ($nova ? 'Cadastrar ' : 'Editar ') . mb_strtolower($t['rotulo']),
    'voltar' => url('conta/publicacoes', ['ver' => $tipo]),
    'aba' => 'conta',
    'eu' => $eu,
    'tipo' => $tipo,
    'item' => $item,
    'atual' => $atual,
    'nova' => $nova,
    'ultima' => $ultima,
    'imagemPrevia' => $imagemPrevia,
    'acao' => url($volta),
]);
