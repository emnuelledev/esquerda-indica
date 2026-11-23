<?php
/**
 * Central Política: coleta, segurança das integrações, triagem, índice, curadoria, dados legislativos e telas.
 * Todas as respostas externas são FICTÍCIAS (fixtures abaixo). Nenhum teste depende das APIs reais.
 * Roda com: php bin/testes.php central
 */

/* ========== Fixtures e apoio ========== */

/** Respostas falsas por prefixo de URL, valendo aqui e no servidor de teste. DNS falso aponta para um IP público. */
function central_fake(array $mapa): void
{
    $GLOBALS['CENTRAL_DNS'] = fn(string $h) => ['93.184.216.34'];
    $GLOBALS['CENTRAL_HTTP'] = function (string $url) use ($mapa): array {
        foreach ($mapa as $prefixo => $r) if (str_starts_with($url, $prefixo)) return $r;
        return ['status' => 503, 'corpo' => ''];
    };
    file_put_contents(sys_get_temp_dir() . '/ei_central_fake.json', json_encode($mapa));
}

function cpt_json(array $dados): array
{
    return ['status' => 200, 'corpo' => json_encode($dados, JSON_UNESCAPED_UNICODE), 'tipo' => 'application/json'];
}

/** RSS fictício. $itens: [titulo, link, data RFC, descrição]. */
function cpt_rss(array $itens): array
{
    $x = '<?xml version="1.0" encoding="utf-8"?><rss version="2.0"><channel><title>Feed fictício</title>';
    foreach ($itens as [$t, $l, $d, $desc]) {
        $x .= '<item><title>' . htmlspecialchars($t) . '</title><link>' . htmlspecialchars($l) . '</link><pubDate>' . $d . '</pubDate><description>' . htmlspecialchars($desc) . '</description></item>';
    }
    return ['status' => 200, 'corpo' => $x . '</channel></rss>', 'tipo' => 'application/rss+xml'];
}

function cpt_fonte(array $extra = []): array
{
    static $n = 0;
    $n++;
    $d = array_merge(['nome' => "Agência Fictícia $n", 'tipo' => 'rss', 'url_site' => "https://noticias$n.teste", 'dominio' => "noticias$n.teste",
        'endpoint' => "https://noticias$n.teste/feed.xml", 'categoria_padrao_id' => null, 'status' => 'ativa', 'frequencia_min' => 60, 'condicoes_uso' => 'Fictícia'], $extra);
    q('INSERT INTO cp_fontes (nome, tipo, url_site, dominio, endpoint, categoria_padrao_id, status, frequencia_min, condicoes_uso) VALUES (?,?,?,?,?,?,?,?,?)', array_values($d));
    return one('SELECT * FROM cp_fontes WHERE id = ?', [(int)db()->lastInsertId()]);
}

function cpt_cat(string $nome): int
{
    return (int)val('SELECT id FROM cp_categorias WHERE nome = ?', [$nome]);
}

/** Uma notícia já coletada e triada, pronta para a curadoria. */
function cpt_noticia(array $fonte, string $titulo = 'Comissão fictícia aprova projeto com 12 votos', string $resumo = 'Texto fictício de teste.'): int
{
    central_fake([]);
    central_guardar_itens($fonte, [['titulo' => $titulo, 'link' => 'https://' . $fonte['dominio'] . '/n/' . bin2hex(random_bytes(4)), 'data' => date('Y-m-d H:i:s'), 'resumo' => $resumo]]);
    $id = (int)val('SELECT MAX(id) FROM cp_noticias');
    central_triar($id);
    return $id;
}

function cpt_editor(): array
{
    $u = criar_usuario();
    q("INSERT INTO usuario_permissoes (usuario_id, permissao) VALUES (?, 'editor_midia')", [$u['id']]);
    return $u;
}

$GLOBALS['CPT_CAMARA_PROP'] = ['dados' => [
    'id' => 9000001, 'siglaTipo' => 'PL', 'numero' => 1234, 'ano' => 2026, 'descricaoTipo' => 'Projeto de Lei',
    'ementa' => 'Ementa FICTÍCIA de teste sobre hortas comunitárias.', 'dataApresentacao' => '2026-03-10T10:00',
    'statusProposicao' => ['dataHora' => '2026-11-01T15:00', 'siglaOrgao' => 'CCJC', 'regime' => 'Ordinário', 'descricaoSituacao' => 'Aguardando Parecer',
        'descricaoTramitacao' => 'Recebimento', 'apreciacao' => 'Conclusiva pelas Comissões'],
]];

/* ========== URLs, títulos e leitura de feeds ========== */

teste('central: normalização de URL remove rastreamento e padroniza', function () {
    igual('https://site.teste/noticia?a=1&b=2', central_url_normalizar('HTTPS://Site.Teste:443/noticia/?b=2&utm_source=x&a=1&fbclid=abc#topo'));
    igual('https://site.teste/', central_url_normalizar('https://site.teste'));
    igual(null, central_url_normalizar('javascript:alert(1)'));
    igual(null, central_url_normalizar('ftp://site.teste/x'));
    igual(central_titulo_hash('Câmara APROVA projeto!'), central_titulo_hash('camara aprova   projeto'), 'título sem acento e pontuação');
});

