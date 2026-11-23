<?php
/**
 * Central Política: permissões, estados editoriais, triagem e o Índice de Suficiência de Evidências.
 *
 * Princípios:
 * - Nenhuma notícia é publicada sem decisão de uma pessoa da curadoria.
 * - O índice é interno e experimental. Ele mede se há evidências documentadas, não a "verdade" da notícia,
 *   e nunca aparece em telas públicas.
 * - Estar na lista de fontes cadastradas não vale ponto.
 * - A triagem automática só registra evidências como "relacionada". Quem diz que uma evidência confirma ou
 *   contradiz uma afirmação é a curadoria.
 * - Falta de evidência mantém a notícia pendente, sem presumir que seja falsa.
 */

final class CentralErro extends RuntimeException
{
}

const PERMISSAO_EDITOR_MIDIA = 'editor_midia';

const CP_STATUS = [
    'coletada'           => 'Coletada',
    'triagem'            => 'Em triagem',
    'aguardando_revisao' => 'Aguardando revisão',
    'aprovada'           => 'Aprovada',
    'publicada'          => 'Publicada',
    'rejeitada'          => 'Rejeitada',
    'arquivada'          => 'Arquivada',
    'atualizar'          => 'Necessita atualização',
];

/** Transições permitidas. As do sistema (coleta e triagem) e as da curadoria são conferidas em central_mudar_status(). */
const CP_TRANSICOES = [
    'coletada'           => ['triagem', 'arquivada'],
    'triagem'            => ['aguardando_revisao', 'arquivada'],
    'aguardando_revisao' => ['aprovada', 'rejeitada', 'arquivada', 'triagem', 'atualizar'],
    'aprovada'           => ['publicada', 'aguardando_revisao', 'rejeitada', 'arquivada'],
    'publicada'          => ['atualizar', 'arquivada'],
    'atualizar'          => ['triagem', 'aguardando_revisao', 'arquivada'],
    'rejeitada'          => ['aguardando_revisao', 'arquivada'],
    'arquivada'          => ['aguardando_revisao'],
];

/** Transições feitas só pelo sistema (coleta e triagem), nunca por uma ação do painel. */
const CP_TRANSICOES_SISTEMA = [['coletada', 'triagem'], ['triagem', 'aguardando_revisao']];

const CP_RELACOES = ['relacionada' => 'Relacionada', 'confirma' => 'Confirma', 'contradiz' => 'Contradiz', 'inconclusiva' => 'Inconclusiva'];
const CP_TIPOS_EVIDENCIA = ['oficial' => 'Fonte primária oficial', 'checagem' => 'Checagem independente', 'outra' => 'Outra referência'];

/**
 * Índice de Suficiência de Evidências, versão 1.
 * Experimental e interno: os pesos são uma escolha editorial documentada, NÃO um modelo validado.
 * Toda mudança de peso deve gerar uma versão nova e atualizar os testes (tests/central_indice_test.php).
 *
 *  rastreabilidade (15)  link no domínio do veículo (5), data de publicação (5), título e veículo identificados (5)
 *  evidencia_primaria (30)  evidência oficial que confirma (30) ou só relacionada (10)
 *  correspondencia (25)  parte das afirmações com pelo menos uma evidência que confirma
 *  atualidade (10)  notícia e evidências de até 30 dias (10), mais antigas (5)
 *  checagem (20)  checagem independente que confirma (20) ou só relacionada (10)
 */
const CP_INDICE = [
    'versao' => 'v1-2026-11',
    'limite_revisao' => 80,
    'pesos' => ['rastreabilidade' => 15, 'evidencia_primaria' => 30, 'correspondencia' => 25, 'atualidade' => 10, 'checagem' => 20],
];

/* ========== Permissões ========== */

function tem_permissao(?array $u, string $permissao): bool
{
    if (!$u || ($u['status'] ?? '') !== 'ativo') return false;
    return (bool)val('SELECT 1 FROM usuario_permissoes WHERE usuario_id = ? AND permissao = ?', [$u['id'], $permissao]);
}

/** Pode usar a área de curadoria de mídia: administração ou quem recebeu a permissão editor_midia. */
function pode_editar_midia(?array $u): bool
{
    if (!$u || ($u['status'] ?? '') !== 'ativo') return false;
    return $u['papel'] === 'admin' || tem_permissao($u, PERMISSAO_EDITOR_MIDIA);
}

/** Para as páginas de /midia. Quem não pode recebe 404, como no painel da administração. */
function exigir_editor_midia(): array
{
    $u = exigir_login();
    if (!pode_editar_midia($u)) nao_encontrado();
    return $u;
}

