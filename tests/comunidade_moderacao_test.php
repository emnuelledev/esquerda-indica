<?php
/**
 * Moderação da Comunidade: fila, decisões, representações, arquivamento e permissões do painel.
 * Roda com: php bin/testes.php comunidade
 */

/* ========== Regras ========== */

teste('moderação: representação é confirmada, recusada ou revogada só pela administração', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    lanca(ComunidadeErro::class, fn() => comunidade_decidir_representacao($autor, $org['id'], (int)$autor['id'], 'confirmar'), 'autor não confirma a si mesmo');

    comunidade_decidir_representacao($mod, $org['id'], (int)$autor['id'], 'confirmar');
    igual(true, comunidade_eh_representante($org['id'], (int)$autor['id']));
    lanca(ComunidadeErro::class, fn() => comunidade_decidir_representacao($mod, $org['id'], (int)$autor['id'], 'confirmar'), 'decisão repetida');
    comunidade_decidir_representacao($mod, $org['id'], (int)$autor['id'], 'revogar');
    igual(false, comunidade_eh_representante($org['id'], (int)$autor['id']));
    igual(2, (int)val("SELECT COUNT(*) FROM historico WHERE acao = 'comunidade_moderacao' AND resumo LIKE '%representação%'"), 'registrado no histórico');

    $outro = criar_usuario();
    q("INSERT INTO organizacao_membros (organizacao_id, usuario_id, papel, status) VALUES (?, ?, 'editor', 'pendente')", [$org['id'], $outro['id']]);
    comunidade_decidir_representacao($mod, $org['id'], (int)$outro['id'], 'recusar');
    igual('recusado', comunidade_membro($org['id'], (int)$outro['id'])['status']);
});

teste('moderação: contagem de pendências e fila por tipo, mais antigos primeiro', function () {
    $u = criar_usuario();
    $mod = criar_usuario('admin');
    $a = comunidade_salvar($u, 'iniciativa', null, dados_iniciativa(['nome' => 'Primeira']), true);
    q('UPDATE comunidade_revisoes SET enviado_em = NOW() - INTERVAL 2 DAY WHERE id = ?', [$a['revisao_id']]);
    comunidade_salvar($u, 'iniciativa', null, dados_iniciativa(['nome' => 'Segunda']), true);
    comunidade_salvar($u, 'evento', null, dados_evento(), true);
    $org = comunidade_salvar($u, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);

    // 3 envios pendentes + 1 representação pendente de organização já publicada
    igual(4, comunidade_pendencias());
    $fila = comunidade_revisoes_moderacao('pendente', 'iniciativa');
    igual(['Primeira', 'Segunda'], array_column($fila, 'item_nome'), 'só iniciativas, mais antiga primeiro');
    igual($u['email'], $fila[0]['autor_email'], 'moderação vê quem enviou');
    igual(1, count(comunidade_revisoes_moderacao('decididas')), 'decisões');
});

teste('moderação: valores mostrados de forma legível', function () {
    igual(dados_organizacao()['nome'] !== '', true);
    igual('Presencial', comunidade_valor_legivel('modalidade', 'presencial'));
    igual('10/12/2026 19:00', comunidade_valor_legivel('inicio_em', '2026-12-10 20:00:00', ['fuso' => 'America/Manaus']));
    igual('Associação', comunidade_valor_legivel('natureza', 'associacao'));
    igual('', comunidade_valor_legivel('site', null));
    confere(comunidade_valor_legivel('categoria_id', categoria_teste()) !== '', 'nome da categoria');
});

/* ========== Painel: permissões ========== */

teste('http: painel de moderação só abre para a administração', function () {
    $u = criar_usuario();
    $r = comunidade_salvar($u, 'iniciativa', null, dados_iniciativa(), true);
    $membro = logar(criar_usuario());
    igual(404, http($membro, 'GET', '/admin/comunidade')['status'], 'membro');
    igual(404, http($membro, 'GET', '/admin/comunidade/revisoes/' . $r['revisao_id'])['status'], 'membro na revisão');
    igual(404, http($membro, 'GET', '/admin/comunidade/item?tipo=iniciativa&id=' . $r['id'])['status'], 'membro no item');
    igual(303, http(navegador(), 'GET', '/admin/comunidade')['status'], 'visitante vai para o login');

    $p = http($membro, 'POST', '/admin/comunidade/revisoes/' . $r['revisao_id'], ['_csrf' => csrf($membro), 'decisao' => 'aprovar']);
    igual(404, $p['status'], 'membro tentando aprovar');
    $p = http(logar($u), 'POST', '/admin/comunidade/item?tipo=iniciativa&id=' . $r['id'], ['_csrf' => 'x', 'acao' => 'arquivar', 'motivo' => 'Tentativa do autor']);
    igual('pendente', comunidade_item('iniciativa', $r['id'])['status'], 'nada mudou');
    igual('pendente', comunidade_revisao($r['revisao_id'])['status']);
});

