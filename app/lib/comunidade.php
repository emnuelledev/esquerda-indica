<?php
/**
 * Comunidade: iniciativas, organizações e eventos.
 *
 * Camada única de regras do módulo. Decide quem pode ver, criar, editar, vincular,
 * enviar, moderar e arquivar, qual política de publicação vale e quais mudanças de
 * status são permitidas. Páginas e telas só chamam estas funções: nenhuma verificação
 * de aprovação deve ficar espalhada pelos controladores.
 *
 * Modelo (database/migracoes/0002_comunidade.sql):
 * - A linha de cada tabela (organizacoes, iniciativas, eventos) é a versão que o público vê.
 *   O conteúdo dela só muda na aprovação, exceto enquanto o item nunca foi aprovado
 *   (publicado_em IS NULL), quando ninguém além do autor e da moderação consegue vê-lo.
 * - Cada envio é uma revisão em comunidade_revisoes, que também guarda a decisão.
 * - Só pode existir uma revisão aberta (rascunho ou pendente) por item.
 */

/** Erro de regra com mensagem que pode ser mostrada para a pessoa. */
final class ComunidadeErro extends RuntimeException
{
}

const COMUNIDADE_TIPOS = [
    'iniciativa' => [
        'tabela' => 'iniciativas',
        'coluna' => 'iniciativa_id',
        'rotulo' => 'Iniciativa',
        'plural' => 'Iniciativas',
        'artigo' => 'a',
        'rota'   => 'comunidade/iniciativas',
    ],
    'organizacao' => [
        'tabela' => 'organizacoes',
        'coluna' => 'organizacao_id',
        'rotulo' => 'Organização',
        'plural' => 'Organizações',
        'artigo' => 'a',
        'rota'   => 'comunidade/organizacoes',
    ],
    'evento' => [
        'tabela' => 'eventos',
        'coluna' => 'evento_id',
        'rotulo' => 'Evento',
        'plural' => 'Eventos',
        'artigo' => 'o',
        'rota'   => 'comunidade/eventos',
    ],
];

/** Campos de conteúdo de cada tipo: só estes passam de uma revisão para a versão pública. */
const COMUNIDADE_CAMPOS = [
    'organizacao' => ['nome', 'natureza', 'resumo', 'descricao', 'categoria_id', 'abrangencia', 'estado_id', 'cidade_id',
        'imagem', 'site', 'instagram', 'email_publico', 'telefone_publico', 'link_extra'],
    'iniciativa'  => ['nome', 'resumo', 'descricao', 'categoria_id', 'abrangencia', 'estado_id', 'cidade_id',
        'imagem', 'organizacao_id', 'site', 'instagram', 'email_publico', 'link_participacao'],
    'evento'      => ['nome', 'descricao', 'categoria_id', 'inicio_em', 'fim_em', 'fuso', 'modalidade', 'estado_id', 'cidade_id',
        'local_publico', 'link_inscricao', 'imagem', 'organizacao_id', 'iniciativa_id'],
];

const COMUNIDADE_STATUS = [
    'rascunho'  => 'Rascunho',
    'pendente'  => 'Em análise',
    'publicado' => 'Publicado',
    'rejeitado' => 'Não aprovado',
    'arquivado' => 'Arquivado',
];

const COMUNIDADE_REVISAO_STATUS = [
    'rascunho'   => 'Rascunho',
    'pendente'   => 'Em análise',
    'aprovada'   => 'Aprovada',
    'rejeitada'  => 'Não aprovada',
    'descartada' => 'Descartada',
];

/** Mudanças de status permitidas para um item. Quem pode fazer cada uma é decidido em comunidade_pode_transicionar(). */
const COMUNIDADE_TRANSICOES = [
    'rascunho'  => ['pendente', 'arquivado'],
    'pendente'  => ['rascunho', 'publicado', 'rejeitado', 'arquivado'],
    'rejeitado' => ['rascunho', 'pendente', 'arquivado'],
    'publicado' => ['arquivado'],
    'arquivado' => ['rascunho', 'pendente', 'publicado'],
];

const ORGANIZACAO_NATUREZAS = [
    'associacao'  => 'Associação',
    'movimento'   => 'Movimento',
    'coletivo'    => 'Coletivo',
    'sindicato'   => 'Sindicato',
    'cooperativa' => 'Cooperativa',
    'ong'         => 'ONG',
    'outra'       => 'Outra',
];

const COMUNIDADE_ABRANGENCIAS = [
    'local'    => 'Local',
    'estadual' => 'Estadual',
    'nacional' => 'Nacional',
];

const EVENTO_MODALIDADES = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];

/* ========== Tipos, itens e configuração ========== */

function comunidade_tipo(string $tipo): array
{
    if (!isset(COMUNIDADE_TIPOS[$tipo])) throw new InvalidArgumentException("Tipo de conteúdo desconhecido: $tipo");
    return COMUNIDADE_TIPOS[$tipo];
}

/** Linha completa de um item (uso interno: inclui quem cadastrou). */
function comunidade_item(string $tipo, int $id, bool $travar = false): ?array
{
    $t = comunidade_tipo($tipo);
    return one("SELECT * FROM {$t['tabela']} WHERE id = ?" . ($travar ? ' FOR UPDATE' : ''), [$id]);
}

function comunidade_ativa(): bool
{
    return cfg('comunidade_ativa') === '1';
}

/** Conteúdo publicado pode ser visto sem login? */
function comunidade_publica(): bool
{
    return cfg('comunidade_publica') === '1';
}

/**
 * Política de publicação de um tipo para uma pessoa: 'previa' (aprovação obrigatória) ou 'automatica'.
 * No MVP o padrão é sempre 'previa'. Ponto de extensão para publicação automática por papel,
 * por organização verificada ou por outros critérios administrativos.
 */
function comunidade_politica(string $tipo, array $u): string
{
    comunidade_tipo($tipo);
    return cfg('comunidade_moderacao_' . $tipo) === 'automatica' ? 'automatica' : 'previa';
}

/* ========== Permissões ========== */

/** Quem pode moderar a Comunidade. Hoje: administração. Um papel de moderação entra aqui. */
function pode_moderar(?array $u): bool
{
    return $u !== null && ($u['papel'] ?? '') === 'admin' && ($u['status'] ?? '') === 'ativo';
}

function comunidade_membro(int $orgId, int $uid): ?array
{
    return one('SELECT * FROM organizacao_membros WHERE organizacao_id = ? AND usuario_id = ?', [$orgId, $uid]);
}

/** Representante autorizado: vínculo ativo, confirmado pela administração. */
function comunidade_eh_representante(int $orgId, int $uid): bool
{
    return (bool)val("SELECT 1 FROM organizacao_membros WHERE organizacao_id = ? AND usuario_id = ? AND status = 'ativo'", [$orgId, $uid]);
}

function comunidade_pode_criar(?array $u): bool
{
    return $u !== null && ($u['status'] ?? '') === 'ativo' && comunidade_ativa();
}

/**
 * Pode editar e reenviar o conteúdo: quem cadastrou, ou representante ativo da organização
 * (da própria organização, ou da organização responsável pela iniciativa ou evento).
 * A moderação não edita conteúdo de terceiros: ela aprova, rejeita ou arquiva.
 */
function comunidade_pode_editar(?array $u, string $tipo, array $item): bool
{
    comunidade_tipo($tipo);
    if (!comunidade_pode_criar($u)) return false;
    $uid = (int)$u['id'];
    if ((int)($item['cadastrado_por'] ?? 0) === $uid) return true;
    $orgId = $tipo === 'organizacao' ? (int)$item['id'] : (int)($item['organizacao_id'] ?? 0);
    return $orgId > 0 && comunidade_eh_representante($orgId, $uid);
}

/** Pode ver a página do item. Conteúdo não publicado só para quem edita e para a moderação. */
function comunidade_pode_ver(?array $u, string $tipo, array $item): bool
{
    comunidade_tipo($tipo);
    if (pode_moderar($u)) return true;
    if (($item['status'] ?? '') === 'publicado') {
        return comunidade_ativa() && ($u !== null || comunidade_publica());
    }
    return comunidade_pode_editar($u, $tipo, $item);
}

/**
 * Pode associar um conteúdo a uma organização?
 *  'ok'         vínculo válido agora (moderação ou representante ativo)
 *  'confirmar'  a pessoa pediu representação e aguarda confirmação: a moderação decide ao aprovar
 *  'nao'        não pode declarar esse vínculo
 */
