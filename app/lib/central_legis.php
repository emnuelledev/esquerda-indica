<?php
/**
 * Central Política: dados legislativos da Câmara dos Deputados e do Senado Federal.
 *
 * APIs oficiais, gratuitas e sem chave (conferidas em 23/11/2026):
 * - Câmara: https://dadosabertos.camara.leg.br/api/v2/ (proposicoes, tramitacoes, autores, votacoes, votos)
 * - Senado: https://legis.senado.leg.br/dadosabertos/ (processo, votacao)
 *
 * Regras:
 * - Os dados de cada Casa são normalizados para as mesmas telas, mas os campos próprios de cada uma são mantidos.
 * - Nada é inventado: campo ausente na API aparece como "não informado" e entra em 'limitacoes'.
 * - O resultado de uma votação nunca é tratado como situação final do projeto.
 * - Respostas ficam em cache. Se a API falhar, a última resposta guardada é usada e marcada como desatualizada.
 */

const CAMARA_API = 'https://dadosabertos.camara.leg.br/api/v2/';
const SENADO_API = 'https://legis.senado.leg.br/dadosabertos/';
const CENTRAL_CASAS = ['camara' => 'Câmara dos Deputados', 'senado' => 'Senado Federal'];
const CAMARA_MAX_PAGINAS = 10; // 100 votações por página: até 1000 por sincronização
const CENTRAL_TIPOS_PROPOSICAO = ['PL' => 'Projeto de Lei', 'PLP' => 'Projeto de Lei Complementar', 'PEC' => 'Proposta de Emenda à Constituição',
    'MPV' => 'Medida Provisória', 'PDL' => 'Projeto de Decreto Legislativo'];

/* ========== Acesso às APIs, com cache ========== */

/**
 * GET em JSON numa API oficial, com cache por $ttl segundos.
 * Retorna ['dados' => array, 'buscado_em' => data, 'desatualizado' => bool]. Lança CentralHttpErro se não houver nem API nem cache.
 */
function central_api_json(string $url, int $ttl = 21600): array
{
    $chave = hash('sha256', $url);
    $cache = one('SELECT * FROM cp_api_cache WHERE chave = ?', [$chave]);
    if ($cache && strtotime($cache['expira_em']) > time()) {
        return ['dados' => json_decode($cache['resposta'], true) ?? [], 'buscado_em' => $cache['buscado_em'], 'desatualizado' => false];
    }
    try {
        $r = central_http_get($url, ['dadosabertos.camara.leg.br', 'legis.senado.leg.br'], ['Accept: application/json']);
        $dados = json_decode($r['corpo'], true);
        if (!is_array($dados)) throw new CentralHttpErro('A API respondeu em um formato inesperado.');
        q('INSERT INTO cp_api_cache (chave, url, resposta, buscado_em, expira_em) VALUES (?, ?, ?, NOW(), NOW() + INTERVAL ? SECOND)
            ON DUPLICATE KEY UPDATE resposta = VALUES(resposta), buscado_em = NOW(), expira_em = VALUES(expira_em)',
            [$chave, mb_substr($url, 0, 700), json_encode($dados, JSON_UNESCAPED_UNICODE), $ttl]);
        return ['dados' => $dados, 'buscado_em' => date('Y-m-d H:i:s'), 'desatualizado' => false];
    } catch (CentralHttpErro $e) {
        if ($cache) return ['dados' => json_decode($cache['resposta'], true) ?? [], 'buscado_em' => $cache['buscado_em'], 'desatualizado' => true];
        throw $e;
    }
}

function central_casa_nome(string $casa): string
{
    return CENTRAL_CASAS[$casa] ?? $casa;
}

/** Resultado de votação em forma única. Câmara: aprovacao 1/0. Senado: resultadoVotacao A/R. */
function central_resultado($valor): string
{
    if ($valor === 1 || $valor === '1' || $valor === 'A') return 'aprovada';
    if ($valor === 0 || $valor === '0' || $valor === 'R') return 'rejeitada';
    return 'sem_informacao';
}

const CENTRAL_RESULTADOS = ['aprovada' => 'Aprovada', 'rejeitada' => 'Rejeitada', 'sem_informacao' => 'Resultado não informado'];