teste('http: administração aprova pela fila e o conteúdo vai ao ar', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Iniciativa Para Aprovar']), true);
    $adm = logar(criar_usuario('admin'));
    $fila = http($adm, 'GET', '/admin/comunidade')['corpo'];
    confere(str_contains($fila, 'Iniciativa Para Aprovar') && str_contains($fila, $autor['email']), 'fila mostra o envio e quem enviou');
    $det = http($adm, 'GET', '/admin/comunidade/revisoes/' . $r['revisao_id']);
    igual(200, $det['status']);
    confere(str_contains($det['corpo'], 'Conteúdo enviado'), 'mostra o conteúdo');

    $p = http($adm, 'POST', '/admin/comunidade/revisoes/' . $r['revisao_id'], ['_csrf' => csrf($adm), 'decisao' => 'aprovar']);
    igual(303, $p['status']);
    igual('publicado', comunidade_item('iniciativa', $r['id'])['status']);
    igual(200, http(navegador(), 'GET', '/comunidade/iniciativas/' . $r['id'])['status'], 'no ar');
    confere(str_contains(http($adm, 'GET', '/admin/comunidade?ver=decisoes')['corpo'], 'Iniciativa Para Aprovar'), 'aparece nas decisões');
    igual(0, comunidade_pendencias(), 'fila vazia');
});

teste('http: rejeição pelo painel exige motivo e o autor vê', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'evento', null, dados_evento(['nome' => 'Evento Para Rejeitar']), true);
    $adm = logar(criar_usuario('admin'));
    $url = '/admin/comunidade/revisoes/' . $r['revisao_id'];
    $p = http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'decisao' => 'rejeitar', 'justificativa' => '']);
    confere(str_contains((string)$p['local'], $url), 'volta para a análise');
    igual('pendente', comunidade_revisao($r['revisao_id'])['status'], 'sem motivo não rejeita');

    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'decisao' => 'rejeitar', 'justificativa' => 'Informe o local público do evento.']);
    igual('rejeitada', comunidade_revisao($r['revisao_id'])['status']);
    $minhas = http(logar($autor), 'GET', '/conta/publicacoes?ver=evento')['corpo'];
    confere(str_contains($minhas, 'Informe o local público do evento.'), 'autor vê o motivo');
});

teste('http: decisão sem token CSRF é recusada', function () {
    $r = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    $adm = logar(criar_usuario('admin'));
    http($adm, 'POST', '/admin/comunidade/revisoes/' . $r['revisao_id'], ['decisao' => 'aprovar']);
    http($adm, 'POST', '/admin/comunidade/revisoes/' . $r['revisao_id'], ['_csrf' => 'falso', 'decisao' => 'aprovar']);
    igual('pendente', comunidade_revisao($r['revisao_id'])['status']);
});

teste('http: alteração de conteúdo no ar mostra o antes e o depois', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Nome Antigo Aprovado']), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    $r2 = comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(['nome' => 'Nome Novo Proposto']), true);
    $c = http(logar($mod), 'GET', '/admin/comunidade/revisoes/' . $r2['revisao_id'])['corpo'];
    confere(str_contains($c, 'O que muda'), 'modo de alteração');
    confere(str_contains($c, '<del>Nome Antigo Aprovado</del>') && str_contains($c, '<ins>Nome Novo Proposto</ins>'), 'antes e depois');
    confere(!str_contains($c, 'Resumo da iniciativa de teste'), 'campos iguais não aparecem');
});

teste('http: vínculo com organização é confirmado ou removido na aprovação', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $ini = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['organizacao_id' => $org['id']]), true);
    $adm = logar($mod);
    $url = '/admin/comunidade/revisoes/' . $ini['revisao_id'];
    confere(str_contains(http($adm, 'GET', $url)['corpo'], 'ainda não é representante confirmado'), 'aviso de vínculo');
    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'decisao' => 'aprovar']);
    igual('pendente', comunidade_revisao($ini['revisao_id'])['status'], 'sem escolha não aprova');
    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'decisao' => 'aprovar', 'vinculo' => 'confirmar']);
    igual('aprovada', comunidade_revisao($ini['revisao_id'])['status']);
    igual(true, comunidade_eh_representante($org['id'], (int)$autor['id']));
});