function conceder_permissao(array $admin, int $uid, string $permissao, bool $conceder): void
{
    if (($admin['papel'] ?? '') !== 'admin') throw new CentralErro('Só a administração muda permissões.');
    if ($conceder) {
        q('INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, concedida_por) VALUES (?, ?, ?)', [$uid, $permissao, $admin['id']]);
    } else {
        q('DELETE FROM usuario_permissoes WHERE usuario_id = ? AND permissao = ?', [$uid, $permissao]);
    }
    $u = one('SELECT * FROM usuarios WHERE id = ?', [$uid]);
    historico($uid, $u ? label_usuario($u) : null, 'permissao', ($conceder ? 'Recebeu' : 'Perdeu') . " a permissão $permissao", ['permissao' => $permissao], 'admin');
}

function central_ativa(): bool
{
    return cfg('central_ativa') === '1';
}

/** Porta de entrada das páginas públicas, como na Comunidade. */
function central_acesso(): ?array
{
    $u = usuario_atual();
    if (!central_ativa() && !pode_editar_midia($u)) nao_encontrado();
    if (!$u && cfg('central_publica') !== '1') return exigir_login();
    return $u;
}

/* ========== Histórico editorial ========== */

function central_registrar_decisao(?int $noticiaId, ?int $fonteId, ?int $usuarioId, string $acao, ?string $de, ?string $para, ?string $justificativa = null, $alteracoes = null): void
{
    q('INSERT INTO cp_decisoes (noticia_id, fonte_id, usuario_id, acao, de_status, para_status, justificativa, alteracoes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $noticiaId, $fonteId, $usuarioId, $acao, $de, $para,
        $justificativa !== null && trim($justificativa) !== '' ? mb_substr(trim($justificativa), 0, 1000) : null,
        $alteracoes === null ? null : json_encode($alteracoes, JSON_UNESCAPED_UNICODE),
    ]);
}

/* ========== Estados ========== */

function central_transicao_permitida(string $de, string $para): bool
{
    return in_array($para, CP_TRANSICOES[$de] ?? [], true);
}

/**
 * Muda o status de uma notícia, conferindo a transição e as exigências de cada ação:
 * - rejeitar exige justificativa;
 * - aprovar com contradição, com evidências insuficientes ou com índice abaixo do limite exige justificativa;
 * - publicar exige que a notícia esteja aprovada.
 * $u null = sistema (coleta e triagem).
 */
function central_mudar_status(?array $u, int $id, string $para, string $justificativa = ''): void
{
    if (!isset(CP_STATUS[$para])) throw new CentralErro('Situação desconhecida.');
    $sistema = $u === null;
    if (!$sistema && !pode_editar_midia($u)) throw new CentralErro('Sem permissão para a curadoria de mídia.');
    $justificativa = trim($justificativa);

    transacao(function () use ($u, $id, $para, $justificativa, $sistema) {
        $n = one('SELECT * FROM cp_noticias WHERE id = ? FOR UPDATE', [$id]);
        if (!$n) throw new CentralErro('Notícia não encontrada.');
        $de = $n['status'];
        if ($de === $para) return;
        if (!central_transicao_permitida($de, $para)) {
            throw new CentralErro('Não é possível passar de "' . CP_STATUS[$de] . '" para "' . CP_STATUS[$para] . '".');
        }
        $ehSistema = in_array([$de, $para], CP_TRANSICOES_SISTEMA, true);
        if ($ehSistema !== $sistema) throw new CentralErro('Esta mudança é feita pela triagem automática, não pelo painel.');

        if ($para === 'rejeitada' && mb_strlen($justificativa) < 10) throw new CentralErro('Explique o motivo da rejeição em pelo menos 10 caracteres.');
        if ($para === 'aprovada') {
            $d = json_decode((string)$n['indice_detalhes'], true) ?: [];
            $situacao = $d['situacao'] ?? 'evidencias_insuficientes';
            if ($situacao !== 'elegivel' && mb_strlen($justificativa) < 20) {
                $motivo = ['contradicao' => 'há contradição registrada', 'evidencias_insuficientes' => 'as evidências são insuficientes',
                    'revisao_obrigatoria' => 'o índice está abaixo de ' . CP_INDICE['limite_revisao']][$situacao] ?? 'a análise não está completa';
                throw new CentralErro("Para aprovar, registre uma justificativa de pelo menos 20 caracteres: $motivo.");
            }
        }
        if (in_array($para, ['arquivada', 'atualizar'], true) && !$sistema && mb_strlen($justificativa) < 5) {
            throw new CentralErro('Informe o motivo.');
        }

        q('UPDATE cp_noticias SET status = ?, atualizado_em = NOW(), publicado_em = IF(? = \'publicada\', COALESCE(publicado_em, NOW()), publicado_em) WHERE id = ?',
            [$para, $para, $id]);
        $acao = ['aprovada' => 'aprovar', 'publicada' => 'publicar', 'rejeitada' => 'rejeitar', 'arquivada' => 'arquivar',
            'triagem' => $sistema ? 'triagem' : 'nova_analise', 'atualizar' => 'pedir_atualizacao', 'aguardando_revisao' => $sistema ? 'triagem_concluida' : 'reabrir'][$para] ?? $para;
        central_registrar_decisao($id, null, $u ? (int)$u['id'] : null, $acao, $de, $para, $justificativa);
    });
}

