<?php
/**
 * Engajamento: salvos, lembretes, calendário, WhatsApp, recomendações, preferências do sino,
 * agenda, números da administração e voluntariado.
 * Roda com: php bin/testes.php engajamento
 */

/** Item da Comunidade publicado por um autor (aprovado pela administração). */
function eng_publicar(string $tipo, array $autor, array $dados = []): int
{
    $mod = criar_usuario('admin');
    $fn = 'dados_' . $tipo;
    $r = comunidade_salvar($autor, $tipo, null, $fn($dados), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    q('DELETE FROM avisos WHERE usuario_id = ?', [$autor['id']]); // o aviso de aprovação não interessa aqui
    return (int)$r['id'];
}

/** Dados válidos de chamada. */
function eng_chamada(array $extra = []): array
{
    [$d, $e] = chamada_validar($extra + [
        'tipo' => 'mutirao', 'titulo' => 'Mutirão de plantio', 'modalidade' => 'presencial',
        'descricao' => 'Vamos plantar mudas na horta da praça. Traga luvas e água.',
        'cidade_id' => local_teste()['cidade_id'], 'data' => date('Y-m-d', strtotime('+5 days')), 'hora' => '09:00',
    ]);
    if ($e) throw new FalhaTeste('chamada inválida no teste: ' . json_encode($e, JSON_UNESCAPED_UNICODE));
    return $d;
}

function eng_tipos_avisos(array $u): array
{
    return array_column(all('SELECT tipo FROM avisos WHERE usuario_id = ? ORDER BY id', [$u['id']]), 'tipo');
}

/* ========== Salvos ========== */

teste('engajamento: salvar e tirar, lista esconde o que saiu do ar', function () {
    $u = criar_usuario();
    $outro = criar_usuario();
    $ev = eng_publicar('evento', criar_usuario());
    $ini = eng_publicar('iniciativa', criar_usuario());

    confere(favorito_alternar($u, 'perfil', (int)$outro['id']), 'salvou o perfil');
    confere(favorito_alternar($u, 'evento', $ev), 'salvou o evento');
    confere(favorito_alternar($u, 'iniciativa', $ini), 'salvou a iniciativa');
    confere(favorito_salvo($u, 'evento', $ev));
    confere(!favorito_alternar($u, 'perfil', (int)$outro['id']), 'segundo clique tira');
    favorito_alternar($u, 'perfil', (int)$outro['id']);
    lanca(InvalidArgumentException::class, fn() => favorito_alternar($u, 'vaga', 1));

    $r = favoritos_da_pessoa($u);
    igual(['perfil', 'evento', 'iniciativa'], array_keys($r['grupos']));
    igual(0, $r['fora']);

    comunidade_arquivar(criar_usuario('admin'), 'iniciativa', $ini, 'Encerrada');
    q("UPDATE usuarios SET status = 'bloqueado' WHERE id = ?", [$outro['id']]);
    $r = favoritos_da_pessoa($u);
    igual(['evento'], array_keys($r['grupos']));
    igual(2, $r['fora'], 'arquivado e bloqueado contam como fora do ar');
    igual(null, favorito_alvo($u, 'iniciativa', $ini), 'não dá para salvar o que está fora do ar');
});

teste('engajamento http: salvar volta para o item, sem login vai para entrar, item invisível dá 404', function () {
    $u = criar_usuario();
    $ev = eng_publicar('evento', criar_usuario());
    $nav = logar($u);
    $r = http($nav, 'POST', '/salvos', ['_csrf' => csrf($nav), 'tipo' => 'evento', 'id' => $ev]);
    igual(303, $r['status']);
    igual('/comunidade/eventos/' . $ev, $r['local']);
    confere(favorito_salvo($u, 'evento', $ev));
    confere(str_contains(http($nav, 'GET', '/comunidade/eventos/' . $ev)['corpo'], 'aria-pressed="true"'), 'botão aparece como salvo');
    confere(str_contains(http($nav, 'GET', '/conta/salvos')['corpo'], 'Roda de Conversa'), 'aparece na lista de salvos');

    igual(404, http($nav, 'POST', '/salvos', ['_csrf' => csrf($nav), 'tipo' => 'evento', 'id' => 999999])['status']);
    igual(404, http($nav, 'POST', '/salvos', ['_csrf' => csrf($nav), 'tipo' => 'usuarios', 'id' => $ev])['status']);
    igual(303, http(navegador(), 'GET', '/conta/salvos')['status'], 'visitante vai para o login');
});

/* ========== Lembretes ========== */

teste('engajamento: evento salvo gera um lembrete só, e a preferência desliga', function () {
    $u = criar_usuario();
    $ev = eng_publicar('evento', criar_usuario(), ['nome' => 'Plenária do Bairro', 'inicio_em' => date('Y-m-d H:i:s', time() + 3 * 3600)]);
    $longe = eng_publicar('evento', criar_usuario(), ['inicio_em' => date('Y-m-d H:i:s', strtotime('+3 days'))]);
    favorito_alternar($u, 'evento', $ev);
    favorito_alternar($u, 'evento', $longe);

    avisos_resumo(null, true);
    igual(1, avisos_resumo($u)['pessoais']);
    avisos_resumo(null, true);
    avisos_resumo($u);
    igual(['lembrete'], eng_tipos_avisos($u), 'não repete');
    confere(str_contains((string)val('SELECT texto FROM avisos WHERE usuario_id = ?', [$u['id']]), 'Plenária do Bairro'), 'nome do evento no texto');

    $v = criar_usuario();
    favorito_alternar($v, 'evento', $ev);
    avisos_salvar_preferencias($v, []);
    avisos_resumo(null, true);
    avisos_resumo($v);
    igual([], eng_tipos_avisos($v), 'lembretes desligados');
});

teste('engajamento: lembrete_quando fala hoje, amanhã ou a data', function () {
    igual('hoje às 19:00', lembrete_quando(date('Y-m-d'), '19:00'));
    igual('amanhã às 08:30', lembrete_quando(date('Y-m-d', strtotime('+1 day')), '08:30'));
    igual('em 01/02 às 10:00', lembrete_quando('2031-02-01', '10:00'));
});

/* ========== Calendário e WhatsApp ========== */

teste('engajamento: arquivo .ics escapa o texto e dobra linhas longas', function () {
    igual('a\\, b\\; c\\\\ d\\ne', ics_texto("a, b; c\\ d\ne"));
    $ics = ics_montar(['uid' => 'evento-1', 'inicio' => '2031-03-10 19:00:00', 'fim' => null, 'titulo' => 'Ato, já',
        'descricao' => str_repeat('Descrição com acentuação ', 20), 'local' => 'Praça', 'url' => 'https://exemplo.org/x']);
    confere(str_contains($ics, "SUMMARY:Ato\\, já\r\n"), 'título escapado');
    confere(str_contains($ics, 'DTSTART:20310310T220000Z'), 'horário de Brasília convertido para UTC');
    confere(str_contains($ics, 'DTEND:20310311T000000Z'), 'sem término, dura 2 horas');
    foreach (explode("\r\n", $ics) as $linha) confere(strlen($linha) <= 75, 'linha com mais de 75 bytes: ' . $linha);
    confere(mb_check_encoding(str_replace("\r\n ", '', $ics), 'UTF-8'), 'dobra não corta acento no meio');
});

teste('engajamento http: .ics do evento publicado, 404 do rascunho', function () {
    $autor = criar_usuario();
    $ev = eng_publicar('evento', $autor, ['nome' => 'Feira, Arte & Cultura']);
    $r = http(navegador(), 'GET', '/comunidade/eventos/' . $ev . '/agenda.ics');
    igual(200, $r['status']);
    confere(str_contains($r['cabecalho'], 'text/calendar'), 'tipo calendário');
    confere(str_contains($r['corpo'], 'SUMMARY:Feira\\, Arte & Cultura'), 'nome no arquivo');
    $rasc = comunidade_salvar($autor, 'evento', null, dados_evento(), false);
    igual(404, http(navegador(), 'GET', '/comunidade/eventos/' . $rasc['id'] . '/agenda.ics')['status']);
});

teste('engajamento: link do WhatsApp codifica texto e endereço', function () {
    igual('https://wa.me/?text=Indico%20Ana%20%26%20Cia%3A%20https%3A%2F%2Fx.org%2Fp%2F1', link_whatsapp_compartilhar('Indico Ana & Cia:', 'https://x.org/p/1'));
    $nav = logar(criar_usuario());
    $p = criar_usuario();
    confere(str_contains(http($nav, 'GET', '/p/' . $p['id'])['corpo'], 'https://wa.me/?text='), 'botão no perfil');
});

/* ========== Recomendações ========== */

teste('engajamento: recomendação passa pela moderação e avisa as duas pessoas', function () {
    $autor = criar_usuario();
    $dona = carregar_perfil((int)criar_usuario()['id']);
    $mod = criar_usuario('admin');

    lanca(DomainException::class, fn() => recomendacao_salvar($autor, $dona, 'curto'), 'mínimo de 20 caracteres');
    lanca(DomainException::class, fn() => recomendacao_salvar($autor, $dona, 'Muito bom, veja em https://golpe.example agora'), 'sem links');
    lanca(DomainException::class, fn() => recomendacao_salvar($dona, $dona, 'Eu mesma recomendo meu trabalho muito.'), 'não recomenda a si');
    lanca(DomainException::class, fn() => recomendacao_salvar($mod, $dona, 'A administração não recomenda ninguém aqui.'), 'admin não recomenda');

    recomendacao_salvar($autor, $dona, 'Fez a instalação elétrica com cuidado e no prazo.');
    igual([], recomendacoes_publicadas((int)$dona['id']), 'pendente não aparece');
    igual(1, recomendacoes_pendencias());
    $id = (int)val('SELECT id FROM recomendacoes');
    lanca(DomainException::class, fn() => recomendacao_decidir($mod, $id, 'rejeitar', ''), 'recusa pede motivo');
    recomendacao_decidir($mod, $id, 'aprovar');
    igual(1, count(recomendacoes_publicadas((int)$dona['id'])));
    igual(['recomendacao_decidida'], eng_tipos_avisos($autor));
    igual(['recomendacao_recebida'], eng_tipos_avisos($dona));

    recomendacao_salvar($autor, $dona, 'Atualizando: voltou para ajustar sem cobrar nada.');
    igual([], recomendacoes_publicadas((int)$dona['id']), 'editada volta para análise');
    recomendacao_decidir($mod, $id, 'aprovar');

    recomendacao_denunciar($dona, $id, 'Essa pessoa nunca contratou meu serviço.');
    lanca(DomainException::class, fn() => recomendacao_denunciar($dona, $id, 'De novo a mesma denúncia.'), 'uma denúncia por vez');
    igual(1, count(recomendacoes_fila()));
    igual(1, count(recomendacoes_publicadas((int)$dona['id'])), 'denunciada continua no ar até a decisão');
    recomendacao_decidir($mod, $id, 'remover', 'Sem relação de serviço');
    igual([], recomendacoes_publicadas((int)$dona['id']));
    lanca(DomainException::class, fn() => recomendacao_salvar($autor, $dona, 'Tentando publicar outra vez o mesmo texto.'), 'removida não volta');
});

teste('engajamento: recomendação nova respeita o canal desligado, mas a decisão sempre avisa', function () {
    $autor = criar_usuario();
    $dona = carregar_perfil((int)criar_usuario()['id']);
    avisos_salvar_preferencias($dona, ['central', 'lembretes']);
    avisos_salvar_preferencias($autor, []);
    recomendacao_salvar($autor, $dona, 'Atendimento atencioso e preço justo.');
    recomendacao_decidir(criar_usuario('admin'), (int)val('SELECT id FROM recomendacoes'), 'aprovar');
    igual([], eng_tipos_avisos($dona), 'canal de recomendações desligado');
    igual(['recomendacao_decidida'], eng_tipos_avisos($autor), 'decisão sobre o que a pessoa enviou não desliga');
});

teste('engajamento http: recomendar pelo perfil, texto escapado, desligar esconde', function () {
    $autor = criar_usuario();
    $dona = criar_usuario();
    $nav = logar($autor);
    $r = http($nav, 'POST', '/p/' . $dona['id'] . '/recomendar', ['_csrf' => csrf($nav), 'texto' => 'Ótimo trabalho <script>alert(1)</script> recomendo.']);
    igual(303, $r['status']);
    recomendacao_decidir(criar_usuario('admin'), (int)val('SELECT id FROM recomendacoes'), 'aprovar');
    $c = http($nav, 'GET', '/p/' . $dona['id'])['corpo'];
    confere(str_contains($c, '&lt;script&gt;alert(1)'), 'texto escapado');
    confere(!str_contains($c, '<script>alert(1)'), 'sem script cru');
    confere(str_contains($c, 'Editar minha recomendação'), 'autor pode editar');

    cfg_salvar(['recomendacoes_ativas' => '0']);
    confere(!str_contains(http($nav, 'GET', '/p/' . $dona['id'])['corpo'], 'id="recomendacoes"'), 'desligado, some do perfil');
    igual(404, http($nav, 'GET', '/p/' . $dona['id'] . '/recomendar')['status']);
});

/* ========== Preferências do sino ========== */

teste('engajamento http: preferências desligam notícias da Central no sino', function () {
    $u = criar_usuario();
    q("INSERT INTO cp_noticias (fonte_id, url, url_hash, titulo, titulo_hash, status, publicado_em)
        VALUES ((SELECT MIN(id) FROM cp_fontes), 'https://agenciabrasil.ebc.com.br/x/pref', ?, 'Notícia de hoje', ?, 'publicada', NOW())",
        [hash('sha256', 'pref'), hash('sha256', 'pref-t')]);
    avisos_resumo(null, true);
    igual(1, avisos_resumo($u)['central']);
    $nav = logar($u);
    confere(str_contains(http($nav, 'GET', '/avisos/preferencias')['corpo'], 'Novidades da Central Política'));
    igual(303, http($nav, 'POST', '/avisos/preferencias', ['_csrf' => csrf($nav), 'canais' => ['lembretes']])['status']);
    avisos_desligados((int)$u['id'], true);
    avisos_resumo(null, true);
    igual(0, avisos_resumo($u)['central']);
    confere(!str_contains(http($nav, 'GET', '/')['corpo'], 'topo-sino-selo'), 'sino sem número');
    confere(!str_contains(http($nav, 'GET', '/avisos/preferencias')['corpo'], 'Tarefas da equipe'), 'membro comum não vê o canal da equipe');
});

/* ========== Agenda ========== */

teste('engajamento http: agenda do mês mostra os eventos do mês e respeita os filtros', function () {
    $autor = criar_usuario();
    $mesQueVem = strtotime('first day of next month 19:00');
    eng_publicar('evento', $autor, ['nome' => 'Assembleia do Mês', 'inicio_em' => date('Y-m-d H:i:s', $mesQueVem + 9 * 86400)]);
    eng_publicar('evento', $autor, ['nome' => 'Evento de Outro Mês', 'inicio_em' => date('Y-m-d H:i:s', strtotime('+2 months', $mesQueVem))]);
    $mes = date('Y-m', $mesQueVem);

    $c = http(navegador(), 'GET', '/comunidade/agenda?mes=' . $mes)['corpo'];
    confere(str_contains($c, 'Assembleia do Mês'), 'evento do mês aparece');
    confere(!str_contains($c, 'Evento de Outro Mês'), 'evento de outro mês não aparece');
    confere(str_contains($c, 'href="#dia-' . date('Y-m-d', $mesQueVem + 9 * 86400) . '"'), 'dia marcado no calendário');

    $outraCat = (int)val('SELECT id FROM comunidade_categorias WHERE id <> ? ORDER BY id LIMIT 1', [categoria_teste()]);
    confere(!str_contains(http(navegador(), 'GET', "/comunidade/agenda?mes=$mes&categoria=$outraCat")['corpo'], 'Assembleia do Mês'), 'filtro de tema');
    igual(200, http(navegador(), 'GET', '/comunidade/agenda?mes=abc')['status'], 'mês inválido cai no mês atual');
});

/* ========== Números e visitas ========== */

teste('engajamento http: visitas contam uma vez por sessão e não contam a dona; números só para admin', function () {
    $dona = criar_usuario();
    $a = logar(criar_usuario());
    http($a, 'GET', '/p/' . $dona['id']);
    http($a, 'GET', '/p/' . $dona['id']);
    http(logar(criar_usuario()), 'GET', '/p/' . $dona['id']);
    $nd = logar($dona);
    $c = http($nd, 'GET', '/p/' . $dona['id'])['corpo'];
    igual(2, perfil_visitas_30d((int)$dona['id']));
    confere(str_contains($c, '2 visitas nos últimos 30 dias'), 'dona vê o número');

    confere(http($a, 'GET', '/admin/numeros')['status'] !== 200, 'membro não entra');
    $adm = logar(criar_usuario('admin'));
    $r = http($adm, 'GET', '/admin/numeros');
    igual(200, $r['status']);
    confere(str_contains($r['corpo'], 'Cadastros por semana'));
    confere(str_contains($r['corpo'], '<title>Números da rede | Esquerda Indica</title>'), 'título da página não é trocado pelas seções');
    confere(str_contains($r['corpo'], 'Pessoa ' . substr($dona['email'], 6, strpos($dona['email'], '@') - 6)), 'perfil mais visto aparece');
});

/* ========== Voluntariado ========== */

teste('engajamento: chamada só de quem mantém, passa pela análise e fecha quando enche', function () {
    $dona = criar_usuario();
    $ini = eng_publicar('iniciativa', $dona);
    $mod = criar_usuario('admin');
    $estranho = criar_usuario();

    lanca(DomainException::class, fn() => chamada_salvar($estranho, null, ['iniciativa', $ini], eng_chamada()), 'quem não mantém não abre');
    $id = chamada_salvar($dona, null, ['iniciativa', $ini], eng_chamada(['vagas' => '2']));
    $c = chamada_carregar($id);
    confere(!chamada_visivel($c), 'em análise não aparece');
    lanca(DomainException::class, fn() => chamada_inscrever($estranho, $id), 'não se inscreve em chamada em análise');

    chamada_decidir($mod, $id, 'aprovar');
    igual(['chamada_decidida'], eng_tipos_avisos($dona));
    confere(chamada_visivel(chamada_carregar($id)));
    igual([$ini], array_map(fn($c) => (int)$c['iniciativa_id'], chamadas_do_item('iniciativa', $ini)));

    $a = criar_usuario();
    $b = criar_usuario();
    chamada_inscrever($a, $id, 'Levo pá e regador.');
    chamada_inscrever($a, $id);
    chamada_inscrever($estranho, $id);
    lanca(DomainException::class, fn() => chamada_inscrever($b, $id), 'vagas preenchidas');
    igual(2, count(chamada_inscricoes($id)));
    igual(['chamada_decidida', 'chamada_inscricao', 'chamada_inscricao'], eng_tipos_avisos($dona));
    confere(chamada_cancelar_inscricao($estranho, $id));
    chamada_inscrever($b, $id);

    chamada_encerrar($dona, $id);
    confere(!chamada_visivel(chamada_carregar($id)));
    igual(['chamada_encerrada'], eng_tipos_avisos($a));
    lanca(DomainException::class, fn() => chamada_encerrar($estranho, $id));
});

teste('engajamento: validação de chamada', function () {
    [, $e] = chamada_validar(['tipo' => 'mutirao', 'titulo' => 'Oi', 'descricao' => 'curta', 'modalidade' => 'presencial', 'data' => date('Y-m-d', strtotime('-1 day')), 'hora' => '10:00']);
    igual(['titulo', 'descricao', 'cidade_id', 'data'], array_keys($e));
    [$d, $e] = chamada_validar(['tipo' => 'voluntariado', 'titulo' => 'Aulas de reforço', 'descricao' => 'Precisamos de pessoas para dar reforço escolar aos sábados.', 'modalidade' => 'online', 'vagas' => '0']);
    igual(['vagas'], array_keys($e));
    igual(null, $d['quando_em'], 'voluntariado pode não ter data');
    [, $e] = chamada_validar(['tipo' => 'mutirao', 'titulo' => 'Mutirão de limpeza', 'descricao' => 'Limpeza do córrego com a vizinhança, traga luvas.', 'modalidade' => 'online',
        'data' => date('Y-m-d', strtotime('+5 days')), 'hora' => '09:00', 'inscricoes_ate' => date('Y-m-d', strtotime('+10 days'))]);
    igual(['inscricoes_ate'], array_keys($e), 'inscrições fecham até o dia do mutirão');
});

teste('engajamento: mutirão com inscrição gera lembrete na véspera', function () {
    $dona = criar_usuario();
    $org = eng_publicar('organizacao', $dona);
    $id = chamada_salvar($dona, null, ['organizacao', $org], eng_chamada());
    chamada_decidir(criar_usuario('admin'), $id, 'aprovar');
    $u = criar_usuario();
    chamada_inscrever($u, $id);
    q('UPDATE chamadas SET quando_em = NOW() + INTERVAL 5 HOUR WHERE id = ?', [$id]);
    avisos_resumo(null, true);
    avisos_resumo($u);
    avisos_resumo(null, true);
    avisos_resumo($u);
    igual(['lembrete'], eng_tipos_avisos($u));
});

teste('engajamento http: inscrição pela página, contatos só para quem organiza', function () {
    $dona = criar_usuario();
    $ini = eng_publicar('iniciativa', $dona);
    $id = chamada_salvar($dona, null, ['iniciativa', $ini], eng_chamada(['titulo' => 'Mutirão da Escola']));
    igual(404, http(navegador(), 'GET', '/voluntariado/' . $id)['status'], 'em análise não abre para o público');
    chamada_decidir(criar_usuario('admin'), $id, 'aprovar');

    confere(str_contains(http(navegador(), 'GET', '/voluntariado')['corpo'], 'Mutirão da Escola'), 'lista pública');
    $u = criar_usuario();
    q("UPDATE usuarios SET whatsapp = '32988887777' WHERE id = ?", [$u['id']]);
    $nav = logar($u);
    $r = http($nav, 'POST', '/voluntariado/' . $id, ['_csrf' => csrf($nav), 'acao' => 'inscrever', 'mensagem' => 'Tenho a manhã livre']);
    igual(303, $r['status']);
    confere(chamada_inscrito($u, $id));
    $c = http($nav, 'GET', '/voluntariado/' . $id)['corpo'];
    confere(str_contains($c, 'Sua inscrição está feita'));
    confere(!str_contains($c, '(32) 98888-7777'), 'quem se inscreve não vê a lista de contatos');

    $nd = logar($dona);
    $c = http($nd, 'GET', '/voluntariado/' . $id)['corpo'];
    confere(str_contains($c, '1 inscrição'), 'quem organiza vê as inscrições');
    confere(str_contains($c, 'Tenho a manhã livre'));
    confere(str_contains($c, 'wa.me/5532988887777'), 'WhatsApp de quem se inscreveu');
    igual(200, http($nd, 'GET', '/voluntariado/' . $id . '/agenda.ics')['status']);

    cfg_salvar(['voluntariado_ativo' => '0']);
    igual(404, http(navegador(), 'GET', '/voluntariado')['status'], 'desligado some');
});

/* ========== Retenção ========== */

teste('engajamento: limpeza apaga visitas antigas e salvos de itens apagados', function () {
    $u = criar_usuario();
    $p = criar_usuario();
    q("INSERT INTO perfil_visitas (perfil_id, dia, total) VALUES (?, CURDATE() - INTERVAL 500 DAY, 3), (?, CURDATE(), 1)", [$p['id'], $p['id']]);
    favorito_alternar($u, 'perfil', (int)$p['id']);
    q("INSERT INTO favoritos (usuario_id, tipo, alvo_id) VALUES (?, 'evento', 987654)", [$u['id']]);
    $r = limpeza_retencao();
    igual(2, $r['engajamento']);
    igual(1, (int)val('SELECT COUNT(*) FROM perfil_visitas'));
    igual(1, (int)val('SELECT COUNT(*) FROM favoritos'));

    q('DELETE FROM usuarios WHERE id = ?', [$u['id']]);
    igual(0, (int)val('SELECT COUNT(*) FROM favoritos'), 'salvos saem com a conta');
});
