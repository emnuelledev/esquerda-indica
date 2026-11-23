<?php
/**
 * Categorias da Central Política: nome, palavras-chave da classificação automática, ordem e ativação.
 */
$eu = exigir_editor_midia();

if (is_post()) {
    $id = (int)input('id');
    $nome = central_texto((string)input('nome'), 80);
    $palavras = implode(', ', array_slice(array_filter(array_map(fn($p) => central_texto($p, 60), explode(',', (string)input('palavras_chave')))), 0, 80));
    $ativo = input('ativo') ? 1 : 0;
    $ordem = max(0, min(999, (int)input('ordem')));
    if (mb_strlen($nome) < 3) {
        flash('erro', 'O nome da categoria precisa ter pelo menos 3 caracteres.');
    } elseif (val('SELECT id FROM cp_categorias WHERE nome = ? AND id <> ?', [$nome, $id])) {
        flash('erro', 'Já existe uma categoria com esse nome.');
    } elseif ($id) {
        $antes = one('SELECT * FROM cp_categorias WHERE id = ?', [$id]);
        if (!$antes) nao_encontrado();
        q('UPDATE cp_categorias SET nome = ?, palavras_chave = ?, ativo = ?, ordem = ? WHERE id = ?', [$nome, $palavras ?: null, $ativo, $ordem, $id]);
        central_registrar_decisao(null, null, (int)$eu['id'], 'categoria_editada', null, null, null, ['categoria' => $antes['nome'], 'nome' => [$antes['nome'], $nome],
            'palavras_chave' => [$antes['palavras_chave'], $palavras], 'ativo' => [(int)$antes['ativo'], $ativo]]);
        flash('sucesso', 'Categoria atualizada. Vale para as próximas coletas.');
    } else {
        q('INSERT INTO cp_categorias (nome, palavras_chave, ativo, ordem) VALUES (?, ?, ?, ?)', [$nome, $palavras ?: null, $ativo, $ordem]);
        central_registrar_decisao(null, null, (int)$eu['id'], 'categoria_criada', null, null, null, ['nome' => $nome, 'palavras_chave' => $palavras]);
        flash('sucesso', 'Categoria criada.');
    }
    redirect('midia/categorias');
}

render('midia/categorias', [
    'titulo' => 'Categorias',
    'voltar' => url('midia'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'categorias' => all('SELECT c.*, (SELECT COUNT(*) FROM cp_noticias n WHERE n.categoria_id = c.id) AS total FROM cp_categorias c ORDER BY c.ordem, c.nome'),
]);