/* ========== Afirmações e evidências ========== */

/** Referências legislativas no texto, como "PL 2.338/2023" ou "PEC 18/25". Retorna [[tipo, numero, ano]]. */
function central_referencias_legislativas(string $texto): array
{
    // Nomes por extenso viram a sigla: "Projeto de Lei Complementar 12/25" = "PLP 12/25"
    $texto = preg_replace(
        ['/projeto de lei complementar/iu', '/projeto de lei/iu', '/proposta de emenda (?:à|a) constitui[çc][ãa]o/iu', '/medida provis[óo]ria/iu', '/projeto de decreto legislativo/iu'],
        ['PLP', 'PL', 'PEC', 'MPV', 'PDL'], $texto);
    // Aceita "PLP 299/26", "(PLP) 299/26", "PL nº 3.492/2023" e "PEC 18 de 2025"
    preg_match_all('/\b(PLP|PL|PEC|MPV|MP|PDL)\b\s*\)?\s*(?:\(\s*(?:PLP|PL|PEC|MPV|MP|PDL)\s*\)\s*)?(?:n[º°o.]\s*)?(\d{1,2}(?:\.\d{3})|\d{1,5})\s*(?:\/|de\s+)(\d{4}|\d{2})\b/iu', $texto, $m, PREG_SET_ORDER);
    $refs = [];
    foreach ($m as $x) {
        $tipo = strtoupper($x[1]) === 'MP' ? 'MPV' : strtoupper($x[1]);
        $ano = strlen($x[3]) === 2 ? (int)('20' . $x[3]) : (int)$x[3];
        $refs["$tipo-" . (int)str_replace('.', '', $x[2]) . "-$ano"] = [$tipo, (int)str_replace('.', '', $x[2]), $ano];
    }
    return array_values($refs);
}

/**
 * Extração de afirmações verificáveis por regras (sem IA): frases do título e do resumo que trazem número,
 * valor, percentual, data, referência legislativa ou um verbo de ato oficial. É uma triagem inicial:
 * a curadoria pode apagar, corrigir e acrescentar afirmações.
 */
function central_extrair_afirmacoes(string $titulo, string $resumo): array
{
    $frases = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ0-9])/u', trim($titulo . '. ' . $resumo)) ?: [];
    $verbos = 'aprov|rejeit|vot|sancion|vet|anunci|cri[aou]|reduz|aument|destin|investi|arrecad|cort|amplia|suspend|determin|decid';
    $saida = [];
    foreach ($frases as $f) {
        $f = trim(rtrim($f, '. '));
        if (mb_strlen($f) < 20) continue;
        $tem = preg_match('/\d/', $f) || preg_match('/\b(' . $verbos . ')\w*/iu', $f) || central_referencias_legislativas($f);
        if ($tem) $saida[] = mb_substr($f, 0, 600);
        if (count($saida) >= 5) break;
    }
    return array_values(array_unique($saida));
}

/**
 * Busca checagens publicadas na Google Fact Check Tools API, se houver chave em config('central.factcheck_chave').
 * A API só encontra checagens que já existem: não verifica uma notícia nova por conta própria.
 * Retorna [[titulo, url, dominio, detalhes]] ou [] (sem chave ou sem resultado).
 */
function central_buscar_checagens(string $consulta): array
{
    $chave = (string)config('central.factcheck_chave', '');
    if ($chave === '' || mb_strlen($consulta) < 10) return [];
    $url = 'https://factchecktools.googleapis.com/v1alpha1/claims:search?' . http_build_query([
        'query' => mb_substr($consulta, 0, 200), 'languageCode' => 'pt-BR', 'pageSize' => 5, 'key' => $chave,
    ]);
    $r = central_http_get($url, ['factchecktools.googleapis.com']);
    $j = json_decode($r['corpo'], true);
    $saida = [];
    foreach ($j['claims'] ?? [] as $c) {
        foreach ($c['claimReview'] ?? [] as $rev) {
            $u = central_url_normalizar((string)($rev['url'] ?? ''));
            if (!$u) continue;
            $saida[] = [
                'titulo' => central_texto(($rev['title'] ?? '') ?: ($c['text'] ?? 'Checagem'), 300),
                'url' => $u,
                'dominio' => (string)parse_url($u, PHP_URL_HOST),
                'detalhes' => central_texto('Publicado por ' . ($rev['publisher']['name'] ?? 'checador não identificado')
                    . '. Classificação dada pelo checador: "' . ($rev['textualRating'] ?? 'não informada') . '". Afirmação checada: ' . ($c['text'] ?? ''), 1000),
            ];
        }
    }
    return array_slice($saida, 0, 5);
}

/* ========== Índice de Suficiência de Evidências ========== */

/**
 * Calcula o índice a partir dos dados registrados. Função pura: mesmo dado, mesmo resultado.
 * Retorna ['pontos', 'versao', 'criterios' => [nome => [pontos, maximo, motivo]], 'contradicao', 'suficiente', 'situacao'].
 * situacao: 'contradicao' | 'evidencias_insuficientes' | 'revisao_obrigatoria' | 'elegivel'.
 */
