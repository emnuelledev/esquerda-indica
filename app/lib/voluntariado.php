<?php
/**
 * Mutirões e vagas de voluntariado ("chamadas").
 *
 * Quem mantém uma iniciativa ou organização publicada abre uma chamada. Ela passa pela análise da
 * equipe e, aprovada, aparece em /voluntariado. Membros se inscrevem com um clique; quem organiza vê
 * o nome, o perfil e o WhatsApp de quem se inscreveu (a pessoa é avisada disso antes de confirmar).
 *
 * Chamada vencida (data passada ou inscrições encerradas) sai da lista sozinha: é calculado, não é status.
 */

const CHAMADA_TIPOS = [
    'mutirao'      => ['rotulo' => 'Mutirão', 'ajuda' => 'Ação coletiva com dia e hora marcados.'],
    'voluntariado' => ['rotulo' => 'Voluntariado', 'ajuda' => 'Ajuda contínua ou com prazo, sem data única.'],
];

const CHAMADA_STATUS = [
    'pendente'  => 'Em análise',
    'aberta'    => 'Aberta',
    'rejeitada' => 'Não aprovada',
    'encerrada' => 'Encerrada',
    'removida'  => 'Removida pela equipe',
];

const CHAMADA_SELECT = "SELECT ch.*, c.nome AS cidade_nome, es.uf, es.nome AS estado_nome,
    i.nome AS iniciativa_nome, i.status AS iniciativa_status, o.nome AS organizacao_nome, o.status AS organizacao_status,
    (SELECT COUNT(*) FROM chamada_inscricoes ci WHERE ci.chamada_id = ch.id) AS inscritos
  FROM chamadas ch
  LEFT JOIN cidades c ON c.id = ch.cidade_id
  LEFT JOIN estados es ON es.id = ch.estado_id
  LEFT JOIN iniciativas i ON i.id = ch.iniciativa_id
  LEFT JOIN organizacoes o ON o.id = ch.organizacao_id";

/** Chamada visível ao público (mesma regra de chamada_visivel()). Usa os aliases de CHAMADA_SELECT. */
const CHAMADA_VISIVEL = "ch.status = 'aberta'
  AND (ch.quando_em IS NULL OR ch.quando_em > NOW())
  AND (ch.inscricoes_ate IS NULL OR ch.inscricoes_ate >= CURDATE())
  AND ((ch.iniciativa_id IS NOT NULL AND i.status = 'publicado') OR (ch.iniciativa_id IS NULL AND o.status = 'publicado'))";

function voluntariado_ativo(): bool
{
    return cfg('voluntariado_ativo') === '1' && comunidade_ativa();
}

function chamada_carregar(int $id): ?array
{
    try {
        return one(CHAMADA_SELECT . ' WHERE ch.id = ?', [$id]);
    } catch (Throwable $e) {
        return null;
    }
}

/** De quem é a chamada: ['iniciativa', id] ou ['organizacao', id]. */
function chamada_dono(array $c): array
{
    return $c['iniciativa_id'] ? ['iniciativa', (int)$c['iniciativa_id']] : ['organizacao', (int)$c['organizacao_id']];
}

function chamada_vencida(array $c): bool
{
    if ($c['quando_em'] && strtotime($c['quando_em']) <= time()) return true;
    return $c['inscricoes_ate'] && $c['inscricoes_ate'] < date('Y-m-d');
}

function chamada_visivel(array $c): bool
{
    if (!voluntariado_ativo() || $c['status'] !== 'aberta' || chamada_vencida($c)) return false;
    return $c['iniciativa_id'] ? ($c['iniciativa_status'] ?? '') === 'publicado' : ($c['organizacao_status'] ?? '') === 'publicado';
}

/** Pode editar, encerrar e ver as inscrições: quem pode editar a iniciativa ou organização, ou quem abriu a chamada. */
function chamada_pode_gerir(?array $u, array $c): bool
{
    if (!comunidade_pode_criar($u)) return false;
    if ((int)($c['criado_por'] ?? 0) === (int)$u['id']) return true;
    [$tipo, $id] = chamada_dono($c);
    if (!$id) return false;
    $item = comunidade_item($tipo, $id);
    return $item && comunidade_pode_editar($u, $tipo, $item);
}

function chamada_pode_ver(?array $u, array $c): bool
{
    if (pode_moderar($u) || chamada_pode_gerir($u, $c)) return true;
    return chamada_visivel($c) && ($u !== null || comunidade_publica());
}

