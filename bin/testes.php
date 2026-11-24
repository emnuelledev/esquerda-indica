<?php
/**
 * Testes automatizados, em PHP puro e sem dependências.
 *   php bin/testes.php              roda todos os arquivos tests/*_test.php
 *   php bin/testes.php comunidade   roda só os arquivos com "comunidade" no nome
 *
 * Usa um banco SEPARADO, informado em app/config.php na chave 'db_teste' (mesmo formato de 'db').
 * O nome desse banco precisa terminar em _teste: todas as tabelas dele são apagadas e recriadas
 * a cada execução. O banco de 'db' nunca é tocado.
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';

$teste = config('db_teste');
if (!is_array($teste) || !preg_match('/_teste$/', (string)($teste['name'] ?? ''))) {
    fwrite(STDERR, "Configure 'db_teste' em app/config.php com um banco cujo nome termine em _teste.\n");
    exit(2);
}
if ($teste['name'] === config('db.name') && ($teste['host'] ?? '') === config('db.host')) {
    fwrite(STDERR, "O banco de teste não pode ser o mesmo banco do app.\n");
    exit(2);
}
$GLOBALS['CONFIG']['db'] = $teste;

/* ========== Mini biblioteca de testes ========== */

$GLOBALS['TESTES'] = [];
$GLOBALS['FALHAS'] = [];

function teste(string $nome, callable $fn): void
{
    $GLOBALS['TESTES'][] = [$nome, $fn];
}

final class FalhaTeste extends RuntimeException
{
}

function confere(bool $condicao, string $mensagem = 'condição falsa'): void
{
    if (!$condicao) throw new FalhaTeste($mensagem);
}