function central_calcular_indice(array $noticia, array $fonte, array $afirmacoes, array $evidencias, int $agora): array
{
    $p = CP_INDICE['pesos'];
    $c = [];

    $host = (string)parse_url((string)$noticia['url'], PHP_URL_HOST);
    $noDominio = $fonte['tipo'] !== 'gdelt' && central_host_permitido($host, (string)$fonte['dominio']);
    $temData = !empty($noticia['publicado_original_em']);
    $temIdent = trim((string)$noticia['titulo']) !== '' && trim((string)$fonte['nome']) !== '';
    $c['rastreabilidade'] = [($noDominio ? 5 : 0) + ($temData ? 5 : 0) + ($temIdent ? 5 : 0), $p['rastreabilidade'],
        ($noDominio ? 'Link no domínio do veículo. ' : 'Link fora do domínio cadastrado do veículo. ') . ($temData ? 'Data de publicação informada.' : 'Sem data de publicação.')];

    $oficiais = array_filter($evidencias, fn($e) => $e['tipo'] === 'oficial');
    $primaria = array_filter($oficiais, fn($e) => $e['relacao'] === 'confirma') ? $p['evidencia_primaria'] : ($oficiais ? 10 : 0);
    $c['evidencia_primaria'] = [$primaria, $p['evidencia_primaria'], $primaria === $p['evidencia_primaria'] ? 'Fonte oficial confirma o conteúdo.'
        : ($oficiais ? 'Fonte oficial relacionada, ainda sem confirmação da curadoria.' : 'Nenhuma fonte oficial registrada.')];

    $total = count($afirmacoes);
    $comConfirmacao = 0;
    foreach ($afirmacoes as $a) {
        foreach ($evidencias as $e) {
            if ((int)($e['afirmacao_id'] ?? 0) === (int)$a['id'] && $e['relacao'] === 'confirma') { $comConfirmacao++; break; }
        }
    }
    $corr = $total ? (int)round($p['correspondencia'] * $comConfirmacao / $total) : 0;
    $c['correspondencia'] = [$corr, $p['correspondencia'], $total ? "$comConfirmacao de $total afirmações com evidência que confirma." : 'Nenhuma afirmação registrada.'];

    $recente = $temData && $agora - strtotime((string)$noticia['publicado_original_em']) <= 30 * 86400;
    $evRecentes = $evidencias && !array_filter($evidencias, fn($e) => $agora - strtotime((string)$e['consultado_em']) > 30 * 86400);
    $atual = $evidencias ? (($recente && $evRecentes) ? $p['atualidade'] : 5) : 0;
    $c['atualidade'] = [$atual, $p['atualidade'], $evidencias ? ($atual === $p['atualidade'] ? 'Notícia e evidências de até 30 dias.' : 'Notícia ou evidências com mais de 30 dias.') : 'Sem evidências para avaliar a atualidade.'];

    $checagens = array_filter($evidencias, fn($e) => $e['tipo'] === 'checagem');
    $chec = array_filter($checagens, fn($e) => $e['relacao'] === 'confirma') ? $p['checagem'] : ($checagens ? 10 : 0);
    $c['checagem'] = [$chec, $p['checagem'], $checagens ? ($chec === $p['checagem'] ? 'Checagem independente confirma.' : 'Checagem encontrada, ainda sem avaliação da curadoria.') : 'Nenhuma checagem independente encontrada.'];

    $pontos = min(100, array_sum(array_column($c, 0)));
    $contradicao = (bool)array_filter($evidencias, fn($e) => $e['relacao'] === 'contradiz');
    $determinadas = array_filter($evidencias, fn($e) => in_array($e['relacao'], ['confirma', 'contradiz'], true));
    $suficiente = $total > 0 && (bool)$determinadas;

    if ($contradicao) $situacao = 'contradicao';
    elseif (!$suficiente) $situacao = 'evidencias_insuficientes';
    elseif ($pontos < CP_INDICE['limite_revisao']) $situacao = 'revisao_obrigatoria';
    else $situacao = 'elegivel';

    return ['pontos' => $pontos, 'versao' => CP_INDICE['versao'], 'criterios' => $c, 'contradicao' => $contradicao,
        'suficiente' => $suficiente, 'situacao' => $situacao];
}

const CP_SITUACOES_INDICE = [
    'contradicao' => 'Contradição registrada: revisão obrigatória',
    'evidencias_insuficientes' => 'Evidências insuficientes: fica pendente, sem presumir que seja falsa',
    'revisao_obrigatoria' => 'Abaixo de 80: revisão editorial obrigatória',
    'elegivel' => 'A partir de 80: elegível para avaliação de publicação (sem aprovação automática)',
];

