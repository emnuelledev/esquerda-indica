<?php
/**
 * Engajamento: favoritos, lembretes de evento, recomendações entre membros, visitas aos perfis,
 * arquivo de calendário (.ics) e compartilhamento pelo WhatsApp.
 *
 * Tudo aqui depende da migração 0006. Antes dela, as funções de leitura devolvem vazio e as de
 * gravação não fazem nada, para não quebrar as telas que já existiam.
 */

/* ========== Favoritos ========== */

/** O que pode ser salvo. 'tabela' e 'visivel' montam a consulta que esconde o que saiu do ar. */
const FAVORITOS_TIPOS = [
    'perfil'      => ['rotulo' => 'Perfis', 'icone' => 'conta'],
    'evento'      => ['rotulo' => 'Eventos', 'icone' => 'calendario'],
    'chamada'     => ['rotulo' => 'Mutirões e voluntariado', 'icone' => 'maos'],
    'iniciativa'  => ['rotulo' => 'Iniciativas', 'icone' => 'comunidade'],
    'organizacao' => ['rotulo' => 'Organizações', 'icone' => 'predio'],
];

/** Máximo de itens salvos por pessoa (evita abuso da tabela). */
const FAVORITOS_LIMITE = 500;

function favorito_salvo(?array $u, string $tipo, int $id): bool
{
    if (!$u || !isset(FAVORITOS_TIPOS[$tipo])) return false;
    try {
        return (bool)val('SELECT 1 FROM favoritos WHERE usuario_id = ? AND tipo = ? AND alvo_id = ?', [$u['id'], $tipo, $id]);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Endereço do item salvo, ou null se ele não existe ou não está visível para a pessoa.
 * Serve também para conferir o alvo antes de salvar e para voltar à página depois.
 */
function favorito_alvo(array $u, string $tipo, int $id): ?string
{
    switch ($tipo) {
        case 'perfil':
            $ok = val("SELECT 1 FROM usuarios WHERE id = ? AND papel = 'usuario' AND status = 'ativo'", [$id]);
            return $ok ? url('p/' . $id) : null;
        case 'iniciativa':
        case 'organizacao':
        case 'evento':
            if (!comunidade_ativa() && !pode_moderar($u)) return null;
            $item = comunidade_item($tipo, $id);
            return $item && $item['status'] === 'publicado' ? comunidade_url($tipo, $id) : null;
        case 'chamada':
            $c = chamada_carregar($id);
            return $c && chamada_visivel($c) ? url('voluntariado/' . $id) : null;
    }
    return null;
}

/** Salva ou tira dos salvos. Retorna true se ficou salvo. */
function favorito_alternar(array $u, string $tipo, int $id): bool
{
    if (!isset(FAVORITOS_TIPOS[$tipo])) throw new InvalidArgumentException('Tipo inválido');
    $uid = (int)$u['id'];
    if (q('DELETE FROM favoritos WHERE usuario_id = ? AND tipo = ? AND alvo_id = ?', [$uid, $tipo, $id])->rowCount()) return false;
    if ((int)val('SELECT COUNT(*) FROM favoritos WHERE usuario_id = ?', [$uid]) >= FAVORITOS_LIMITE) {
        throw new DomainException('Você chegou ao limite de ' . FAVORITOS_LIMITE . ' itens salvos. Tire alguns antes de salvar outro.');
    }
    q('INSERT IGNORE INTO favoritos (usuario_id, tipo, alvo_id) VALUES (?, ?, ?)', [$uid, $tipo, $id]);
    return true;
}

/**
 * Itens salvos que continuam visíveis, por tipo, e quantos saíram do ar.
 * Retorna ['grupos' => [tipo => [itens]], 'fora' => n].
 */
function favoritos_da_pessoa(array $u): array
{
    $uid = (int)$u['id'];
    $grupos = [];
    $total = 0;
    try {
        $total = (int)val('SELECT COUNT(*) FROM favoritos WHERE usuario_id = ?', [$uid]);
        if (!$total) return ['grupos' => [], 'fora' => 0];
        $grupos['perfil'] = all(PERFIL_SELECT . " JOIN favoritos f ON f.alvo_id = u.id AND f.tipo = 'perfil' AND f.usuario_id = ?
            WHERE u.papel = 'usuario' AND u.status = 'ativo' ORDER BY f.criado_em DESC", [$uid]);
        if (comunidade_ativa()) {
            foreach (['evento', 'iniciativa', 'organizacao'] as $tipo) {
                $ordem = $tipo === 'evento' ? evento_sql_encerrado('x') . ', x.inicio_em' : 'f.criado_em DESC';
                $grupos[$tipo] = all(comunidade_select($tipo) . " JOIN favoritos f ON f.alvo_id = x.id AND f.tipo = ? AND f.usuario_id = ?
                    WHERE " . comunidade_sql_visivel('x') . " ORDER BY $ordem", [$tipo, $uid]);
            }
            if (voluntariado_ativo()) {
                $grupos['chamada'] = all(CHAMADA_SELECT . " JOIN favoritos f ON f.alvo_id = ch.id AND f.tipo = 'chamada' AND f.usuario_id = ?
                    WHERE " . CHAMADA_VISIVEL . ' ORDER BY ch.quando_em IS NULL, ch.quando_em, f.criado_em DESC', [$uid]);
            }
        }
    } catch (Throwable $e) {
        return ['grupos' => [], 'fora' => 0];
    }
    $grupos = array_filter($grupos);
    $visiveis = array_sum(array_map('count', $grupos));
    // Ordem fixa de exibição
    $ordenado = [];
    foreach (array_keys(FAVORITOS_TIPOS) as $t) if (isset($grupos[$t])) $ordenado[$t] = $grupos[$t];
    return ['grupos' => $ordenado, 'fora' => max(0, $total - $visiveis)];
}

/* ========== Lembretes ========== */

/**
 * Cria os lembretes do sino para eventos salvos e mutirões com inscrição que começam nas próximas 24 horas.
 * Roda quando o sino é montado. A marca lembrado_em é gravada antes do aviso, numa única atualização
 * condicionada, para duas abas abertas ao mesmo tempo não avisarem duas vezes.
 */
function lembretes_gerar(int $uid): int
{
    if (!avisos_quer($uid, 'lembretes')) return 0;
    $n = 0;
    try {
        if (comunidade_ativa()) {
            $eventos = all("SELECT f.id AS fav_id, e.id, e.nome, e.inicio_em, e.fuso FROM favoritos f
                JOIN eventos e ON e.id = f.alvo_id
                WHERE f.usuario_id = ? AND f.tipo = 'evento' AND f.lembrado_em IS NULL AND e.status = 'publicado'
                  AND e.inicio_em > NOW() AND e.inicio_em <= NOW() + INTERVAL 24 HOUR", [$uid]);
            foreach ($eventos as $ev) {
                if (!q('UPDATE favoritos SET lembrado_em = NOW() WHERE id = ? AND lembrado_em IS NULL', [$ev['fav_id']])->rowCount()) continue;
                [$dia, $hora] = evento_no_fuso($ev['inicio_em'], (string)$ev['fuso']);
                avisar($uid, 'lembrete', 'Lembrete: "' . $ev['nome'] . '" começa ' . lembrete_quando($dia, $hora) . '.',
                    comunidade_tipo('evento')['rota'] . '/' . $ev['id']);
                $n++;
            }
        }
        if (voluntariado_ativo()) {
            $mutiroes = all("SELECT ch.id, ch.titulo, ch.quando_em FROM chamada_inscricoes i
                JOIN chamadas ch ON ch.id = i.chamada_id
                WHERE i.usuario_id = ? AND i.lembrado_em IS NULL AND ch.status = 'aberta'
                  AND ch.quando_em > NOW() AND ch.quando_em <= NOW() + INTERVAL 24 HOUR", [$uid]);
            foreach ($mutiroes as $m) {
                if (!q('UPDATE chamada_inscricoes SET lembrado_em = NOW() WHERE chamada_id = ? AND usuario_id = ? AND lembrado_em IS NULL', [$m['id'], $uid])->rowCount()) continue;
                $dt = strtotime($m['quando_em']);
                avisar($uid, 'lembrete', 'Lembrete: "' . $m['titulo'] . '" é ' . lembrete_quando(date('Y-m-d', $dt), date('H:i', $dt)) . '. Você se inscreveu.',
                    'voluntariado/' . $m['id']);
                $n++;
            }
        }
    } catch (Throwable $e) {
        return $n; // Banco ainda sem a migração 0006
    }
    return $n;
}

/** "hoje às 19:00", "amanhã às 08:30" ou "em 28/11 às 10:00". */
function lembrete_quando(string $dia, string $hora): string
{
    $hoje = date('Y-m-d');
    if ($dia === $hoje) return "hoje às $hora";
    if ($dia === date('Y-m-d', strtotime('+1 day'))) return "amanhã às $hora";
    return 'em ' . date('d/m', strtotime($dia)) . " às $hora";
}

/* ========== Calendário (.ics) ========== */

/** Escapa texto para o formato iCalendar (RFC 5545). */
function ics_texto(string $s): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $s);
}

/** Quebra linhas com mais de 75 bytes, sem cortar caracteres UTF-8 no meio. */
function ics_dobrar(string $linha): string
{
    $saida = '';
    $atual = '';
    foreach (preg_split('//u', $linha, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if (strlen($atual) + strlen($ch) > ($saida === '' ? 75 : 74)) {
            $saida .= ($saida === '' ? '' : "\r\n ") . $atual;
            $atual = '';
        }
        $atual .= $ch;
    }
    return $saida === '' ? $atual : $saida . "\r\n " . $atual;
}

/**
 * Monta um arquivo .ics com um compromisso. Datas no fuso da plataforma, gravadas em UTC.
 * $d: uid, inicio, fim (opcional), titulo, descricao, local, url.
 */
function ics_montar(array $d): string
{
    $utc = fn(string $dt) => gmdate('Ymd\THis\Z', strtotime($dt));
    $fim = $d['fim'] ?: date('Y-m-d H:i:s', strtotime($d['inicio']) + 2 * 3600);
    $host = parse_url(url_absoluta('/'), PHP_URL_HOST) ?: 'esquerda-indica';
    $linhas = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Esquerda Indica//Agenda//PT-BR',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:' . $d['uid'] . '@' . $host,
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $utc($d['inicio']),
        'DTEND:' . $utc($fim),
        'SUMMARY:' . ics_texto($d['titulo']),
        'DESCRIPTION:' . ics_texto(mb_substr(trim((string)$d['descricao']), 0, 1000) . "\n\n" . $d['url']),
        'URL:' . $d['url'],
    ];
    if (!empty($d['local'])) $linhas[] = 'LOCATION:' . ics_texto($d['local']);
    $linhas[] = 'BEGIN:VALARM';
    $linhas[] = 'TRIGGER:-PT2H';
    $linhas[] = 'ACTION:DISPLAY';
    $linhas[] = 'DESCRIPTION:' . ics_texto($d['titulo']);
    $linhas[] = 'END:VALARM';
    $linhas[] = 'END:VEVENT';
    $linhas[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ics_dobrar', $linhas)) . "\r\n";
}

/** Envia o .ics para o navegador baixar. */
function ics_enviar(string $nomeArquivo, string $conteudo): never
{
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9-]/', '', $nomeArquivo) . '.ics"');
    header('Cache-Control: private, max-age=300');
    header('X-Content-Type-Options: nosniff');
    echo $conteudo;
    exit;
}

/* ========== Compartilhar pelo WhatsApp ========== */

/** Link que abre o WhatsApp com o texto e o endereço prontos, para a pessoa escolher o contato. */
function link_whatsapp_compartilhar(string $texto, string $endereco): string
{
    return 'https://wa.me/?text=' . rawurlencode(trim($texto) . ' ' . $endereco);
}

/* ========== Recomendações ========== */

const RECOMENDACAO_STATUS = [
    'pendente'  => 'Em análise',
    'publicada' => 'Publicada',
    'rejeitada' => 'Não aprovada',
    'removida'  => 'Removida',
];

function recomendacoes_ativas(): bool
{
    return cfg('recomendacoes_ativas') === '1';
}

/** Quem pode recomendar este perfil: membro ativo, que não é a própria pessoa nem a administração. */
function recomendacao_pode_escrever(?array $u, array $perfil): bool
{
    return recomendacoes_ativas() && $u && ($u['status'] ?? '') === 'ativo' && ($u['papel'] ?? '') === 'usuario'
        && (int)$u['id'] !== (int)$perfil['id'] && ($perfil['papel'] ?? '') === 'usuario' && ($perfil['status'] ?? '') === 'ativo';
}

/** Recomendações publicadas de um perfil, com o nome de quem escreveu. */
function recomendacoes_publicadas(int $perfilId, int $limite = 30): array
{
    try {
        return all("SELECT r.id, r.texto, r.criado_em, r.atualizado_em, r.denunciada_em, a.id AS autor_id, a.responsavel AS autor_nome, a.empresa AS autor_empresa, a.foto AS autor_foto
            FROM recomendacoes r JOIN usuarios a ON a.id = r.autor_id
            WHERE r.perfil_id = ? AND r.status = 'publicada' AND a.status = 'ativo'
            ORDER BY COALESCE(r.atualizado_em, r.criado_em) DESC LIMIT " . max(1, min(100, $limite)), [$perfilId]);
    } catch (Throwable $e) {
        return [];
    }
}

function recomendacao_da_pessoa(int $perfilId, int $autorId): ?array
{
    try {
        return one('SELECT * FROM recomendacoes WHERE perfil_id = ? AND autor_id = ?', [$perfilId, $autorId]);
    } catch (Throwable $e) {
        return null;
    }
}

/** Confere o texto. Retorna [texto limpo, erro ou null]. */
function recomendacao_validar(string $texto): array
{
    $t = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $texto)));
    $t = preg_replace("/\n{3,}/", "\n\n", $t);
    $n = mb_strlen($t);
    if ($n < 20) return [$t, 'Conte um pouco mais: pelo menos 20 caracteres sobre o serviço.'];
    if ($n > 600) return [$t, 'Use no máximo 600 caracteres.'];
    if (preg_match('~https?://|www\.~i', $t)) return [$t, 'Recomendações não podem ter links.'];
    return [$t, null];
}

/**
 * Grava (ou reescreve) a recomendação da pessoa para o perfil. Sempre volta para a análise da equipe.
 * Lança DomainException com a mensagem para a tela.
 */
function recomendacao_salvar(array $autor, array $perfil, string $texto): void
{
    if (!recomendacao_pode_escrever($autor, $perfil)) throw new DomainException('Você não pode recomendar este perfil.');
    [$t, $erro] = recomendacao_validar($texto);
    if ($erro) throw new DomainException($erro);
    if (!limite_consumir('recomendacao', (string)$autor['id'], 10, 24 * 60)) {
        throw new DomainException('Você enviou muitas recomendações hoje. Tente de novo amanhã.');
    }
    $existe = recomendacao_da_pessoa((int)$perfil['id'], (int)$autor['id']);
    if ($existe && $existe['status'] === 'removida') throw new DomainException('Sua recomendação para este perfil foi removida pela equipe e não pode ser reenviada.');
    if ($existe) {
        q("UPDATE recomendacoes SET texto = ?, status = 'pendente', motivo = NULL, denuncia = NULL, denunciada_em = NULL,
            decidido_por = NULL, decidido_em = NULL, atualizado_em = NOW() WHERE id = ?", [$t, $existe['id']]);
    } else {
        q('INSERT INTO recomendacoes (perfil_id, autor_id, texto) VALUES (?, ?, ?)', [$perfil['id'], $autor['id'], $t]);
    }
}

function recomendacao_apagar(array $autor, int $perfilId): bool
{
    return (bool)q("DELETE FROM recomendacoes WHERE perfil_id = ? AND autor_id = ? AND status <> 'removida'", [$perfilId, $autor['id']])->rowCount();
}

/** A dona do perfil pede para a equipe rever uma recomendação publicada. */
function recomendacao_denunciar(array $dona, int $id, string $motivo): void
{
    $motivo = trim(mb_substr($motivo, 0, 300));
    if (mb_strlen($motivo) < 10) throw new DomainException('Explique em pelo menos 10 caracteres o que está errado.');
    $n = q("UPDATE recomendacoes SET denuncia = ?, denunciada_em = NOW() WHERE id = ? AND perfil_id = ? AND status = 'publicada' AND denunciada_em IS NULL",
        [$motivo, $id, $dona['id']])->rowCount();
    if (!$n) throw new DomainException('Esta recomendação já foi enviada para a equipe rever.');
}

/**
 * Decisão da moderação: 'aprovar', 'rejeitar' (pendente) ou 'manter' / 'remover' (denunciada).
 * Avisa quem escreveu e, quando publica, a dona do perfil.
 */
function recomendacao_decidir(array $mod, int $id, string $decisao, string $motivo = ''): void
{
    if (!pode_moderar($mod)) throw new DomainException('Só a moderação decide.');
    $motivo = trim(mb_substr($motivo, 0, 255));
    transacao(function () use ($mod, $id, $decisao, $motivo) {
        $r = one('SELECT r.*, p.responsavel AS perfil_nome, p.empresa AS perfil_empresa FROM recomendacoes r JOIN usuarios p ON p.id = r.perfil_id WHERE r.id = ? FOR UPDATE', [$id]);
        if (!$r) throw new DomainException('Recomendação não encontrada.');
        $nome = nome_exibicao(['empresa' => $r['perfil_empresa'], 'responsavel' => $r['perfil_nome']]);
        $link = 'p/' . $r['perfil_id'];
        if ($decisao === 'aprovar' && $r['status'] === 'pendente') {
            q("UPDATE recomendacoes SET status = 'publicada', decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$mod['id'], $id]);
            avisar((int)$r['autor_id'], 'recomendacao_decidida', "Sua recomendação para $nome foi publicada.", $link);
            avisar((int)$r['perfil_id'], 'recomendacao_recebida', 'Você recebeu uma nova recomendação no seu perfil.', $link . '#recomendacoes');
        } elseif ($decisao === 'rejeitar' && $r['status'] === 'pendente') {
            if (mb_strlen($motivo) < 5) throw new DomainException('Escreva o motivo para quem enviou.');
            q("UPDATE recomendacoes SET status = 'rejeitada', motivo = ?, decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$motivo, $mod['id'], $id]);
            avisar((int)$r['autor_id'], 'recomendacao_decidida', "Sua recomendação para $nome não foi aprovada. Motivo: $motivo", $link);
        } elseif ($decisao === 'manter' && $r['denunciada_em']) {
            q('UPDATE recomendacoes SET denuncia = NULL, denunciada_em = NULL, decidido_por = ?, decidido_em = NOW() WHERE id = ?', [$mod['id'], $id]);
        } elseif ($decisao === 'remover' && $r['status'] === 'publicada') {
            if (mb_strlen($motivo) < 5) throw new DomainException('Escreva o motivo da remoção.');
            q("UPDATE recomendacoes SET status = 'removida', motivo = ?, decidido_por = ?, decidido_em = NOW() WHERE id = ?", [$motivo, $mod['id'], $id]);
            avisar((int)$r['autor_id'], 'recomendacao_decidida', "Sua recomendação para $nome foi removida pela equipe. Motivo: $motivo", $link);
        } else {
            throw new DomainException('Essa decisão não vale para a situação atual da recomendação.');
        }
        historico((int)$r['perfil_id'], null, 'recomendacao', 'Recomendação ' . ['aprovar' => 'publicada', 'rejeitar' => 'recusada', 'manter' => 'mantida após denúncia', 'remover' => 'removida'][$decisao],
            ['recomendacao_id' => $id, 'autor_id' => (int)$r['autor_id'], 'motivo' => $motivo ?: null], 'admin');
    });
}

/** Fila da moderação: pendentes e denunciadas. */
function recomendacoes_fila(): array
{
    try {
        return all("SELECT r.*, a.responsavel AS autor_nome, p.responsavel AS perfil_nome, p.empresa AS perfil_empresa
            FROM recomendacoes r JOIN usuarios a ON a.id = r.autor_id JOIN usuarios p ON p.id = r.perfil_id
            WHERE r.status = 'pendente' OR (r.status = 'publicada' AND r.denunciada_em IS NOT NULL)
            ORDER BY COALESCE(r.denunciada_em, r.atualizado_em, r.criado_em) LIMIT 100");
    } catch (Throwable $e) {
        return [];
    }
}

function recomendacoes_pendencias(): int
{
    if (!recomendacoes_ativas()) return 0;
    try {
        return (int)val("SELECT COUNT(*) FROM recomendacoes WHERE status = 'pendente' OR (status = 'publicada' AND denunciada_em IS NOT NULL)");
    } catch (Throwable $e) {
        return 0;
    }
}

/* ========== Visitas aos perfis ========== */

/**
 * Conta uma visita ao perfil por dia e por sessão. Não conta a própria pessoa nem a administração,
 * e não guarda quem visitou.
 */
function perfil_registrar_visita(array $visitante, array $perfil): void
{
    if ((int)$visitante['id'] === (int)$perfil['id'] || ($visitante['papel'] ?? '') === 'admin') return;
    $hoje = date('Y-m-d');
    $chave = 'v' . (int)$perfil['id'];
    if (($_SESSION['visitas'][$chave] ?? '') === $hoje) return;
    try {
        q('INSERT INTO perfil_visitas (perfil_id, dia, total) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE total = total + 1', [$perfil['id'], $hoje]);
        if (count($_SESSION['visitas'] ?? []) > 200) $_SESSION['visitas'] = [];
        $_SESSION['visitas'][$chave] = $hoje;
    } catch (Throwable $e) {
        // Banco ainda sem a migração 0006
    }
}

function perfil_visitas_30d(int $perfilId): int
{
    try {
        return (int)val('SELECT COALESCE(SUM(total), 0) FROM perfil_visitas WHERE perfil_id = ? AND dia > CURDATE() - INTERVAL 30 DAY', [$perfilId]);
    } catch (Throwable $e) {
        return 0;
    }
}
