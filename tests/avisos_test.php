<?php
/**
 * Avisos (sino no topo) e atalhos da tela inicial.
 * Roda com: php bin/testes.php avisos
 */

/** Notícia publicada da Central, direto no banco (fonte da migração). */
function avt_noticia(string $titulo, string $publicadoEm = 'NOW()'): int
{
    static $n = 0;
    $n++;
    $url = "https://agenciabrasil.ebc.com.br/teste/aviso-$n";
    q("INSERT INTO cp_noticias (fonte_id, url, url_hash, titulo, titulo_hash, status, publicado_em)
        VALUES ((SELECT MIN(id) FROM cp_fontes), ?, ?, ?, ?, 'publicada', $publicadoEm)",
        [$url, hash('sha256', $url), $titulo, hash('sha256', $titulo . $n)]);
    return (int)db()->lastInsertId();
}

function avt_avisos(array $u): array
{
    return all('SELECT tipo, texto, link, lido_em FROM avisos WHERE usuario_id = ? ORDER BY id', [$u['id']]);
}

/* ========== Avisos pessoais ========== */

teste('avisos: aprovação e rejeição avisam quem enviou, com link', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $a = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Horta da Praça']), true);
    comunidade_aprovar($mod, $a['revisao_id']);
    $b = comunidade_salvar($autor, 'evento', null, dados_evento(['nome' => 'Roda de Leitura']), true);
    comunidade_rejeitar($mod, $b['revisao_id'], 'Faltou o endereço completo do local.');

    $av = avt_avisos($autor);
    igual(2, count($av));
    igual('publicacao_aprovada', $av[0]['tipo']);
    igual('Sua iniciativa "Horta da Praça" foi aprovada e já está no ar.', $av[0]['texto']);
    igual('comunidade/iniciativas/' . $a['id'], $av[0]['link']);
    igual('publicacao_rejeitada', $av[1]['tipo']);
    igual('Seu evento "Roda de Leitura" foi recusado. Veja o motivo em Minhas publicações.', $av[1]['texto']);
    igual('conta/publicacoes', $av[1]['link']);
    igual([], avt_avisos($mod), 'moderação não recebe aviso da própria decisão');
});

teste('avisos: arquivamento pela equipe, restauração e representação avisam; ação da própria pessoa não', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $a = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $a['revisao_id']);
    q('DELETE FROM avisos');

    comunidade_arquivar($mod, 'iniciativa', $a['id'], 'Iniciativa encerrada');
    comunidade_restaurar($mod, 'iniciativa', $a['id']);
    igual(['publicacao_arquivada', 'publicacao_restaurada'], array_column(avt_avisos($autor), 'tipo'));
    confere(str_contains(avt_avisos($autor)[0]['texto'], 'Motivo: Iniciativa encerrada'), 'motivo no aviso');

    q('DELETE FROM avisos');
    comunidade_arquivar($autor, 'iniciativa', $a['id']);
    igual([], avt_avisos($autor), 'quem arquiva o próprio conteúdo não recebe aviso');

    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(['nome' => 'Coletivo Aviso']), true);
    comunidade_decidir_representacao($mod, $org['id'], (int)$autor['id'], 'confirmar');
    $av = avt_avisos($autor);
    igual('representacao', end($av)['tipo']);
    igual('conta/organizacoes/' . $org['id'], end($av)['link']);
});

teste('avisos: pedido de alteração respondido pela administração avisa a pessoa', function () {
    $u = criar_usuario();
    $admin = criar_usuario('admin');
    q("INSERT INTO solicitacoes (usuario_id, motivo) VALUES (?, 'Mudei de cidade e preciso atualizar.')", [$u['id']]);
    $sid = (int)db()->lastInsertId();
    $nav = logar($admin);
    $r = http($nav, 'POST', '/admin/solicitacoes', ['_csrf' => csrf($nav), 'id' => $sid, 'decisao' => 'recusar', 'resposta' => 'Use o formulário de edição.']);
    igual(303, $r['status']);
    $av = avt_avisos($u);
    igual(1, count($av));
    igual('pedido', $av[0]['tipo']);
    igual('conta', $av[0]['link']);
});

/* ========== Contagem do sino ========== */

teste('avisos: sino soma avisos, notícias novas da Central e filas da equipe, e zera ao abrir', function () {
    $u = criar_usuario();
    avt_noticia('Notícia antiga', 'NOW() - INTERVAL 30 DAY');
    avt_noticia('Notícia de hoje');
    avisar((int)$u['id'], 'pedido', 'Teste de aviso.', 'conta');
    avisos_resumo(null, true);
    $r = avisos_resumo($u);
    igual(1, $r['pessoais']);
    igual(1, $r['central'], 'só notícias dos últimos 7 dias na primeira visita');
    igual(0, $r['equipe'], 'membro comum não tem filas');
    igual(2, $r['total']);

    avisos_marcar_vistos((int)$u['id']);
    igual(0, avisos_resumo($u)['total']);
    avt_noticia('Notícia depois da visita', 'NOW() + INTERVAL 1 SECOND');
    avisos_resumo(null, true);
    igual(1, avisos_resumo($u)['central'], 'conta só o que chegou depois da última visita');

    cfg_salvar(['central_ativa' => '0']);
    avisos_resumo(null, true);
    igual(0, avisos_resumo($u)['central'], 'Central desligada não avisa');
});