/** Recalcula e grava o índice de uma notícia com os dados atuais. */
function central_recalcular_indice(int $id): array
{
    $n = one('SELECT * FROM cp_noticias WHERE id = ?', [$id]);
    $f = one('SELECT * FROM cp_fontes WHERE id = ?', [$n['fonte_id']]);
    $af = all('SELECT * FROM cp_afirmacoes WHERE noticia_id = ? ORDER BY id', [$id]);
    $ev = all('SELECT * FROM cp_evidencias WHERE noticia_id = ? ORDER BY id', [$id]);
    $ind = central_calcular_indice($n, $f, $af, $ev, time());
    $d = json_decode((string)$n['indice_detalhes'], true) ?: [];
    $ind['limitacoes'] = $d['limitacoes'] ?? [];
    q('UPDATE cp_noticias SET indice = ?, indice_versao = ?, indice_detalhes = ?, contradicao = ? WHERE id = ?',
        [$ind['pontos'], $ind['versao'], json_encode($ind, JSON_UNESCAPED_UNICODE), $ind['contradicao'] ? 1 : 0, $id]);
    return $ind;
}

/* ========== Triagem automática ========== */

/**
 * Triagem de uma notícia coletada (ou devolvida para nova análise):
 * 1. extrai afirmações por regras; 2. procura as proposições citadas nas bases da Câmara e do Senado;
 * 3. procura checagens já publicadas (se houver chave); 4. calcula o índice; 5. manda para a fila de revisão.
 * Falha de uma consulta externa vira uma limitação registrada, sem impedir a triagem.
 */
function central_triar(int $id): array
{
    $n = one('SELECT * FROM cp_noticias WHERE id = ?', [$id]);
    if (!$n || !in_array($n['status'], ['coletada', 'triagem'], true)) throw new CentralErro('Notícia fora da triagem.');
    if ($n['status'] === 'coletada') central_mudar_status(null, $id, 'triagem');
    $limitacoes = [];

    // 1. Afirmações automáticas são refeitas; as da curadoria ficam
    q("DELETE FROM cp_afirmacoes WHERE noticia_id = ? AND origem = 'heuristica'", [$id]);
    foreach (central_extrair_afirmacoes($n['titulo'], (string)$n['resumo']) as $a) {
        q("INSERT INTO cp_afirmacoes (noticia_id, texto, origem) VALUES (?, ?, 'heuristica')", [$id, $a]);
    }
    q("DELETE FROM cp_evidencias WHERE noticia_id = ? AND origem = 'automatica'", [$id]);

    // 2. Proposições citadas: evidência oficial "relacionada" (a curadoria decide se confirma)
    $refs = central_referencias_legislativas($n['titulo'] . ' ' . $n['resumo']);
    foreach (array_slice($refs, 0, 3) as [$tipo, $numero, $ano]) {
        $achou = false;
        foreach (['camara' => 'camara_buscar', 'senado' => 'senado_buscar'] as $casa => $fn) {
            try {
                $r = $fn(['tipo' => $tipo, 'numero' => (string)$numero, 'ano' => (string)$ano]);
                foreach (array_slice($r['itens'], 0, 1) as $p) {
                    $achou = true;
                    $url = $p['url_oficial'];
                    q("INSERT INTO cp_evidencias (noticia_id, tipo, titulo, url, dominio, relacao, origem, detalhes) VALUES (?, 'oficial', ?, ?, ?, 'relacionada', 'automatica', ?)", [
                        $id, mb_substr($p['identificacao'] . ' na base oficial: ' . central_casa_nome($casa), 0, 300), $url, (string)parse_url($url, PHP_URL_HOST),
                        central_texto('Ementa: ' . $p['ementa'] . ($p['situacao'] ? ' Situação informada pela API: ' . $p['situacao'] . '.' : ''), 1000),
                    ]);
                }
            } catch (Throwable $e) {
                $limitacoes[] = central_casa_nome($casa) . ': consulta de ' . "$tipo $numero/$ano" . ' indisponível (' . mb_substr($e->getMessage(), 0, 120) . ').';
            }
        }
        if (!$achou) $limitacoes[] = "$tipo $numero/$ano não foi encontrado nas bases oficiais consultadas.";
    }

    // 3. Checagens já publicadas
    if ((string)config('central.factcheck_chave', '') === '') {
        $limitacoes[] = 'Busca de checagens desligada: falta a chave da Google Fact Check Tools API.';
    } else {
        try {
            foreach (central_buscar_checagens($n['titulo']) as $c) {
                q("INSERT INTO cp_evidencias (noticia_id, tipo, titulo, url, dominio, relacao, origem, detalhes) VALUES (?, 'checagem', ?, ?, ?, 'relacionada', 'automatica', ?)",
                    [$id, $c['titulo'], $c['url'], $c['dominio'], $c['detalhes']]);
            }
        } catch (Throwable $e) {
            $limitacoes[] = 'Busca de checagens indisponível (' . mb_substr($e->getMessage(), 0, 120) . ').';
        }
    }
    if (!$refs) $limitacoes[] = 'O texto não cita proposição legislativa: não houve consulta automática às bases oficiais.';
    $limitacoes[] = 'A extração de afirmações é feita por regras simples. Confira, apague ou acrescente afirmações.';

    // 4. Índice
    q('UPDATE cp_noticias SET indice_detalhes = ?, triado_em = NOW() WHERE id = ?', [json_encode(['limitacoes' => $limitacoes], JSON_UNESCAPED_UNICODE), $id]);
    $ind = central_recalcular_indice($id);

    // 5. Fila de revisão (sempre: nada é aprovado automaticamente)
    central_mudar_status(null, $id, 'aguardando_revisao');
    return $ind;
}