function igual($esperado, $obtido, string $mensagem = ''): void
{
    if ($esperado !== $obtido) {
        throw new FalhaTeste(($mensagem ? "$mensagem: " : '') . 'esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true));
    }
}

/** Confere que a função lança a exceção indicada. Devolve a exceção para outras conferências. */
function lanca(string $classe, callable $fn, string $mensagem = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $classe) return $e;
        throw new FalhaTeste(($mensagem ? "$mensagem: " : '') . "esperava $classe, veio " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new FalhaTeste(($mensagem ? "$mensagem: " : '') . "esperava $classe, nada foi lançado");
}

/* ========== Banco de teste ========== */

function testes_recriar_banco(): void
{
    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (all('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $r) {
        db()->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', $r['t']) . '`');
    }
    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
    foreach (['01_estrutura.sql', '02_estados_cidades.sql', '03_servicos.sql'] as $arq) {
        foreach (comandos_sql((string)file_get_contents(APP_ROOT . '/database/' . $arq)) as $cmd) db()->exec($cmd);
    }
    aplicar_migracoes();
}

/** Estado limpo antes de cada teste: sem usuários, sem conteúdo da Comunidade, configuração padrão. */
function testes_limpar(): void
{
    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['comunidade_revisoes', 'organizacao_membros', 'eventos', 'iniciativas', 'organizacoes', 'historico', 'vagas', 'solicitacoes',
        'email_tokens', 'senha_tokens', 'tentativas_login', 'limites_taxa', 'usuarios',
        'cp_evidencias', 'cp_afirmacoes', 'cp_decisoes', 'cp_noticias', 'cp_api_cache', 'cp_votacoes', 'cp_sincronizacoes', 'usuario_permissoes',
        'avisos', 'avisos_vistos', 'favoritos', 'recomendacoes', 'avisos_preferencias', 'perfil_visitas', 'chamada_inscricoes', 'chamadas'] as $t) {
        db()->exec("DELETE FROM $t");
    }
    // Fontes criadas pelos testes (domínios .teste); as fontes da migração ficam
    db()->exec("DELETE FROM cp_fontes WHERE dominio LIKE '%.teste'");
    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
    // Central Política: sem respostas falsas pendentes de outro teste
    unset($GLOBALS['CENTRAL_DNS'], $GLOBALS['CENTRAL_HTTP']);
    @unlink(sys_get_temp_dir() . '/ei_central_fake.json');
    unset($GLOBALS['CONFIG']['central']);
    $padrao = [];
    foreach (CONFIG_PADRAO as $k => $v) $padrao[$k] = $v;
    cfg_salvar($padrao);
}

/* ========== Dados de apoio ========== */

function criar_usuario(string $papel = 'usuario', string $status = 'ativo'): array
{
    static $n = 0;
    $n++;
    // Senha de todas as contas de teste: senha1234 (custo baixo só para os testes serem rápidos)
    static $hash = null;
    $hash ??= password_hash('senha1234', PASSWORD_BCRYPT, ['cost' => 4]);
    q("INSERT INTO usuarios (email, senha_hash, papel, status, responsavel, lgpd_aceite_em) VALUES (?, ?, ?, ?, ?, NOW())",
        ["pessoa$n@teste.local", $hash, $papel, $status, "Pessoa $n"]);
    return one('SELECT * FROM usuarios WHERE id = ?', [(int)db()->lastInsertId()]);
}

function local_teste(): array
{
    return one('SELECT c.id AS cidade_id, c.estado_id FROM cidades c ORDER BY c.id LIMIT 1');
}

function categoria_teste(): int
{
    return (int)val('SELECT id FROM comunidade_categorias ORDER BY id LIMIT 1');
}

function dados_organizacao(array $extra = []): array
{
    return $extra + local_teste() + [
        'nome' => 'Coletivo de Teste', 'natureza' => 'coletivo', 'resumo' => 'Resumo da organização de teste.',
        'descricao' => 'Descrição completa da organização de teste, com o que ela faz e como participar.', 'categoria_id' => categoria_teste(),
        'abrangencia' => 'local', 'imagem' => null, 'site' => 'https://exemplo.org', 'instagram' => null,
        'email_publico' => null, 'telefone_publico' => null, 'link_extra' => null,
    ];
}

function dados_iniciativa(array $extra = []): array
{
    return $extra + local_teste() + [
        'nome' => 'Horta Comunitária', 'resumo' => 'Resumo da iniciativa de teste.',
        'descricao' => 'Descrição completa da iniciativa de teste, com o que ela faz e como participar.', 'categoria_id' => categoria_teste(),
        'abrangencia' => 'local', 'imagem' => null, 'organizacao_id' => null, 'site' => null, 'instagram' => null,
        'email_publico' => null, 'link_participacao' => 'https://exemplo.org/participe',
    ];
}

function dados_evento(array $extra = []): array
{
    return $extra + local_teste() + [
        'nome' => 'Roda de Conversa', 'descricao' => 'Descrição completa do evento de teste, com a programação e como participar.', 'categoria_id' => categoria_teste(),
        'inicio_em' => date('Y-m-d H:i:s', strtotime('+7 days 19:00')), 'fim_em' => null, 'fuso' => 'America/Sao_Paulo',
        'modalidade' => 'presencial', 'local_publico' => 'Praça Central', 'link_inscricao' => 'https://exemplo.org/inscricao',
        'imagem' => null, 'organizacao_id' => null, 'iniciativa_id' => null,
    ];
}

/** Ids visíveis ao público para um tipo (mesma condição usada pelas listagens). */
function ids_publicos(string $tipo): array
{
    $t = comunidade_tipo($tipo);
    return array_map('intval', array_column(all("SELECT x.id FROM {$t['tabela']} x WHERE " . comunidade_sql_visivel('x') . ' ORDER BY x.id'), 'id'));
}

/** Revisão pendente mais recente de um item. */
function revisao_pendente(string $tipo, int $id): int
{
    $col = comunidade_tipo($tipo)['coluna'];
    return (int)val("SELECT id FROM comunidade_revisoes WHERE $col = ? AND status = 'pendente' ORDER BY id DESC LIMIT 1", [$id]);
}

/* ========== Testes de HTTP (o app de verdade, num servidor embutido) ========== */

/** Sobe o servidor embutido uma única vez, com o banco de teste. Devolve o endereço base. */
function servidor_teste(): string
{
    static $base = null;
    if ($base) return $base;
    $porta = 18000 + random_int(0, 999);
    $cmd = [PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', APP_ROOT . '/public', APP_ROOT . '/tests/servidor.php'];
    $proc = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Não foi possível subir o servidor de teste.');
    register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
    $base = "http://127.0.0.1:$porta";
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', $porta)) return $base;
        usleep(100000);
    }
    throw new RuntimeException('O servidor de teste não respondeu.');
}

/** Um "navegador": guarda os cookies da sessão entre as requisições. */
function navegador(): array
{
    return ['cookies' => tempnam(sys_get_temp_dir(), 'ei')];
}

/**
 * Faz uma requisição e devolve ['status', 'corpo', 'local' (Location)]. Não segue redirecionamentos.
 * $dados é enviado como formulário; arquivos com CURLFile.
 */
function http(array $nav, string $metodo, string $caminho, array $dados = []): array
{
    $c = curl_init(servidor_teste() . $caminho);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_COOKIEJAR => $nav['cookies'],
        CURLOPT_COOKIEFILE => $nav['cookies'],
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($metodo === 'POST') {
        curl_setopt($c, CURLOPT_POST, true);
        $temArquivo = (bool)array_filter($dados, fn($v) => $v instanceof CURLFile);
        curl_setopt($c, CURLOPT_POSTFIELDS, $temArquivo ? $dados : http_build_query($dados));
    }
    $resp = (string)curl_exec($c);
    $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $tamCab = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE);
    curl_close($c);
    $cab = substr($resp, 0, $tamCab);
    $local = preg_match('/^Location:\s*(\S+)/mi', $cab, $m) ? $m[1] : null;
    return ['status' => $status, 'corpo' => substr($resp, $tamCab), 'local' => $local, 'cabecalho' => $cab];
}

/** Token CSRF da sessão do navegador (lido da meta tag do layout). */
function csrf(array $nav): string
{
    $r = http($nav, 'GET', '/privacidade');
    if (!preg_match('/<meta name="csrf" content="([^"]+)"/', $r['corpo'], $m)) throw new FalhaTeste('Token CSRF não encontrado');
    return html_entity_decode($m[1]);
}

/** Navegador já logado com a conta indicada (senha de teste: senha1234). */
function logar(array $u): array
{
    $nav = navegador();
    $r = http($nav, 'POST', '/entrar', ['_csrf' => csrf($nav), 'email' => $u['email'], 'senha' => 'senha1234']);
    if ($r['status'] !== 303 || str_contains((string)$r['local'], 'entrar')) throw new FalhaTeste('Login falhou para ' . $u['email']);
    return $nav;
}

/* ========== Execução ========== */

$filtro = $argv[1] ?? '';
$arquivos = glob(APP_ROOT . '/tests/*_test.php') ?: [];
sort($arquivos, SORT_STRING);
if ($filtro !== '') $arquivos = array_values(array_filter($arquivos, fn($a) => str_contains(basename($a), $filtro)));

echo "Preparando o banco de teste {$teste['name']}...\n";
testes_recriar_banco();

foreach ($arquivos as $arq) require $arq;

$ok = 0;
foreach ($GLOBALS['TESTES'] as [$nome, $fn]) {
    testes_limpar();
    try {
        $fn();
        $ok++;
        echo "  ok    $nome\n";
    } catch (Throwable $e) {
        $GLOBALS['FALHAS'][] = $nome;
        echo "  FALHA $nome\n        " . get_class($e) . ': ' . $e->getMessage() . "\n";
        if (!$e instanceof FalhaTeste) echo '        em ' . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

$total = count($GLOBALS['TESTES']);
$falhas = count($GLOBALS['FALHAS']);
echo "\n$ok de $total testes passaram" . ($falhas ? ", $falhas falharam." : '.') . "\n";
exit($falhas ? 1 : 0);