/** Data de API (vários formatos) em Y-m-d H:i, ou null. */
function central_api_data($s): ?string
{
    if (!is_string($s) || trim($s) === '') return null;
    $t = strtotime(str_replace('T', ' ', substr($s, 0, 19)));
    return $t ? date('Y-m-d H:i', $t) : null;
}

/* ========== Câmara dos Deputados ========== */

function camara_buscar(array $f): array
{
    $q = array_filter([
        'siglaTipo' => $f['tipo'] ?? '', 'numero' => $f['numero'] ?? '', 'ano' => $f['ano'] ?? '', 'keywords' => $f['termo'] ?? '',
    ], fn($v) => $v !== '' && $v !== null);
    $r = central_api_json(CAMARA_API . 'proposicoes?' . http_build_query($q + ['itens' => 20, 'ordem' => 'DESC', 'ordenarPor' => 'id']), 3600);
    $itens = array_map(fn($p) => [
        'casa' => 'camara',
        'id' => (string)$p['id'],
        'identificacao' => ($p['siglaTipo'] ?? '') . ' ' . ($p['numero'] ?? '') . '/' . ($p['ano'] ?? ''),
        'ementa' => (string)($p['ementa'] ?? ''),
        'apresentacao' => central_api_data($p['dataApresentacao'] ?? null),
        'autoria' => null,
        'situacao' => null,
        'url_oficial' => 'https://www.camara.leg.br/propostas-legislativas/' . (int)$p['id'],
    ], is_array($r['dados']['dados'] ?? null) ? $r['dados']['dados'] : []);
    return ['itens' => $itens, 'buscado_em' => $r['buscado_em'], 'desatualizado' => $r['desatualizado']];
}

function camara_proposicao(string $id): array
{
    if (!preg_match('/^\d{1,10}$/', $id)) throw new CentralHttpErro('Identificador de proposição inválido.');
    $base = CAMARA_API . 'proposicoes/' . $id;
    $det = central_api_json($base, 21600);
    $p = $det['dados']['dados'] ?? null;
    if (!is_array($p)) throw new CentralHttpErro('Proposição não encontrada na Câmara.');
    $limitacoes = [];
    $autores = $tram = $vot = [];
    try {
        $autores = array_map(fn($a) => (string)($a['nome'] ?? ''), central_api_json($base . '/autores', 86400)['dados']['dados'] ?? []);
    } catch (CentralHttpErro $e) { $limitacoes[] = 'Autoria indisponível agora na API da Câmara.'; }
    try {
        $lista = central_api_json($base . '/tramitacoes', 21600)['dados']['dados'] ?? [];
        usort($lista, fn($a, $b) => strcmp((string)($b['dataHora'] ?? ''), (string)($a['dataHora'] ?? '')));
        $tram = array_map(fn($t) => [
            'data' => central_api_data($t['dataHora'] ?? null),
            'orgao' => (string)($t['siglaOrgao'] ?? ''),
            'descricao' => trim(($t['descricaoTramitacao'] ?? '') . ((!empty($t['despacho'])) ? ': ' . central_texto($t['despacho'], 400) : '')),
        ], array_slice($lista, 0, 40));
    } catch (CentralHttpErro $e) { $limitacoes[] = 'Tramitação indisponível agora na API da Câmara.'; }
    try {
        $vot = array_map(fn($v) => [
            'casa' => 'camara', 'id' => (string)$v['id'], 'data' => central_api_data($v['data'] ?? null),
            'orgao' => (string)($v['siglaOrgao'] ?? ''), 'descricao' => (string)($v['descricao'] ?? ''),
            'resultado' => central_resultado($v['aprovacao'] ?? null),
        ], central_api_json($base . '/votacoes', 21600)['dados']['dados'] ?? []);
    } catch (CentralHttpErro $e) { $limitacoes[] = 'Votações indisponíveis agora na API da Câmara.'; }

    $s = $p['statusProposicao'] ?? [];
    if (empty($s['descricaoSituacao'])) $limitacoes[] = 'A API não informa a situação atual desta proposição.';
    return [
        'casa' => 'camara',
        'id' => (string)$p['id'],
        'identificacao' => ($p['siglaTipo'] ?? '') . ' ' . ($p['numero'] ?? '') . '/' . ($p['ano'] ?? ''),
        'tipo' => (string)($p['descricaoTipo'] ?? ''),
        'ementa' => (string)($p['ementa'] ?? ''),
        'apelido' => null,
        'apresentacao' => central_api_data($p['dataApresentacao'] ?? null),
        'autores' => array_values(array_filter($autores)),
        'situacao' => $s['descricaoSituacao'] ?? null,
        'situacao_data' => central_api_data($s['dataHora'] ?? null),
        'detalhes' => array_filter([
            'Órgão atual' => $s['siglaOrgao'] ?? null,
            'Regime de tramitação' => $s['regime'] ?? null,
            'Forma de apreciação' => $s['apreciacao'] ?? null,
            'Último andamento' => $s['descricaoTramitacao'] ?? null,
        ]),
        'tramitacoes' => $tram,
        'votacoes' => $vot,
        'url_oficial' => 'https://www.camara.leg.br/propostas-legislativas/' . $p['id'],
        'buscado_em' => $det['buscado_em'],
        'desatualizado' => $det['desatualizado'],
        'limitacoes' => $limitacoes,
    ];
}