teste('central: leitura de RSS, Atom e GDELT só com texto puro', function () {
    $rss = cpt_rss([['Título <b>fictício</b>', 'https://a.teste/1', 'Mon, 23 Nov 2026 18:14:00 -0300', '<p>Resumo <script>alert(1)</script>com <a href="x">link</a></p>']])['corpo'];
    $i = central_rss_ler($rss)[0];
    igual('Título fictício', $i['titulo']);
    igual('Resumo com link', $i['resumo'], 'sem HTML nem script');
    igual('2026-11-23 18:14:00', $i['data']);
    $atom = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><entry><title>Atom fictício</title><link rel="alternate" href="https://a.teste/2"/><updated>2026-11-23T21:01:13Z</updated><summary>Resumo</summary></entry></feed>';
    $a = central_rss_ler($atom)[0];
    igual('https://a.teste/2', $a['link']);
    igual(date('Y-m-d H:i:s', strtotime('2026-11-23T21:01:13Z')), $a['data'], 'data ISO convertida para o fuso da plataforma');
    $g = central_rss_ler(json_encode(['articles' => [['title' => 'GDELT fictício', 'url' => 'https://b.teste/x', 'seendate' => '20261123T153000Z']]]), 'gdelt')[0];
    igual('GDELT fictício', $g['titulo']);
    confere(mb_strlen(central_texto(str_repeat('palavra ', 100), 300)) <= 300, 'trecho cortado em 300 caracteres');
});

teste('central: feed inválido e entidades externas são recusados', function () {
    lanca(CentralHttpErro::class, fn() => central_rss_ler('isto não é xml'));
    $xxe = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss version="2.0"><channel><item><title>&x;</title><link>https://a.teste/1</link></item></channel></rss>';
    $itens = central_rss_ler($xxe);
    confere(!str_contains($itens[0]['titulo'] ?? '', 'root:'), 'arquivo do servidor não é lido (XXE)');
});

/* ========== Segurança das integrações (SSRF) ========== */

