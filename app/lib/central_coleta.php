<?php
/**
 * Central Política: coleta de notícias.
 *
 * - central_http_get(): cliente HTTP com proteção contra SSRF (só http/https, só o domínio permitido,
 *   IP conferido antes de conectar e fixado na conexão, sem seguir redirecionamento para outro lugar,
 *   limite de tamanho e de tempo).
 * - central_rss_ler(): lê RSS 2.0, Atom e a lista do GDELT, devolvendo só metadados em texto puro.
 * - central_url_normalizar() e central_titulo_hash(): base da detecção de repetidas.
 * - central_classificar(): categoria por palavras-chave (administráveis), com a da fonte como reserva.
 * - central_coletar(): roda as fontes no prazo; a falha de uma não interrompe as outras.
 *
 * Conteúdo externo é sempre tratado como dado: nada vindo de um feed é executado ou interpretado como instrução.
 */

final class CentralHttpErro extends RuntimeException
{
}

const CENTRAL_HTTP_MAX_BYTES = 3 * 1024 * 1024;
const CENTRAL_HTTP_TIMEOUT = 30;
const CENTRAL_HTTP_CONEXAO = 15;
const CENTRAL_RESUMO_MAX = 300;

/* ========== HTTP seguro ========== */

/** IP público? Recusa redes privadas, reservadas, loopback e link-local (IPv4 e IPv6). */
function central_ip_publico(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) return false;
    // Faixas que nem toda versão do PHP marca como reservadas
    $bin = @inet_pton($ip);
    if ($bin === false) return false;
    $faixas = ['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '224.0.0.0/3', '::/128', '::1/128', '::ffff:0:0/96', 'fc00::/7', 'fe80::/10', 'ff00::/8'];
    foreach ($faixas as $f) {
        [$rede, $bits] = explode('/', $f);
        $r = inet_pton($rede);
        if (strlen($r) !== strlen($bin)) continue;
        $bytes = intdiv((int)$bits, 8);
        $resto = (int)$bits % 8;
        if (substr($bin, 0, $bytes) !== substr($r, 0, $bytes)) continue;
        if ($resto === 0 || ((ord($bin[$bytes]) ^ ord($r[$bytes])) & (0xFF << (8 - $resto)) & 0xFF) === 0) return false;
    }
    return true;
}

/** Resolve o host. Nos testes, $GLOBALS['CENTRAL_DNS'] substitui a consulta real. */
function central_resolver(string $host): array
{
    if (filter_var($host, FILTER_VALIDATE_IP)) return [$host]; // IP escrito direto na URL: conferido como está
    if (isset($GLOBALS['CENTRAL_DNS']) && is_callable($GLOBALS['CENTRAL_DNS'])) return ($GLOBALS['CENTRAL_DNS'])($host);
    $ips = [];
    foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
        if (!empty($r['ip'])) $ips[] = $r['ip'];
        if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
    }
    return $ips;
}

/** O host é o domínio permitido ou um subdomínio dele? */
function central_host_permitido(string $host, string $dominio): bool
{
    $host = strtolower(rtrim($host, '.'));
    $dominio = strtolower(ltrim($dominio, '.'));
    return $dominio !== '' && ($host === $dominio || str_ends_with($host, '.' . $dominio));
}

/**
 * Confere uma URL antes de qualquer conexão. Retorna [host, porta, ips] ou lança CentralHttpErro.
 * Todos os IPs do domínio precisam ser públicos; IPv4 vem primeiro.
 * $dominios: lista de domínios aceitos (vazia = qualquer domínio público).
 */
function central_validar_url(string $url, array $dominios = []): array
{
    $p = parse_url($url);
    $esquema = strtolower($p['scheme'] ?? '');
    if (!in_array($esquema, ['http', 'https'], true)) throw new CentralHttpErro('Endereço recusado: só http e https.');
    if (!empty($p['user']) || !empty($p['pass'])) throw new CentralHttpErro('Endereço recusado: usuário e senha na URL.');
    $host = strtolower((string)($p['host'] ?? ''));
    if ($host === '') throw new CentralHttpErro('Endereço sem domínio.');
    $porta = (int)($p['port'] ?? ($esquema === 'https' ? 443 : 80));
    if (!in_array($porta, [80, 443], true)) throw new CentralHttpErro('Endereço recusado: porta não permitida.');
    if ($dominios && !array_filter($dominios, fn($d) => central_host_permitido($host, $d))) {
        throw new CentralHttpErro("Endereço recusado: $host não é um domínio permitido para esta fonte.");
    }
    $ips = central_resolver(trim($host, '[]'));
    if (!$ips) throw new CentralHttpErro("Não foi possível encontrar o endereço de $host.");
    foreach ($ips as $ip) {
        if (!central_ip_publico($ip)) throw new CentralHttpErro("Endereço recusado: $host aponta para uma rede interna.");
    }
    $ips = array_values(array_unique($ips));
    usort($ips, fn($a, $b) => (int)str_contains($a, ':') <=> (int)str_contains($b, ':'));
    return [$host, $porta, $ips];
}

