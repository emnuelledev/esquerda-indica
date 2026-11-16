<?php
/**
 * Comunidade pelo navegador: o app de verdade num servidor embutido, com o banco de teste.
 * Cobre acesso, CSRF, XSS, envio pelo formulário, filtros, imagens e permissões no backend.
 * Roda com: php bin/testes.php comunidade
 */

/** Campos de formulário de uma iniciativa (mesmos nomes do formulário). */
function form_iniciativa(array $extra = []): array
{
    $d = dados_iniciativa();
    unset($d['imagem']);
    return array_map(fn($v) => $v === null ? '' : (string)$v, $extra + $d);
}

/** Publica pelo formulário e devolve o id criado. */
function enviar_iniciativa(array $nav, array $extra = []): int
{
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa($extra) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    if ($r['status'] !== 303 || !str_contains((string)$r['local'], 'conta/publicacoes')) {
        throw new FalhaTeste('Envio não redirecionou para Minhas publicações: ' . $r['status'] . ' ' . $r['local']);
    }
    return (int)val('SELECT MAX(id) FROM iniciativas');
}

function png_teste(int $w = 800, int $h = 600): CURLFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 214, 17, 31));
    $arq = tempnam(sys_get_temp_dir(), 'img') . '.png';
    imagepng($img, $arq);
    imagedestroy($img);
    return new CURLFile($arq, 'image/png', 'teste.png');
}

/* ========== Acesso ========== */

teste('http: visitante vê a Comunidade quando ela é pública', function () {
    $r = http(navegador(), 'GET', '/comunidade');
    igual(200, $r['status']);
    confere(str_contains($r['corpo'], 'Comunidade'), 'título da página');
    igual(200, http(navegador(), 'GET', '/comunidade/iniciativas')['status']);
    igual(200, http(navegador(), 'GET', '/comunidade/organizacoes')['status']);
});

teste('http: com a Comunidade só para membros, visitante vai para o login', function () {
    cfg_salvar(['comunidade_publica' => '0']);
    $r = http(navegador(), 'GET', '/comunidade/iniciativas');
    igual(303, $r['status']);
    confere(str_contains((string)$r['local'], '/entrar'), 'redireciona para entrar');
    igual(200, http(logar(criar_usuario()), 'GET', '/comunidade/iniciativas')['status'], 'membro logado entra');
});

teste('http: com a Comunidade desligada as páginas somem', function () {
    cfg_salvar(['comunidade_ativa' => '0']);
    igual(404, http(navegador(), 'GET', '/comunidade')['status']);
    igual(404, http(logar(criar_usuario()), 'GET', '/comunidade')['status']);
});

teste('http: visitante não acessa formulário nem publica', function () {
    $nav = navegador();
    $r = http($nav, 'GET', '/conta/iniciativas/nova');
    igual(303, $r['status']);
    confere(str_contains((string)$r['local'], '/entrar'));
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada gravado');
});

teste('http: envio sem token CSRF é recusado', function () {
    $nav = logar(criar_usuario());
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['acao' => 'enviar']);
    igual(303, $r['status'], 'volta com aviso');
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['_csrf' => 'token-falso', 'acao' => 'enviar']);
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada gravado');
});

/* ========== Fluxo de publicação ========== */

teste('http: envio pelo formulário fica pendente, com a mensagem de confirmação', function () {
    $autor = criar_usuario();
    $nav = logar($autor);
    $id = enviar_iniciativa($nav);
    igual('pendente', comunidade_item('iniciativa', $id)['status']);
    $r = http($nav, 'GET', '/conta/publicacoes?ver=iniciativa');
    confere(str_contains($r['corpo'], 'Sua publicação foi enviada com sucesso!'), 'mensagem após envio');
    confere(str_contains($r['corpo'], 'Em análise'), 'situação em Minhas publicações');
});

teste('http: conteúdo pendente não aparece para o público', function () {
    $nav = logar(criar_usuario());
    $id = enviar_iniciativa($nav, ['nome' => 'Iniciativa Secreta Pendente']);
    confere(!str_contains(http(navegador(), 'GET', '/comunidade/iniciativas')['corpo'], 'Iniciativa Secreta Pendente'), 'lista pública');
    confere(!str_contains(http(navegador(), 'GET', '/comunidade?q=Secreta')['corpo'], 'Iniciativa Secreta Pendente'), 'busca');
    igual(404, http(navegador(), 'GET', "/comunidade/iniciativas/$id")['status'], 'visitante');
    igual(404, http(logar(criar_usuario()), 'GET', "/comunidade/iniciativas/$id")['status'], 'outro membro');
    igual(200, http($nav, 'GET', "/comunidade/iniciativas/$id")['status'], 'autor');
    igual(200, http(logar(criar_usuario('admin')), 'GET', "/comunidade/iniciativas/$id")['status'], 'moderação');
});