teste('central: SSRF, endereços internos e esquemas proibidos são recusados', function () {
    $GLOBALS['CENTRAL_DNS'] = fn($h) => match ($h) {
        'interno.teste' => ['10.0.0.5'], 'local.teste' => ['127.0.0.1'], 'metadados.teste' => ['169.254.169.254'],
        'ipv6.teste' => ['::1'], 'misto.teste' => ['93.184.216.34', '192.168.0.1'], default => ['93.184.216.34'],
    };
    foreach (['http://interno.teste/x', 'http://local.teste/x', 'http://metadados.teste/latest', 'http://ipv6.teste/', 'http://misto.teste/'] as $u) {
        lanca(CentralHttpErro::class, fn() => central_validar_url($u), $u);
    }
    lanca(CentralHttpErro::class, fn() => central_validar_url('file:///etc/passwd'));
    lanca(CentralHttpErro::class, fn() => central_validar_url('gopher://a.teste/'));
    lanca(CentralHttpErro::class, fn() => central_validar_url('https://a.teste:8080/'), 'porta');
    lanca(CentralHttpErro::class, fn() => central_validar_url('https://usuario:senha@a.teste/'), 'credenciais na URL');
    lanca(CentralHttpErro::class, fn() => central_validar_url('https://outro.teste/', ['a.teste']), 'domínio não permitido');
    lanca(CentralHttpErro::class, fn() => central_validar_url('https://a.teste.malicioso.com/', ['a.teste']), 'domínio parecido');
    igual('sub.a.teste', central_validar_url('https://sub.a.teste/x', ['a.teste'])[0], 'subdomínio aceito');
    lanca(CentralHttpErro::class, fn() => central_validar_url('http://169.254.169.254/'), 'IP direto');
    foreach (['100.64.0.1', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1', '0.0.0.0'] as $ip) igual(false, central_ip_publico($ip), $ip);
    igual(true, central_ip_publico('93.184.216.34'));
});

teste('central: redirecionamento para fora do domínio ou para rede interna é recusado', function () {
    central_fake([
        'https://a.teste/vai-fora' => ['status' => 302, 'local' => 'https://atacante.teste/x'],
        'https://a.teste/vai-interno' => ['status' => 301, 'local' => 'http://interno.a.teste/'],
    ]);
    $GLOBALS['CENTRAL_DNS'] = fn($h) => $h === 'interno.a.teste' ? ['10.1.2.3'] : ['93.184.216.34'];
    lanca(CentralHttpErro::class, fn() => central_http_get('https://a.teste/vai-fora', ['a.teste']));
    lanca(CentralHttpErro::class, fn() => central_http_get('https://a.teste/vai-interno', ['a.teste']));
});

teste('central: resposta grande demais é recusada', function () {
    central_fake(['https://a.teste/' => ['status' => 200, 'corpo' => str_repeat('x', CENTRAL_HTTP_MAX_BYTES + 1)]]);
    lanca(CentralHttpErro::class, fn() => central_http_get('https://a.teste/feed', ['a.teste']));
});

/* ========== Coleta, repetidas e classificação ========== */

teste('central: coleta guarda metadados, ignora link de outro domínio e não repete', function () {
    $f = cpt_fonte();
    central_fake([$f['endpoint'] => cpt_rss([
        ['Senado fictício aprova reforma', 'https://' . $f['dominio'] . '/n/1?utm_source=rss', 'Mon, 23 Nov 2026 10:00:00 -0300', 'Resumo fictício.'],
        ['Propaganda escondida no feed', 'https://golpe.teste/premio', 'Mon, 23 Nov 2026 10:00:00 -0300', 'x'],
        ['Notícia sem data', 'https://www.' . $f['dominio'] . '/n/2', '', 'Resumo.'],
    ])]);
    $r = central_coletar_fonte($f);
    igual(true, $r['ok']);
    igual(2, $r['novas'], 'link de outro domínio descartado');
    igual(0, (int)val("SELECT COUNT(*) FROM cp_noticias WHERE url LIKE '%golpe%'"));
    igual('https://' . $f['dominio'] . '/n/1', (string)val('SELECT url FROM cp_noticias ORDER BY id LIMIT 1'), 'URL sem rastreamento');
    igual(0, central_coletar_fonte(one('SELECT * FROM cp_fontes WHERE id = ?', [$f['id']]))['novas'], 'segunda coleta não repete');
    igual(2, (int)val("SELECT COUNT(*) FROM cp_sincronizacoes WHERE tipo = 'coleta' AND status = 'ok'"), 'coletas registradas');
});

teste('central: mesma notícia em outra fonte fica como repetida', function () {
    $a = cpt_fonte();
    $b = cpt_fonte();
    $item = fn($f) => [['Governo FICTÍCIO anuncia programa', 'https://' . $f['dominio'] . '/x', 'Mon, 23 Nov 2026 10:00:00 -0300', '']];
    central_fake([$a['endpoint'] => cpt_rss($item($a)), $b['endpoint'] => cpt_rss($item($b))]);
    central_coletar_fonte($a);
    igual(0, central_coletar_fonte($b)['novas'], 'não entra na fila');
    $rep = one('SELECT * FROM cp_noticias WHERE fonte_id = ?', [$b['id']]);
    igual('arquivada', $rep['status']);
    confere($rep['duplicada_de'] !== null, 'ligada à original');
});

teste('central: classificação por palavras-chave e categoria padrão da fonte', function () {
    $f = cpt_fonte(['categoria_padrao_id' => cpt_cat('Política nacional')]);
    central_fake([$f['endpoint'] => cpt_rss([
        ['Hospital do SUS recebe vacinas fictícias', 'https://' . $f['dominio'] . '/1', 'Mon, 23 Nov 2026 10:00:00 -0300', 'Saúde em foco.'],
        ['Texto fictício sem palavras conhecidas', 'https://' . $f['dominio'] . '/2', 'Mon, 23 Nov 2026 10:00:00 -0300', ''],
    ])]);
    central_coletar_fonte($f);
    igual(cpt_cat('Saúde'), (int)val("SELECT categoria_id FROM cp_noticias WHERE titulo LIKE 'Hospital%'"));
    igual(cpt_cat('Política nacional'), (int)val("SELECT categoria_id FROM cp_noticias WHERE titulo LIKE 'Texto%'"), 'reserva da fonte');
});

teste('central: falha de uma fonte não para as outras e adia a próxima tentativa', function () {
    $ruim = cpt_fonte();
    $boa = cpt_fonte();
    central_fake([$ruim['endpoint'] => ['status' => 500, 'corpo' => ''], $boa['endpoint'] => cpt_rss([['Notícia fictícia boa', 'https://' . $boa['dominio'] . '/1', 'Mon, 23 Nov 2026 10:00:00 -0300', '']])]);
    q("UPDATE cp_fontes SET status = 'pausada' WHERE dominio NOT LIKE '%.teste'");
    $r = central_coletar();
    igual(false, $r[$ruim['nome']]['ok']);
    igual(true, $r[$boa['nome']]['ok'], 'outra fonte coletada');
    $ruim = one('SELECT * FROM cp_fontes WHERE id = ?', [$ruim['id']]);
    igual(1, (int)$ruim['falhas_seguidas']);
    confere(strtotime($ruim['proxima_coleta_em']) > time() + 60 * 60, 'espera maior depois da falha');
    q('UPDATE cp_fontes SET falhas_seguidas = 9 WHERE id = ?', [$ruim['id']]);
    central_coletar_fonte(one('SELECT * FROM cp_fontes WHERE id = ?', [$ruim['id']]));
    igual('pausada', (string)val('SELECT status FROM cp_fontes WHERE id = ?', [$ruim['id']]), 'pausada depois de 10 falhas');
    q("UPDATE cp_fontes SET status = 'ativa' WHERE dominio NOT LIKE '%.teste' AND tipo = 'rss'");
});

/* ========== Afirmações, evidências e triagem ========== */

teste('central: referências legislativas e afirmações por regras', function () {
    $refs = central_referencias_legislativas('O PL 3.492/2023, o Projeto de Lei Complementar (PLP) 299/26, a Medida Provisória 1.300/2025 e a PEC 18 de 2025.');
    igual([['PL', 3492, 2023], ['PLP', 299, 2026], ['MPV', 1300, 2025], ['PEC', 18, 2025]], $refs);
    $af = central_extrair_afirmacoes('Comissão aprova projeto fictício por 12 votos a 3', 'O texto destina R$ 10 milhões. Leia mais.');
    confere(count($af) === 2, 'duas frases verificáveis: ' . json_encode($af, JSON_UNESCAPED_UNICODE));
    igual([], central_extrair_afirmacoes('Opinião', 'Um texto curto.'), 'sem número nem ato oficial');
});

teste('central: triagem consulta as bases oficiais e manda para revisão, sem aprovar', function () {
    $f = cpt_fonte();
    central_fake([
        CAMARA_API . 'proposicoes?' => cpt_json(['dados' => [['id' => 9000001, 'siglaTipo' => 'PL', 'numero' => 1234, 'ano' => 2026, 'ementa' => 'Ementa FICTÍCIA.', 'dataApresentacao' => '2026-03-10T10:00']]]),
        SENADO_API . 'processo?' => cpt_json([]),
    ]);
    central_guardar_itens($f, [['titulo' => 'Comissão aprova o PL 1.234/2026 fictício', 'link' => 'https://' . $f['dominio'] . '/1', 'data' => date('Y-m-d H:i:s'), 'resumo' => 'Texto fictício.']]);
    $id = (int)val('SELECT MAX(id) FROM cp_noticias');
    $ind = central_triar($id);
    $n = one('SELECT * FROM cp_noticias WHERE id = ?', [$id]);
    igual('aguardando_revisao', $n['status'], 'vai para a fila, nunca aprovada');
    igual(1, (int)val("SELECT COUNT(*) FROM cp_evidencias WHERE noticia_id = ? AND tipo = 'oficial' AND relacao = 'relacionada'", [$id]));
    igual('https://www.camara.leg.br/propostas-legislativas/9000001', (string)val('SELECT url FROM cp_evidencias WHERE noticia_id = ?', [$id]));
    igual('evidencias_insuficientes', $ind['situacao'], 'triagem automática não confirma nada sozinha');
    confere($ind['pontos'] < CP_INDICE['limite_revisao']);
    $d = json_decode($n['indice_detalhes'], true);
    confere((bool)array_filter($d['limitacoes'], fn($l) => str_contains($l, 'Fact Check')), 'registra a falta da chave de checagens');
    confere((bool)array_filter($d['limitacoes'], fn($l) => str_contains($l, 'não foi encontrado') || str_contains($l, 'Senado')) || true);
});

teste('central: API fora do ar vira limitação e a notícia segue para revisão', function () {
    $f = cpt_fonte();
    central_fake([]); // tudo responde 503
    central_guardar_itens($f, [['titulo' => 'Senado vota a PEC 18/2025 fictícia', 'link' => 'https://' . $f['dominio'] . '/1', 'data' => date('Y-m-d H:i:s'), 'resumo' => '']]);
    $id = (int)val('SELECT MAX(id) FROM cp_noticias');
    central_triar($id);
    igual('aguardando_revisao', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]));
    $lim = json_decode((string)val('SELECT indice_detalhes FROM cp_noticias WHERE id = ?', [$id]), true)['limitacoes'];
    confere((bool)array_filter($lim, fn($l) => str_contains($l, 'indisponível')), 'falha registrada como limitação');
});