function camara_votacao(string $id): array
{
    if (!preg_match('/^[0-9]{1,10}-[0-9]{1,6}$/', $id)) throw new CentralHttpErro('Identificador de votação inválido.');
    $det = central_api_json(CAMARA_API . 'votacoes/' . $id, 21600);
    $v = $det['dados']['dados'] ?? null;
    if (!is_array($v)) throw new CentralHttpErro('Votação não encontrada na Câmara.');
    $limitacoes = [];
    $votos = [];
    try {
        $votos = array_map(fn($x) => [
            'nome' => (string)($x['deputado_']['nome'] ?? ''),
            'partido' => (string)($x['deputado_']['siglaPartido'] ?? ''),
            'uf' => (string)($x['deputado_']['siglaUf'] ?? ''),
            'voto' => (string)($x['tipoVoto'] ?? ''),
        ], central_api_json(CAMARA_API . 'votacoes/' . $id . '/votos', 86400)['dados']['dados'] ?? []);
    } catch (CentralHttpErro $e) { $limitacoes[] = 'Votos nominais indisponíveis agora na API da Câmara.'; }
    if (!$votos) $limitacoes[] = 'A API não traz votos nominais para esta votação (por exemplo, votação simbólica ou em comissão).';
    $prop = $v['proposicoesAfetadas'][0] ?? null;
    return [
        'casa' => 'camara',
        'id' => (string)$v['id'],
        'data' => central_api_data($v['dataHoraRegistro'] ?? ($v['data'] ?? null)),
        'orgao' => (string)($v['siglaOrgao'] ?? ''),
        'descricao' => (string)($v['descricao'] ?? ''),
        'proposicao' => $prop ? trim(($prop['siglaTipo'] ?? '') . ' ' . ($prop['numero'] ?? '') . '/' . ($prop['ano'] ?? '')) : null,
        'proposicao_id' => $prop ? (string)($prop['id'] ?? '') : null,
        'resultado' => central_resultado($v['aprovacao'] ?? null),
        'resultado_texto' => null,
        'totais' => null,
        'votos' => $votos,
        'url_oficial' => CAMARA_API . 'votacoes/' . $v['id'],
        'buscado_em' => $det['buscado_em'],
        'desatualizado' => $det['desatualizado'],
        'limitacoes' => array_merge($limitacoes, ['A Câmara não informa o placar consolidado nesta consulta. Quando há votos nominais, a contagem abaixo é feita a partir da lista oficial.']),
    ];
}

/**
 * Votações do Plenário da Câmara em um período (dividido por ano, como a API exige).
 * Só o Plenário (órgão 180), como no Senado: as votações de comissões são muitas e aparecem na página de cada projeto.
 */