/** "sáb., 29/11/2026, 09:00" para mutirões; prazo ou "Contínuo" para voluntariado. */
function chamada_quando(array $c): string
{
    if ($c['quando_em']) {
        $t = strtotime($c['quando_em']);
        return DIAS_SEMANA[(int)date('w', $t)] . ', ' . date('d/m/Y, H:i', $t);
    }
    return $c['inscricoes_ate'] ? 'Inscrições até ' . date('d/m/Y', strtotime($c['inscricoes_ate'])) : 'Contínuo, sem data marcada';
}

function chamada_local(array $c): string
{
    if ($c['modalidade'] === 'online') return 'Online';
    $txt = !empty($c['cidade_nome']) ? $c['cidade_nome'] . ', ' . $c['uf'] : (string)($c['estado_nome'] ?? '');
    return $c['modalidade'] === 'hibrido' ? $txt . ' e online' : $txt;
}

/** Vagas que sobram, ou null quando não há limite. */
function chamada_vagas_restantes(array $c): ?int
{
    return $c['vagas'] ? max(0, (int)$c['vagas'] - (int)$c['inscritos']) : null;
}

/**
 * Confere o formulário. Retorna [$dados, $erros].
 * Campos: tipo, titulo, descricao, modalidade, estado_id, cidade_id, local_publico, data, hora, inscricoes_ate, vagas.
 */
function chamada_validar(array $in): array
{
    $d = [];
    $e = [];
    $d['tipo'] = isset(CHAMADA_TIPOS[$in['tipo'] ?? '']) ? $in['tipo'] : '';
    if ($d['tipo'] === '') $e['tipo'] = 'Escolha se é um mutirão ou voluntariado.';
    $d['titulo'] = trim(mb_substr((string)($in['titulo'] ?? ''), 0, 200));
    if (mb_strlen($d['titulo']) < 5 || mb_strlen($d['titulo']) > 120) $e['titulo'] = 'Use um título de 5 a 120 caracteres.';
    $d['descricao'] = trim(str_replace("\r", '', (string)($in['descricao'] ?? '')));
    if (mb_strlen($d['descricao']) < 30) $e['descricao'] = 'Conte o que a pessoa vai fazer, em pelo menos 30 caracteres.';
    elseif (mb_strlen($d['descricao']) > 3000) $e['descricao'] = 'Use no máximo 3.000 caracteres.';
    $d['modalidade'] = isset(EVENTO_MODALIDADES[$in['modalidade'] ?? '']) ? $in['modalidade'] : 'presencial';

    $d['estado_id'] = (int)($in['estado_id'] ?? 0) ?: null;
    $d['cidade_id'] = (int)($in['cidade_id'] ?? 0) ?: null;
    if ($d['modalidade'] === 'online') {
        $d['estado_id'] = $d['cidade_id'] = null;
    } elseif (!$d['cidade_id']) {
        $e['cidade_id'] = 'Escolha a cidade.';
    } else {
        $uf = val('SELECT estado_id FROM cidades WHERE id = ?', [$d['cidade_id']]);
        if (!$uf) $e['cidade_id'] = 'Cidade inválida.';
        else $d['estado_id'] = (int)$uf;
    }
    $d['local_publico'] = trim(mb_substr((string)($in['local_publico'] ?? ''), 0, 200)) ?: null;
    if ($d['modalidade'] === 'online') $d['local_publico'] = null;

    $data = trim((string)($in['data'] ?? ''));
    $hora = trim((string)($in['hora'] ?? ''));
    $d['quando_em'] = null;
    if ($data !== '' || $d['tipo'] === 'mutirao') {
        $dt = evento_para_plataforma($data, $hora, 'America/Sao_Paulo');
        if (!$dt) $e['data'] = $d['tipo'] === 'mutirao' ? 'Informe o dia e a hora do mutirão.' : 'Data ou hora inválida.';
        elseif (strtotime($dt) <= time()) $e['data'] = 'A data precisa ser no futuro.';
        elseif (strtotime($dt) > strtotime('+1 year')) $e['data'] = 'Marque no máximo um ano à frente.';
        else $d['quando_em'] = $dt;
    }
    $ate = trim((string)($in['inscricoes_ate'] ?? ''));
    $d['inscricoes_ate'] = null;
    if ($ate !== '') {
        $okData = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) && checkdate((int)substr($ate, 5, 2), (int)substr($ate, 8, 2), (int)substr($ate, 0, 4));
        if (!$okData || $ate < date('Y-m-d')) $e['inscricoes_ate'] = 'Use uma data de hoje em diante.';
        elseif ($d['quando_em'] && $ate > substr($d['quando_em'], 0, 10)) $e['inscricoes_ate'] = 'As inscrições precisam fechar até o dia do mutirão.';
        else $d['inscricoes_ate'] = $ate;
    }
    $vagas = trim((string)($in['vagas'] ?? ''));
    $d['vagas'] = null;
    if ($vagas !== '') {
        if (!ctype_digit($vagas) || (int)$vagas < 1 || (int)$vagas > 999) $e['vagas'] = 'Use um número de 1 a 999, ou deixe em branco.';
        else $d['vagas'] = (int)$vagas;
    }
    return [$d, $e];
}