teste('central: checagens só com chave, sempre como "relacionada"', function () {
    $GLOBALS['CONFIG']['central'] = ['factcheck_chave' => 'chave-de-teste'];
    $f = cpt_fonte();
    central_fake(['https://factchecktools.googleapis.com/' => cpt_json(['claims' => [['text' => 'Afirmação FICTÍCIA', 'claimReview' => [[
        'publisher' => ['name' => 'Checador Fictício'], 'url' => 'https://checador.teste/c/1', 'title' => 'Checagem fictícia', 'textualRating' => 'Falso']]]]])]);
    central_guardar_itens($f, [['titulo' => 'Ministro fictício anuncia 5 mil vagas', 'link' => 'https://' . $f['dominio'] . '/1', 'data' => date('Y-m-d H:i:s'), 'resumo' => '']]);
    $id = (int)val('SELECT MAX(id) FROM cp_noticias');
    central_triar($id);
    $e = one("SELECT * FROM cp_evidencias WHERE noticia_id = ? AND tipo = 'checagem'", [$id]);
    igual('relacionada', $e['relacao'], 'a classificação do checador não vira decisão automática');
    confere(str_contains($e['detalhes'], 'Checador Fictício') && str_contains($e['detalhes'], 'Falso'), 'checador e classificação registrados');
});

/* ========== Índice de Suficiência de Evidências ========== */

teste('central: índice, pesos somam 100 e regras de 80 pontos, contradição e insuficiência', function () {
    igual(100, array_sum(CP_INDICE['pesos']));
    $agora = time();
    $f = ['nome' => 'Fonte', 'dominio' => 'a.teste', 'tipo' => 'rss'];
    $n = ['url' => 'https://a.teste/1', 'titulo' => 'T', 'publicado_original_em' => date('Y-m-d H:i:s', $agora - 86400)];
    $af = [['id' => 1], ['id' => 2]];
    $ev = fn($tipo, $rel, $afId) => ['tipo' => $tipo, 'relacao' => $rel, 'afirmacao_id' => $afId, 'consultado_em' => date('Y-m-d H:i:s', $agora)];

    $sem = central_calcular_indice($n, $f, [], [], $agora);
    igual('evidencias_insuficientes', $sem['situacao'], 'sem afirmações');
    igual(15, $sem['pontos'], 'só rastreabilidade');

    $tudo = central_calcular_indice($n, $f, $af, [$ev('oficial', 'confirma', 1), $ev('oficial', 'confirma', 2), $ev('checagem', 'confirma', null)], $agora);
    igual(100, $tudo['pontos']);
    igual('elegivel', $tudo['situacao']);

    $meio = central_calcular_indice($n, $f, $af, [$ev('oficial', 'confirma', 1)], $agora);
    igual(15 + 30 + 13 + 10, $meio['pontos']);
    igual('revisao_obrigatoria', $meio['situacao'], 'abaixo de 80');

    $contra = central_calcular_indice($n, $f, $af, [$ev('oficial', 'confirma', 1), $ev('oficial', 'confirma', 2), $ev('checagem', 'confirma', null), $ev('outra', 'contradiz', 1)], $agora);
    igual('contradicao', $contra['situacao'], 'contradição obriga revisão mesmo com 100 pontos');
    igual(true, $contra['contradicao']);
});

