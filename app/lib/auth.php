<?php

function usuario_atual(): ?array
{
    static $carregado = false, $u = null;
    if ($carregado) return $u;
    $carregado = true;
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return null;
    $u = one('SELECT * FROM usuarios WHERE id = ?', [$id]);
    if (!$u || $u['status'] !== 'ativo') {
        if ($u && $u['status'] === 'bloqueado') flash('erro', 'Sua conta foi bloqueada pela administração.');
        unset($_SESSION['uid'], $_SESSION['sv'], $_SESSION['visto']);
        $u = null;
        return $u;
    }

    // Sessões abertas antes desta regra existir são adotadas uma vez, sem derrubar todo mundo
    if (!isset($_SESSION['sv'])) $_SESSION['sv'] = (int)($u['sessao_versao'] ?? 1);
    if (!isset($_SESSION['visto'])) $_SESSION['visto'] = time();

    $motivo = sessao_invalida($u, (int)$_SESSION['sv'], (int)$_SESSION['visto'], time());
    if ($motivo) {
        flash('erro', $motivo === 'inativa'
            ? 'Por segurança, sua sessão foi encerrada depois de um tempo sem uso. Entre de novo.'
            : 'Sua sessão foi encerrada porque a senha mudou ou você saiu dos outros aparelhos. Entre de novo.');
        unset($_SESSION['uid'], $_SESSION['sv'], $_SESSION['visto']);
        $u = null;
        return $u;
    }
    $_SESSION['visto'] = time();
    return $u;
}

/**
 * A sessão ainda vale? Retorna null se vale, 'revogada' se a senha mudou (ou a pessoa saiu dos
 * outros aparelhos) depois do login, ou 'inativa' se ficou parada mais que sessao_inatividade_dias.
 */
function sessao_invalida(array $u, int $versaoSessao, int $vistoEm, int $agora): ?string
{
    if ($versaoSessao !== (int)($u['sessao_versao'] ?? 1)) return 'revogada';
    $dias = max(1, (int)cfg('sessao_inatividade_dias'));
    if ($agora - $vistoEm > $dias * 86400) return 'inativa';
    return null;
}

/**
 * Encerra as sessões da pessoa em todos os aparelhos. Se for a própria pessoa logada agora,
 * a sessão atual continua valendo (ela acabou de provar quem é).
 */
function encerrar_sessoes(int $uid, bool $manterAtual = true): void
{
    q('UPDATE usuarios SET sessao_versao = sessao_versao + 1 WHERE id = ?', [$uid]);
    if ($manterAtual && PHP_SAPI !== 'cli' && (int)($_SESSION['uid'] ?? 0) === $uid) {
        $_SESSION['sv'] = (int)val('SELECT sessao_versao FROM usuarios WHERE id = ?', [$uid]);
        session_regenerate_id(true);
    }
}

function eh_admin(): bool
{
    $u = usuario_atual();
    return $u && $u['papel'] === 'admin';
}

function exigir_login(): array
{
    $u = usuario_atual();
    if (!$u) {
        $_SESSION['depois_login'] = $_SERVER['REQUEST_URI'] ?? url('/');
        redirect('entrar');
    }
    return $u;
}

function exigir_admin(): array
{
    $u = exigir_login();
    if ($u['papel'] !== 'admin') nao_encontrado();
    return $u;
}

function fazer_login(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)val('SELECT sessao_versao FROM usuarios WHERE id = ?', [$u['id']]);
    $_SESSION['visto'] = time();
    q('UPDATE usuarios SET ultimo_login_em = NOW() WHERE id = ?', [$u['id']]);
}

function fazer_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Limita tentativas de login: 6 erros em 15 minutos por IP ou por e-mail */
function login_bloqueado(string $email): bool
{
    q('DELETE FROM tentativas_login WHERE criado_em < NOW() - INTERVAL 1 DAY');
    $porIp = (int)val('SELECT COUNT(*) FROM tentativas_login WHERE ip = ? AND criado_em > NOW() - INTERVAL 15 MINUTE', [ip()]);
    $porEmail = (int)val('SELECT COUNT(*) FROM tentativas_login WHERE email = ? AND criado_em > NOW() - INTERVAL 15 MINUTE', [$email]);
    return $porIp >= 12 || $porEmail >= 6;
}