teste('http: depois da aprovação aparece na lista e na página, sem o nome do autor', function () {
    $autor = criar_usuario();
    $id = enviar_iniciativa(logar($autor), ['nome' => 'Cozinha Solidária do Bairro']);
    comunidade_aprovar(criar_usuario('admin'), revisao_pendente('iniciativa', $id));
    $lista = http(navegador(), 'GET', '/comunidade/iniciativas')['corpo'];
    confere(str_contains($lista, 'Cozinha Solidária do Bairro'), 'na lista');
    $pag = http(navegador(), 'GET', "/comunidade/iniciativas/$id");
    igual(200, $pag['status']);
    confere(!str_contains($pag['corpo'], $autor['responsavel']), 'nome de quem cadastrou não aparece');
    confere(!str_contains($pag['corpo'], $autor['email']), 'e-mail de quem cadastrou não aparece');
});

teste('http: rejeição aparece para o autor com o motivo, e o reenvio volta para análise', function () {
    $autor = criar_usuario();
    $nav = logar($autor);
    $id = enviar_iniciativa($nav);
    comunidade_rejeitar(criar_usuario('admin'), revisao_pendente('iniciativa', $id), 'Inclua como as pessoas podem participar.');
    $r = http($nav, 'GET', '/conta/publicacoes?ver=iniciativa');
    confere(str_contains($r['corpo'], 'Não aprovado'), 'situação');
    confere(str_contains($r['corpo'], 'Inclua como as pessoas podem participar.'), 'motivo');

    $r = http($nav, 'POST', "/conta/iniciativas/$id", form_iniciativa(['descricao' => 'Descrição corrigida com o passo a passo de como participar da horta.']) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    igual('pendente', comunidade_item('iniciativa', $id)['status']);
    igual(404, http(navegador(), 'GET', "/comunidade/iniciativas/$id")['status'], 'continua fora do ar');
});

teste('http: edição de conteúdo publicado não muda a página pública antes da aprovação', function () {
    $autor = criar_usuario();
    $nav = logar($autor);
    $id = enviar_iniciativa($nav, ['nome' => 'Nome Aprovado Original']);
    comunidade_aprovar(criar_usuario('admin'), revisao_pendente('iniciativa', $id));
    http($nav, 'POST', "/conta/iniciativas/$id", form_iniciativa(['nome' => 'Nome Trocado Sem Revisao']) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    $pag = http(navegador(), 'GET', "/comunidade/iniciativas/$id")['corpo'];
    confere(str_contains($pag, 'Nome Aprovado Original'), 'versão aprovada no ar');
    confere(!str_contains($pag, 'Nome Trocado Sem Revisao'), 'alteração não revisada não aparece');
    confere(str_contains(http($nav, 'GET', '/conta/publicacoes?ver=iniciativa')['corpo'], 'Sua alteração está em análise'), 'autor vê a situação');
});

teste('http: rascunho não vai para a fila e pode ser enviado depois', function () {
    $nav = logar(criar_usuario());
    http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['_csrf' => csrf($nav), 'acao' => 'rascunho']);
    $id = (int)val('SELECT MAX(id) FROM iniciativas');
    igual('rascunho', comunidade_item('iniciativa', $id)['status']);
    http($nav, 'POST', '/conta/publicacoes', ['_csrf' => csrf($nav), 'acao' => 'enviar', 'tipo' => 'iniciativa', 'id' => $id]);
    igual('pendente', comunidade_item('iniciativa', $id)['status']);
});

/* ========== Permissões no backend ========== */

teste('http: membro não edita nem arquiva publicação de outra pessoa', function () {
    $id = enviar_iniciativa(logar(criar_usuario()), ['nome' => 'Iniciativa da Outra Pessoa']);
    $intruso = logar(criar_usuario());
    igual(404, http($intruso, 'GET', "/conta/iniciativas/$id")['status'], 'formulário');
    igual(404, http($intruso, 'POST', "/conta/iniciativas/$id", form_iniciativa(['nome' => 'Invadido']) + ['_csrf' => csrf($intruso), 'acao' => 'enviar'])['status'], 'gravação');
    igual(404, http($intruso, 'POST', '/conta/publicacoes', ['_csrf' => csrf($intruso), 'acao' => 'arquivar', 'tipo' => 'iniciativa', 'id' => $id])['status'], 'arquivar');
    $item = comunidade_item('iniciativa', $id);
    igual('Iniciativa da Outra Pessoa', $item['nome']);
    igual('pendente', $item['status']);
});

teste('http: ninguém liga iniciativa a organização que não representa', function () {
    $org = comunidade_salvar(criar_usuario(), 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar(criar_usuario('admin'), $org['revisao_id']);
    $nav = logar(criar_usuario());
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa(['organizacao_id' => $org['id']]) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    confere(str_contains((string)$r['local'], 'conta/iniciativas/nova'), 'volta para o formulário');
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada gravado');
});

teste('http: formulário não revela o nome de organização ou iniciativa de outra pessoa', function () {
    // Revisão de segurança: um id enviado no formulário não pode servir para descobrir nomes não publicados
    $dono = criar_usuario();
    $org = comunidade_salvar($dono, 'organizacao', null, dados_organizacao(['nome' => 'Organizacao Secreta Em Analise']), true);
    $ini = comunidade_salvar($dono, 'iniciativa', null, dados_iniciativa(['nome' => 'Iniciativa Secreta Em Analise']), true);
    $nav = logar(criar_usuario());
    http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa(['organizacao_id' => $org['id']]) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    confere(!str_contains(http($nav, 'GET', '/conta/iniciativas/nova')['corpo'], 'Organizacao Secreta'), 'nome da organização no formulário de iniciativa');
    http($nav, 'POST', '/conta/eventos/nova', form_evento(['organizacao_id' => $org['id'], 'iniciativa_id' => $ini['id']]) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    $c = http($nav, 'GET', '/conta/eventos/nova')['corpo'];
    confere(!str_contains($c, 'Organizacao Secreta') && !str_contains($c, 'Iniciativa Secreta'), 'nomes no formulário de evento');
});

/* ========== Entradas inválidas e XSS ========== */

teste('http: entradas inválidas são recusadas no servidor', function () {
    $nav = logar(criar_usuario());
    $casos = [
        ['nome' => ''],
        ['descricao' => 'curta'],
        ['categoria_id' => '999999'],
        ['link_participacao' => 'javascript:alert(1)', 'site' => ''],
        ['site' => 'data:text/html,oi', 'link_participacao' => ''],
        ['abrangencia' => 'galaxia'],
        ['cidade_id' => '1', 'estado_id' => (string)(local_teste()['estado_id'] + 1)],
        ['link_participacao' => '', 'site' => '', 'instagram' => '', 'email_publico' => ''],
    ];
    foreach ($casos as $i => $caso) {
        $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa($caso) + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
        confere(str_contains((string)$r['local'], 'conta/iniciativas/nova'), "caso $i volta para o formulário");
    }
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada gravado');
});

teste('http: texto com HTML é mostrado escapado (XSS)', function () {
    $ataque = '<script>alert("xss")</script><img src=x onerror=alert(1)>';
    $id = enviar_iniciativa(logar(criar_usuario()), ['nome' => 'Teste ' . $ataque, 'resumo' => 'Resumo ' . $ataque, 'descricao' => str_repeat('Descrição longa. ', 4) . $ataque]);
    comunidade_aprovar(criar_usuario('admin'), revisao_pendente('iniciativa', $id));
    foreach (["/comunidade/iniciativas/$id", '/comunidade/iniciativas', '/comunidade?q=Teste'] as $pg) {
        $corpo = http(navegador(), 'GET', $pg)['corpo'];
        confere(!str_contains($corpo, '<script>alert'), "script cru em $pg");
        confere(!str_contains($corpo, '<img src=x'), "img cru em $pg");
        confere(str_contains($corpo, '&lt;script&gt;'), "texto escapado em $pg");
    }
});

/* ========== Busca e filtros ========== */

teste('http: busca e filtros por área e região', function () {
    $mod = criar_usuario('admin');
    $u = criar_usuario();
    $cats = array_column(comunidade_categorias('iniciativa'), 'v');
    $sp = one("SELECT c.id AS cidade_id, c.estado_id FROM cidades c JOIN estados e ON e.id = c.estado_id WHERE e.uf = 'SP' LIMIT 1");
    $rj = one("SELECT c.id AS cidade_id, c.estado_id FROM cidades c JOIN estados e ON e.id = c.estado_id WHERE e.uf = 'RJ' LIMIT 1");
    $criar = function (array $d) use ($u, $mod) {
        $r = comunidade_salvar($u, 'iniciativa', null, dados_iniciativa($d), true);
        comunidade_aprovar($mod, $r['revisao_id']);
    };
    $criar(['nome' => 'Biblioteca Popular Paulista', 'categoria_id' => (int)$cats[0]] + $sp);
    $criar(['nome' => 'Mutirão Carioca', 'categoria_id' => (int)$cats[1]] + $rj);
    $criar(['nome' => 'Rede Nacional de Apoio', 'categoria_id' => (int)$cats[1], 'abrangencia' => 'nacional', 'estado_id' => null, 'cidade_id' => null]);

    $ver = fn(string $qs) => http(navegador(), 'GET', '/comunidade/iniciativas' . $qs)['corpo'];
    $c = $ver('?q=Biblioteca');
    confere(str_contains($c, 'Biblioteca Popular Paulista') && !str_contains($c, 'Mutirão Carioca'), 'busca por texto');
    $c = $ver('?categoria=' . $cats[1]);
    confere(!str_contains($c, 'Biblioteca Popular') && str_contains($c, 'Mutirão Carioca') && str_contains($c, 'Rede Nacional'), 'filtro de área');
    $c = $ver('?estado=' . $sp['estado_id']);
    confere(str_contains($c, 'Biblioteca Popular') && !str_contains($c, 'Mutirão Carioca') && str_contains($c, 'Rede Nacional'), 'filtro de estado inclui atuação nacional');
    $c = $ver('?cidade=' . $rj['cidade_id']);
    confere(str_contains($c, 'Mutirão Carioca') && !str_contains($c, 'Biblioteca Popular'), 'filtro de cidade');
    confere(str_contains($ver('?q=zzzzinexistente'), 'Nada com esses filtros'), 'estado vazio');
});

/* ========== Imagens ========== */

teste('http: imagem enviada fica privada até a aprovação', function () {
    $autor = criar_usuario();
    $nav = logar($autor);
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['_csrf' => csrf($nav), 'acao' => 'enviar', 'imagem' => png_teste()]);
    igual(303, $r['status']);
    $id = (int)val('SELECT MAX(id) FROM iniciativas');
    $rev = comunidade_revisao(revisao_pendente('iniciativa', $id));
    $nome = (string)$rev['dados']['imagem'];
    confere(preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', $nome) === 1, 'nome aleatório');
    confere(is_file(COMUNIDADE_IMG_PENDENTE . '/' . $nome), 'gravada na pasta privada');
    confere(!is_file(COMUNIDADE_IMG_PUBLICA . '/' . $nome), 'fora da pasta pública');
    [$w, $h] = getimagesize(COMUNIDADE_IMG_PENDENTE . '/' . $nome);
    confere(abs($w / $h - 16 / 9) < 0.01, "formato 16:9 (veio {$w}x{$h})");

    igual(200, http($nav, 'GET', '/comunidade/imagem/' . $rev['id'])['status'], 'autor vê a prévia');
    igual(404, http(navegador(), 'GET', '/comunidade/imagem/' . $rev['id'])['status'], 'visitante');
    igual(404, http(logar(criar_usuario()), 'GET', '/comunidade/imagem/' . $rev['id'])['status'], 'outro membro');

    comunidade_aprovar(criar_usuario('admin'), (int)$rev['id']);
    confere(is_file(COMUNIDADE_IMG_PUBLICA . '/' . $nome), 'publicada depois da aprovação');
    confere(str_contains(http(navegador(), 'GET', "/comunidade/iniciativas/$id")['corpo'], 'uploads/comunidade/' . $nome), 'aparece na página');
    @unlink(COMUNIDADE_IMG_PUBLICA . '/' . $nome);
    @unlink(COMUNIDADE_IMG_PENDENTE . '/' . $nome);
});

teste('http: arquivo que não é imagem é recusado', function () {
    $nav = logar(criar_usuario());
    $falso = tempnam(sys_get_temp_dir(), 'x') . '.png';
    file_put_contents($falso, "<?php echo 'oi'; ?>");
    $r = http($nav, 'POST', '/conta/iniciativas/nova', form_iniciativa() + ['_csrf' => csrf($nav), 'acao' => 'enviar', 'imagem' => new CURLFile($falso, 'image/png', 'falso.png')]);
    confere(str_contains((string)$r['local'], 'conta/iniciativas/nova'), 'volta para o formulário');
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada gravado');
});

/* ========== Organizações ========== */

teste('http: organização cadastrada mostra que a representação está em análise', function () {
    $autor = criar_usuario();
    $nav = logar($autor);
    $d = array_map(fn($v) => $v === null ? '' : (string)$v, dados_organizacao(['nome' => 'Coletivo Cultural Teste']));
    unset($d['imagem']);
    $r = http($nav, 'POST', '/conta/organizacoes/nova', $d + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(303, $r['status']);
    $id = (int)val('SELECT MAX(id) FROM organizacoes');
    igual('pendente', comunidade_item('organizacao', $id)['status']);
    $c = http($nav, 'GET', '/conta/publicacoes?ver=organizacao')['corpo'];
    confere(str_contains($c, 'Coletivo Cultural Teste'));
    confere(str_contains($c, 'representação ainda não foi confirmada'), 'aviso de representação');
});