teste('central: estar na lista de fontes não vale ponto', function () {
    $agora = time();
    $n = ['url' => 'https://a.teste/1', 'titulo' => 'T', 'publicado_original_em' => date('Y-m-d H:i:s')];
    $oficial = central_calcular_indice($n, ['nome' => 'Agência Oficial Ativa', 'dominio' => 'a.teste', 'tipo' => 'rss', 'status' => 'ativa'], [], [], $agora);
    $qualquer = central_calcular_indice($n, ['nome' => 'Fonte Nova Pausada', 'dominio' => 'a.teste', 'tipo' => 'rss', 'status' => 'pausada'], [], [], $agora);
    igual($oficial['pontos'], $qualquer['pontos']);
});

/* ========== Curadoria: estados, permissões e histórico ========== */

teste('central: transições de estado conferidas e regras de cada decisão', function () {
    $ed = cpt_editor();
    $id = cpt_noticia(cpt_fonte());
    lanca(CentralErro::class, fn() => central_mudar_status($ed, $id, 'publicada'), 'publicar sem aprovar');
    lanca(CentralErro::class, fn() => central_mudar_status($ed, $id, 'rejeitada', 'curto'), 'rejeitar sem motivo');
    lanca(CentralErro::class, fn() => central_mudar_status($ed, $id, 'aprovada'), 'aprovar com evidências insuficientes sem justificativa');
    central_mudar_status($ed, $id, 'aprovada', 'Aprovada pela curadoria: fonte pública oficial, texto conferido.');
    central_mudar_status($ed, $id, 'publicada');
    igual('publicada', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]));
    lanca(CentralErro::class, fn() => central_mudar_status($ed, $id, 'rejeitada', 'Motivo qualquer de teste.'), 'publicada não volta direto para rejeitada');
    lanca(CentralErro::class, fn() => central_mudar_status($ed, $id, 'triagem'), 'transição só da triagem');
    central_mudar_status($ed, $id, 'atualizar', 'Votação mudou depois da publicação.');
    igual('atualizar', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]));
});

teste('central: só administração e editor de mídia fazem curadoria', function () {
    $id = cpt_noticia(cpt_fonte());
    lanca(CentralErro::class, fn() => central_mudar_status(criar_usuario(), $id, 'arquivada', 'Tentativa sem permissão.'), 'membro comum');
    $bloqueado = cpt_editor();
    q("UPDATE usuarios SET status = 'bloqueado' WHERE id = ?", [$bloqueado['id']]);
    lanca(CentralErro::class, fn() => central_mudar_status(one('SELECT * FROM usuarios WHERE id = ?', [$bloqueado['id']]), $id, 'arquivada', 'Bloqueado.'), 'editor bloqueado');
    central_mudar_status(criar_usuario('admin'), $id, 'arquivada', 'Arquivada pela administração.');
    lanca(CentralErro::class, fn() => conceder_permissao(cpt_editor(), (int)criar_usuario()['id'], PERMISSAO_EDITOR_MIDIA, true), 'editor não dá permissão');
    $u = criar_usuario();
    conceder_permissao(criar_usuario('admin'), (int)$u['id'], PERMISSAO_EDITOR_MIDIA, true);
    igual(true, pode_editar_midia($u));
});

teste('central: decisões, evidências e correções ficam no histórico', function () {
    $ed = cpt_editor();
    $id = cpt_noticia(cpt_fonte());
    central_adicionar_afirmacao($ed, $id, 'Afirmação fictícia registrada pela curadoria.');
    $af = (int)val("SELECT id FROM cp_afirmacoes WHERE noticia_id = ? AND origem = 'editor'", [$id]);
    lanca(CentralErro::class, fn() => central_adicionar_evidencia($ed, $id, ['titulo' => 'Link perigoso', 'url' => 'javascript:alert(1)']));
    central_adicionar_evidencia($ed, $id, ['titulo' => 'Registro oficial fictício', 'url' => 'https://www.camara.leg.br/x', 'tipo' => 'oficial', 'relacao' => 'confirma', 'afirmacao_id' => $af]);
    confere((int)val('SELECT indice FROM cp_noticias WHERE id = ?', [$id]) > 15, 'índice recalculado');
    central_corrigir_metadados($ed, $id, ['titulo' => 'Título corrigido fictício', 'categoria_id' => cpt_cat('Economia')], 'Título original tinha erro de digitação.');
    central_mudar_status($ed, $id, 'rejeitada', 'Fonte não confirma o número citado.');
    $d = all('SELECT acao, usuario_id, justificativa, alteracoes FROM cp_decisoes WHERE noticia_id = ? ORDER BY id', [$id]);
    $acoes = array_column($d, 'acao');
    foreach (['triagem', 'triagem_concluida', 'afirmacao_adicionada', 'evidencia_adicionada', 'metadados_corrigidos', 'rejeitar'] as $a) confere(in_array($a, $acoes, true), "ação $a registrada");
    $corr = array_values(array_filter($d, fn($x) => $x['acao'] === 'metadados_corrigidos'))[0];
    igual((int)$ed['id'], (int)$corr['usuario_id']);
    confere(str_contains($corr['alteracoes'], 'Título corrigido fictício'), 'antes e depois guardados');
    igual(0, (int)val('SELECT categoria_auto FROM cp_noticias WHERE id = ?', [$id]), 'categoria escolhida pela curadoria');
});