function comunidade_vinculo_organizacao(?array $u, int $orgId): string
{
    if (!$u || $orgId <= 0) return 'nao';
    $org = one('SELECT id, status FROM organizacoes WHERE id = ?', [$orgId]);
    if (!$org || in_array($org['status'], ['rejeitado', 'arquivado'], true)) return 'nao';
    if (pode_moderar($u)) return 'ok';
    $m = comunidade_membro($orgId, (int)$u['id']);
    if (!$m) return 'nao';
    if ($m['status'] === 'ativo') return 'ok';
    return $m['status'] === 'pendente' ? 'confirmar' : 'nao';
}

/** Evento só pode ser ligado a uma iniciativa que a pessoa pode editar (ou pela moderação). */
function comunidade_pode_vincular_iniciativa(?array $u, int $iniId): bool
{
    if (!$u || $iniId <= 0) return false;
    $ini = comunidade_item('iniciativa', $iniId);
    if (!$ini || in_array($ini['status'], ['rejeitado', 'arquivado'], true)) return false;
    return pode_moderar($u) || comunidade_pode_editar($u, 'iniciativa', $ini);
}

function comunidade_transicao_permitida(string $de, string $para): bool
{
    return in_array($para, COMUNIDADE_TRANSICOES[$de] ?? [], true);
}

/**
 * Quem pode fazer cada mudança de status.
 * Publicar e rejeitar são da moderação. Enviar, voltar para rascunho e reenviar são de quem edita.
 * Arquivar: os dois. Restaurar um arquivado como publicado: só a moderação, e só se já foi aprovado.
 */
function comunidade_pode_transicionar(?array $u, string $tipo, array $item, string $para): bool
{
    $de = (string)$item['status'];
    if (!comunidade_transicao_permitida($de, $para)) return false;
    $mod = pode_moderar($u);
    $edita = comunidade_pode_editar($u, $tipo, $item);
    switch ($para) {
        case 'publicado':
            if ($de === 'arquivado') return $mod && !empty($item['publicado_em']);
            return $mod;
        case 'rejeitado':
            return $mod;
        case 'arquivado':
            return $mod || $edita;
        case 'pendente':
        case 'rascunho':
            return $edita;
    }
    return false;
}

/* ========== Revisões ========== */

function comunidade_revisao(int $id, bool $travar = false): ?array
{
    $r = one('SELECT * FROM comunidade_revisoes WHERE id = ?' . ($travar ? ' FOR UPDATE' : ''), [$id]);
    if ($r) $r['dados'] = json_decode((string)$r['dados'], true) ?: [];
    return $r;
}

/** Revisão em aberto (rascunho ou pendente) de um item, se houver. */
function comunidade_revisao_aberta(string $tipo, int $id): ?array
{
    $col = comunidade_tipo($tipo)['coluna'];
    $r = one("SELECT * FROM comunidade_revisoes WHERE $col = ? AND status IN ('rascunho','pendente') ORDER BY id DESC LIMIT 1", [$id]);
    if ($r) $r['dados'] = json_decode((string)$r['dados'], true) ?: [];
    return $r;
}