/** Faz a triagem de tudo que está coletado ou em triagem. Uma falha não impede as outras. */
function central_triar_pendentes(int $limite = 50): array
{
    $ok = 0;
    $erros = 0;
    foreach (all("SELECT id FROM cp_noticias WHERE status IN ('coletada','triagem') ORDER BY id LIMIT " . max(1, $limite)) as $n) {
        try {
            central_triar((int)$n['id']);
            $ok++;
        } catch (Throwable $e) {
            $erros++;
            error_log('[central] triagem da notícia ' . $n['id'] . ' falhou: ' . $e->getMessage());
        }
    }
    return ['triadas' => $ok, 'erros' => $erros];
}

/* ========== Curadoria: afirmações, evidências e metadados ========== */

function central_adicionar_afirmacao(array $u, int $id, string $texto): void
{
    if (!pode_editar_midia($u)) throw new CentralErro('Sem permissão.');
    $texto = central_texto($texto, 600);
    if (mb_strlen($texto) < 10) throw new CentralErro('Escreva a afirmação com pelo menos 10 caracteres.');
    q("INSERT INTO cp_afirmacoes (noticia_id, texto, origem, criado_por) VALUES (?, ?, 'editor', ?)", [$id, $texto, $u['id']]);
    central_registrar_decisao($id, null, (int)$u['id'], 'afirmacao_adicionada', null, null, null, ['texto' => $texto]);
    central_recalcular_indice($id);
}

function central_remover_afirmacao(array $u, int $id, int $afirmacaoId): void
{
    if (!pode_editar_midia($u)) throw new CentralErro('Sem permissão.');
    $a = one('SELECT * FROM cp_afirmacoes WHERE id = ? AND noticia_id = ?', [$afirmacaoId, $id]);
    if (!$a) throw new CentralErro('Afirmação não encontrada.');
    q('DELETE FROM cp_afirmacoes WHERE id = ?', [$afirmacaoId]);
    central_registrar_decisao($id, null, (int)$u['id'], 'afirmacao_removida', null, null, null, ['texto' => $a['texto'], 'origem' => $a['origem']]);
    central_recalcular_indice($id);
}

/** Evidência registrada pela curadoria. A URL é conferida (só http/https) e nunca acessada aqui. */
function central_adicionar_evidencia(array $u, int $id, array $in): void
{
    if (!pode_editar_midia($u)) throw new CentralErro('Sem permissão.');
    $url = central_url_normalizar((string)($in['url'] ?? ''));
    if (!$url) throw new CentralErro('Informe o link completo da evidência, começando com https://');
    $titulo = central_texto((string)($in['titulo'] ?? ''), 300);
    if (mb_strlen($titulo) < 5) throw new CentralErro('Descreva a evidência em pelo menos 5 caracteres.');
    $tipo = isset(CP_TIPOS_EVIDENCIA[$in['tipo'] ?? '']) ? $in['tipo'] : 'outra';
    $relacao = isset(CP_RELACOES[$in['relacao'] ?? '']) ? $in['relacao'] : 'relacionada';
    $af = (int)($in['afirmacao_id'] ?? 0);
    if ($af && !val('SELECT id FROM cp_afirmacoes WHERE id = ? AND noticia_id = ?', [$af, $id])) throw new CentralErro('Afirmação inválida.');
    q("INSERT INTO cp_evidencias (noticia_id, afirmacao_id, tipo, titulo, url, dominio, relacao, origem, detalhes, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, 'editor', ?, ?)", [
        $id, $af ?: null, $tipo, $titulo, mb_substr($url, 0, 700), (string)parse_url($url, PHP_URL_HOST), $relacao,
        central_texto((string)($in['detalhes'] ?? ''), 1000) ?: null, $u['id'],
    ]);
    central_registrar_decisao($id, null, (int)$u['id'], 'evidencia_adicionada', null, null, null, ['titulo' => $titulo, 'url' => $url, 'tipo' => $tipo, 'relacao' => $relacao]);
    central_recalcular_indice($id);
}