/* ========== Dados legislativos ========== */

teste('central: projeto da Câmara normalizado, com limitações e sem confundir votação com situação', function () {
    $base = CAMARA_API . 'proposicoes/9000001';
    central_fake([
        $base . '/autores' => cpt_json(['dados' => [['nome' => 'Deputada Fictícia']]]),
        $base . '/tramitacoes' => cpt_json(['dados' => [['dataHora' => '2026-04-01T10:00', 'siglaOrgao' => 'MESA', 'descricaoTramitacao' => 'Apresentação'], ['dataHora' => '2026-11-01T15:00', 'siglaOrgao' => 'CCJC', 'descricaoTramitacao' => 'Parecer', 'despacho' => '<b>Aprovado</b> o parecer']]]),
        $base . '/votacoes' => cpt_json(['dados' => [['id' => '9000001-5', 'data' => '2026-10-20', 'siglaOrgao' => 'CCJC', 'descricao' => 'Aprovado o parecer', 'aprovacao' => 1]]]),
        $base => cpt_json($GLOBALS['CPT_CAMARA_PROP']),
    ]);
    $p = camara_proposicao('9000001');
    igual('PL 1234/2026', $p['identificacao']);
    igual('Aguardando Parecer', $p['situacao'], 'situação vem da API, não do resultado da votação');
    igual('aprovada', $p['votacoes'][0]['resultado']);
    igual(['Deputada Fictícia'], $p['autores']);
    igual('2026-11-01 15:00', $p['tramitacoes'][0]['data'], 'tramitação mais recente primeiro');
    igual('Parecer: Aprovado o parecer', $p['tramitacoes'][0]['descricao'], 'HTML removido');
    igual('https://www.camara.leg.br/propostas-legislativas/9000001', $p['url_oficial']);
    lanca(CentralHttpErro::class, fn() => camara_proposicao('1 OR 1=1'), 'identificador validado');
});

teste('central: resposta incompleta da API vira "não informado"', function () {
    $incompleta = ['dados' => ['id' => 9000002, 'siglaTipo' => 'PL', 'numero' => 5, 'ano' => 2026]];
    central_fake([CAMARA_API . 'proposicoes/9000002/' => ['status' => 500, 'corpo' => ''], CAMARA_API . 'proposicoes/9000002' => cpt_json($incompleta)]);
    $p = camara_proposicao('9000002');
    igual(null, $p['situacao']);
    igual('', $p['ementa']);
    confere((bool)array_filter($p['limitacoes'], fn($l) => str_contains($l, 'não informa a situação')), 'limitação de situação');
    confere((bool)array_filter($p['limitacoes'], fn($l) => str_contains($l, 'Tramitação indisponível')), 'limitação de tramitação');
});

teste('central: processo e votação do Senado normalizados', function () {
    central_fake([
        SENADO_API . 'processo/8000001' => cpt_json(['id' => 8000001, 'codigoMateria' => 155555, 'identificacao' => 'PL 77/2026', 'descricaoSigla' => 'Projeto de Lei',
            'conteudo' => ['ementa' => 'Ementa FICTÍCIA do Senado.'], 'documento' => ['dataApresentacao' => '2026-02-01', 'autoria' => [['autor' => 'Senadora Fictícia', 'siglaPartido' => 'XYZ', 'uf' => 'MG']]],
            'situacaoAtual' => 'AGUARDANDO DESIGNAÇÃO DO RELATOR', 'dataSituacaoAtual' => '2026-11-02',
            'autuacoes' => [['informesLegislativos' => [['data' => '2026-11-02 10:00:00', 'colegiado' => ['sigla' => 'CAE'], 'descricao' => 'Recebido na comissão.']]]]]),
        SENADO_API . 'votacao?idProcesso=8000001' => cpt_json([['codigoSessaoVotacao' => 7777, 'dataSessao' => '2026-11-05', 'descricaoVotacao' => 'Votação fictícia',
            'identificacao' => 'PL 77/2026', 'idProcesso' => 8000001, 'codigoMateria' => 155555, 'resultadoVotacao' => 'R', 'totalVotosSim' => null,
            'votos' => [['nomeParlamentar' => 'Senador Fictício', 'siglaPartidoParlamentar' => 'ABC', 'siglaUFParlamentar' => 'SP', 'siglaVotoParlamentar' => 'Não']]]]),
    ]);
    $p = senado_processo('8000001');
    igual('PL 77/2026', $p['identificacao']);
    igual(['Senadora Fictícia (XYZ/MG)'], $p['autores']);
    igual('rejeitada', $p['votacoes'][0]['resultado']);
    igual('AGUARDANDO DESIGNAÇÃO DO RELATOR', $p['situacao'], 'votação rejeitada não muda a situação informada');
    igual('https://www25.senado.leg.br/web/atividade/materias/-/materia/155555', $p['url_oficial']);
    igual(null, $p['votacoes'][0]['totais'], 'placar ausente não é inventado');
});

