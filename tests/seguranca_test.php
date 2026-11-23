<?php
/**
 * Correções da auditoria preliminar de segurança de 03/11/2026:
 * confirmação de e-mail, cadastro sem revelar e-mails existentes, limites de requisição,
 * sessões (inatividade e revogação), TLS obrigatório no SMTP e retenção de dados.
 * Roda com: php bin/testes.php seguranca
 */

/** Campos do formulário de cadastro. */
function form_cadastro(array $extra = []): array
{
    $l = local_teste();
    return $extra + [
        'responsavel' => 'Pessoa Nova de Teste', 'empresa' => 'Pessoa Nova de Teste Servicos', 'telefone' => '32999990000', 'whatsapp' => '32999990000',
        'instagram' => '', 'descricao' => 'Descrição curta do serviço de teste.', 'servico_id' => (string)val('SELECT id FROM servicos ORDER BY id LIMIT 1'),
        'estado_id' => (string)$l['estado_id'], 'cidade_id' => (string)$l['cidade_id'], 'atendimento' => 'cidade',
        'email' => 'nova' . random_int(1000, 99999) . '@teste.local', 'senha' => 'senha1234', 'senha2' => 'senha1234', 'lgpd' => '1',
    ];
}

/** Envia o cadastro pelo navegador e devolve a resposta. */
function cadastrar(array $nav, array $campos): array
{
    return http($nav, 'POST', '/cadastro', $campos + ['_csrf' => csrf($nav)]);
}

/* ========== Cadastro, confirmação de e-mail e enumeração ========== */

teste('seguranca: cadastro novo fica aguardando confirmação e não entra', function () {
    $nav = navegador();
    $f = form_cadastro();
    $r = cadastrar($nav, $f);
    igual(303, $r['status']);
    confere(str_ends_with((string)$r['local'], '/cadastro/enviado'), 'vai para a tela de confirmação: ' . $r['local']);
    $u = one('SELECT * FROM usuarios WHERE email = ?', [$f['email']]);
    igual('pendente', $u['status']);
    igual(null, $u['email_confirmado_em']);
    igual(1, (int)val('SELECT COUNT(*) FROM email_tokens WHERE usuario_id = ? AND usado = 0', [$u['id']]), 'link de confirmação criado');
    igual(303, http($nav, 'GET', '/conta')['status'], 'não ficou logado');
    $busca = http(logar(criar_usuario()), 'GET', '/buscar?q=' . rawurlencode('Pessoa Nova de Teste'))['corpo'];
    confere(!str_contains($busca, '/p/' . $u['id'] . '"'), 'não aparece nas buscas antes de confirmar');
    igual(404, http(logar(criar_usuario()), 'GET', '/p/' . $u['id'])['status'], 'perfil não abre antes de confirmar');
});

teste('seguranca: e-mail já cadastrado recebe a mesma resposta e nada é criado', function () {
    $existente = criar_usuario();
    $hashAntes = $existente['senha_hash'];
    $navNovo = navegador();
    $novo = cadastrar($navNovo, form_cadastro());
    $navExiste = navegador();
    $existe = cadastrar($navExiste, form_cadastro(['email' => $existente['email']]));
    igual($novo['status'], $existe['status'], 'mesmo status');
    igual($novo['local'], $existe['local'], 'mesmo destino');
    $telaNovo = preg_replace('/<meta name="csrf"[^>]+>|<strong>[^<]*@[^<]*<\/strong>/', '', http($navNovo, 'GET', '/cadastro/enviado')['corpo']);
    $telaExiste = preg_replace('/<meta name="csrf"[^>]+>|<strong>[^<]*@[^<]*<\/strong>/', '', http($navExiste, 'GET', '/cadastro/enviado')['corpo']);
    igual($telaNovo, $telaExiste, 'mesma tela, fora o e-mail digitado');
    igual(1, (int)val('SELECT COUNT(*) FROM usuarios WHERE email = ?', [$existente['email']]), 'nenhuma conta nova');
    igual($hashAntes, (string)val('SELECT senha_hash FROM usuarios WHERE id = ?', [$existente['id']]), 'senha da conta existente intacta');
});