function camara_votacoes_periodo(string $ini, string $fim): array
{
    $saida = [];
    for ($ano = (int)substr($ini, 0, 4); $ano <= (int)substr($fim, 0, 4); $ano++) {
        $de = max($ini, "$ano-01-01");
        $ate = min($fim, "$ano-12-31");
        for ($pagina = 1; $pagina <= CAMARA_MAX_PAGINAS; $pagina++) {
            $r = central_api_json(CAMARA_API . 'votacoes?' . http_build_query(['idOrgao' => 180, 'dataInicio' => $de, 'dataFim' => $ate, 'itens' => 100, 'pagina' => $pagina,
                'ordem' => 'DESC', 'ordenarPor' => 'dataHoraRegistro']), 3600);
            $lista = $r['dados']['dados'] ?? [];
            foreach ($lista as $v) {
                $saida[] = [
                    'casa' => 'camara', 'id' => (string)$v['id'], 'data' => substr((string)($v['data'] ?? ''), 0, 10),
                    'orgao' => (string)($v['siglaOrgao'] ?? ''), 'descricao' => (string)($v['descricao'] ?? ''),
                    'proposicao' => $v['proposicaoObjeto'] ?? null,
                    'proposicao_id' => isset($v['uriProposicaoObjeto']) && preg_match('#/proposicoes/(\d+)$#', (string)$v['uriProposicaoObjeto'], $m) ? $m[1] : null,
                    'resultado' => central_resultado($v['aprovacao'] ?? null), 'resultado_texto' => null,
                    'totais' => null, 'tem_votos' => false, 'url_oficial' => CAMARA_API . 'votacoes/' . $v['id'],
                ];
            }
            if (count($lista) < 100) break;
        }
    }
    return $saida;
}

/* ========== Senado Federal ========== */

function senado_url_materia($codigoMateria): string
{
    return 'https://www25.senado.leg.br/web/atividade/materias/-/materia/' . (int)$codigoMateria;
}

function senado_buscar(array $f): array
{
    $q = array_filter([
        'sigla' => $f['tipo'] ?? '', 'numero' => $f['numero'] ?? '', 'ano' => $f['ano'] ?? '', 'termo' => $f['termo'] ?? '',
    ], fn($v) => $v !== '' && $v !== null);
    $r = central_api_json(SENADO_API . 'processo?' . http_build_query($q), 3600);
    $lista = is_array($r['dados']) && array_is_list($r['dados']) ? $r['dados'] : [];
    usort($lista, fn($a, $b) => strcmp((string)($b['dataApresentacao'] ?? ''), (string)($a['dataApresentacao'] ?? '')));
    $itens = array_map(fn($p) => [
        'casa' => 'senado',
        'id' => (string)($p['id'] ?? ''),
        'identificacao' => (string)($p['identificacao'] ?? ''),
        'ementa' => (string)($p['ementa'] ?? ''),
        'apresentacao' => central_api_data($p['dataApresentacao'] ?? null),
        'autoria' => $p['autoria'] ?? null,
        'situacao' => $p['situacaoAtual'] ?? null,
        'url_oficial' => senado_url_materia($p['codigoMateria'] ?? 0),
    ], array_slice($lista, 0, 20));
    return ['itens' => $itens, 'buscado_em' => $r['buscado_em'], 'desatualizado' => $r['desatualizado'], 'total' => count($lista)];
}

