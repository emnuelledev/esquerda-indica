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
