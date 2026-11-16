<?php
/**
 * Eventos da Comunidade: datas, fusos, local, validação, próximos e encerrados, filtros e ligações.
 * Roda com: php bin/testes.php comunidade
 */

/** Campos do formulário de evento (mesmos nomes da tela). Data padrão: daqui a 7 dias, 19:00. */
function form_evento(array $extra = []): array
{
    $l = local_teste();
    return array_map(fn($v) => $v === null ? '' : (string)$v, $extra + [
        'nome' => 'Roda de Conversa sobre Moradia', 'descricao' => 'Encontro aberto para conversar sobre moradia popular e direito à cidade no bairro.',
        'categoria_id' => categoria_teste(), 'inicio_data' => date('Y-m-d', strtotime('+7 days')), 'inicio_hora' => '19:00',
        'fim_data' => '', 'fim_hora' => '21:00', 'fuso' => 'America/Sao_Paulo', 'modalidade' => 'presencial',
        'estado_id' => $l['estado_id'], 'cidade_id' => $l['cidade_id'], 'local_publico' => 'Centro Cultural da Praça',
        'link_inscricao' => 'https://exemplo.org/inscricao', 'organizacao_id' => '', 'iniciativa_id' => '',
    ]);
}

/** Cria e aprova um evento direto pela camada de regras. */
function evento_publicado(array $u, array $mod, array $d): int
{
    $r = comunidade_salvar($u, 'evento', null, dados_evento($d), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    return $r['id'];
}

/* ========== Datas e fusos ========== */

teste('evento: horário informado em outro fuso é guardado no fuso da plataforma', function () {
    // Datas sem horário de verão no Brasil desde 2019
    igual('2026-12-10 19:00:00', evento_para_plataforma('2026-12-10', '19:00', 'America/Sao_Paulo'));
    igual('2026-12-10 20:00:00', evento_para_plataforma('2026-12-10', '19:00', 'America/Manaus'), 'Manaus é 1h a menos');
    igual('2026-12-10 21:00:00', evento_para_plataforma('2026-12-10', '19:00', 'America/Rio_Branco'), 'Acre é 2h a menos');
    igual('2026-12-10 18:00:00', evento_para_plataforma('2026-12-10', '19:00', 'America/Noronha'), 'Noronha é 1h a mais');
    igual(['2026-12-10', '19:00'], evento_no_fuso('2026-12-10 20:00:00', 'America/Manaus'), 'volta para o fuso do evento');
});

teste('evento: datas e horários inválidos são recusados', function () {
    igual(null, evento_para_plataforma('2026-02-30', '19:00', 'America/Sao_Paulo'), '30 de fevereiro');
    igual(null, evento_para_plataforma('2026-12-10', '25:00', 'America/Sao_Paulo'), 'hora 25');
    igual(null, evento_para_plataforma('10/12/2026', '19:00', 'America/Sao_Paulo'), 'formato errado');
    igual(null, evento_para_plataforma('2026-12-10', '19:00', 'Europe/Paris'), 'fuso fora da lista');
});

teste('evento: texto de quando acontece', function () {
    $e = ['inicio_em' => '2026-11-21 19:00:00', 'fim_em' => '2026-11-21 22:00:00', 'fuso' => 'America/Sao_Paulo'];
    igual('sáb., 21/11/2026, 19:00 às 22:00 (horário de Brasília)', evento_quando($e));
    $e = ['inicio_em' => '2026-11-21 20:00:00', 'fim_em' => '2026-11-23 13:00:00', 'fuso' => 'America/Manaus'];
    igual('sáb., 21/11/2026, 19:00 até seg., 23/11/2026, 12:00 (AM, MT, MS, RO e RR (1h a menos))', evento_quando($e));
});

/* ========== Validação ========== */

teste('evento: presencial exige cidade e local, online exige link', function () {
    $u = criar_usuario();
    [, $e] = validar_comunidade('evento', form_evento(['cidade_id' => '', 'local_publico' => '']), $u);
    confere(isset($e['cidade_id']) && isset($e['local_publico']), 'presencial sem cidade e local');
    [$d, $e] = validar_comunidade('evento', form_evento(['modalidade' => 'online', 'link_inscricao' => '']), $u);
    confere(isset($e['link_inscricao']), 'online sem link');
    [$d, $e] = validar_comunidade('evento', form_evento(['modalidade' => 'online']), $u);
    igual([], $e, 'online válido');
    igual([null, null, null], [$d['estado_id'], $d['cidade_id'], $d['local_publico']], 'online não guarda local');
    [, $e] = validar_comunidade('evento', form_evento(['modalidade' => 'hibrido', 'link_inscricao' => '']), $u);
    confere(isset($e['link_inscricao']), 'híbrido sem link');
    [, $e] = validar_comunidade('evento', form_evento(['modalidade' => 'teleporte']), $u);
    confere(isset($e['modalidade']), 'modalidade inválida');
});

teste('evento: término antes do início, duração longa e data passada são recusados', function () {
    $u = criar_usuario();
    [, $e] = validar_comunidade('evento', form_evento(['fim_hora' => '18:00']), $u);
    confere(isset($e['fim_data']), 'término antes do início');
    [, $e] = validar_comunidade('evento', form_evento(['fim_data' => date('Y-m-d', strtotime('+90 days'))]), $u);
    confere(isset($e['fim_data']), 'mais de 60 dias');
    [, $e] = validar_comunidade('evento', form_evento(['inicio_data' => date('Y-m-d', strtotime('-3 days'))]), $u);
    confere(isset($e['inicio_data']), 'data passada');
    [, $e] = validar_comunidade('evento', form_evento(['inicio_data' => '']), $u);
    confere(isset($e['inicio_data']), 'sem data');
    [$d, $e] = validar_comunidade('evento', form_evento(['fim_data' => '', 'fim_hora' => '']), $u);
    igual([], $e, 'sem término é válido');
    igual(null, $d['fim_em']);
});

teste('evento: editar um evento já passado sem mudar a data é permitido', function () {
    $u = criar_usuario();
    $r = comunidade_salvar($u, 'evento', null, dados_evento(['inicio_em' => '2020-03-10 19:00:00']), true);
    $item = comunidade_item('evento', $r['id']);
    [, $e] = validar_comunidade('evento', form_evento(['inicio_data' => '2020-03-10', 'inicio_hora' => '19:00', 'fim_hora' => '']), $u, $item);
    confere(!isset($e['inicio_data']), 'data mantida não é recusada');
});

teste('evento: links perigosos e ligações não autorizadas são recusados', function () {
    $u = criar_usuario();
    $mod = criar_usuario('admin');
    [, $e] = validar_comunidade('evento', form_evento(['link_inscricao' => 'javascript:alert(1)']), $u);
    confere(isset($e['link_inscricao']), 'javascript:');
    $ini = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $ini['revisao_id']);
    [, $e] = validar_comunidade('evento', form_evento(['iniciativa_id' => $ini['id']]), $u);
    confere(isset($e['iniciativa_id']), 'iniciativa de outra pessoa');
    $org = comunidade_salvar(criar_usuario(), 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    [, $e] = validar_comunidade('evento', form_evento(['organizacao_id' => $org['id']]), $u);
    confere(isset($e['organizacao_id']), 'organização que não representa');
    $minha = comunidade_salvar($u, 'iniciativa', null, dados_iniciativa(), true);
    [, $e] = validar_comunidade('evento', form_evento(['iniciativa_id' => $minha['id']]), $u);
    confere(!isset($e['iniciativa_id']), 'iniciativa própria pode');
});

/* ========== Pelo navegador ========== */

teste('http: envio de evento pelo formulário fica pendente com o horário convertido', function () {
    $nav = logar(criar_usuario());
    $data = date('Y-m-d', strtotime('+10 days'));
    $r = http($nav, 'POST', '/conta/eventos/nova', form_evento(['inicio_data' => $data, 'inicio_hora' => '19:00', 'fim_hora' => '', 'fuso' => 'America/Manaus']) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    confere(str_contains((string)$r['local'], 'conta/publicacoes'), 'vai para Minhas publicações: ' . $r['local']);
    $ev = one('SELECT * FROM eventos ORDER BY id DESC LIMIT 1');
    igual('pendente', $ev['status']);
    igual("$data 20:00:00", $ev['inicio_em'], '19:00 em Manaus = 20:00 em Brasília');
    igual(404, http(navegador(), 'GET', '/comunidade/eventos/' . $ev['id'])['status'], 'pendente não aparece');
    confere(str_contains(http($nav, 'GET', '/conta/publicacoes?ver=evento')['corpo'], 'Roda de Conversa sobre Moradia'), 'em Minhas publicações');
});

teste('http: próximos e encerrados ficam em abas separadas', function () {
    $u = criar_usuario();
    $mod = criar_usuario('admin');
    evento_publicado($u, $mod, ['nome' => 'Festa Junina da Associação', 'inicio_em' => date('Y-m-d 18:00:00', strtotime('+5 days'))]);
    evento_publicado($u, $mod, ['nome' => 'Plenária do Ano Passado', 'inicio_em' => '2025-03-10 19:00:00']);

    $proximos = http(navegador(), 'GET', '/comunidade/eventos')['corpo'];
    confere(str_contains($proximos, 'Festa Junina da Associação') && !str_contains($proximos, 'Plenária do Ano Passado'), 'próximos');
    $encerrados = http(navegador(), 'GET', '/comunidade/eventos?ver=encerrados')['corpo'];
    confere(str_contains($encerrados, 'Plenária do Ano Passado') && !str_contains($encerrados, 'Festa Junina'), 'encerrados');
    confere(str_contains($encerrados, 'Encerrado'), 'identificado como encerrado');

    $id = (int)val("SELECT id FROM eventos WHERE nome = 'Plenária do Ano Passado'");
    $pag = http(navegador(), 'GET', "/comunidade/eventos/$id");
    igual(200, $pag['status'], 'evento encerrado continua consultável');
    confere(str_contains($pag['corpo'], 'Este evento já aconteceu'), 'aviso de histórico');
    $home = http(navegador(), 'GET', '/comunidade')['corpo'];
    confere(str_contains($home, 'Festa Junina') && !str_contains($home, 'Plenária do Ano Passado'), 'início mostra só os próximos');
});

teste('http: filtros de eventos por modalidade, período e região', function () {
    $u = criar_usuario();
    $mod = criar_usuario('admin');
    $sp = one("SELECT c.id AS cidade_id, c.estado_id FROM cidades c JOIN estados e ON e.id = c.estado_id WHERE e.uf = 'SP' LIMIT 1");
    $rj = one("SELECT c.id AS cidade_id, c.estado_id FROM cidades c JOIN estados e ON e.id = c.estado_id WHERE e.uf = 'RJ' LIMIT 1");
    evento_publicado($u, $mod, ['nome' => 'Ato em Sao Paulo Amanha', 'inicio_em' => date('Y-m-d 10:00:00', strtotime('+1 day'))] + $sp);
    evento_publicado($u, $mod, ['nome' => 'Oficina no Rio Daqui a Vinte Dias', 'inicio_em' => date('Y-m-d 10:00:00', strtotime('+20 days'))] + $rj);
    evento_publicado($u, $mod, ['nome' => 'Live Nacional Online', 'modalidade' => 'online', 'estado_id' => null, 'cidade_id' => null, 'local_publico' => null,
        'inicio_em' => date('Y-m-d 20:00:00', strtotime('+3 days'))]);

    $ver = fn(string $qs) => http(navegador(), 'GET', '/comunidade/eventos' . $qs)['corpo'];
    $c = $ver('?modalidade=online');
    confere(str_contains($c, 'Live Nacional Online') && !str_contains($c, 'Ato em Sao Paulo'), 'modalidade');
    $c = $ver('?periodo=semana');
    confere(str_contains($c, 'Ato em Sao Paulo') && str_contains($c, 'Live Nacional') && !str_contains($c, 'Oficina no Rio'), 'próximos 7 dias');
    $c = $ver('?estado=' . $sp['estado_id']);
    confere(str_contains($c, 'Ato em Sao Paulo') && str_contains($c, 'Live Nacional') && !str_contains($c, 'Oficina no Rio'), 'estado inclui online');
    $c = $ver('?q=Oficina');
    confere(str_contains($c, 'Oficina no Rio') && !str_contains($c, 'Ato em Sao Paulo'), 'busca');
});

teste('http: evento mostra organização e iniciativa, e elas mostram o evento', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(['nome' => 'Sindicato de Teste']), true);
    comunidade_aprovar($mod, $org['revisao_id'], ['representacao' => true]);
    $ini = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Biblioteca de Teste', 'organizacao_id' => $org['id']]), true);
    comunidade_aprovar($mod, $ini['revisao_id']);

    $nav = logar($autor);
    $r = http($nav, 'POST', '/conta/eventos/nova', form_evento(['nome' => 'Sarau da Biblioteca', 'organizacao_id' => $org['id'], 'iniciativa_id' => $ini['id']]) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    $id = (int)val('SELECT MAX(id) FROM eventos');
    comunidade_aprovar($mod, revisao_pendente('evento', $id));

    $pag = http(navegador(), 'GET', "/comunidade/eventos/$id")['corpo'];
    confere(str_contains($pag, 'Sindicato de Teste') && str_contains($pag, 'Biblioteca de Teste'), 'evento mostra as ligações');
    confere(str_contains($pag, 'Centro Cultural da Praça'), 'local público');
    confere(str_contains($pag, 'href="https://exemplo.org/inscricao" target="_blank" rel="noopener nofollow ugc"'), 'link externo seguro');
    confere(str_contains(http(navegador(), 'GET', '/comunidade/organizacoes/' . $org['id'])['corpo'], 'Sarau da Biblioteca'), 'organização mostra o evento');
    confere(str_contains(http(navegador(), 'GET', '/comunidade/iniciativas/' . $ini['id'])['corpo'], 'Sarau da Biblioteca'), 'iniciativa mostra o evento');
});

teste('http: formulário de evento recusa entradas inválidas', function () {
    $nav = logar(criar_usuario());
    foreach ([['inicio_data' => '2026-02-30'], ['modalidade' => 'online', 'link_inscricao' => ''], ['fim_hora' => '08:00'], ['link_inscricao' => 'javascript:alert(1)']] as $i => $caso) {
        $r = http($nav, 'POST', '/conta/eventos/nova', form_evento($caso) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
        confere(str_contains((string)$r['local'], 'conta/eventos/nova'), "caso $i volta para o formulário");
    }
    igual(0, (int)val('SELECT COUNT(*) FROM eventos'), 'nada gravado');
});
