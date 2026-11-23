<?php
/**
 * Cadastrar ou editar uma fonte de notícias (/midia/fonte ou /midia/fonte?id=N).
 */
$eu = exigir_editor_midia();
$id = (int)input('id');
$fonte = $id ? one('SELECT * FROM cp_fontes WHERE id = ?', [$id]) : null;
if ($id && !$fonte) nao_encontrado();

if (is_post()) {
    [$d, $erros] = central_validar_fonte($_POST);
    if (!$erros && val('SELECT id FROM cp_fontes WHERE endpoint = ? AND id <> ?', [$d['endpoint'], $id])) $erros['endpoint'] = 'Este endereço já está cadastrado em outra fonte.';
    if ($erros) {
        guardar_form($_POST, $erros);
        flash('erro', 'Revise os campos destacados.');
        redirect('midia/fonte', $id ? ['id' => $id] : []);
    }
    $valores = [$d['nome'], $d['tipo'], $d['dominio'], $d['endpoint'], $d['url_site'], $d['categoria_padrao_id'], $d['frequencia_min'], $d['condicoes_uso'], $d['observacoes']];
    if ($fonte) {
        q('UPDATE cp_fontes SET nome = ?, tipo = ?, dominio = ?, endpoint = ?, url_site = ?, categoria_padrao_id = ?, frequencia_min = ?,
           condicoes_uso = ?, observacoes = ?, atualizado_em = NOW() WHERE id = ?', [...$valores, $id]);
        $mud = [];
        foreach ($d as $k => $v) if ((string)$fonte[$k] !== (string)$v) $mud[$k] = [$fonte[$k], $v];
        if ($mud) central_registrar_decisao(null, $id, (int)$eu['id'], 'fonte_editada', null, null, null, $mud);
        flash('sucesso', 'Fonte atualizada.');
    } else {
        // Fonte nova começa pausada: alguém precisa conferir e ativar
        q("INSERT INTO cp_fontes (nome, tipo, dominio, endpoint, url_site, categoria_padrao_id, frequencia_min, condicoes_uso, observacoes, status)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pausada')", $valores);
        $id = (int)db()->lastInsertId();
        central_registrar_decisao(null, $id, (int)$eu['id'], 'fonte_cadastrada', null, 'pausada', null, $d);
        flash('sucesso', 'Fonte cadastrada como pausada. Use "Coletar agora" para testar e ative quando estiver tudo certo.');
    }
    redirect('midia/fontes');
}

render('midia/fonte', [
    'titulo' => $fonte ? 'Editar fonte' : 'Cadastrar fonte',
    'voltar' => url('midia/fontes'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'fonte' => $fonte ?? [],
    'categorias' => all('SELECT id, nome FROM cp_categorias ORDER BY ordem, nome'),
    'acao' => url('midia/fonte', $fonte ? ['id' => $fonte['id']] : []),
]);