/**
 * Abre uma chamada nova ou altera uma existente. Sempre (re)envia para a análise da equipe.
 * $dono: ['iniciativa'|'organizacao', id], só para chamada nova. Retorna o id.
 */
function chamada_salvar(array $u, ?array $c, ?array $dono, array $d): int
{
    if (!voluntariado_ativo()) throw new DomainException('O voluntariado está desligado.');
    if ($c) {
        if (!chamada_pode_gerir($u, $c)) throw new DomainException('Você não pode alterar esta chamada.');
        if (in_array($c['status'], ['removida', 'encerrada'], true)) throw new DomainException('Esta chamada foi encerrada e não pode mais ser alterada.');
        [$tipoDono, $idDono] = chamada_dono($c);
    } else {
        [$tipoDono, $idDono] = $dono ?? ['', 0];
        if (!in_array($tipoDono, ['iniciativa', 'organizacao'], true)) throw new DomainException('Escolha a iniciativa ou organização.');
    }
    $item = $idDono ? comunidade_item($tipoDono, (int)$idDono) : null;
    if (!$item || $item['status'] !== 'publicado' || !comunidade_pode_editar($u, $tipoDono, $item)) {
        throw new DomainException('Só quem mantém uma iniciativa ou organização publicada pode abrir chamadas para ela.');
    }
    if (!limite_consumir('chamada', (string)$u['id'], 20, 24 * 60)) throw new DomainException('Você enviou muitas chamadas hoje. Tente de novo amanhã.');

    $campos = ['tipo', 'titulo', 'descricao', 'modalidade', 'estado_id', 'cidade_id', 'local_publico', 'quando_em', 'inscricoes_ate', 'vagas'];
    $valores = array_map(fn($k) => $d[$k], $campos);
    if ($c) {
        q("UPDATE chamadas SET tipo = ?, titulo = ?, descricao = ?, modalidade = ?, estado_id = ?, cidade_id = ?, local_publico = ?,
            quando_em = ?, inscricoes_ate = ?, vagas = ?, status = 'pendente', motivo = NULL, decidido_por = NULL, decidido_em = NULL,
            enviado_em = NOW(), atualizado_em = NOW() WHERE id = ?", [...$valores, $c['id']]);
        return (int)$c['id'];
    }
    q("INSERT INTO chamadas (tipo, titulo, descricao, modalidade, estado_id, cidade_id, local_publico, quando_em, inscricoes_ate, vagas,
        iniciativa_id, organizacao_id, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [...$valores, $tipoDono === 'iniciativa' ? $idDono : null, $tipoDono === 'organizacao' ? $idDono : null, $u['id']]);
    return (int)db()->lastInsertId();
}

/** Avisa todas as pessoas inscritas. */
function chamada_avisar_inscritos(int $id, string $tipo, string $texto): void
{
    foreach (all('SELECT usuario_id FROM chamada_inscricoes WHERE chamada_id = ?', [$id]) as $i) {
        avisar((int)$i['usuario_id'], $tipo, $texto, 'voluntariado/' . $id);
    }
}

/** Decisão da moderação: 'aprovar' ou 'rejeitar' (em análise), 'remover' (aberta). */
function chamada_decidir(array $mod, int $id, string $decisao, string $motivo = ''): void
{
    if (!pode_moderar($mod)) throw new DomainException('Só a moderação decide.');
    $motivo = trim(mb_substr($motivo, 0, 255));
    transacao(function () use ($mod, $id, $decisao, $motivo) {
        $c = one('SELECT * FROM chamadas WHERE id = ? FOR UPDATE', [$id]);
        if (!$c) throw new DomainException('Chamada não encontrada.');
        $titulo = '"' . $c['titulo'] . '"';
        if ($decisao === 'aprovar' && $c['status'] === 'pendente') {
            q("UPDATE chamadas SET status = 'aberta', decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$mod['id'], $id]);
            avisar((int)$c['criado_por'], 'chamada_decidida', "Sua chamada $titulo foi aprovada e já está aberta para inscrições.", 'voluntariado/' . $id);
        } elseif ($decisao === 'rejeitar' && $c['status'] === 'pendente') {
            if (mb_strlen($motivo) < 5) throw new DomainException('Escreva o motivo para quem enviou.');
            q("UPDATE chamadas SET status = 'rejeitada', motivo = ?, decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$motivo, $mod['id'], $id]);
            avisar((int)$c['criado_por'], 'chamada_decidida', "Sua chamada $titulo não foi aprovada. Motivo: $motivo", 'voluntariado/' . $id);
        } elseif ($decisao === 'remover' && $c['status'] === 'aberta') {
            if (mb_strlen($motivo) < 5) throw new DomainException('Escreva o motivo da remoção.');
            q("UPDATE chamadas SET status = 'removida', motivo = ?, decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$motivo, $mod['id'], $id]);
            avisar((int)$c['criado_por'], 'chamada_decidida', "Sua chamada $titulo foi removida pela equipe. Motivo: $motivo", 'voluntariado/' . $id);
            chamada_avisar_inscritos($id, 'chamada_encerrada', "A chamada $titulo, em que você se inscreveu, foi cancelada.");
        } else {
            throw new DomainException('Essa decisão não vale para a situação atual da chamada.');
        }
        historico(null, null, 'voluntariado', 'Chamada ' . ['aprovar' => 'aprovada', 'rejeitar' => 'recusada', 'remover' => 'removida'][$decisao] . ': ' . $c['titulo'],
            ['chamada_id' => $id, 'motivo' => $motivo ?: null], 'admin');
    });
}

/** Quem organiza encerra a chamada antes do prazo. As pessoas inscritas são avisadas. */
function chamada_encerrar(array $u, int $id): void
{
    $c = chamada_carregar($id);
    if (!$c || !chamada_pode_gerir($u, $c)) throw new DomainException('Você não pode encerrar esta chamada.');
    if (!in_array($c['status'], ['pendente', 'aberta'], true)) throw new DomainException('Esta chamada já está fechada.');
    q("UPDATE chamadas SET status = 'encerrada', atualizado_em = NOW() WHERE id = ?", [$id]);
    chamada_avisar_inscritos($id, 'chamada_encerrada', 'A chamada "' . $c['titulo'] . '", em que você se inscreveu, foi encerrada por quem organiza.');
}

/** Inscreve a pessoa. Lança DomainException com a mensagem para a tela. */
function chamada_inscrever(array $u, int $id, string $mensagem = ''): void
{
    if (($u['status'] ?? '') !== 'ativo') throw new DomainException('Sua conta não pode se inscrever agora.');
    if (!limite_consumir('inscricao', (string)$u['id'], 30, 24 * 60)) throw new DomainException('Muitas inscrições hoje. Tente de novo amanhã.');
    $mensagem = trim(mb_substr(str_replace("\r", '', $mensagem), 0, 300));
    $novo = transacao(function () use ($u, $id, $mensagem) {
        $c = one(CHAMADA_SELECT . ' WHERE ch.id = ? FOR UPDATE', [$id]);
        if (!$c || !chamada_visivel($c)) throw new DomainException('Esta chamada não está mais aberta.');
        if (val('SELECT 1 FROM chamada_inscricoes WHERE chamada_id = ? AND usuario_id = ?', [$id, $u['id']])) return null;
        if (chamada_vagas_restantes($c) === 0) throw new DomainException('As vagas desta chamada já foram preenchidas.');
        q('INSERT INTO chamada_inscricoes (chamada_id, usuario_id, mensagem) VALUES (?, ?, ?)', [$id, $u['id'], $mensagem !== '' ? $mensagem : null]);
        return $c;
    });
    if ($novo && $novo['criado_por'] && (int)$novo['criado_por'] !== (int)$u['id']) {
        avisar((int)$novo['criado_por'], 'chamada_inscricao', nome_exibicao($u) . ' se inscreveu em "' . $novo['titulo'] . '".', 'voluntariado/' . $id . '#inscricoes');
    }
}

function chamada_cancelar_inscricao(array $u, int $id): bool
{
    return (bool)q('DELETE FROM chamada_inscricoes WHERE chamada_id = ? AND usuario_id = ?', [$id, $u['id']])->rowCount();
}

function chamada_inscrito(?array $u, int $id): bool
{
    if (!$u) return false;
    try {
        return (bool)val('SELECT 1 FROM chamada_inscricoes WHERE chamada_id = ? AND usuario_id = ?', [$id, $u['id']]);
    } catch (Throwable $e) {
        return false;
    }
}

/** Inscrições para quem organiza: nome, perfil e contato que a pessoa já mostra no próprio perfil. */
function chamada_inscricoes(int $id): array
{
    return all("SELECT i.mensagem, i.criado_em, u.id, u.responsavel, u.empresa, u.whatsapp, u.telefone, u.foto, u.papel, u.status
        FROM chamada_inscricoes i JOIN usuarios u ON u.id = i.usuario_id
        WHERE i.chamada_id = ? ORDER BY i.criado_em", [$id]);
}

/** WHERE da lista pública, com filtros tipo, estado e cidade. Online vale para qualquer região. */
function chamadas_where(array $f): array
{
    $w = [CHAMADA_VISIVEL];
    $p = [];
    if (!empty($f['tipo']) && isset(CHAMADA_TIPOS[$f['tipo']])) { $w[] = 'ch.tipo = ?'; $p[] = $f['tipo']; }
    if (!empty($f['cidade'])) { $w[] = "(ch.modalidade = 'online' OR ch.cidade_id = ?)"; $p[] = (int)$f['cidade']; }
    elseif (!empty($f['estado'])) { $w[] = "(ch.modalidade = 'online' OR ch.estado_id = ?)"; $p[] = (int)$f['estado']; }
    return [implode(' AND ', $w), $p];
}

/** Chamadas abertas de uma iniciativa ou organização (página do item). */
function chamadas_do_item(string $tipo, int $id): array
{
    if (!voluntariado_ativo() || !in_array($tipo, ['iniciativa', 'organizacao'], true)) return [];
    try {
        $col = $tipo === 'iniciativa' ? 'ch.iniciativa_id' : 'ch.organizacao_id';
        return all(CHAMADA_SELECT . " WHERE $col = ? AND " . CHAMADA_VISIVEL . ' ORDER BY ch.quando_em IS NULL, ch.quando_em LIMIT 20', [$id]);
    } catch (Throwable $e) {
        return [];
    }
}

/** Chamadas que a pessoa abriu ou mantém (pela iniciativa ou organização). */
function chamadas_da_pessoa(array $u): array
{
    $uid = (int)$u['id'];
    $reps = "(SELECT organizacao_id FROM organizacao_membros WHERE usuario_id = $uid AND status = 'ativo')";
    try {
        return all(CHAMADA_SELECT . " WHERE ch.criado_por = ? OR ch.organizacao_id IN $reps OR i.organizacao_id IN $reps OR i.cadastrado_por = ?
            ORDER BY FIELD(ch.status, 'pendente', 'aberta', 'rejeitada', 'encerrada', 'removida'), ch.enviado_em DESC LIMIT 100", [$uid, $uid]);
    } catch (Throwable $e) {
        return [];
    }
}

/** Inscrições da pessoa, das chamadas ainda existentes. */
function inscricoes_da_pessoa(array $u): array
{
    try {
        return all(CHAMADA_SELECT . ' JOIN chamada_inscricoes mi ON mi.chamada_id = ch.id AND mi.usuario_id = ?
            ORDER BY ch.quando_em IS NULL, ch.quando_em, mi.criado_em DESC LIMIT 100', [$u['id']]);
    } catch (Throwable $e) {
        return [];
    }
}

/** Fila da moderação. */
function chamadas_fila(string $status = 'pendente'): array
{
    try {
        return all(CHAMADA_SELECT . ' WHERE ch.status = ? ORDER BY ch.enviado_em LIMIT 100', [$status]);
    } catch (Throwable $e) {
        return [];
    }
}

function chamadas_pendencias(): int
{
    if (!voluntariado_ativo()) return 0;
    try {
        return (int)val("SELECT COUNT(*) FROM chamadas WHERE status = 'pendente'");
    } catch (Throwable $e) {
        return 0;
    }
}

/** Situação para quem organiza: [rótulo, classe da etiqueta]. */
function chamada_situacao(array $c): array
{
    if ($c['status'] === 'aberta' && chamada_vencida($c)) return ['Prazo encerrado', 'etiqueta'];
    if ($c['status'] === 'aberta' && !chamada_visivel($c)) return ['Fora do ar', 'etiqueta'];
    $cls = ['pendente' => 'etiqueta etiqueta-preta', 'aberta' => 'etiqueta etiqueta-verde', 'rejeitada' => 'etiqueta etiqueta-vermelha'][$c['status']] ?? 'etiqueta';
    return [CHAMADA_STATUS[$c['status']] ?? $c['status'], $cls];
}