teste('seguranca: conta não confirmada não entra, mesmo com a senha certa', function () {
    $f = form_cadastro();
    cadastrar(navegador(), $f);
    $nav = navegador();
    $r = http($nav, 'POST', '/entrar', ['_csrf' => csrf($nav), 'email' => $f['email'], 'senha' => 'senha1234']);
    confere(str_contains((string)$r['local'], 'confirmar-email/reenviar'), 'vai para pedir novo link');
    igual(303, http($nav, 'GET', '/conta')['status'], 'sem sessão');
});

teste('seguranca: link de confirmação ativa a conta, entra e não vale de novo', function () {
    $f = form_cadastro();
    cadastrar(navegador(), $f);
    $u = one('SELECT * FROM usuarios WHERE email = ?', [$f['email']]);
    $token = criar_token_confirmacao((int)$u['id']);
    $nav = navegador();
    $r = http($nav, 'GET', '/confirmar-email?t=' . $token);
    igual(303, $r['status']);
    $u = one('SELECT * FROM usuarios WHERE id = ?', [$u['id']]);
    igual('ativo', $u['status']);
    confere($u['email_confirmado_em'] !== null, 'data de confirmação');
    igual(200, http($nav, 'GET', '/conta')['status'], 'entrou');
    confere(str_contains(http(navegador(), 'GET', '/confirmar-email?t=' . $token)['corpo'], 'Link expirado'), 'link usado não vale');
    confere(str_contains(http(navegador(), 'GET', '/confirmar-email?t=../../etc')['corpo'], 'Link expirado'), 'token inválido');
});

teste('seguranca: link vencido não confirma', function () {
    $f = form_cadastro();
    cadastrar(navegador(), $f);
    $uid = (int)val('SELECT id FROM usuarios WHERE email = ?', [$f['email']]);
    $token = criar_token_confirmacao($uid);
    q('UPDATE email_tokens SET expira_em = NOW() - INTERVAL 1 MINUTE WHERE usuario_id = ?', [$uid]);
    confere(str_contains(http(navegador(), 'GET', '/confirmar-email?t=' . $token)['corpo'], 'Link expirado'));
    igual('pendente', (string)val('SELECT status FROM usuarios WHERE id = ?', [$uid]));
});

teste('seguranca: pedir novo link responde igual para qualquer e-mail', function () {
    $f = form_cadastro();
    cadastrar(navegador(), $f);
    $existe = http($n1 = navegador(), 'POST', '/confirmar-email/reenviar', ['_csrf' => csrf($n1), 'email' => $f['email']]);
    $naoExiste = http($n2 = navegador(), 'POST', '/confirmar-email/reenviar', ['_csrf' => csrf($n2), 'email' => 'ninguem@teste.local']);
    igual($existe['local'], $naoExiste['local'], 'mesmo destino');
    igual(2, (int)val('SELECT COUNT(*) FROM email_tokens WHERE usuario_id = (SELECT id FROM usuarios WHERE email = ?)', [$f['email']]), 'novo link criado só para quem existe');
});

teste('seguranca: administração confirma o e-mail à mão', function () {
    $f = form_cadastro();
    cadastrar(navegador(), $f);
    $uid = (int)val('SELECT id FROM usuarios WHERE email = ?', [$f['email']]);
    $adm = logar(criar_usuario('admin'));
    confere(str_contains(http($adm, 'GET', '/admin/usuarios?status=pendente')['corpo'], 'Aguardando e-mail'), 'filtro no painel');
    http($adm, 'POST', '/admin/usuarios/' . $uid, ['_csrf' => csrf($adm), 'acao' => 'confirmar_email']);
    igual('ativo', (string)val('SELECT status FROM usuarios WHERE id = ?', [$uid]));
});

teste('seguranca: com a confirmação desligada, o cadastro entra na hora como antes', function () {
    cfg_salvar(['cadastro_confirmar_email' => '0']);
    $nav = navegador();
    $f = form_cadastro();
    $r = cadastrar($nav, $f);
    igual('/', parse_url((string)$r['local'], PHP_URL_PATH));
    igual('ativo', (string)val('SELECT status FROM usuarios WHERE email = ?', [$f['email']]));
    igual(200, http($nav, 'GET', '/conta')['status']);
});