/** Histórico de envios e decisões de um item, do mais recente para o mais antigo. */
function comunidade_revisoes(string $tipo, int $id): array
{
    $col = comunidade_tipo($tipo)['coluna'];
    return all("SELECT id, status, primeiro_envio, justificativa, decidido_por, decidido_em, enviado_em, criado_em
        FROM comunidade_revisoes WHERE $col = ? ORDER BY id DESC", [$id]);
}

/** Mantém só os campos de conteúdo do tipo, na ordem definida. */
function comunidade_filtrar_campos(string $tipo, array $dados): array
{
    comunidade_tipo($tipo);
    $out = [];
    foreach (COMUNIDADE_CAMPOS[$tipo] as $c) $out[$c] = $dados[$c] ?? null;
    return $out;
}

/** Campos que mudam entre a versão atual e a proposta: [campo => [antes, depois]]. */
function comunidade_diff(string $tipo, array $atual, array $proposta): array
{
    $d = [];
    foreach (COMUNIDADE_CAMPOS[$tipo] as $c) {
        $a = $atual[$c] ?? null;
        $b = $proposta[$c] ?? null;
        if ((string)$a !== (string)$b) $d[$c] = [$a, $b];
    }
    return $d;
}

/* ========== Fluxo de publicação ========== */

/**
 * Cria ou altera um item da Comunidade.
 * $dados já validados pelos formulários. $enviar = true manda para análise; false guarda como rascunho.
 * Retorna ['id', 'revisao_id', 'status' (do item), 'revisao_status'].
 */
function comunidade_salvar(array $u, string $tipo, ?int $id, array $dados, bool $enviar): array
{
    $t = comunidade_tipo($tipo);
    $dados = comunidade_filtrar_campos($tipo, $dados);

    return transacao(function () use ($u, $tipo, $t, $id, $dados, $enviar) {
        $item = null;
        if ($id === null) {
            if (!comunidade_pode_criar($u)) throw new ComunidadeErro('Entre na sua conta para cadastrar uma publicação.');
        } else {
            $item = comunidade_item($tipo, $id, true);
            if (!$item || !comunidade_pode_editar($u, $tipo, $item)) throw new ComunidadeErro('Você não pode editar esta publicação.');
        }

        comunidade_conferir_vinculos($u, $tipo, $item, $dados);

        $uid = (int)$u['id'];
        $nuncaAprovado = $item === null || empty($item['publicado_em']);
        $statusRev = $enviar ? 'pendente' : 'rascunho';
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if ($item === null) {
            // A imagem só vai para a versão pública na aprovação
            $cols = array_values(array_filter(COMUNIDADE_CAMPOS[$tipo], fn($c) => $c !== 'imagem'));
            $vals = array_map(fn($c) => $dados[$c], $cols);
            q("INSERT INTO {$t['tabela']} (" . implode(', ', $cols) . ', status, cadastrado_por)
                VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', ?, ?)', [...$vals, $statusRev === 'pendente' ? 'pendente' : 'rascunho', $uid]);
            $id = (int)db()->lastInsertId();
            if ($tipo === 'organizacao') {
                // Cadastrar não comprova representação: o vínculo fica pendente até a moderação confirmar
                q("INSERT INTO organizacao_membros (organizacao_id, usuario_id, papel, status) VALUES (?, ?, 'responsavel', 'pendente')", [$id, $uid]);
            }
            q("INSERT INTO comunidade_revisoes (tipo, {$t['coluna']}, autor_id, dados, status, primeiro_envio, enviado_em)
                VALUES (?, ?, ?, ?, ?, 1, " . ($enviar ? 'NOW()' : 'NULL') . ')', [$tipo, $id, $uid, $json, $statusRev]);
            $revId = (int)db()->lastInsertId();
            $statusItem = $statusRev === 'pendente' ? 'pendente' : 'rascunho';
        } else {
            $aberta = comunidade_revisao_aberta($tipo, $id);
            if ($aberta) {
                q('UPDATE comunidade_revisoes SET dados = ?, status = ?, autor_id = ?, atualizado_em = NOW()' . ($enviar ? ', enviado_em = NOW()' : '') . ' WHERE id = ?',
                    [$json, $statusRev, $uid, $aberta['id']]);
                $revId = (int)$aberta['id'];
            } else {
                q("INSERT INTO comunidade_revisoes (tipo, {$t['coluna']}, autor_id, dados, status, primeiro_envio, enviado_em)
                    VALUES (?, ?, ?, ?, ?, ?, " . ($enviar ? 'NOW()' : 'NULL') . ')', [$tipo, $id, $uid, $json, $statusRev, $nuncaAprovado ? 1 : 0]);
                $revId = (int)db()->lastInsertId();
            }

            $statusItem = $item['status'];
            if ($nuncaAprovado) {
                // Ninguém além do autor e da moderação vê este item: a linha acompanha o envio mais recente
                $para = $enviar ? 'pendente' : 'rascunho';
                if ($para !== $item['status'] && !comunidade_pode_transicionar($u, $tipo, $item, $para)) {
                    throw new ComunidadeErro('Esta publicação não pode ser alterada agora.');
                }
                $cols = array_values(array_filter(COMUNIDADE_CAMPOS[$tipo], fn($c) => $c !== 'imagem'));
                $sets = implode(', ', array_map(fn($c) => "$c = ?", $cols));
                q("UPDATE {$t['tabela']} SET $sets, status = ?, arquivado_em = NULL, arquivado_motivo = NULL, atualizado_em = NOW() WHERE id = ?",
                    [...array_map(fn($c) => $dados[$c], $cols), $para, $id]);
                $statusItem = $para;
            }
            // Já aprovado alguma vez: a versão pública fica como está até a nova revisão ser aprovada
        }

        $acao = $enviar ? 'Enviou para análise' : 'Guardou como rascunho';
        historico($uid, label_usuario($u), 'comunidade', "$acao {$t['artigo']} " . mb_strtolower($t['rotulo']) . " \"{$dados['nome']}\"",
            ['tipo' => $tipo, 'id' => $id, 'revisao' => $revId], 'usuario');

        $r = ['id' => $id, 'revisao_id' => $revId, 'status' => $statusItem, 'revisao_status' => $statusRev];

        if ($enviar && comunidade_politica($tipo, $u) === 'automatica' && !comunidade_precisa_confirmar_vinculo($tipo, $dados, $uid)) {
            comunidade_aplicar_aprovacao($tipo, $id, $revId, null, 'Publicação automática pela política em vigor.');
            $r['status'] = 'publicado';
            $r['revisao_status'] = 'aprovada';
        }
        return $r;
    });
}

/** Confere vínculos com organização e iniciativa quando são novos ou mudaram. */
function comunidade_conferir_vinculos(array $u, string $tipo, ?array $item, array $dados): void
{
    $org = (int)($dados['organizacao_id'] ?? 0);
    if ($tipo !== 'organizacao' && $org > 0 && $org !== (int)($item['organizacao_id'] ?? 0)
        && comunidade_vinculo_organizacao($u, $org) === 'nao') {
        throw new ComunidadeErro('Você só pode indicar uma organização que você representa.');
    }
    $ini = (int)($dados['iniciativa_id'] ?? 0);
    if ($tipo === 'evento' && $ini > 0 && $ini !== (int)($item['iniciativa_id'] ?? 0)
        && !comunidade_pode_vincular_iniciativa($u, $ini)) {
        throw new ComunidadeErro('Você só pode ligar o evento a uma iniciativa que você administra.');
    }
}

/** O vínculo com a organização ainda depende de a moderação confirmar a representação? */
function comunidade_precisa_confirmar_vinculo(string $tipo, array $dados, ?int $autorId): bool
{
    $org = (int)($dados['organizacao_id'] ?? 0);
    if ($tipo === 'organizacao' || $org <= 0 || !$autorId) return false;
    $autor = one('SELECT * FROM usuarios WHERE id = ?', [$autorId]);
    if (pode_moderar($autor)) return false;
    return !comunidade_eh_representante($org, $autorId);
}

/**
 * Aprova uma revisão pendente.
 * $opcoes:
 *  'vinculo'        'confirmar' ativa a representação do autor na organização indicada;
 *                   'remover' publica sem o vínculo. Obrigatório quando o vínculo ainda não foi confirmado.
 *  'representacao'  true confirma quem cadastrou a organização como responsável (só para organização).
 *  'nota'           observação opcional da moderação.
 */
function comunidade_aprovar(array $mod, int $revisaoId, array $opcoes = []): void
{
    if (!pode_moderar($mod)) throw new ComunidadeErro('Só a administração pode aprovar publicações.');

    transacao(function () use ($mod, $revisaoId, $opcoes) {
        $rev = comunidade_revisao($revisaoId, true);
        if (!$rev || $rev['status'] !== 'pendente') throw new ComunidadeErro('Esta publicação já foi analisada ou não está aguardando análise.');
        $tipo = $rev['tipo'];
        $t = comunidade_tipo($tipo);
        $id = (int)$rev[$t['coluna']];
        $dados = $rev['dados'];
        $autorId = $rev['autor_id'] !== null ? (int)$rev['autor_id'] : null;

        if (comunidade_precisa_confirmar_vinculo($tipo, $dados, $autorId)) {
            $org = (int)$dados['organizacao_id'];
            $escolha = $opcoes['vinculo'] ?? '';
            $m = comunidade_membro($org, (int)$autorId);
            if ($escolha === 'confirmar' && $m && $m['status'] === 'pendente') {
                q("UPDATE organizacao_membros SET status = 'ativo', decidido_por = ?, decidido_em = NOW() WHERE organizacao_id = ? AND usuario_id = ?",
                    [$mod['id'], $org, $autorId]);
            } elseif ($escolha === 'remover') {
                $dados['organizacao_id'] = null;
                q('UPDATE comunidade_revisoes SET dados = ? WHERE id = ?', [json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $revisaoId]);
            } else {
                throw new ComunidadeErro('Confirme a representação de quem enviou ou publique sem o vínculo com a organização.');
            }
        }

        if ($tipo === 'organizacao' && !empty($opcoes['representacao']) && $autorId) {
            q("UPDATE organizacao_membros SET status = 'ativo', decidido_por = ?, decidido_em = NOW()
                WHERE organizacao_id = ? AND usuario_id = ? AND status = 'pendente'", [$mod['id'], $id, $autorId]);
        }

        comunidade_aplicar_aprovacao($tipo, $id, $revisaoId, (int)$mod['id'], $opcoes['nota'] ?? null, $dados);
    });
}

/** Copia a revisão para a versão pública e marca como aprovada. Uso interno, dentro de transação. */
function comunidade_aplicar_aprovacao(string $tipo, int $id, int $revisaoId, ?int $moderadorId, ?string $nota = null, ?array $dados = null): void
{
    $t = comunidade_tipo($tipo);
    $item = comunidade_item($tipo, $id, true);
    if (!$item) throw new ComunidadeErro('Publicação não encontrada.');
    if ($dados === null) $dados = comunidade_revisao($revisaoId)['dados'] ?? [];
    $dados = comunidade_filtrar_campos($tipo, $dados);

    if (!empty($dados['imagem']) && $dados['imagem'] !== $item['imagem']) comunidade_publicar_imagem((string)$dados['imagem']);

    $cols = COMUNIDADE_CAMPOS[$tipo];
    $sets = implode(', ', array_map(fn($c) => "$c = ?", $cols));
    q("UPDATE {$t['tabela']} SET $sets, status = 'publicado', publicado_em = COALESCE(publicado_em, NOW()),
        arquivado_em = NULL, arquivado_motivo = NULL, atualizado_em = NOW() WHERE id = ?",
        [...array_map(fn($c) => $dados[$c], $cols), $id]);
    q("UPDATE comunidade_revisoes SET status = 'aprovada', decidido_por = ?, decidido_em = NOW(), justificativa = ? WHERE id = ?",
        [$moderadorId, $nota !== null && trim($nota) !== '' ? mb_substr(trim($nota), 0, 1000) : null, $revisaoId]);

    $autor = $item['cadastrado_por'] ? one('SELECT * FROM usuarios WHERE id = ?', [$item['cadastrado_por']]) : null;
    historico($autor ? (int)$autor['id'] : null, $autor ? label_usuario($autor) : null, 'comunidade_moderacao',
        ($moderadorId ? 'Aprovou' : 'Publicou automaticamente') . " {$t['artigo']} " . mb_strtolower($t['rotulo']) . " \"{$dados['nome']}\"",
        ['tipo' => $tipo, 'id' => $id, 'revisao' => $revisaoId, 'mudancas' => comunidade_diff($tipo, $item, $dados)],
        $moderadorId ? 'admin' : 'sistema');

    // Aviso para quem enviou, quando foi uma pessoa da moderação que aprovou (publicação automática não avisa)
    $autorRev = (int)val('SELECT autor_id FROM comunidade_revisoes WHERE id = ?', [$revisaoId]);
    if ($moderadorId && $autorRev && $autorRev !== $moderadorId) {
        avisar($autorRev, 'publicacao_aprovada', comunidade_aviso_texto($tipo, (string)$dados['nome'], 'aprovad', ' e já está no ar.'), $t['rota'] . '/' . $id);
    }
}

/** Texto de aviso sobre uma publicação: "Sua iniciativa \"X\" foi aprovada e já está no ar." */
function comunidade_aviso_texto(string $tipo, string $nome, string $participio, string $resto = ''): string
{
    $t = comunidade_tipo($tipo);
    $g = $t['artigo'];
    return ($g === 'a' ? 'Sua ' : 'Seu ') . mb_strtolower($t['rotulo']) . ' "' . mb_substr($nome, 0, 120) . '" foi ' . $participio . $g . ($resto !== '' ? $resto : '.');
}

/** Rejeita uma revisão pendente. A justificativa é obrigatória e fica visível para quem enviou. */
function comunidade_rejeitar(array $mod, int $revisaoId, string $justificativa): void
{
    if (!pode_moderar($mod)) throw new ComunidadeErro('Só a administração pode rejeitar publicações.');
    $justificativa = mb_substr(trim(preg_replace('/[ \t]+/', ' ', $justificativa)), 0, 1000);
    if (mb_strlen($justificativa) < 10) throw new ComunidadeErro('Explique o motivo em pelo menos 10 caracteres. A pessoa vai ver essa mensagem.');

    transacao(function () use ($mod, $revisaoId, $justificativa) {
        $rev = comunidade_revisao($revisaoId, true);
        if (!$rev || $rev['status'] !== 'pendente') throw new ComunidadeErro('Esta publicação já foi analisada ou não está aguardando análise.');
        $tipo = $rev['tipo'];
        $t = comunidade_tipo($tipo);
        $id = (int)$rev[$t['coluna']];
        $item = comunidade_item($tipo, $id, true);

        q("UPDATE comunidade_revisoes SET status = 'rejeitada', justificativa = ?, decidido_por = ?, decidido_em = NOW() WHERE id = ?",
            [$justificativa, $mod['id'], $revisaoId]);
        // Conteúdo já aprovado continua publicado com a versão anterior. O que nunca foi aprovado fica rejeitado.
        if ($item && empty($item['publicado_em'])) {
            q("UPDATE {$t['tabela']} SET status = 'rejeitado', atualizado_em = NOW() WHERE id = ?", [$id]);
        }

        $autor = $rev['autor_id'] ? one('SELECT * FROM usuarios WHERE id = ?', [$rev['autor_id']]) : null;
        historico($autor ? (int)$autor['id'] : null, $autor ? label_usuario($autor) : null, 'comunidade_moderacao',
            "Rejeitou {$t['artigo']} " . mb_strtolower($t['rotulo']) . ' "' . ($rev['dados']['nome'] ?? '') . '"',
            ['tipo' => $tipo, 'id' => $id, 'revisao' => $revisaoId, 'justificativa' => $justificativa], 'admin');
        if ($autor && (int)$autor['id'] !== (int)$mod['id']) {
            avisar((int)$autor['id'], 'publicacao_rejeitada',
                comunidade_aviso_texto($tipo, (string)($rev['dados']['nome'] ?? ''), 'recusad', '. Veja o motivo em Minhas publicações.'), 'conta/publicacoes');
        }
    });
}

/** Arquiva um item (moderação ou quem edita). Nada é apagado; revisões abertas são descartadas. */
function comunidade_arquivar(array $u, string $tipo, int $id, string $motivo = ''): void
{
    $t = comunidade_tipo($tipo);
    $motivo = mb_substr(trim($motivo), 0, 255);
    transacao(function () use ($u, $tipo, $t, $id, $motivo) {
        $item = comunidade_item($tipo, $id, true);
        if (!$item || !comunidade_pode_transicionar($u, $tipo, $item, 'arquivado')) throw new ComunidadeErro('Esta publicação não pode ser arquivada.');
        if (pode_moderar($u) && (int)$item['cadastrado_por'] !== (int)$u['id'] && mb_strlen($motivo) < 5) {
            throw new ComunidadeErro('Informe o motivo do arquivamento.');
        }
        q("UPDATE {$t['tabela']} SET status = 'arquivado', arquivado_em = NOW(), arquivado_motivo = ?, atualizado_em = NOW() WHERE id = ?", [$motivo ?: null, $id]);
        q("UPDATE comunidade_revisoes SET status = 'descartada', atualizado_em = NOW() WHERE {$t['coluna']} = ? AND status IN ('rascunho','pendente')", [$id]);

        $mod = pode_moderar($u);
        historico((int)$item['cadastrado_por'] ?: null, null, $mod ? 'comunidade_moderacao' : 'comunidade',
            "Arquivou {$t['artigo']} " . mb_strtolower($t['rotulo']) . " \"{$item['nome']}\"" . ($motivo ? ": $motivo" : ''),
            ['tipo' => $tipo, 'id' => $id, 'motivo' => $motivo], $mod ? 'admin' : 'usuario');
        // Só avisa quando foi a equipe que arquivou o conteúdo de outra pessoa
        if ($item['cadastrado_por'] && (int)$item['cadastrado_por'] !== (int)$u['id']) {
            avisar((int)$item['cadastrado_por'], 'publicacao_arquivada',
                comunidade_aviso_texto($tipo, (string)$item['nome'], 'arquivad', $motivo !== '' ? ' pela equipe. Motivo: ' . $motivo : ' pela equipe.'), 'conta/publicacoes');
        }
    });
}

/** Volta a publicar um item arquivado que já tinha sido aprovado, com a última versão aprovada. */
function comunidade_restaurar(array $mod, string $tipo, int $id): void
{
    $t = comunidade_tipo($tipo);
    transacao(function () use ($mod, $tipo, $t, $id) {
        $item = comunidade_item($tipo, $id, true);
        if (!$item || !comunidade_pode_transicionar($mod, $tipo, $item, 'publicado')) throw new ComunidadeErro('Esta publicação não pode ser restaurada.');
        q("UPDATE {$t['tabela']} SET status = 'publicado', arquivado_em = NULL, arquivado_motivo = NULL, atualizado_em = NOW() WHERE id = ?", [$id]);
        historico((int)$item['cadastrado_por'] ?: null, null, 'comunidade_moderacao',
            "Restaurou {$t['artigo']} " . mb_strtolower($t['rotulo']) . " \"{$item['nome']}\"", ['tipo' => $tipo, 'id' => $id], 'admin');
        if ($item['cadastrado_por'] && (int)$item['cadastrado_por'] !== (int)$mod['id']) {
            avisar((int)$item['cadastrado_por'], 'publicacao_restaurada',
                comunidade_aviso_texto($tipo, (string)$item['nome'], 'restaurad', ' e voltou ao ar.'), $t['rota'] . '/' . $id);
        }
    });
}

/**
 * Antes de excluir uma conta: arquiva o que só aquela pessoa mantinha e descarta envios em aberto.
 * Conteúdo de organização com outro representante ativo continua no ar.
 * Deve rodar dentro da transação de excluir_usuario(), antes do DELETE.
 */
function comunidade_ao_excluir_usuario(int $uid): void
{
    try {
        val('SELECT 1 FROM comunidade_revisoes LIMIT 1');
    } catch (Throwable $e) {
        return; // Banco ainda sem o módulo (antes da migração)
    }
    $outroRep = "EXISTS (SELECT 1 FROM organizacao_membros m WHERE m.organizacao_id = %s AND m.usuario_id <> ? AND m.status = 'ativo')";
    $motivo = 'Conta de quem cadastrou foi excluída';
    foreach (COMUNIDADE_TIPOS as $tipo => $t) {
        $orgCol = $tipo === 'organizacao' ? 'x.id' : 'x.organizacao_id';
        $ids = array_column(all("SELECT x.id FROM {$t['tabela']} x WHERE x.cadastrado_por = ? AND x.status <> 'arquivado'
            AND NOT ($orgCol IS NOT NULL AND " . sprintf($outroRep, $orgCol) . ')', [$uid, $uid]), 'id');
        foreach ($ids as $id) {
            q("UPDATE {$t['tabela']} SET status = 'arquivado', arquivado_em = NOW(), arquivado_motivo = ?, atualizado_em = NOW() WHERE id = ?", [$motivo, $id]);
            q("UPDATE comunidade_revisoes SET status = 'descartada', atualizado_em = NOW() WHERE {$t['coluna']} = ? AND status IN ('rascunho','pendente')", [$id]);
        }
    }
    q("UPDATE comunidade_revisoes SET status = 'descartada', atualizado_em = NOW() WHERE autor_id = ? AND status IN ('rascunho','pendente')", [$uid]);
}

/* ========== Visibilidade, eventos e imagens ========== */

/** Condição SQL de item visível ao público, para o alias da tabela. */
function comunidade_sql_visivel(string $alias): string
{
    if (!preg_match('/^[a-z]+$/', $alias)) throw new InvalidArgumentException('Alias inválido');
    return "$alias.status = 'publicado'";
}

/**
 * Colunas que podem aparecer em telas públicas. Nunca inclui quem cadastrou nem dados de moderação.
 */
function comunidade_colunas_publicas(string $tipo, string $alias): string
{
    if (!preg_match('/^[a-z]+$/', $alias)) throw new InvalidArgumentException('Alias inválido');
    $cols = array_merge(['id'], COMUNIDADE_CAMPOS[$tipo], ['publicado_em'], $tipo === 'organizacao' ? ['verificacao'] : []);
    return implode(', ', array_map(fn($c) => "$alias.$c", $cols));
}

/** Evento sem data de término termina no fim do dia em que começa. */
function evento_termino(array $e): int
{
    if (!empty($e['fim_em'])) return strtotime($e['fim_em']);
    return strtotime(date('Y-m-d 23:59:59', strtotime($e['inicio_em'])));
}

function evento_encerrado(array $e): bool
{
    return evento_termino($e) < time();
}

/** Condição SQL de evento encerrado (mesma regra de evento_termino). */
function evento_sql_encerrado(string $alias): string
{
    if (!preg_match('/^[a-z]+$/', $alias)) throw new InvalidArgumentException('Alias inválido');
    return "COALESCE($alias.fim_em, TIMESTAMP(DATE($alias.inicio_em), '23:59:59')) < NOW()";
}

const COMUNIDADE_IMG_PENDENTE = APP_ROOT . '/storage/comunidade';
const COMUNIDADE_IMG_PUBLICA = PUBLIC_DIR . '/uploads/comunidade';

/** Leva a imagem aprovada da pasta privada para a pública. Nomes só com hexadecimal e extensão conhecida. */
function comunidade_publicar_imagem(string $nome): void
{
    if (!preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', $nome)) throw new ComunidadeErro('Imagem inválida.');
    $origem = COMUNIDADE_IMG_PENDENTE . '/' . $nome;
    $destino = COMUNIDADE_IMG_PUBLICA . '/' . $nome;
    if (is_file($destino)) return;
    if (!is_file($origem)) return; // Arquivo ausente: publica sem imagem nova em vez de travar a moderação
    if (!is_dir(COMUNIDADE_IMG_PUBLICA)) mkdir(COMUNIDADE_IMG_PUBLICA, 0775, true);
    copy($origem, $destino);
}

/* ========== Formulários: opções e validação ========== */

/** Categorias ativas que valem para o tipo, no formato dos seletores ([v, t]). */
function comunidade_categorias(string $tipo): array
{
    comunidade_tipo($tipo);
    return array_map(fn($r) => ['v' => (string)$r['id'], 't' => $r['nome']],
        all('SELECT id, nome FROM comunidade_categorias WHERE ativo = 1 AND FIND_IN_SET(?, tipos) ORDER BY ordem, nome', [$tipo]));
}

/** Organizações que a pessoa pode indicar como responsável (seletor do formulário). */
function comunidade_organizacoes_da_pessoa(array $u): array
{
    if (pode_moderar($u)) {
        $lista = all("SELECT id, nome, 'ativo' AS m_status FROM organizacoes WHERE status IN ('publicado','pendente') ORDER BY nome LIMIT 500");
    } else {
        $lista = all("SELECT o.id, o.nome, m.status AS m_status FROM organizacao_membros m JOIN organizacoes o ON o.id = m.organizacao_id
            WHERE m.usuario_id = ? AND m.status IN ('ativo','pendente') AND o.status NOT IN ('rejeitado','arquivado') ORDER BY o.nome", [$u['id']]);
    }
    return array_map(fn($r) => ['v' => (string)$r['id'], 't' => $r['nome'] . ($r['m_status'] === 'pendente' ? ' (representação em análise)' : '')], $lista);
}

/** Dados que o formulário de edição deve mostrar: a revisão em aberto, se houver, senão a versão atual. */
function comunidade_dados_edicao(string $tipo, array $item): array
{
    $aberta = comunidade_revisao_aberta($tipo, (int)$item['id']);
    return $aberta ? comunidade_filtrar_campos($tipo, $aberta['dados']) : comunidade_filtrar_campos($tipo, $item);
}

/** Normaliza um link público: só http e https. Retorna [link ou null, erro ou null]. */
function comunidade_link(string $valor): array
{
    $valor = trim($valor);
    if ($valor === '') return [null, null];
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $valor)) $valor = 'https://' . $valor;
    if (!preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $valor) || !filter_var($valor, FILTER_VALIDATE_URL) || mb_strlen($valor) > 255) {
        return [null, 'Link inválido. Use o endereço completo, começando com https://'];
    }
    return [$valor, null];
}

/**
 * Valida os campos de iniciativa ou organização vindos do formulário. Retorna [dados, erros].
 * A imagem é tratada pela página (upload); aqui só é conferido o nome recebido em $in['imagem'].
 */
function validar_comunidade(string $tipo, array $in, array $u, ?array $item = null): array
{
    comunidade_tipo($tipo);
    $e = [];
    $linha = fn($k, $max) => mb_substr(trim(preg_replace('/\s+/', ' ', (string)($in[$k] ?? ''))), 0, $max);
    $texto = fn($k, $max) => mb_substr(trim(str_replace("\r", '', (string)($in[$k] ?? ''))), 0, $max);
    $d = [];

    $d['nome'] = $linha('nome', 120);
    if (mb_strlen($d['nome']) < 3) $e['nome'] = 'Escreva o nome, com pelo menos 3 caracteres.';

    if ($tipo === 'organizacao') {
        $d['natureza'] = array_key_exists($in['natureza'] ?? '', ORGANIZACAO_NATUREZAS) ? $in['natureza'] : '';
        if ($d['natureza'] === '') $e['natureza'] = 'Escolha o tipo de organização.';
    }

    if ($tipo !== 'evento') {
        $d['resumo'] = $linha('resumo', 200);
        if (mb_strlen($d['resumo']) < 20) $e['resumo'] = 'Resuma em pelo menos 20 caracteres. Ele aparece nos cartões da lista.';
    }

    $d['descricao'] = $texto('descricao', 4000);
    if (mb_strlen($d['descricao']) < 50) $e['descricao'] = 'Descreva com pelo menos 50 caracteres: o que faz, para quem e como participar.';

    $d['categoria_id'] = (int)($in['categoria_id'] ?? 0);
    if (!$d['categoria_id'] || !val('SELECT id FROM comunidade_categorias WHERE id = ? AND ativo = 1 AND FIND_IN_SET(?, tipos)', [$d['categoria_id'], $tipo])) {
        $e['categoria_id'] = 'Escolha a área de atuação.';
    }

    if ($tipo !== 'evento') {
        $d['abrangencia'] = array_key_exists($in['abrangencia'] ?? '', COMUNIDADE_ABRANGENCIAS) ? $in['abrangencia'] : '';
        if ($d['abrangencia'] === '') $e['abrangencia'] = 'Escolha onde atua.';
        $d['estado_id'] = $d['abrangencia'] === 'nacional' ? null : ((int)($in['estado_id'] ?? 0) ?: null);
        $d['cidade_id'] = $d['abrangencia'] === 'local' ? ((int)($in['cidade_id'] ?? 0) ?: null) : null;
        if (in_array($d['abrangencia'], ['local', 'estadual'], true)) {
            if (!$d['estado_id'] || !val('SELECT id FROM estados WHERE id = ?', [$d['estado_id']])) {
                $e['estado_id'] = 'Escolha o estado.';
            } elseif ($d['abrangencia'] === 'local' && (!$d['cidade_id'] || !val('SELECT id FROM cidades WHERE id = ? AND estado_id = ?', [$d['cidade_id'], $d['estado_id']]))) {
                $e['cidade_id'] = 'Escolha a cidade.';
            }
        }
    }

    $d['imagem'] = isset($in['imagem']) && preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', (string)$in['imagem']) ? $in['imagem'] : null;

    if ($tipo === 'evento') {
        [$d, $e] = validar_evento($in, $u, $item, $d, $e);
    } else {
        [$d, $e] = validar_contatos($tipo, $in, $d, $e);
    }

    if ($tipo === 'iniciativa' || $tipo === 'evento') {
        $org = (int)($in['organizacao_id'] ?? 0);
        $d['organizacao_id'] = $org ?: null;
        if ($org && $org !== (int)($item['organizacao_id'] ?? 0) && comunidade_vinculo_organizacao($u, $org) === 'nao') {
            $e['organizacao_id'] = 'Você só pode indicar uma organização que você representa.';
        }
    }

    return [$d, $e];
}

/** Contatos públicos de iniciativa e organização: institucionais, nunca dados pessoais. */
function validar_contatos(string $tipo, array $in, array $d, array $e): array
{
    $links = $tipo === 'organizacao' ? ['site', 'link_extra'] : ['site', 'link_participacao'];
    $camposContato = array_merge($links, ['instagram', 'email_publico'], $tipo === 'organizacao' ? ['telefone_publico'] : []);
    foreach ($links as $k) {
        [$d[$k], $erro] = comunidade_link((string)($in[$k] ?? ''));
        if ($erro) $e[$k] = $erro;
    }
    $insta = normalizar_instagram((string)($in['instagram'] ?? ''));
    if ($insta !== '' && !preg_match('/^[a-z0-9._]{1,30}$/i', $insta)) $e['instagram'] = 'Instagram inválido. Use só o nome do perfil.';
    $d['instagram'] = $insta !== '' ? $insta : null;

    $email = mb_strtolower(trim((string)($in['email_publico'] ?? '')));
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) $e['email_publico'] = 'E-mail inválido.';
    $d['email_publico'] = $email !== '' ? $email : null;

    if ($tipo === 'organizacao') {
        $tel = digitos((string)($in['telefone_publico'] ?? ''));
        if ($tel !== '' && !validar_telefone($tel)) $e['telefone_publico'] = 'Telefone inválido. Use DDD e número.';
        $d['telefone_publico'] = $tel !== '' ? $tel : null;
    }

    $temContato = (bool)array_filter(array_map(fn($k) => $d[$k] ?? null, $camposContato));
    if (!$temContato && !array_intersect_key($e, array_flip($camposContato))) {
        $e['contatos'] = 'Informe pelo menos um contato público ou link de participação.';
    }
    return [$d, $e];
}

/* ========== Eventos: datas, fusos e local ========== */

/** Fusos do Brasil oferecidos no formulário. A diferença é em relação ao horário de Brasília. */
const EVENTO_FUSOS = [
    'America/Sao_Paulo'  => 'Horário de Brasília',
    'America/Manaus'     => 'AM, MT, MS, RO e RR (1h a menos)',
    'America/Rio_Branco' => 'Acre (2h a menos)',
    'America/Noronha'    => 'Fernando de Noronha (1h a mais)',
];

const DIAS_SEMANA = ['dom.', 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.'];

/**
 * Converte data e hora informadas no fuso do evento para o fuso da plataforma (como fica no banco).
 * Retorna 'Y-m-d H:i:s' ou null se a data ou a hora forem inválidas.
 */
function evento_para_plataforma(string $data, string $hora, string $fuso): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !preg_match('/^\d{2}:\d{2}$/', $hora) || !isset(EVENTO_FUSOS[$fuso])) return null;
    $dt = DateTime::createFromFormat('!Y-m-d H:i', "$data $hora", new DateTimeZone($fuso));
    $avisos = DateTime::getLastErrors();
    if (!$dt || ($avisos && ($avisos['warning_count'] || $avisos['error_count'])) || $dt->format('Y-m-d H:i') !== "$data $hora") return null;
    return $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}

/** Data e hora guardadas no banco, mostradas no fuso do evento: ['Y-m-d', 'H:i']. */
function evento_no_fuso(?string $dt, string $fuso): array
{
    if (!$dt) return ['', ''];
    $d = new DateTime($dt, new DateTimeZone(date_default_timezone_get()));
    $d->setTimezone(new DateTimeZone(isset(EVENTO_FUSOS[$fuso]) ? $fuso : 'America/Sao_Paulo'));
    return [$d->format('Y-m-d'), $d->format('H:i')];
}

/** Quando acontece, por extenso curto: "sáb., 22/11/2026, 19:00 às 22:00 (horário de Brasília)". */
function evento_quando(array $e): string
{
    $fuso = isset(EVENTO_FUSOS[$e['fuso'] ?? '']) ? $e['fuso'] : 'America/Sao_Paulo';
    [$di, $hi] = evento_no_fuso($e['inicio_em'], $fuso);
    $fmt = fn(string $d) => DIAS_SEMANA[(int)date('w', strtotime($d))] . ', ' . date('d/m/Y', strtotime($d));
    $txt = $fmt($di) . ', ' . $hi;
    if (!empty($e['fim_em'])) {
        [$df, $hf] = evento_no_fuso($e['fim_em'], $fuso);
        $txt .= $df === $di ? " às $hf" : " até " . $fmt($df) . ", $hf";
    }
    $rotulo = $fuso === 'America/Sao_Paulo' ? 'horário de Brasília' : EVENTO_FUSOS[$fuso];
    return $txt . " ($rotulo)";
}

/** Horário curto para os cartões, que já mostram o dia: "19:00 às 21:30" ou "19:00, até 30/11". */
function evento_horario_curto(array $e): string
{
    $fuso = isset(EVENTO_FUSOS[$e['fuso'] ?? '']) ? $e['fuso'] : 'America/Sao_Paulo';
    [$di, $hi] = evento_no_fuso($e['inicio_em'], $fuso);
    $txt = $hi;
    if (!empty($e['fim_em'])) {
        [$df, $hf] = evento_no_fuso($e['fim_em'], $fuso);
        $txt .= $df === $di ? " às $hf" : ', até ' . date('d/m', strtotime($df));
    }
    return $fuso === 'America/Sao_Paulo' ? $txt : $txt . ' (' . EVENTO_FUSOS[$fuso] . ')';
}

/** Valida os campos próprios de evento. Chamada por validar_comunidade(). */
function validar_evento(array $in, array $u, ?array $item, array $d, array $e): array
{
    $linha = fn($k, $max) => mb_substr(trim(preg_replace('/\s+/', ' ', (string)($in[$k] ?? ''))), 0, $max);

    $d['modalidade'] = array_key_exists($in['modalidade'] ?? '', EVENTO_MODALIDADES) ? $in['modalidade'] : '';
    if ($d['modalidade'] === '') $e['modalidade'] = 'Escolha se o evento é presencial, online ou híbrido.';
    $d['fuso'] = isset(EVENTO_FUSOS[$in['fuso'] ?? '']) ? $in['fuso'] : 'America/Sao_Paulo';

    $iniData = trim((string)($in['inicio_data'] ?? ''));
    $ini = evento_para_plataforma($iniData, trim((string)($in['inicio_hora'] ?? '')), $d['fuso']);
    if (!$ini) {
        $e['inicio_data'] = 'Informe a data e o horário de início.';
    } elseif (!$item || $ini !== $item['inicio_em']) {
        // Data nova ou alterada: não pode estar no passado nem longe demais
        if (strtotime($ini) < strtotime('today')) $e['inicio_data'] = 'A data de início já passou.';
        elseif (strtotime($ini) > strtotime('+2 years')) $e['inicio_data'] = 'Informe uma data nos próximos dois anos.';
    }

    $fimData = trim((string)($in['fim_data'] ?? ''));
    $fimHora = trim((string)($in['fim_hora'] ?? ''));
    $fim = null;
    if ($fimData !== '' || $fimHora !== '') {
        $fim = evento_para_plataforma($fimData !== '' ? $fimData : $iniData, $fimHora !== '' ? $fimHora : '23:59', $d['fuso']);
        if (!$fim) $e['fim_data'] = 'Data ou horário de término inválido.';
        elseif ($ini && strtotime($fim) <= strtotime($ini)) $e['fim_data'] = 'O término precisa ser depois do início.';
        elseif ($ini && strtotime($fim) - strtotime($ini) > 60 * 86400) $e['fim_data'] = 'Um evento pode durar até 60 dias. Para atividades contínuas, cadastre uma iniciativa.';
    }
    $d['inicio_em'] = $ini;
    $d['fim_em'] = $fim;

    // Local: só para presencial e híbrido. Nunca endereço residencial.
    $presencial = in_array($d['modalidade'], ['presencial', 'hibrido'], true);
    $d['estado_id'] = $presencial ? ((int)($in['estado_id'] ?? 0) ?: null) : null;
    $d['cidade_id'] = $presencial ? ((int)($in['cidade_id'] ?? 0) ?: null) : null;
    $d['local_publico'] = $presencial ? ($linha('local_publico', 200) ?: null) : null;
    if ($presencial) {
        if (!$d['estado_id'] || !val('SELECT id FROM estados WHERE id = ?', [$d['estado_id']])) {
            $e['estado_id'] = 'Escolha o estado.';
        } elseif (!$d['cidade_id'] || !val('SELECT id FROM cidades WHERE id = ? AND estado_id = ?', [$d['cidade_id'], $d['estado_id']])) {
            $e['cidade_id'] = 'Escolha a cidade.';
        }
        if (!$d['local_publico'] || mb_strlen($d['local_publico']) < 3) $e['local_publico'] = 'Informe o local: nome do espaço ou endereço público do evento.';
    }

    [$d['link_inscricao'], $erro] = comunidade_link((string)($in['link_inscricao'] ?? ''));
    if ($erro) $e['link_inscricao'] = $erro;
    elseif (!$d['link_inscricao'] && $d['modalidade'] !== '' && $d['modalidade'] !== 'presencial') {
        $e['link_inscricao'] = 'Para eventos online ou híbridos, informe o link de participação ou de inscrição.';
    }

    $iniId = (int)($in['iniciativa_id'] ?? 0);
    $d['iniciativa_id'] = $iniId ?: null;
    if ($iniId && $iniId !== (int)($item['iniciativa_id'] ?? 0) && !comunidade_pode_vincular_iniciativa($u, $iniId)) {
        $e['iniciativa_id'] = 'Você só pode ligar o evento a uma iniciativa que você administra.';
    }
    return [$d, $e];
}

/** Iniciativas a que a pessoa pode ligar um evento (seletor do formulário). */
function comunidade_iniciativas_da_pessoa(array $u): array
{
    $reps = "(SELECT organizacao_id FROM organizacao_membros WHERE usuario_id = ? AND status = 'ativo')";
    $lista = pode_moderar($u)
        ? all("SELECT id, nome FROM iniciativas WHERE status IN ('publicado','pendente') ORDER BY nome LIMIT 500")
        : all("SELECT id, nome FROM iniciativas WHERE status NOT IN ('rejeitado','arquivado') AND (cadastrado_por = ? OR organizacao_id IN $reps) ORDER BY nome", [$u['id'], $u['id']]);
    return array_map(fn($r) => ['v' => (string)$r['id'], 't' => $r['nome']], $lista);
}

/* ========== Consultas das listagens públicas ========== */

/**
 * WHERE das listagens públicas com os filtros: q (texto), categoria, estado e cidade.
 * Itens de atuação nacional aparecem em qualquer região; estaduais aparecem nas cidades do estado.
 */
function comunidade_where(string $tipo, array $f, string $alias = 'x'): array
{
    $w = [comunidade_sql_visivel($alias)];
    $p = [];
    if (($f['q'] ?? '') !== '') {
        $t = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string)$f['q']) . '%';
        if ($tipo === 'evento') {
            $w[] = "($alias.nome LIKE ? OR $alias.descricao LIKE ?)";
            array_push($p, $t, $t);
        } else {
            $w[] = "($alias.nome LIKE ? OR $alias.resumo LIKE ? OR $alias.descricao LIKE ?)";
            array_push($p, $t, $t, $t);
        }
    }
    if (!empty($f['categoria'])) {
        $w[] = "$alias.categoria_id = ?";
        $p[] = (int)$f['categoria'];
    }
    if ($tipo === 'evento') {
        // Próximos (inclui os que estão acontecendo) ou encerrados, que continuam consultáveis como histórico.
        // 'todos' (agenda do mês) não filtra por isso: o período vem da própria agenda.
        if (($f['ver'] ?? '') !== 'todos') $w[] = (($f['ver'] ?? '') === 'encerrados' ? '' : 'NOT ') . evento_sql_encerrado($alias);
        if (!empty($f['modalidade']) && isset(EVENTO_MODALIDADES[$f['modalidade']])) {
            $w[] = "$alias.modalidade = ?";
            $p[] = $f['modalidade'];
        }
        $dias = ['hoje' => 0, 'semana' => 7, 'mes' => 30][$f['periodo'] ?? ''] ?? null;
        if ($dias !== null && ($f['ver'] ?? '') !== 'encerrados') {
            $w[] = "$alias.inicio_em <= TIMESTAMP(DATE(NOW() + INTERVAL $dias DAY), '23:59:59')";
        }
        // Região: eventos online valem para qualquer lugar
        if (!empty($f['cidade'])) {
            $w[] = "($alias.modalidade = 'online' OR $alias.cidade_id = ?)";
            $p[] = (int)$f['cidade'];
        } elseif (!empty($f['estado'])) {
            $w[] = "($alias.modalidade = 'online' OR $alias.estado_id = ?)";
            $p[] = (int)$f['estado'];
        }
    } else {
        if (!empty($f['cidade'])) {
            $w[] = "($alias.abrangencia = 'nacional' OR ($alias.abrangencia = 'estadual' AND $alias.estado_id = (SELECT estado_id FROM cidades WHERE id = ?)) OR $alias.cidade_id = ?)";
            array_push($p, (int)$f['cidade'], (int)$f['cidade']);
        } elseif (!empty($f['estado'])) {
            $w[] = "($alias.abrangencia = 'nacional' OR $alias.estado_id = ?)";
            $p[] = (int)$f['estado'];
        }
    }
    return [implode(' AND ', $w), $p];
}

/** SELECT público de um tipo, com nomes de categoria, cidade e estado. Nunca inclui quem cadastrou. */
function comunidade_select(string $tipo, string $alias = 'x'): string
{
    $t = comunidade_tipo($tipo);
    return 'SELECT ' . comunidade_colunas_publicas($tipo, $alias) . ", cat.nome AS categoria_nome, c.nome AS cidade_nome, es.uf, es.nome AS estado_nome
        FROM {$t['tabela']} $alias
        JOIN comunidade_categorias cat ON cat.id = $alias.categoria_id
        LEFT JOIN cidades c ON c.id = $alias.cidade_id
        LEFT JOIN estados es ON es.id = $alias.estado_id";
}

/** Onde o item atua: "Recife, PE", "Pernambuco", "Todo o Brasil" ou "Online". */
function comunidade_local(array $x): string
{
    if (($x['modalidade'] ?? '') === 'online') return 'Online';
    if (($x['abrangencia'] ?? '') === 'nacional') return 'Todo o Brasil';
    if (!empty($x['cidade_nome'])) return $x['cidade_nome'] . ', ' . ($x['uf'] ?? '') . (($x['modalidade'] ?? '') === 'hibrido' ? ' e online' : '');
    return (string)($x['estado_nome'] ?? '');
}

function comunidade_imagem_url(array $x): ?string
{
    return !empty($x['imagem']) && preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', (string)$x['imagem']) ? url('uploads/comunidade/' . $x['imagem']) : null;
}

/** Endereço de um item. */
function comunidade_url(string $tipo, int $id): string
{
    return url(comunidade_tipo($tipo)['rota'] . '/' . $id);
}

/**
 * Porta de entrada das páginas públicas da Comunidade. Com o módulo desligado, só a moderação entra.
 * Com a Comunidade só para membros, visitantes vão para o login. Retorna a pessoa logada, ou null.
 */
function comunidade_acesso(): ?array
{
    $u = usuario_atual();
    if (!comunidade_ativa() && !pode_moderar($u)) nao_encontrado();
    if (!$u && !comunidade_publica()) return exigir_login();
    return $u;
}

/**
 * Como mostrar a situação de um item para quem o mantém. $x tem os campos do item e, com prefixo rev_,
 * os da revisão mais recente (status, justificativa, enviado_em). Retorna [rótulo, classe, explicação].
 */
function comunidade_situacao(array $x): array
{
    $rev = $x['rev_status'] ?? null;
    $motivo = trim((string)($x['rev_justificativa'] ?? ''));
    switch ($x['status']) {
        case 'rascunho':
            return ['Rascunho', 'etiqueta', 'Ainda não foi enviado para análise.'];
        case 'pendente':
            return ['Em análise', 'etiqueta etiqueta-preta', 'A equipe vai analisar antes de publicar.'];
        case 'rejeitado':
            return ['Não aprovado', 'etiqueta etiqueta-vermelha', ($motivo !== '' ? "Motivo: $motivo " : '') . 'Corrija e envie de novo para uma nova análise.'];
        case 'arquivado':
            if ($rev === 'pendente') return ['Em análise', 'etiqueta etiqueta-preta', 'Reenviado para análise. Volta ao ar se for aprovado.'];
            return ['Arquivado', 'etiqueta', 'Fora do ar.' . (!empty($x['arquivado_motivo']) ? ' Motivo: ' . $x['arquivado_motivo'] : '')];
        default:
            if ($rev === 'pendente') return ['No ar', 'etiqueta etiqueta-verde', 'Sua alteração está em análise. A versão anterior continua no ar.'];
            if ($rev === 'rascunho') return ['No ar', 'etiqueta etiqueta-verde', 'Você tem uma alteração guardada como rascunho, ainda não enviada.'];
            if ($rev === 'rejeitada') return ['No ar', 'etiqueta etiqueta-verde', 'Sua última alteração não foi aprovada.' . ($motivo !== '' ? " Motivo: $motivo" : '') . ' A versão anterior continua no ar.'];
            return ['No ar', 'etiqueta etiqueta-verde', 'Publicado em ' . data_br($x['publicado_em']) . '.'];
    }
}

/** Itens que a pessoa mantém (cadastrou ou representa), com a revisão mais recente de cada um. */
function comunidade_minhas(array $u, string $tipo): array
{
    $t = comunidade_tipo($tipo);
    $col = $t['coluna'];
    $reps = "(SELECT organizacao_id FROM organizacao_membros WHERE usuario_id = ? AND status = 'ativo')";
    $cond = $tipo === 'organizacao' ? "x.id IN $reps" : "x.organizacao_id IN $reps";
    $membro = $tipo === 'organizacao' ? ', m.status AS representacao' : ', NULL AS representacao';
    $joinMembro = $tipo === 'organizacao' ? 'LEFT JOIN organizacao_membros m ON m.organizacao_id = x.id AND m.usuario_id = ?' : '';
    $params = $tipo === 'organizacao' ? [$u['id'], $u['id'], $u['id']] : [$u['id'], $u['id']];
    return all("SELECT x.id, x.nome, x.status, x.publicado_em, x.arquivado_motivo, x.criado_em, x.atualizado_em, x.cadastrado_por,
            r.id AS rev_id, r.status AS rev_status, r.justificativa AS rev_justificativa, r.enviado_em AS rev_enviado_em $membro
        FROM {$t['tabela']} x
        LEFT JOIN comunidade_revisoes r ON r.id = (SELECT MAX(r2.id) FROM comunidade_revisoes r2 WHERE r2.$col = x.id)
        $joinMembro
        WHERE x.cadastrado_por = ? OR $cond
        ORDER BY COALESCE(x.atualizado_em, x.criado_em) DESC, x.id DESC", $params);
}

/** Caminho do formulário de um item (sem o base_path), para redirect() e url(). */
function comunidade_caminho_edicao(string $tipo, ?int $id = null): string
{
    comunidade_tipo($tipo);
    $base = ['iniciativa' => 'conta/iniciativas', 'organizacao' => 'conta/organizacoes', 'evento' => 'conta/eventos'][$tipo];
    return $base . '/' . ($id ? $id : 'nova');
}

function comunidade_url_edicao(string $tipo, ?int $id = null): string
{
    return url(comunidade_caminho_edicao($tipo, $id));
}

/* ========== Moderação: fila, decisões e representações ========== */

/** Quantas coisas esperam a moderação: envios em análise e pedidos de representação. */
function comunidade_pendencias(): int
{
    try {
        return (int)val("SELECT (SELECT COUNT(*) FROM comunidade_revisoes WHERE status = 'pendente')
            + (SELECT COUNT(*) FROM organizacao_membros m JOIN organizacoes o ON o.id = m.organizacao_id
               WHERE m.status = 'pendente' AND o.status = 'publicado')");
    } catch (Throwable $e) {
        return 0; // Banco ainda sem o módulo
    }
}

/**
 * Revisões com o nome do item e de quem enviou (uso exclusivo da moderação).
 * $status: 'pendente' (fila, mais antigas primeiro) ou 'decididas' (histórico, mais recentes primeiro).
 */
function comunidade_revisoes_moderacao(string $status, string $tipo = '', int $limite = 50, int $pular = 0): array
{
    $w = $status === 'pendente' ? "r.status = 'pendente'" : "r.status IN ('aprovada','rejeitada')";
    $p = [];
    if ($tipo !== '') {
        comunidade_tipo($tipo);
        $w .= ' AND r.tipo = ?';
        $p[] = $tipo;
    }
    $ordem = $status === 'pendente' ? 'r.enviado_em ASC, r.id ASC' : 'r.decidido_em DESC, r.id DESC';
    return all("SELECT r.id, r.tipo, r.status, r.primeiro_envio, r.justificativa, r.enviado_em, r.decidido_em, r.decidido_por,
            COALESCE(o.nome, i.nome, ev.nome) AS item_nome, COALESCE(o.status, i.status, ev.status) AS item_status,
            COALESCE(r.organizacao_id, r.iniciativa_id, r.evento_id) AS item_id,
            u.responsavel AS autor_nome, u.email AS autor_email, d.responsavel AS moderador_nome
        FROM comunidade_revisoes r
        LEFT JOIN organizacoes o ON o.id = r.organizacao_id
        LEFT JOIN iniciativas i ON i.id = r.iniciativa_id
        LEFT JOIN eventos ev ON ev.id = r.evento_id
        LEFT JOIN usuarios u ON u.id = r.autor_id
        LEFT JOIN usuarios d ON d.id = r.decidido_por
        WHERE $w ORDER BY $ordem LIMIT " . max(1, $limite) . ' OFFSET ' . max(0, $pular), $p);
}

/** Pedidos de representação de organizações (uso exclusivo da moderação). */
function comunidade_representacoes(string $status = 'pendente'): array
{
    return all("SELECT m.*, o.nome AS org_nome, o.status AS org_status, o.cadastrado_por, u.responsavel AS usuario_nome, u.email AS usuario_email
        FROM organizacao_membros m JOIN organizacoes o ON o.id = m.organizacao_id JOIN usuarios u ON u.id = m.usuario_id
        WHERE m.status = ? ORDER BY m.solicitado_em ASC LIMIT 200", [$status]);
}

/**
 * Decide um vínculo de representação: 'confirmar' (pendente para ativo), 'recusar' (pendente para recusado)
 * ou 'revogar' (ativo para revogado). Sempre registrado no histórico.
 */
function comunidade_decidir_representacao(array $mod, int $orgId, int $uid, string $decisao): void
{
    if (!pode_moderar($mod)) throw new ComunidadeErro('Só a administração pode decidir representações.');
    $mapa = ['confirmar' => ['pendente', 'ativo', 'Confirmou'], 'recusar' => ['pendente', 'recusado', 'Recusou'], 'revogar' => ['ativo', 'revogado', 'Revogou']];
    if (!isset($mapa[$decisao])) throw new ComunidadeErro('Decisão desconhecida.');
    [$de, $para, $verbo] = $mapa[$decisao];
    transacao(function () use ($mod, $orgId, $uid, $de, $para, $verbo, $decisao) {
        $m = one('SELECT m.*, o.nome FROM organizacao_membros m JOIN organizacoes o ON o.id = m.organizacao_id
            WHERE m.organizacao_id = ? AND m.usuario_id = ? FOR UPDATE', [$orgId, $uid]);
        if (!$m || $m['status'] !== $de) throw new ComunidadeErro('Este vínculo já foi decidido ou não existe mais.');
        q('UPDATE organizacao_membros SET status = ?, decidido_por = ?, decidido_em = NOW() WHERE organizacao_id = ? AND usuario_id = ?',
            [$para, $mod['id'], $orgId, $uid]);
        $u = one('SELECT * FROM usuarios WHERE id = ?', [$uid]);
        historico($uid, $u ? label_usuario($u) : null, 'comunidade_moderacao',
            "$verbo a representação da organização \"{$m['nome']}\"", ['organizacao' => $orgId, 'decisao' => $decisao], 'admin');
        $frase = ['confirmar' => 'foi confirmada. Agora você pode editar a organização.', 'recusar' => 'não foi confirmada pela equipe.', 'revogar' => 'foi encerrada pela equipe.'][$decisao];
        if ($uid !== (int)$mod['id']) {
            avisar($uid, 'representacao', 'Sua representação da organização "' . mb_substr((string)$m['nome'], 0, 120) . '" ' . $frase,
                $decisao === 'confirmar' ? 'conta/organizacoes/' . $orgId : 'conta/publicacoes');
        }
    });
}

/** Rótulos dos campos, para a moderação comparar versões. */
const COMUNIDADE_ROTULOS = [
    'nome' => 'Nome', 'natureza' => 'Tipo', 'resumo' => 'Resumo', 'descricao' => 'Descrição', 'categoria_id' => 'Área',
    'abrangencia' => 'Onde atua', 'estado_id' => 'Estado', 'cidade_id' => 'Cidade', 'imagem' => 'Imagem', 'site' => 'Site',
    'instagram' => 'Instagram', 'email_publico' => 'E-mail', 'telefone_publico' => 'Telefone', 'link_extra' => 'Outro link',
    'link_participacao' => 'Link para participar', 'organizacao_id' => 'Organização', 'iniciativa_id' => 'Iniciativa',
    'inicio_em' => 'Início', 'fim_em' => 'Término', 'fuso' => 'Fuso', 'modalidade' => 'Modalidade', 'local_publico' => 'Local',
    'link_inscricao' => 'Link de inscrição',
];

/** Valor de um campo em texto legível (nomes no lugar de ids, datas formatadas). */
function comunidade_valor_legivel(string $campo, $valor, array $dados = []): string
{
    if ($valor === null || $valor === '') return '';
    switch ($campo) {
        case 'categoria_id': return (string)val('SELECT nome FROM comunidade_categorias WHERE id = ?', [$valor]);
        case 'estado_id': return (string)val('SELECT nome FROM estados WHERE id = ?', [$valor]);
        case 'cidade_id': return (string)val('SELECT nome FROM cidades WHERE id = ?', [$valor]);
        case 'organizacao_id': return (string)val('SELECT nome FROM organizacoes WHERE id = ?', [$valor]);
        case 'iniciativa_id': return (string)val('SELECT nome FROM iniciativas WHERE id = ?', [$valor]);
        case 'natureza': return ORGANIZACAO_NATUREZAS[$valor] ?? (string)$valor;
        case 'abrangencia': return COMUNIDADE_ABRANGENCIAS[$valor] ?? (string)$valor;
        case 'modalidade': return EVENTO_MODALIDADES[$valor] ?? (string)$valor;
        case 'fuso': return EVENTO_FUSOS[$valor] ?? (string)$valor;
        case 'telefone_publico': return fmt_telefone((string)$valor);
        case 'imagem': return 'Imagem enviada';
        case 'inicio_em':
        case 'fim_em':
            [$d, $h] = evento_no_fuso((string)$valor, (string)($dados['fuso'] ?? 'America/Sao_Paulo'));
            return date('d/m/Y', strtotime($d)) . ' ' . $h;
    }
    return (string)$valor;
}