/**
 * GET seguro. Retorna ['status', 'corpo', 'tipo', 'url'].
 * Redirecionamentos (no máximo 3) são seguidos à mão e conferidos de novo, sempre dentro dos mesmos domínios.
 * Nos testes, $GLOBALS['CENTRAL_HTTP'] recebe (url) e devolve a resposta falsa, depois de passar pelas mesmas conferências.
 */
function central_http_get(string $url, array $dominios = [], array $cabecalhos = []): array
{
    for ($saltos = 0; $saltos <= 3; $saltos++) {
        [$host, $porta, $ips] = central_validar_url($url, $dominios);

        if (isset($GLOBALS['CENTRAL_HTTP']) && is_callable($GLOBALS['CENTRAL_HTTP'])) {
            $r = ($GLOBALS['CENTRAL_HTTP'])($url) + ['status' => 200, 'corpo' => '', 'tipo' => '', 'local' => null];
        } else {
            if (!function_exists('curl_init')) throw new CentralHttpErro('A extensão curl do PHP não está instalada.');
            // Tenta até 3 endereços do mesmo servidor (todos já conferidos) se a conexão não sair
            foreach (array_slice($ips, 0, 3) as $tentativa => $ip) {
            $corpo = '';
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RESOLVE => ["$host:$porta:" . (str_contains($ip, ':') ? "[$ip]" : $ip)], // conecta no IP conferido
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT => CENTRAL_HTTP_TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => CENTRAL_HTTP_CONEXAO,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'EsquerdaIndica-CentralPolitica/1.0 (+' . (string)config('base_url') . ')',
                CURLOPT_HTTPHEADER => $cabecalhos,
                CURLOPT_ENCODING => '',
                CURLOPT_HEADER => false,
                CURLOPT_WRITEFUNCTION => function ($ch, $pedaco) use (&$corpo) {
                    $corpo .= $pedaco;
                    return strlen($corpo) > CENTRAL_HTTP_MAX_BYTES ? 0 : strlen($pedaco); // aborta se passar do limite
                },
            ]);
            $ok = curl_exec($c);
            $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            $tipo = (string)curl_getinfo($c, CURLINFO_CONTENT_TYPE);
            $local = curl_getinfo($c, CURLINFO_REDIRECT_URL) ?: null;
            $erro = curl_error($c);
            $errno = curl_errno($c);
            $conectou = (float)curl_getinfo($c, CURLINFO_CONNECT_TIME) > 0;
            curl_close($c);
            if ($ok === false) {
                if (strlen($corpo) > CENTRAL_HTTP_MAX_BYTES) throw new CentralHttpErro('Resposta maior que o limite permitido.');
                // Não conectou neste endereço: tenta o próximo. Qualquer outro erro encerra.
                if (!$conectou && in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT], true) && $tentativa < min(3, count($ips)) - 1) continue;
                throw new CentralHttpErro('Falha de conexão: ' . $erro);
            }
            $r = ['status' => $status, 'corpo' => $corpo, 'tipo' => $tipo, 'local' => $local];
            break;
            }
        }

        if (in_array($r['status'], [301, 302, 303, 307, 308], true) && !empty($r['local'])) {
            $url = (string)$r['local'];
            continue;
        }
        if ($r['status'] < 200 || $r['status'] >= 300) throw new CentralHttpErro('A fonte respondeu com erro ' . $r['status'] . '.');
        if (strlen((string)$r['corpo']) > CENTRAL_HTTP_MAX_BYTES) throw new CentralHttpErro('Resposta maior que o limite permitido.');
        return ['status' => $r['status'], 'corpo' => (string)$r['corpo'], 'tipo' => (string)$r['tipo'], 'url' => $url];
    }
    throw new CentralHttpErro('Redirecionamentos demais.');
}