/* ========== Limites de requisição ========== */

teste('seguranca: limite de cadastros por conexão', function () {
    for ($i = 0; $i < 10; $i++) limite_consumir('cadastro', '127.0.0.1', 10, 60);
    $nav = navegador();
    $f = form_cadastro();
    $r = cadastrar($nav, $f);
    confere(str_ends_with((string)$r['local'], '/cadastro'), 'volta para o cadastro');
    igual(0, (int)val('SELECT COUNT(*) FROM usuarios WHERE email = ?', [$f['email']]), 'nada criado');
    confere(str_contains(http($nav, 'GET', '/cadastro')['corpo'], 'Muitos cadastros'), 'mensagem clara');
});

teste('seguranca: limite_consumir guarda só hash e respeita a janela', function () {
    igual(true, limite_consumir('teste', 'pessoa@teste.local', 2, 60));
    igual(true, limite_consumir('teste', 'pessoa@teste.local', 2, 60));
    igual(false, limite_consumir('teste', 'pessoa@teste.local', 2, 60), 'terceira passa do limite');
    igual(true, limite_consumir('teste', 'outra@teste.local', 2, 60), 'outra chave tem o próprio limite');
    igual(0, (int)val("SELECT COUNT(*) FROM limites_taxa WHERE chave LIKE '%@%'"), 'e-mail não fica guardado');
    q("UPDATE limites_taxa SET criado_em = NOW() - INTERVAL 2 HOUR WHERE acao = 'teste'");
    igual(true, limite_consumir('teste', 'pessoa@teste.local', 2, 60), 'janela passou');
});

teste('seguranca: pedir link de senha não bloqueia mais o login', function () {
    $u = criar_usuario();
    for ($i = 0; $i < 6; $i++) {
        $nav = navegador();
        http($nav, 'POST', '/esqueci-senha', ['_csrf' => csrf($nav), 'email' => $u['email']]);
    }
    logar($u); // falharia com "Muitas tentativas" na regra antiga
    igual(3, (int)val('SELECT COUNT(*) FROM senha_tokens WHERE usuario_id = ?', [$u['id']]), 'no máximo 3 links por hora');
});

teste('seguranca: limite de envios na Comunidade', function () {
    $u = criar_usuario();
    for ($i = 0; $i < 30; $i++) limite_consumir('comunidade_envio', (string)$u['id'], 30, 60);
    $nav = logar($u);
    $campos = array_map(fn($v) => $v === null ? '' : (string)$v, dados_iniciativa());
    http($nav, 'POST', '/conta/iniciativas/nova', $campos + ['_csrf' => csrf($nav), 'acao' => 'enviar']);
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'));
});

/* ========== Sessões ========== */

teste('seguranca: regra de sessão inválida', function () {
    $u = ['sessao_versao' => 3];
    $agora = time();
    igual(null, sessao_invalida($u, 3, $agora - 3600, $agora));
    igual('revogada', sessao_invalida($u, 2, $agora, $agora), 'senha mudou depois do login');
    igual('inativa', sessao_invalida($u, 3, $agora - 15 * 86400, $agora), 'mais de 14 dias sem uso');
    cfg_salvar(['sessao_inatividade_dias' => '30']);
    igual(null, sessao_invalida($u, 3, $agora - 15 * 86400, $agora), 'prazo configurável');
});

teste('seguranca: trocar a senha desconecta os outros aparelhos e mantém o atual', function () {
    $u = criar_usuario();
    $celular = logar($u);
    $computador = logar($u);
    http($computador, 'POST', '/conta/senha', ['_csrf' => csrf($computador), 'senha_atual' => 'senha1234', 'senha' => 'novasenha99', 'senha2' => 'novasenha99']);
    igual(200, http($computador, 'GET', '/conta')['status'], 'aparelho que trocou continua');
    igual(303, http($celular, 'GET', '/conta')['status'], 'outro aparelho saiu');
});