teste('avisos: filas da equipe dependem da permissão', function () {
    $autor = criar_usuario();
    $admin = criar_usuario('admin');
    $editor = criar_usuario();
    q("INSERT INTO usuario_permissoes (usuario_id, permissao) VALUES (?, 'editor_midia')", [$editor['id']]);
    comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    $n = avt_noticia('Na fila da curadoria');
    q("UPDATE cp_noticias SET status = 'aguardando_revisao', triado_em = NOW() WHERE id = ?", [$n]);

    igual([], avisos_equipe($autor));
    igual(['curadoria'], avisos_equipe($editor));
    igual(['comunidade', 'pedidos', 'recomendacoes', 'voluntariado', 'curadoria'], avisos_equipe($admin));
    avisos_resumo(null, true);
    igual(1, avisos_resumo($editor)['equipe'], 'editor vê só a curadoria');
    igual(2, avisos_resumo($admin)['equipe'], 'administração vê Comunidade e curadoria');
});

/* ========== Telas ========== */

teste('avisos http: página só com login, texto escapado, e sino zera depois de abrir', function () {
    igual(303, http(navegador(), 'GET', '/avisos')['status'], 'visitante vai para o login');
    $u = criar_usuario();
    avisar((int)$u['id'], 'publicacao_aprovada', 'Sua iniciativa "<script>alert(1)</script>" foi aprovada.', 'comunidade/iniciativas/1');
    avisar((int)$u['id'], 'tipo_que_nao_existe', 'Ignorado.');
    igual(1, (int)val('SELECT COUNT(*) FROM avisos WHERE usuario_id = ?', [$u['id']]), 'tipo desconhecido não grava');

    $nav = logar($u);
    $inicio = http($nav, 'GET', '/');
    confere(str_contains($inicio['corpo'], 'class="topo-sino-selo">1<'), 'selo com 1 aviso');
    $p = http($nav, 'GET', '/avisos');
    igual(200, $p['status']);
    confere(!str_contains($p['corpo'], '<script>alert(1)'), 'texto escapado');
    confere(str_contains($p['corpo'], '&lt;script&gt;'), 'texto aparece escapado');
    confere(str_contains($p['corpo'], 'aviso-novo'), 'marcado como novo na primeira visita');
    confere(!str_contains(http($nav, 'GET', '/')['corpo'], 'topo-sino-selo'), 'sino zerado depois de abrir');
    confere(!str_contains(http($nav, 'GET', '/avisos')['corpo'], 'aviso-novo'), 'já lido na segunda visita');
});

teste('avisos http: atalhos da tela inicial seguem os módulos ligados', function () {
    $nav = logar(criar_usuario());
    $c = http($nav, 'GET', '/')['corpo'];
    confere(str_contains($c, 'class="atalho" href="/comunidade"') || str_contains($c, '/comunidade"'), 'atalho da Comunidade');
    confere(str_contains($c, 'Central Política</strong>'), 'atalho da Central');
    cfg_salvar(['central_ativa' => '0']);
    $c = http($nav, 'GET', '/')['corpo'];
    confere(!str_contains($c, 'Central Política</strong>'), 'Central desligada some dos atalhos');
    confere(str_contains($c, 'atalhos-um'), 'um atalho só ocupa a linha toda');
    cfg_salvar(['comunidade_ativa' => '0']);
    confere(!str_contains(http($nav, 'GET', '/')['corpo'], 'class="atalhos'), 'sem módulos, sem atalhos');
});

/* ========== Retenção e exclusão ========== */

teste('avisos: limpeza apaga lidos antigos e a exclusão da conta leva os avisos', function () {
    $u = criar_usuario();
    avisar((int)$u['id'], 'pedido', 'Lido há muito tempo.');
    q('UPDATE avisos SET lido_em = NOW() - INTERVAL 100 DAY');
    avisar((int)$u['id'], 'pedido', 'Não lido e antigo.');
    q('UPDATE avisos SET criado_em = NOW() - INTERVAL 400 DAY WHERE lido_em IS NULL');
    avisar((int)$u['id'], 'pedido', 'Recente.');
    $r = limpeza_retencao();
    igual(2, $r['avisos']);
    igual(['Recente.'], array_column(avt_avisos($u), 'texto'));

    avisos_marcar_vistos((int)$u['id']);
    q('DELETE FROM usuarios WHERE id = ?', [$u['id']]);
    igual(0, (int)val('SELECT COUNT(*) FROM avisos WHERE usuario_id = ?', [$u['id']]));
    igual(0, (int)val('SELECT COUNT(*) FROM avisos_vistos WHERE usuario_id = ?', [$u['id']]));
});