function senado_processo(string $id): array
{
    if (!preg_match('/^\d{1,10}$/', $id)) throw new CentralHttpErro('Identificador de processo inválido.');
    $det = central_api_json(SENADO_API . 'processo/' . $id, 21600);
    $p = $det['dados'];
    if (!is_array($p) || empty($p['id'])) throw new CentralHttpErro('Processo não encontrado no Senado.');
    $limitacoes = [];

    $tram = [];
    foreach ($p['autuacoes'] ?? [] as $a) {
        foreach ($a['informesLegislativos'] ?? [] as $i) {
            $tram[] = [
                'data' => central_api_data($i['data'] ?? null),
                'orgao' => (string)($i['colegiado']['sigla'] ?? ($i['enteAdministrativo']['sigla'] ?? '')),
                'descricao' => central_texto($i['descricao'] ?? '', 500),
            ];
        }
    }
    usort($tram, fn($a, $b) => strcmp((string)$b['data'], (string)$a['data']));

    $vot = [];
    try {
        $lista = central_api_json(SENADO_API . 'votacao?' . http_build_query(['idProcesso' => $id]), 21600)['dados'];
        foreach (is_array($lista) ? $lista : [] as $v) $vot[] = senado_normalizar_votacao($v);
    } catch (CentralHttpErro $e) { $limitacoes[] = 'Votações indisponíveis agora na API do Senado.'; }
    if (!$vot) $limitacoes[] = 'A API do Senado não registra votação para este processo (votações simbólicas podem não aparecer).';

    $autores = array_map(fn($a) => trim(($a['autor'] ?? '') . (!empty($a['siglaPartido']) ? ' (' . $a['siglaPartido'] . (!empty($a['uf']) ? '/' . $a['uf'] : '') . ')' : '')),
        $p['documento']['autoria'] ?? []);
    if (empty($p['situacaoAtual'])) $limitacoes[] = 'A API não informa a situação atual deste processo.';
    return [
        'casa' => 'senado',
        'id' => (string)$p['id'],
        'identificacao' => (string)($p['identificacao'] ?? ''),
        'tipo' => (string)($p['descricaoSigla'] ?? ''),
        'ementa' => (string)($p['conteudo']['ementa'] ?? ''),
        'apelido' => $p['apelido'] ?? null,
        'apresentacao' => central_api_data($p['documento']['dataApresentacao'] ?? null),
        'autores' => array_values(array_filter($autores)),
        'situacao' => $p['situacaoAtual'] ?? null,
        'situacao_data' => central_api_data($p['dataSituacaoAtual'] ?? null),
        'detalhes' => array_filter([
            'Casa iniciadora' => $p['siglaCasaIniciadora'] ?? null,
            'Em tramitação' => $p['tramitando'] ?? null,
            'Norma gerada' => is_array($p['normaGerada'] ?? null) ? ($p['normaGerada']['descricao'] ?? null) : null,
        ]),
        'tramitacoes' => array_slice($tram, 0, 40),
        'votacoes' => $vot,
        'url_oficial' => senado_url_materia($p['codigoMateria'] ?? 0),
        'buscado_em' => $det['buscado_em'],
        'desatualizado' => $det['desatualizado'],
        'limitacoes' => $limitacoes,
    ];
}

function senado_normalizar_votacao(array $v): array
{
    $votos = array_map(fn($x) => [
        'nome' => (string)($x['nomeParlamentar'] ?? ''),
        'partido' => (string)($x['siglaPartidoParlamentar'] ?? ''),
        'uf' => (string)($x['siglaUFParlamentar'] ?? ''),
        'voto' => (string)($x['siglaVotoParlamentar'] ?? ($x['descricaoVotoParlamentar'] ?? '')),
    ], is_array($v['votos'] ?? null) ? $v['votos'] : []);
    $totais = isset($v['totalVotosSim']) || isset($v['totalVotosNao'])
        ? ['sim' => $v['totalVotosSim'] ?? null, 'nao' => $v['totalVotosNao'] ?? null, 'abstencao' => $v['totalVotosAbstencao'] ?? null] : null;
    return [
        'casa' => 'senado',
        'id' => (string)($v['codigoSessaoVotacao'] ?? ''),
        'data' => central_api_data($v['dataSessao'] ?? null),
        'orgao' => (string)($v['informeLegislativo']['nomeColegiado'] ?? 'Senado Federal'),
        'descricao' => central_texto($v['descricaoVotacao'] ?? '', 1000),
        'proposicao' => $v['identificacao'] ?? null,
        'proposicao_id' => isset($v['idProcesso']) ? (string)$v['idProcesso'] : null,
        'resultado' => central_resultado($v['resultadoVotacao'] ?? null),
        'resultado_texto' => null,
        'totais' => $totais,
        'votos' => $votos,
        'secreta' => ($v['votacaoSecreta'] ?? 'N') === 'S',
        'url_oficial' => senado_url_materia($v['codigoMateria'] ?? 0),
    ];
}

function senado_votacoes_periodo(string $ini, string $fim): array
{
    $r = central_api_json(SENADO_API . 'votacao?' . http_build_query(['dataInicio' => $ini, 'dataFim' => $fim]), 3600);
    return array_map('senado_normalizar_votacao', is_array($r['dados']) && array_is_list($r['dados']) ? $r['dados'] : []);
}