teste('http: representação confirmada pela aba de representações', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(['nome' => 'Coletivo Pede Representacao']), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $adm = logar($mod);
    $c = http($adm, 'GET', '/admin/comunidade?ver=representacoes')['corpo'];
    confere(str_contains($c, 'Coletivo Pede Representacao') && str_contains($c, $autor['email']), 'pedido listado');
    http($adm, 'POST', '/admin/comunidade', ['_csrf' => csrf($adm), 'decisao' => 'confirmar', 'organizacao_id' => $org['id'], 'usuario_id' => $autor['id']]);
    igual(true, comunidade_eh_representante($org['id'], (int)$autor['id']));
    confere(!str_contains(http(navegador(), 'GET', '/comunidade/organizacoes/' . $org['id'])['corpo'], $autor['email']), 'vínculo não aparece em público');
});

teste('http: arquivar pelo painel exige motivo e restaurar volta a versão aprovada', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Para Arquivar']), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    $adm = logar($mod);
    $url = '/admin/comunidade/item?tipo=iniciativa&id=' . $r['id'];
    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'acao' => 'arquivar', 'motivo' => '']);
    igual('publicado', comunidade_item('iniciativa', $r['id'])['status'], 'sem motivo não arquiva');
    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'acao' => 'arquivar', 'motivo' => 'Iniciativa encerrada pela própria equipe.']);
    igual('arquivado', comunidade_item('iniciativa', $r['id'])['status']);
    igual(404, http(navegador(), 'GET', '/comunidade/iniciativas/' . $r['id'])['status'], 'fora do ar');
    confere(str_contains(http(logar($autor), 'GET', '/conta/publicacoes')['corpo'], 'Iniciativa encerrada pela própria equipe.'), 'autor vê o motivo');
    http($adm, 'POST', $url, ['_csrf' => csrf($adm), 'acao' => 'restaurar']);
    igual('publicado', comunidade_item('iniciativa', $r['id'])['status']);
    igual(1, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada apagado');
});

teste('http: textos do autor aparecem escapados no painel (XSS)', function () {
    $autor = criar_usuario();
    q('UPDATE usuarios SET responsavel = ? WHERE id = ?', ['<script>alert(1)</script>Autor', $autor['id']]);
    $autor = one('SELECT * FROM usuarios WHERE id = ?', [$autor['id']]);
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => '<img src=x onerror=alert(2)>Nome']), true);
    $adm = logar(criar_usuario('admin'));
    foreach (['/admin/comunidade', '/admin/comunidade/revisoes/' . $r['revisao_id'], '/admin/comunidade/item?tipo=iniciativa&id=' . $r['id']] as $pg) {
        $c = http($adm, 'GET', $pg)['corpo'];
        confere(!str_contains($c, '<script>alert(1)') && !str_contains($c, '<img src=x'), "HTML cru em $pg");
    }
});

teste('http: aba Admin mostra quantas publicações esperam análise', function () {
    comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    comunidade_salvar(criar_usuario(), 'evento', null, dados_evento(), true);
    $c = http(logar(criar_usuario('admin')), 'GET', '/admin')['corpo'];
    confere(str_contains($c, '<b class="aba-badge">2</b>'), 'selo na aba');
    confere(str_contains($c, 'Moderação da Comunidade'), 'menu do painel');
});

teste('http: autor vê o histórico de análises na página da publicação', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_rejeitar($mod, $r['revisao_id'], 'Primeira versão sem detalhes suficientes.');
    $r2 = comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(), true);
    comunidade_aprovar($mod, $r2['revisao_id']);
    $c = http(logar($autor), 'GET', '/comunidade/iniciativas/' . $r['id'])['corpo'];
    confere(str_contains($c, 'Histórico de análises') && str_contains($c, 'Primeira versão sem detalhes suficientes.'), 'autor vê');
    confere(!str_contains($c, $mod['responsavel']), 'sem o nome de quem moderou');
    confere(!str_contains(http(navegador(), 'GET', '/comunidade/iniciativas/' . $r['id'])['corpo'], 'Histórico de análises'), 'visitante não vê');
});