teste('seguranca: nova senha pelo link do e-mail desconecta todos os aparelhos', function () {
    $u = criar_usuario();
    $celular = logar($u);
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO senha_tokens (usuario_id, token_hash, expira_em) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)', [$u['id'], hash('sha256', $token)]);
    $nav = navegador();
    http($nav, 'POST', '/redefinir-senha?t=' . $token, ['_csrf' => csrf($nav), 't' => $token, 'senha' => 'outrasenha9', 'senha2' => 'outrasenha9']);
    igual(303, http($celular, 'GET', '/conta')['status'], 'sessão antiga encerrada');
});

teste('seguranca: senha definida pela administração e "sair dos outros aparelhos"', function () {
    $u = criar_usuario();
    $celular = logar($u);
    $adm = logar(criar_usuario('admin'));
    http($adm, 'POST', '/admin/usuarios/' . $u['id'], ['_csrf' => csrf($adm), 'acao' => 'senha', 'nova_senha' => 'senha1234']);
    igual(303, http($celular, 'GET', '/conta')['status'], 'senha nova da administração encerra a sessão');

    $a = logar($u);
    $b = logar($u);
    http($a, 'POST', '/conta/sessoes', ['_csrf' => csrf($a)]);
    igual(200, http($a, 'GET', '/conta')['status'], 'aparelho atual continua');
    igual(303, http($b, 'GET', '/conta')['status'], 'outro aparelho saiu');
});

/* ========== SMTP ========== */

