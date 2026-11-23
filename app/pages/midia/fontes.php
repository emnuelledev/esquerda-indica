<?php
/**
 * Fontes de notícias: situação da coleta, ativar, pausar, bloquear e coletar agora.
 */
$eu = exigir_editor_midia();

if (is_post()) {
    $f = one('SELECT * FROM cp_fontes WHERE id = ?', [(int)input('id')]);
    if (!$f) nao_encontrado();
    $acao = (string)input('acao');
    if (in_array($acao, ['ativa', 'pausada', 'bloqueada'], true)) {
        q('UPDATE cp_fontes SET status = ?, falhas_seguidas = IF(? = \'ativa\', 0, falhas_seguidas), proxima_coleta_em = IF(? = \'ativa\', NOW(), proxima_coleta_em), atualizado_em = NOW() WHERE id = ?',
            [$acao, $acao, $acao, $f['id']]);
        central_registrar_decisao(null, (int)$f['id'], (int)$eu['id'], 'fonte_' . $acao, $f['status'], $acao, (string)input('justificativa'));
        flash('sucesso', 'Fonte ' . ['ativa' => 'ativada', 'pausada' => 'pausada', 'bloqueada' => 'bloqueada'][$acao] . '.');
    } elseif ($acao === 'coletar') {
        if ($f['status'] === 'bloqueada') {
            flash('erro', 'Fonte bloqueada não é coletada.');
        } elseif (!limite_consumir('central_coletar_agora', (string)$f['id'], 6, 60)) {
            flash('erro', 'Esta fonte já foi coletada várias vezes na última hora. Aguarde um pouco.');
        } else {
            $r = central_coletar_fonte($f);
            $t = central_triar_pendentes();
            flash($r['ok'] ? 'sucesso' : 'erro', $r['ok'] ? "Coleta feita: {$r['novas']} notícia(s) nova(s), {$t['triadas']} triada(s)." : 'A coleta falhou: ' . $r['erro']);
        }
    }
    redirect('midia/fontes');
}

render('midia/fontes', [
    'titulo' => 'Fontes de notícias',
    'voltar' => url('midia'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'fontes' => all('SELECT f.*, c.nome AS categoria, (SELECT COUNT(*) FROM cp_noticias n WHERE n.fonte_id = f.id) AS total
        FROM cp_fontes f LEFT JOIN cp_categorias c ON c.id = f.categoria_padrao_id ORDER BY f.status, f.nome'),
    'coletas' => all("SELECT * FROM cp_sincronizacoes WHERE tipo IN ('coleta','votacoes') ORDER BY id DESC LIMIT 15"),
]);