/* ========== Texto, URLs e repetidas ========== */

/** Texto puro a partir de HTML de feed: sem tags, sem entidades, espaços normalizados, cortado com reticências. */
function central_texto(?string $html, int $max): string
{
    $t = html_entity_decode(strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', (string)$html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim(preg_replace('/\s+/u', ' ', $t));
    if (mb_strlen($t) > $max) $t = rtrim(mb_substr($t, 0, $max - 1)) . '…';
    return $t;
}

/**
 * Normaliza uma URL para comparar repetidas: esquema e domínio em minúsculas, sem porta padrão,
 * sem fragmento, sem parâmetros de rastreamento (utm_*, fbclid, gclid...), parâmetros em ordem e sem barra final.
 * Devolve null para endereços que não são http ou https.
 */
function central_url_normalizar(string $url): ?string
{
    $p = parse_url(trim($url));
    $esquema = strtolower($p['scheme'] ?? '');
    if (!in_array($esquema, ['http', 'https'], true) || empty($p['host'])) return null;
    $host = strtolower($p['host']);
    $porta = isset($p['port']) && !in_array((int)$p['port'], [80, 443], true) ? ':' . (int)$p['port'] : '';
    $caminho = $p['path'] ?? '/';
    if ($caminho !== '/' ) $caminho = rtrim($caminho, '/');
    $query = '';
    if (!empty($p['query'])) {
        parse_str($p['query'], $qs);
        foreach (array_keys($qs) as $k) {
            if (preg_match('/^(utm_|mc_|fbclid$|gclid$|igshid$|ref$|cmpid$)/i', (string)$k)) unset($qs[$k]);
        }
        ksort($qs);
        $query = $qs ? '?' . http_build_query($qs) : '';
    }
    return "$esquema://$host$porta$caminho$query";
}

/** Hash do título sem acentos, pontuação e maiúsculas: pega a mesma notícia publicada por mais de uma fonte. */
function central_titulo_hash(string $titulo): string
{
    $t = mb_strtolower(trim($titulo));
    $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return hash('sha256', trim(preg_replace('/\s+/', ' ', $t)));
}

/** Data de feed (RFC 822, ISO 8601 ou o formato do GDELT) no fuso da plataforma, ou null. */
function central_data(?string $s): ?string
{
    $s = trim((string)$s);
    if ($s === '') return null;
    if (preg_match('/^(\d{8})T(\d{6})Z$/', $s, $m)) $s = $m[1] . 'T' . $m[2] . 'Z'; // GDELT: 20261123T153000Z
    try {
        $d = new DateTime($s);
    } catch (Throwable $e) {
        return null;
    }
    $d->setTimezone(new DateTimeZone(date_default_timezone_get()));
    // Datas no futuro distante ou muito antigas são descartadas (feed com erro)
    if ($d->getTimestamp() > time() + 2 * 86400 || $d->getTimestamp() < strtotime('2000-01-01')) return null;
    return $d->format('Y-m-d H:i:s');
}

/* ========== Leitura dos feeds ========== */

/**
 * Lê um feed e devolve itens ['titulo', 'link', 'data', 'resumo'] em texto puro.
 * Aceita RSS 2.0, Atom e a resposta JSON de lista de artigos do GDELT. Entidades externas nunca são carregadas.
 */
function central_rss_ler(string $conteudo, string $tipo = 'rss'): array
{
    if ($tipo === 'gdelt') {
        $j = json_decode($conteudo, true);
        if (!is_array($j)) throw new CentralHttpErro('Resposta do GDELT não é JSON válido.');
        return array_map(fn($a) => [
            'titulo' => central_texto($a['title'] ?? '', 300),
            'link' => (string)($a['url'] ?? ''),
            'data' => central_data($a['seendate'] ?? null),
            'resumo' => '',
        ], is_array($j['articles'] ?? null) ? $j['articles'] : []);
    }

    $anterior = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($conteudo, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    if ($xml === false) throw new CentralHttpErro('O feed não é um XML válido.');

    $itens = [];
    if (isset($xml->channel->item)) {
        foreach ($xml->channel->item as $i) {
            $dc = $i->children('http://purl.org/dc/elements/1.1/');
            $itens[] = [
                'titulo' => central_texto((string)$i->title, 300),
                'link' => trim((string)$i->link),
                'data' => central_data((string)($i->pubDate ?: $dc->date)),
                'resumo' => central_texto((string)$i->description, CENTRAL_RESUMO_MAX),
            ];
        }
    } elseif ($xml->getName() === 'feed') {
        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        foreach ($xml->children('http://www.w3.org/2005/Atom')->entry as $e) {
            $e = $e->children('http://www.w3.org/2005/Atom');
            $link = '';
            foreach ($e->link as $l) {
                $at = $l->attributes();
                $rel = (string)($at['rel'] ?? '');
                if ($rel === '' || $rel === 'alternate') { $link = (string)($at['href'] ?? ''); break; }
            }
            $itens[] = [
                'titulo' => central_texto((string)$e->title, 300),
                'link' => trim($link),
                'data' => central_data((string)($e->published ?: $e->updated)),
                'resumo' => central_texto((string)($e->summary ?: $e->content), CENTRAL_RESUMO_MAX),
            ];
        }
    } else {
        throw new CentralHttpErro('Formato de feed não reconhecido.');
    }
    return $itens;
}

/* ========== Classificação ========== */

function central_sem_acento(string $t): string
{
    return strtr(mb_strtolower($t), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
}

/**
 * Escolhe a categoria pelas palavras-chave de cada uma: ocorrência no título vale 2, no resumo vale 1.
 * Empate ou nenhuma ocorrência: fica a categoria padrão da fonte (pode ser null). Retorna [categoria_id, automatica].
 */
function central_classificar(string $titulo, string $resumo, ?int $padrao): array
{
    $t = ' ' . central_sem_acento($titulo) . ' ';
    $r = ' ' . central_sem_acento($resumo) . ' ';
    $melhor = null;
    $pontosMelhor = 0;
    $empate = false;
    foreach (all('SELECT id, palavras_chave FROM cp_categorias WHERE ativo = 1 ORDER BY ordem, id') as $c) {
        $pontos = 0;
        foreach (array_filter(array_map('trim', explode(',', (string)$c['palavras_chave']))) as $p) {
            $re = '/(?<![a-z0-9])' . preg_quote(central_sem_acento($p), '/') . '(?![a-z0-9])/u';
            $pontos += 2 * preg_match_all($re, $t) + preg_match_all($re, $r);
        }
        if ($pontos > $pontosMelhor) { $melhor = (int)$c['id']; $pontosMelhor = $pontos; $empate = false; }
        elseif ($pontos > 0 && $pontos === $pontosMelhor) $empate = true;
    }
    if (!$melhor || $empate) return [$padrao, true];
    return [$melhor, true];
}

/* ========== Coleta ========== */

/**
 * Guarda os itens de uma fonte. Ignora itens sem título, com link fora do domínio da fonte ou já coletados.
 * Mesmo título de outra fonte em até 3 dias: guarda como repetida (arquivada e ligada à original).
 * Retorna quantas notícias novas entraram para a curadoria.
 */
function central_guardar_itens(array $fonte, array $itens, int $limite = 50): int
{
    $novas = 0;
    foreach (array_slice($itens, 0, $limite) as $i) {
        $url = central_url_normalizar((string)$i['link']);
        if (!$url || $i['titulo'] === '') continue;
        // Link fora do domínio da fonte é descartado (feed adulterado ou link de propaganda). GDELT aponta para vários veículos.
        if ($fonte['tipo'] !== 'gdelt' && !central_host_permitido((string)parse_url($url, PHP_URL_HOST), $fonte['dominio'])) continue;
        $uh = hash('sha256', $url);
        if (val('SELECT id FROM cp_noticias WHERE url_hash = ?', [$uh])) continue;

        $th = central_titulo_hash($i['titulo']);
        $original = val('SELECT id FROM cp_noticias WHERE titulo_hash = ? AND duplicada_de IS NULL
            AND COALESCE(publicado_original_em, coletado_em) BETWEEN COALESCE(?, NOW()) - INTERVAL 3 DAY AND COALESCE(?, NOW()) + INTERVAL 3 DAY
            ORDER BY id LIMIT 1', [$th, $i['data'], $i['data']]);
        [$cat] = central_classificar($i['titulo'], $i['resumo'], $fonte['categoria_padrao_id'] !== null ? (int)$fonte['categoria_padrao_id'] : null);

        q('INSERT INTO cp_noticias (fonte_id, url, url_hash, titulo, titulo_hash, resumo, publicado_original_em, categoria_id, categoria_auto, status, duplicada_de)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)', [
            $fonte['id'], mb_substr($url, 0, 700), $uh, $i['titulo'], $th, $i['resumo'] !== '' ? $i['resumo'] : null, $i['data'], $cat,
            $original ? 'arquivada' : 'coletada', $original ?: null,
        ]);
        $id = (int)db()->lastInsertId();
        if ($original) {
            central_registrar_decisao($id, null, null, 'repetida', 'coletada', 'arquivada', 'Mesma notícia já coletada de outra fonte (#' . $original . ').');
        } else {
            $novas++;
        }
    }
    return $novas;
}

/** Coleta uma fonte. Em caso de falha, registra o erro e adia a próxima tentativa (espera cada vez maior). */
function central_coletar_fonte(array $fonte): array
{
    $inicio = date('Y-m-d H:i:s');
    try {
        $r = central_http_get($fonte['endpoint'], $fonte['tipo'] === 'gdelt' ? ['gdeltproject.org'] : [$fonte['dominio']]);
        $itens = central_rss_ler($r['corpo'], $fonte['tipo']);
        $novas = central_guardar_itens($fonte, $itens);
        $freq = max(15, (int)$fonte['frequencia_min']);
        q('UPDATE cp_fontes SET ultima_coleta_em = NOW(), ultima_coleta_ok_em = NOW(), proxima_coleta_em = NOW() + INTERVAL ? MINUTE,
            falhas_seguidas = 0, ultimo_erro = NULL WHERE id = ?', [$freq, $fonte['id']]);
        q("INSERT INTO cp_sincronizacoes (tipo, alvo, inicio, fim, status, itens, mensagem) VALUES ('coleta', ?, ?, NOW(), 'ok', ?, ?)",
            [$fonte['nome'], $inicio, $novas, count($itens) . ' itens no feed']);
        return ['ok' => true, 'novas' => $novas, 'itens' => count($itens)];
    } catch (Throwable $e) {
        $falhas = (int)$fonte['falhas_seguidas'] + 1;
        // Espera dobra a cada falha, até 24 horas. Depois de 10 falhas seguidas a fonte é pausada.
        $espera = min(24 * 60, max(15, (int)$fonte['frequencia_min']) * (2 ** min($falhas, 6)));
        $msg = mb_substr($e instanceof CentralHttpErro ? $e->getMessage() : 'Erro inesperado: ' . $e->getMessage(), 0, 255);
        q('UPDATE cp_fontes SET ultima_coleta_em = NOW(), proxima_coleta_em = NOW() + INTERVAL ? MINUTE, falhas_seguidas = ?, ultimo_erro = ?,
            status = IF(? >= 10, \'pausada\', status) WHERE id = ?', [$espera, $falhas, $msg, $falhas, $fonte['id']]);
        if ($falhas >= 10) central_registrar_decisao(null, (int)$fonte['id'], null, 'fonte_pausada', 'ativa', 'pausada', 'Pausada automaticamente depois de 10 falhas seguidas: ' . $msg);
        q("INSERT INTO cp_sincronizacoes (tipo, alvo, inicio, fim, status, itens, mensagem) VALUES ('coleta', ?, ?, NOW(), 'erro', 0, ?)",
            [$fonte['nome'], $inicio, $msg]);
        return ['ok' => false, 'erro' => $msg];
    }
}

/**
 * Roda todas as fontes ativas cujo prazo chegou (ou uma fonte específica, com $forcar).
 * Retorna um resumo por fonte.
 */
function central_coletar(?int $fonteId = null, bool $forcar = false): array
{
    $w = $fonteId ? 'id = ?' : "status = 'ativa' AND (proxima_coleta_em IS NULL OR proxima_coleta_em <= NOW())";
    $fontes = all("SELECT * FROM cp_fontes WHERE $w ORDER BY id", $fonteId ? [$fonteId] : []);
    $r = [];
    foreach ($fontes as $f) {
        if ($f['status'] === 'bloqueada' || ($f['status'] !== 'ativa' && !$forcar)) continue;
        $r[$f['nome']] = central_coletar_fonte($f);
    }
    return $r;
}