/** A curadoria avalia uma evidência (inclusive as automáticas): relação com a notícia e a afirmação a que se refere. */
function central_avaliar_evidencia(array $u, int $id, int $evidenciaId, string $relacao, int $afirmacaoId = 0): void
{
    if (!pode_editar_midia($u)) throw new CentralErro('Sem permissão.');
    if (!isset(CP_RELACOES[$relacao])) throw new CentralErro('Relação inválida.');
    $e = one('SELECT * FROM cp_evidencias WHERE id = ? AND noticia_id = ?', [$evidenciaId, $id]);
    if (!$e) throw new CentralErro('Evidência não encontrada.');
    if ($afirmacaoId && !val('SELECT id FROM cp_afirmacoes WHERE id = ? AND noticia_id = ?', [$afirmacaoId, $id])) throw new CentralErro('Afirmação inválida.');
    // Avaliada por uma pessoa, a evidência passa a ser da curadoria e não é apagada numa nova triagem
    q("UPDATE cp_evidencias SET relacao = ?, afirmacao_id = ?, origem = 'editor' WHERE id = ?", [$relacao, $afirmacaoId ?: null, $evidenciaId]);
    central_registrar_decisao($id, null, (int)$u['id'], 'evidencia_avaliada', null, null, null,
        ['evidencia' => $e['titulo'], 'relacao' => [$e['relacao'], $relacao], 'afirmacao' => [$e['afirmacao_id'], $afirmacaoId ?: null]]);
    central_recalcular_indice($id);
}

/** Corrige título, resumo ou categoria, guardando o antes e o depois. */
function central_corrigir_metadados(array $u, int $id, array $in, string $justificativa): void
{
    if (!pode_editar_midia($u)) throw new CentralErro('Sem permissão.');
    if (mb_strlen(trim($justificativa)) < 5) throw new CentralErro('Informe o motivo da correção.');
    $n = one('SELECT * FROM cp_noticias WHERE id = ?', [$id]);
    if (!$n) throw new CentralErro('Notícia não encontrada.');
    $novo = [
        'titulo' => central_texto((string)($in['titulo'] ?? $n['titulo']), 300),
        'resumo' => central_texto((string)($in['resumo'] ?? (string)$n['resumo']), CENTRAL_RESUMO_MAX) ?: null,
        'categoria_id' => ((int)($in['categoria_id'] ?? 0)) ?: null,
    ];
    if (mb_strlen($novo['titulo']) < 5) throw new CentralErro('O título precisa ter pelo menos 5 caracteres.');
    if ($novo['categoria_id'] && !val('SELECT id FROM cp_categorias WHERE id = ?', [$novo['categoria_id']])) throw new CentralErro('Categoria inválida.');
    $mud = [];
    foreach ($novo as $k => $v) if ((string)$n[$k] !== (string)$v) $mud[$k] = [$n[$k], $v];
    if (!$mud) return;
    $auto = isset($mud['categoria_id']) ? 0 : (int)$n['categoria_auto']; // categoria escolhida por uma pessoa deixa de ser automática
    q('UPDATE cp_noticias SET titulo = ?, resumo = ?, categoria_id = ?, categoria_auto = ?, atualizado_em = NOW() WHERE id = ?',
        [$novo['titulo'], $novo['resumo'], $novo['categoria_id'], $auto, $id]);
    central_registrar_decisao($id, null, (int)$u['id'], 'metadados_corrigidos', null, null, $justificativa, $mud);
}

/* ========== Fontes ========== */

/**
 * Valida o cadastro de uma fonte. Nada é acessado aqui: a URL só é conferida (formato, esquema e domínio).
 * A proteção contra endereços internos acontece na coleta, em central_validar_url(). Retorna [dados, erros].
 */
function central_validar_fonte(array $in): array
{
    $e = [];
    $d = [];
    $d['nome'] = central_texto((string)($in['nome'] ?? ''), 120);
    if (mb_strlen($d['nome']) < 3) $e['nome'] = 'Informe o nome da fonte.';
    $d['tipo'] = in_array($in['tipo'] ?? '', ['rss', 'gdelt'], true) ? $in['tipo'] : 'rss';
    $d['dominio'] = strtolower(trim((string)($in['dominio'] ?? ''), " .\t\n\r"));
    if (!preg_match('/^(?=.{3,120}$)([a-z0-9-]+\.)+[a-z]{2,}$/', $d['dominio'])) $e['dominio'] = 'Informe só o domínio, como agenciabrasil.ebc.com.br.';
    foreach (['endpoint' => 'Endereço do feed ou da API', 'url_site' => 'Site'] as $k => $rot) {
        $u = central_url_normalizar((string)($in[$k] ?? ''));
        if (!$u || !str_starts_with($u, 'https://')) { $e[$k] = "$rot: use o endereço completo, com https://"; $d[$k] = ''; continue; }
        if (!isset($e['dominio']) && !central_host_permitido((string)parse_url($u, PHP_URL_HOST), $d['dominio'])) {
            $e[$k] = "$rot: o endereço precisa ser do domínio {$d['dominio']}.";
        }
        $d[$k] = mb_substr($u, 0, $k === 'endpoint' ? 500 : 255);
    }
    $d['categoria_padrao_id'] = ((int)($in['categoria_padrao_id'] ?? 0)) ?: null;
    if ($d['categoria_padrao_id'] && !val('SELECT id FROM cp_categorias WHERE id = ?', [$d['categoria_padrao_id']])) $e['categoria_padrao_id'] = 'Categoria inválida.';
    $d['frequencia_min'] = max(15, min(1440, (int)($in['frequencia_min'] ?? 60)));
    $d['condicoes_uso'] = central_texto((string)($in['condicoes_uso'] ?? ''), 2000) ?: null;
    $d['observacoes'] = central_texto((string)($in['observacoes'] ?? ''), 2000) ?: null;
    if (!$d['condicoes_uso']) $e['condicoes_uso'] = 'Registre as condições de uso do conteúdo, ou que elas ainda precisam ser conferidas.';
    return [$d, $e];
}