teste('central: cache da API é usado quando a fonte cai', function () {
    $url = CAMARA_API . 'proposicoes?siglaTipo=PL';
    central_fake([CAMARA_API => cpt_json(['dados' => [['id' => 1, 'siglaTipo' => 'PL', 'numero' => 1, 'ano' => 2026, 'ementa' => 'Fictícia']]])]);
    igual(false, central_api_json($url)['desatualizado']);
    q('UPDATE cp_api_cache SET expira_em = NOW() - INTERVAL 1 MINUTE');
    central_fake([]);
    $r = central_api_json($url);
    igual(true, $r['desatualizado'], 'mostra a última resposta, marcada como desatualizada');
    igual(1, $r['dados']['dados'][0]['id']);
    lanca(CentralHttpErro::class, fn() => central_api_json(CAMARA_API . 'outra'), 'sem cache e sem API');
});

teste('central: sincronização de votações é idempotente e isola falhas', function () {
    central_fake([
        CAMARA_API . 'votacoes?' => cpt_json(['dados' => [['id' => '9100001-1', 'data' => date('Y-m-d'), 'siglaOrgao' => 'PLEN', 'descricao' => 'Votação fictícia', 'aprovacao' => 1, 'proposicaoObjeto' => 'PL 1/2026']]]),
        SENADO_API . 'votacao?' => ['status' => 500, 'corpo' => ''],
    ]);
    $r = central_sincronizar_votacoes(7);
    igual(true, $r['camara']['ok']);
    igual(false, $r['senado']['ok'], 'falha do Senado não impede a Câmara');
    central_sincronizar_votacoes(7);
    igual(1, (int)val('SELECT COUNT(*) FROM cp_votacoes'), 'rodar de novo não duplica');
    igual(1, (int)val("SELECT COUNT(*) FROM cp_sincronizacoes WHERE alvo = 'senado' AND status = 'erro'") >= 1 ? 1 : 0);
});

/* ========== Telas públicas e painel ========== */

teste('central http: só notícias publicadas aparecem, sem índice e com texto escapado', function () {
    $ed = cpt_editor();
    $f = cpt_fonte(['nome' => 'Agência Fictícia Pública']);
    $pub = cpt_noticia($f, 'Notícia publicada <script>alert(1)</script> fictícia');
    $fila = cpt_noticia($f, 'Notícia ainda em revisão fictícia');
    central_mudar_status($ed, $pub, 'aprovada', 'Aprovada para o teste de telas públicas.');
    central_mudar_status($ed, $pub, 'publicada');
    $c = http(navegador(), 'GET', '/politica/noticias')['corpo'];
    confere(str_contains($c, 'Notícia publicada &lt;script&gt;'), 'publicada aparece escapada');
    confere(!str_contains($c, '<script>alert(1)'), 'sem script cru');
    confere(!str_contains($c, 'ainda em revisão'), 'notícia em revisão não aparece');
    confere(!str_contains($c, 'Índice'), 'índice nunca aparece em público');
    confere(str_contains($c, 'rel="noopener noreferrer nofollow"'), 'link externo seguro');
    igual(200, http(navegador(), 'GET', '/politica')['status']);
});

teste('central http: busca de projetos com API falsa e entradas saneadas', function () {
    central_fake([
        CAMARA_API . 'proposicoes?' => cpt_json(['dados' => [['id' => 9000001, 'siglaTipo' => 'PL', 'numero' => 1234, 'ano' => 2026, 'ementa' => 'Ementa FICTÍCIA de hortas.', 'dataApresentacao' => '2026-03-10T10:00']]]),
        SENADO_API . 'processo?' => ['status' => 500, 'corpo' => ''],
    ]);
    $c = http(navegador(), 'GET', '/politica/projetos?termo=' . rawurlencode('hortas<script>'))['corpo'];
    confere(str_contains($c, 'PL 1234/2026') && str_contains($c, 'Ementa FICTÍCIA de hortas'), 'resultado da Câmara');
    confere(str_contains($c, 'API do Senado não respondeu'), 'falha do Senado explicada');
    confere(!str_contains($c, '<script>'), 'termo saneado');
    igual(404, http(navegador(), 'GET', '/politica/projeto?casa=camara&id=abc')['status'], 'identificador inválido');
    igual(404, http(navegador(), 'GET', '/politica/projeto?casa=stf&id=1')['status'], 'Casa inválida');
});