function registrar_falha_login(string $email): void
{
    q('INSERT INTO tentativas_login (ip, email) VALUES (?, ?)', [ip(), mb_substr($email, 0, 190)]);
}

function limpar_falhas_login(string $email): void
{
    q('DELETE FROM tentativas_login WHERE email = ?', [$email]);
}

/* ========== Limite de requisições por ação ========== */

/**
 * Registra uma tentativa da ação e diz se ainda está dentro do limite.
 * $chave é o que se quer limitar (IP, e-mail, conta) e é guardada só como hash.
 * Retorna false quando o limite de $max tentativas em $minutos já foi atingido (e não registra).
 */
function limite_consumir(string $acao, string $chave, int $max, int $minutos): bool
{
    $h = hash('sha256', $acao . '|' . mb_strtolower($chave));
    $n = (int)val('SELECT COUNT(*) FROM limites_taxa WHERE acao = ? AND chave = ? AND criado_em > NOW() - INTERVAL ? MINUTE', [$acao, $h, $minutos]);
    if ($n >= $max) return false;
    q('INSERT INTO limites_taxa (acao, chave) VALUES (?, ?)', [$acao, $h]);
    return true;
}

/* ========== Confirmação de e-mail ========== */

function confirmacao_email_ligada(): bool
{
    return cfg('cadastro_confirmar_email') === '1';
}

/** Cria um link de confirmação (vale 48 horas) e devolve o token. Links anteriores deixam de valer. */
function criar_token_confirmacao(int $uid): string
{
    $token = bin2hex(random_bytes(32));
    q('UPDATE email_tokens SET usado = 1 WHERE usuario_id = ?', [$uid]);
    q('INSERT INTO email_tokens (usuario_id, token_hash, expira_em) VALUES (?, ?, NOW() + INTERVAL 48 HOUR)', [$uid, hash('sha256', $token)]);
    return $token;
}

function enviar_confirmacao_email(array $u): bool
{
    $link = url_absoluta('confirmar-email') . '?t=' . criar_token_confirmacao((int)$u['id']);
    $html = email_modelo(
        'Confirme seu e-mail',
        'Falta pouco para entrar no Esquerda Indica. Confirme que este e-mail é seu pelo botão abaixo. O link vale por 48 horas. Se você não fez este cadastro, ignore esta mensagem.',
        'Confirmar e-mail',
        $link
    );
    return enviar_email($u['email'], 'Confirme seu e-mail | Esquerda Indica', $html);
}

/**
 * Avisa quem já tem conta que alguém tentou cadastrar o mesmo e-mail. A tela de cadastro
 * mostra a mesma resposta nos dois casos, para não revelar quem faz parte da rede.
 */
function avisar_email_ja_cadastrado(string $email): void
{
    $html = email_modelo(
        'Você já tem uma conta',
        'Alguém tentou criar uma conta no Esquerda Indica com este e-mail. Se foi você, é só entrar com sua senha ou criar uma nova pelo link abaixo. Se não foi você, ignore esta mensagem: nada mudou na sua conta.',
        'Recuperar senha',
        url_absoluta('esqueci-senha')
    );
    enviar_email($email, 'Tentativa de cadastro | Esquerda Indica', $html);
}

/** Confirma o e-mail pelo token do link. Devolve a conta confirmada, ou null se o link não vale mais. */
function confirmar_email_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    return transacao(function () use ($token) {
        $t = one('SELECT * FROM email_tokens WHERE token_hash = ? AND usado = 0 AND expira_em > NOW() FOR UPDATE', [hash('sha256', $token)]);
        if (!$t) return null;
        $u = one('SELECT * FROM usuarios WHERE id = ?', [$t['usuario_id']]);
        if (!$u || $u['status'] === 'bloqueado') return null;
        q('UPDATE email_tokens SET usado = 1 WHERE usuario_id = ?', [$u['id']]);
        q("UPDATE usuarios SET email_confirmado_em = COALESCE(email_confirmado_em, NOW()),
            status = IF(status = 'pendente', 'ativo', status) WHERE id = ?", [$u['id']]);
        return one('SELECT * FROM usuarios WHERE id = ?', [$u['id']]);
    });
}