/* ========== Demonstração ========== */

/**
 * Cria notícias FICTÍCIAS para testar o painel, numa fonte bloqueada (nunca coletada) com domínio .invalid.
 * Os títulos começam com [DEMONSTRAÇÃO] para não serem confundidos com notícias reais. Só com debug ligado.
 */
function central_criar_demo(): int
{
    q("INSERT IGNORE INTO cp_fontes (nome, tipo, url_site, dominio, endpoint, status, frequencia_min, observacoes)
        VALUES ('Fonte fictícia de demonstração', 'rss', 'https://demo.exemplo.invalid', 'exemplo.invalid',
        'https://demo.exemplo.invalid/feed.xml', 'bloqueada', 60, 'Fonte inexistente, usada só para dados de demonstração.')");
    $fonte = one("SELECT * FROM cp_fontes WHERE endpoint = 'https://demo.exemplo.invalid/feed.xml'");
    $itens = [
        ['[DEMONSTRAÇÃO] Comissão aprova projeto fictício PL 9999/2026 sobre hortas urbanas', 'Texto fictício: a comissão aprovou por 12 votos a 3 o projeto de demonstração, que destina R$ 10 milhões a hortas comunitárias.'],
        ['[DEMONSTRAÇÃO] Ministério anuncia programa fictício de bolsas para professores', 'Texto fictício: o programa de demonstração prevê 5 mil bolsas a partir de março.'],
        ['[DEMONSTRAÇÃO] Senado debate proposta fictícia sobre transporte público', 'Texto fictício sem números nem atos oficiais, para mostrar uma notícia sem afirmações extraídas.'],
    ];
    $n = 0;
    foreach ($itens as $i => [$titulo, $resumo]) {
        $n += central_guardar_itens($fonte, [[
            'titulo' => $titulo, 'link' => 'https://demo.exemplo.invalid/noticia-' . ($i + 1) . '-' . date('YmdHis'),
            'data' => date('Y-m-d H:i:s', time() - $i * 3600), 'resumo' => $resumo,
        ]]);
    }
    central_triar_pendentes();
    return $n;
}

/* ========== Consultas públicas ========== */

/** Endereço de uma página da Central Política. */
function central_url_politica(string $pagina, array $q = [], bool $absoluta = false): string
{
    $caminho = 'politica' . ($pagina !== '' ? '/' . $pagina : '');
    $u = url($caminho, $q);
    return $absoluta ? rtrim((string)config('base_url'), '/') . $u : $u;
}

/** Notícias publicadas, com filtros de categoria, fonte e texto. Só metadados e o link original. */
function central_noticias_publicadas(array $f, int $limite, int $pular = 0): array
{
    [$w, $p] = central_where_publicas($f);
    return all("SELECT n.id, n.titulo, n.resumo, n.url, n.publicado_original_em, n.publicado_em, c.nome AS categoria, fo.nome AS fonte
        FROM cp_noticias n JOIN cp_fontes fo ON fo.id = n.fonte_id LEFT JOIN cp_categorias c ON c.id = n.categoria_id
        WHERE $w ORDER BY COALESCE(n.publicado_original_em, n.publicado_em) DESC, n.id DESC LIMIT " . max(1, $limite) . ' OFFSET ' . max(0, $pular), $p);
}

function central_where_publicas(array $f): array
{
    $w = ["n.status = 'publicada'"];
    $p = [];
    if (!empty($f['categoria'])) { $w[] = 'n.categoria_id = ?'; $p[] = (int)$f['categoria']; }
    if (!empty($f['fonte'])) { $w[] = 'n.fonte_id = ?'; $p[] = (int)$f['fonte']; }
    if (($f['q'] ?? '') !== '') {
        $t = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string)$f['q']) . '%';
        $w[] = '(n.titulo LIKE ? OR n.resumo LIKE ?)';
        array_push($p, $t, $t);
    }
    return [implode(' AND ', $w), $p];
}

/** Evidências documentadas de uma notícia publicada, para o bloco "Como verificamos" (só as avaliadas pela curadoria). */
function central_evidencias_publicas(int $id): array
{
    return all("SELECT tipo, titulo, url, relacao FROM cp_evidencias WHERE noticia_id = ? AND origem = 'editor' AND relacao IN ('confirma','contradiz') ORDER BY id", [$id]);
}