teste('seguranca: se o STARTTLS falha, o SMTP não envia login nem mensagem', function () {
    $porta = 19000 + random_int(0, 999);
    $log = tempnam(sys_get_temp_dir(), 'smtp');
    $servidor = tempnam(sys_get_temp_dir(), 'srv') . '.php';
    // Servidor falso: aceita STARTTLS mas responde texto puro em vez de negociar TLS
    file_put_contents($servidor, '<?php
$s = stream_socket_server("tcp://127.0.0.1:' . $porta . '");
$c = stream_socket_accept($s, 10);
fwrite($c, "220 falso\r\n");
while (($l = fgets($c)) !== false) {
    file_put_contents("' . $log . '", $l, FILE_APPEND);
    if (stripos($l, "EHLO") === 0) fwrite($c, "250-falso\r\n250 STARTTLS\r\n");
    elseif (stripos($l, "STARTTLS") === 0) { fwrite($c, "220 vai\r\n"); fwrite($c, "isto nao e TLS\r\n"); }
    else fwrite($c, "250 ok\r\n");
}');
    $proc = proc_open([PHP_BINARY, $servidor], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    usleep(400000);
    $antes = $GLOBALS['CONFIG']['mail'] ?? [];
    $GLOBALS['CONFIG']['mail'] = ['from' => 'nao-responda@teste.local', 'from_name' => 'Teste', 'smtp_host' => '127.0.0.1', 'smtp_port' => $porta,
        'smtp_secure' => 'tls', 'smtp_user' => 'usuario', 'smtp_pass' => 'senha-secreta'];
    $ok = enviar_email('alguem@teste.local', 'Teste', '<p>oi</p>');
    $GLOBALS['CONFIG']['mail'] = $antes;
    proc_terminate($proc);
    $recebido = (string)file_get_contents($log);
    igual(false, $ok, 'envio falha');
    confere(str_contains($recebido, 'STARTTLS'), 'chegou a pedir STARTTLS');
    confere(!str_contains($recebido, 'AUTH') && !str_contains($recebido, base64_encode('senha-secreta')), 'login não foi enviado');
    confere(!str_contains($recebido, 'MAIL FROM'), 'mensagem não foi enviada');
});

teste('seguranca: falha ao ligar o TLS interrompe o envio', function () {
    [$cliente, $servidor] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    stream_set_timeout($cliente, 3);
    fwrite($servidor, "isto nao e TLS\r\n");
    lanca(RuntimeException::class, fn() => smtp_iniciar_tls($cliente));
});

teste('seguranca: login SMTP sem criptografia só para servidor local', function () {
    igual(true, smtp_host_local('localhost'));
    igual(true, smtp_host_local('127.0.0.1'));
    igual(false, smtp_host_local('smtp.exemplo.com'));
});

/* ========== Retenção ========== */

teste('seguranca: limpeza anonimiza contas excluídas depois do prazo e apaga a foto', function () {
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
    $antiga = criar_usuario();
    $foto = bin2hex(random_bytes(12)) . '.webp';
    file_put_contents(UPLOAD_DIR . '/' . $foto, 'x');
    q('UPDATE usuarios SET foto = ? WHERE id = ?', [$foto, $antiga['id']]);
    excluir_usuario((int)$antiga['id'], 'usuario', 'Teste de retenção');
    confere(is_file(APP_ROOT . '/storage/excluidos/' . $foto), 'foto guardada após excluir');
    q('UPDATE historico SET criado_em = NOW() - INTERVAL 200 DAY WHERE usuario_id = ?', [$antiga['id']]);

    $recente = criar_usuario();
    excluir_usuario((int)$recente['id'], 'usuario', 'Exclusão recente');

    $r = limpeza_retencao(180);
    igual(1, $r['contas_anonimizadas']);
    igual(1, $r['fotos_apagadas']);
    confere(!is_file(APP_ROOT . '/storage/excluidos/' . $foto), 'foto apagada');
    igual(0, (int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ? AND (dados IS NOT NULL OR ip IS NOT NULL)', [$antiga['id']]), 'sem dados pessoais');
    igual(0, (int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ? AND usuario_label LIKE ?', [$antiga['id'], '%' . $antiga['email'] . '%']), 'sem e-mail no rótulo');
    confere((int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ? AND dados IS NOT NULL', [$recente['id']]) > 0, 'exclusão recente continua guardada');
    igual(0, limpeza_retencao(180)['contas_anonimizadas'], 'rodar de novo não muda nada');
});

teste('seguranca: limpeza remove cadastros não confirmados há mais de 7 dias e registros vencidos', function () {
    $velho = form_cadastro();
    $novo = form_cadastro();
    cadastrar(navegador(), $velho);
    cadastrar(navegador(), $novo);
    q('UPDATE usuarios SET criado_em = NOW() - INTERVAL 8 DAY WHERE email = ?', [$velho['email']]);
    q("INSERT INTO senha_tokens (usuario_id, token_hash, expira_em) VALUES (?, ?, NOW() - INTERVAL 3 DAY)", [criar_usuario()['id'], str_repeat('a', 64)]);
    $r = limpeza_retencao(180);
    igual(1, $r['pendentes_removidos']);
    igual(0, (int)val('SELECT COUNT(*) FROM usuarios WHERE email = ?', [$velho['email']]), 'não confirmado há 8 dias removido');
    igual(1, (int)val('SELECT COUNT(*) FROM usuarios WHERE email = ?', [$novo['email']]), 'recente continua');
    confere($r['registros_vencidos'] >= 1, 'link vencido apagado');
});

teste('seguranca: limpeza apaga imagens antigas da Comunidade fora de envios em aberto', function () {
    if (!is_dir(COMUNIDADE_IMG_PENDENTE)) mkdir(COMUNIDADE_IMG_PENDENTE, 0775, true);
    $solta = bin2hex(random_bytes(12)) . '.webp';
    $emUso = bin2hex(random_bytes(12)) . '.webp';
    foreach ([$solta, $emUso] as $n) { file_put_contents(COMUNIDADE_IMG_PENDENTE . '/' . $n, 'x'); touch(COMUNIDADE_IMG_PENDENTE . '/' . $n, time() - 400 * 86400); }
    comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(['imagem' => $emUso]), true);
    $r = limpeza_retencao(180);
    igual(1, $r['imagens_comunidade']);
    confere(!is_file(COMUNIDADE_IMG_PENDENTE . '/' . $solta), 'imagem solta apagada');
    confere(is_file(COMUNIDADE_IMG_PENDENTE . '/' . $emUso), 'imagem de envio em análise mantida');
    @unlink(COMUNIDADE_IMG_PENDENTE . '/' . $emUso);
});

teste('seguranca: política de privacidade mostra o prazo configurado', function () {
    cfg_salvar(['retencao_excluidos_dias' => '180']);
    $c = http(navegador(), 'GET', '/privacidade')['corpo'];
    confere(str_contains($c, 'fica guardado por 180 dias'), 'prazo na política');
    confere(str_contains($c, 'não confirmam o e-mail em 7 dias'), 'cadastros não confirmados');
});