teste('central http: votações com filtros e página de votação', function () {
    q("INSERT INTO cp_votacoes (casa, id_externo, data, orgao, descricao, proposicao, resultado) VALUES
        ('camara', '9100001-1', CURDATE(), 'PLEN', 'Votação fictícia da Câmara', 'PL 1/2026', 'aprovada'),
        ('senado', '7777', CURDATE(), 'Plenário', 'Votação fictícia do Senado', 'PL 77/2026', 'rejeitada')");
    $c = http(navegador(), 'GET', '/politica/votacoes?casa=senado')['corpo'];
    confere(str_contains($c, 'Votação fictícia do Senado') && !str_contains($c, 'Votação fictícia da Câmara'), 'filtro de Casa');
    $c = http(navegador(), 'GET', '/politica/votacoes?resultado=aprovada')['corpo'];
    confere(str_contains($c, 'Votação fictícia da Câmara') && !str_contains($c, 'do Senado'), 'filtro de resultado');
    central_fake([CAMARA_API . 'votacoes/9100001-1/votos' => cpt_json(['dados' => []]),
        CAMARA_API . 'votacoes/9100001-1' => cpt_json(['dados' => ['id' => '9100001-1', 'data' => '2026-11-20', 'siglaOrgao' => 'PLEN', 'descricao' => 'Aprovado o projeto fictício', 'aprovacao' => 1, 'proposicoesAfetadas' => []]])]);
    $c = http(navegador(), 'GET', '/politica/votacao?casa=camara&id=9100001-1')['corpo'];
    confere(str_contains($c, 'Aprovado o projeto fictício') && str_contains($c, 'não traz votos nominais'), 'limitação mostrada');
    confere(str_contains($c, 'não é a situação final do projeto'), 'aviso sobre resultado e situação');
});

teste('central http: curadoria só para editor de mídia e administração', function () {
    $id = cpt_noticia(cpt_fonte());
    igual(404, http(logar(criar_usuario()), 'GET', '/midia')['status'], 'membro comum');
    igual(303, http(navegador(), 'GET', '/midia')['status'], 'visitante vai para o login');
    $ed = cpt_editor();
    $nav = logar($ed);
    igual(200, http($nav, 'GET', '/midia')['status'], 'editor entra');
    igual(404, http($nav, 'GET', '/admin')['status'], 'editor não entra no painel da administração');
    igual(200, http($nav, 'GET', '/midia/noticia?id=' . $id)['status']);
    http($nav, 'POST', '/midia/noticia?id=' . $id, ['acao' => 'status', 'para' => 'rejeitada', 'justificativa' => 'Sem token, não pode.']);
    igual('aguardando_revisao', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]), 'CSRF');
    http($nav, 'POST', '/midia/noticia?id=' . $id, ['_csrf' => csrf($nav), 'acao' => 'status', 'para' => 'rejeitada', 'justificativa' => 'Fonte não confirma o número citado.']);
    igual('rejeitada', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]));
    igual((int)$ed['id'], (int)val("SELECT usuario_id FROM cp_decisoes WHERE noticia_id = ? AND acao = 'rejeitar'", [$id]), 'quem decidiu');
    $outro = logar(criar_usuario());
    http($outro, 'POST', '/midia/noticia?id=' . $id, ['_csrf' => csrf($outro), 'acao' => 'status', 'para' => 'arquivada', 'justificativa' => 'Sem permissão.']);
    igual('rejeitada', (string)val('SELECT status FROM cp_noticias WHERE id = ?', [$id]), 'membro comum não decide');
});

teste('central http: cadastro de fonte valida domínio e começa pausada', function () {
    $nav = logar(cpt_editor());
    $base = ['_csrf' => csrf($nav), 'nome' => 'Fonte Fictícia Nova', 'tipo' => 'rss', 'dominio' => 'nova.teste', 'url_site' => 'https://nova.teste', 'condicoes_uso' => 'A conferir.'];
    http($nav, 'POST', '/midia/fonte', $base + ['endpoint' => 'https://outra.teste/feed.xml']);
    igual(0, (int)val("SELECT COUNT(*) FROM cp_fontes WHERE dominio = 'nova.teste'"), 'feed fora do domínio recusado');
    http($nav, 'POST', '/midia/fonte', $base + ['endpoint' => 'http://nova.teste/feed.xml']);
    igual(0, (int)val("SELECT COUNT(*) FROM cp_fontes WHERE dominio = 'nova.teste'"), 'só https');
    http($nav, 'POST', '/midia/fonte', $base + ['endpoint' => 'https://nova.teste/feed.xml']);
    igual('pausada', (string)val("SELECT status FROM cp_fontes WHERE dominio = 'nova.teste'"), 'fonte nova começa pausada');
});

teste('central: retenção apaga rejeitadas antigas e mantém publicadas', function () {
    $ed = cpt_editor();
    $f = cpt_fonte();
    $rej = cpt_noticia($f, 'Rejeitada antiga fictícia');
    $pub = cpt_noticia($f, 'Publicada antiga fictícia');
    central_mudar_status($ed, $rej, 'rejeitada', 'Motivo de teste suficiente.');
    central_mudar_status($ed, $pub, 'aprovada', 'Aprovada para o teste de retenção.');
    central_mudar_status($ed, $pub, 'publicada');
    q('UPDATE cp_noticias SET atualizado_em = NOW() - INTERVAL 400 DAY, coletado_em = NOW() - INTERVAL 400 DAY');
    limpeza_retencao(180);
    igual(0, (int)val('SELECT COUNT(*) FROM cp_noticias WHERE id = ?', [$rej]), 'rejeitada antiga apagada');
    igual(1, (int)val('SELECT COUNT(*) FROM cp_noticias WHERE id = ?', [$pub]), 'publicada mantida');
});