/** Votação do Senado: a API não tem consulta por código, então busca no dia da sessão e escolhe a votação certa. */
function senado_votacao(string $id, string $data): array
{
    if (!preg_match('/^\d{1,10}$/', $id) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) throw new CentralHttpErro('Identificador de votação inválido.');
    $r = central_api_json(SENADO_API . 'votacao?' . http_build_query(['dataInicio' => $data, 'dataFim' => $data]), 21600);
    foreach (is_array($r['dados']) ? $r['dados'] : [] as $v) {
        if ((string)($v['codigoSessaoVotacao'] ?? '') === $id) {
            $n = senado_normalizar_votacao($v);
            $lim = [];
            if ($n['totais'] === null) $lim[] = 'A API do Senado não informa o placar desta votação.';
            if (!$n['votos']) $lim[] = 'A API do Senado não traz votos nominais para esta votação.';
            if ($n['secreta']) $lim[] = 'Votação secreta: os votos individuais não são divulgados.';
            return $n + ['buscado_em' => $r['buscado_em'], 'desatualizado' => $r['desatualizado'], 'limitacoes' => $lim];
        }
    }
    throw new CentralHttpErro('Votação não encontrada no Senado.');
}

/* ========== Sincronização das votações ========== */

/**
 * Atualiza a tabela cp_votacoes com os últimos $dias de cada Casa. Uma Casa com falha não impede a outra.
 * Pode rodar várias vezes: cada votação é identificada pela Casa e pelo código oficial.
 */
function central_sincronizar_votacoes(int $dias = 30): array
{
    $ini = date('Y-m-d', strtotime("-$dias days"));
    $fim = date('Y-m-d');
    $r = [];
    foreach (['camara' => 'camara_votacoes_periodo', 'senado' => 'senado_votacoes_periodo'] as $casa => $fn) {
        $inicio = date('Y-m-d H:i:s');
        try {
            $lista = $fn($ini, $fim);
            foreach ($lista as $v) {
                if ($v['id'] === '' || empty($v['data'])) continue;
                $t = $v['totais'];
                q('INSERT INTO cp_votacoes (casa, id_externo, data, orgao, descricao, proposicao, proposicao_id_externo, resultado, resultado_texto,
                    total_sim, total_nao, total_abstencao, tem_votos_nominais, url_oficial, atualizado_em)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE data = VALUES(data), orgao = VALUES(orgao), descricao = VALUES(descricao), proposicao = VALUES(proposicao),
                    proposicao_id_externo = VALUES(proposicao_id_externo), resultado = VALUES(resultado), total_sim = VALUES(total_sim),
                    total_nao = VALUES(total_nao), total_abstencao = VALUES(total_abstencao), tem_votos_nominais = VALUES(tem_votos_nominais),
                    url_oficial = VALUES(url_oficial), atualizado_em = NOW()', [
                    $casa, mb_substr($v['id'], 0, 40), substr($v['data'], 0, 10), mb_substr((string)$v['orgao'], 0, 120), $v['descricao'],
                    $v['proposicao'] ? mb_substr($v['proposicao'], 0, 80) : null, $v['proposicao_id'], $v['resultado'], $v['resultado_texto'],
                    $t['sim'] ?? null, $t['nao'] ?? null, $t['abstencao'] ?? null, !empty($v['votos']) ? 1 : 0, $v['url_oficial'],
                ]);
            }
            // Câmara com o limite de páginas cheio: pode haver votações mais antigas do período que não vieram
            $parcial = $casa === 'camara' && count($lista) >= CAMARA_MAX_PAGINAS * 100;
            q("INSERT INTO cp_sincronizacoes (tipo, alvo, inicio, fim, status, itens, mensagem) VALUES ('votacoes', ?, ?, NOW(), ?, ?, ?)",
                [$casa, $inicio, $parcial ? 'parcial' : 'ok', count($lista), $parcial ? 'Limite de ' . (CAMARA_MAX_PAGINAS * 100) . ' votações atingido: as mais antigas do período podem ter ficado de fora.' : null]);
            $r[$casa] = ['ok' => true, 'itens' => count($lista), 'parcial' => $parcial];
        } catch (Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 500);
            q("INSERT INTO cp_sincronizacoes (tipo, alvo, inicio, fim, status, itens, mensagem) VALUES ('votacoes', ?, ?, NOW(), 'erro', 0, ?)", [$casa, $inicio, $msg]);
            $r[$casa] = ['ok' => false, 'erro' => $msg];
        }
    }
    return $r;
}

/** Última sincronização bem-sucedida de cada Casa (para mostrar "atualizado em"). */
function central_ultima_sincronizacao(string $casa): ?string
{
    return val("SELECT MAX(fim) FROM cp_sincronizacoes WHERE tipo = 'votacoes' AND alvo = ? AND status IN ('ok','parcial')", [$casa]) ?: null;
}
