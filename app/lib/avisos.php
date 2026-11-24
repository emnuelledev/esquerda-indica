<?php
/**
 * Avisos: o sino ao lado da foto do perfil.
 *
 * Três fontes, contadas juntas no número do sino:
 *  1. Avisos pessoais (tabela avisos), gravados por avisar() quando algo acontece com a pessoa:
 *     publicação aprovada, rejeitada, arquivada ou restaurada, representação decidida, pedido de alteração respondido.
 *  2. Notícias novas da Central Política, contadas na hora a partir da última visita (avisos_vistos).
 *  3. Tarefas da equipe (moderação da Comunidade, pedidos de alteração, recomendações, voluntariado e curadoria),
 *     também contadas na hora.
 *
 * Alguns canais podem ser desligados pela pessoa (avisos_preferencias). Os avisos sobre o que ela mesma
 * publicou ou pediu não podem: são respostas a algo que ela enviou.
 *
 * Abrir /avisos marca tudo como visto. Nada aqui pode quebrar a ação que gerou o aviso: se a tabela ainda
 * não existe (antes da migração), os avisos simplesmente não aparecem.
 */

const AVISOS_TIPOS = [
    'publicacao_aprovada'  => ['icone' => 'check', 'rotulo' => 'Publicação aprovada'],
    'publicacao_rejeitada' => ['icone' => 'alerta', 'rotulo' => 'Publicação não aprovada'],
    'publicacao_arquivada' => ['icone' => 'caixa', 'rotulo' => 'Publicação arquivada'],
    'publicacao_restaurada' => ['icone' => 'check', 'rotulo' => 'Publicação de volta ao ar'],
    'representacao'        => ['icone' => 'predio', 'rotulo' => 'Representação'],
    'pedido'               => ['icone' => 'editar', 'rotulo' => 'Pedido de alteração'],
    'lembrete'             => ['icone' => 'calendario', 'rotulo' => 'Lembrete', 'canal' => 'lembretes'],
    'recomendacao_recebida' => ['icone' => 'recomendar', 'rotulo' => 'Nova recomendação', 'canal' => 'recomendacoes'],
    'recomendacao_decidida' => ['icone' => 'recomendar', 'rotulo' => 'Sua recomendação'],
    'chamada_decidida'     => ['icone' => 'maos', 'rotulo' => 'Sua chamada de voluntariado'],
    'chamada_inscricao'    => ['icone' => 'maos', 'rotulo' => 'Nova inscrição', 'canal' => 'voluntariado'],
    'chamada_encerrada'    => ['icone' => 'maos', 'rotulo' => 'Chamada encerrada'],
];

/** Canais que a pessoa pode desligar em /avisos/preferencias. */
const AVISOS_CANAIS = [
    'central'       => ['rotulo' => 'Novidades da Central Política', 'ajuda' => 'Notícias publicadas desde a sua última visita.'],
    'lembretes'     => ['rotulo' => 'Lembretes de eventos e mutirões', 'ajuda' => 'Um dia antes dos eventos que você salvou e dos mutirões em que se inscreveu.'],
    'recomendacoes' => ['rotulo' => 'Recomendações no seu perfil', 'ajuda' => 'Quando uma recomendação nova é publicada no seu perfil.'],
    'voluntariado'  => ['rotulo' => 'Inscrições nas suas chamadas', 'ajuda' => 'Quando alguém se inscreve num mutirão ou voluntariado que você abriu.'],
    'equipe'        => ['rotulo' => 'Tarefas da equipe', 'ajuda' => 'O que chegou nas filas de moderação e curadoria.'],
];

/** Até quando olhar para trás na primeira visita (sem registro em avisos_vistos). */
const AVISOS_JANELA_DIAS = 7;

/** Grava um aviso pessoal. Silencioso: nunca interrompe a ação que o gerou. */
function avisar(?int $uid, string $tipo, string $texto, ?string $link = null): void
{
    if (!$uid || !isset(AVISOS_TIPOS[$tipo])) return;
    try {
        $canal = AVISOS_TIPOS[$tipo]['canal'] ?? null;
        if ($canal && !avisos_quer($uid, $canal)) return;
        q('INSERT INTO avisos (usuario_id, tipo, texto, link) VALUES (?, ?, ?, ?)',
            [$uid, $tipo, mb_substr(trim($texto), 0, 500), $link !== null ? mb_substr($link, 0, 255) : null]);
        avisos_resumo(null, true);
    } catch (Throwable $e) {
        // Banco ainda sem a migração 0005: segue sem aviso
    }
}

/** Canais desligados da pessoa, guardados por requisição. */
function avisos_desligados(int $uid, bool $limpar = false): array
{
    static $cache = [];
    if ($limpar) { unset($cache[$uid]); return []; }
    if (!isset($cache[$uid])) {
        try {
            $cache[$uid] = array_column(all('SELECT canal FROM avisos_preferencias WHERE usuario_id = ? AND ativo = 0', [$uid]), 'canal');
        } catch (Throwable $e) {
            $cache[$uid] = []; // Banco ainda sem a migração 0006
        }
    }
    return $cache[$uid];
}

/** A pessoa quer receber avisos deste canal? Sem preferência gravada, quer. */
function avisos_quer(int $uid, string $canal): bool
{
    return !in_array($canal, avisos_desligados($uid), true);
}

/** Canais que aparecem na tela de preferências para esta pessoa. */
function avisos_canais_da_pessoa(array $u): array
{
    $canais = [];
    foreach (AVISOS_CANAIS as $k => $c) {
        if ($k === 'central' && !central_ativa()) continue;
        if ($k === 'equipe' && !avisos_equipe($u)) continue;
        if ($k === 'recomendacoes' && (!recomendacoes_ativas() || ($u['papel'] ?? '') !== 'usuario')) continue;
        if ($k === 'lembretes' && !comunidade_ativa()) continue;
        if ($k === 'voluntariado' && !voluntariado_ativo()) continue;
        $canais[$k] = $c;
    }
    return $canais;
}

/** Grava as escolhas da tela de preferências. $ligados: canais marcados. */
function avisos_salvar_preferencias(array $u, array $ligados): void
{
    $uid = (int)$u['id'];
    foreach (array_keys(avisos_canais_da_pessoa($u)) as $canal) {
        q('INSERT INTO avisos_preferencias (usuario_id, canal, ativo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ativo = VALUES(ativo)',
            [$uid, $canal, in_array($canal, $ligados, true) ? 1 : 0]);
    }
    avisos_desligados($uid, true);
    avisos_resumo(null, true);
}

/** Quando a pessoa viu os avisos pela última vez (limitado à janela, para não contar o passado todo). */
function avisos_desde(int $uid, string $canal): string
{
    $visto = val('SELECT visto_em FROM avisos_vistos WHERE usuario_id = ? AND canal = ?', [$uid, $canal]);
    $limite = date('Y-m-d H:i:s', time() - AVISOS_JANELA_DIAS * 86400);
    return $visto && $visto > $limite ? (string)$visto : $limite;
}

/** O que cada pessoa da equipe acompanha, pelas permissões da conta. */
function avisos_equipe(array $u): array
{
    $filas = [];
    if (pode_moderar($u)) {
        $filas[] = 'comunidade';
        $filas[] = 'pedidos';
        if (recomendacoes_ativas()) $filas[] = 'recomendacoes';
        if (voluntariado_ativo()) $filas[] = 'voluntariado';
    }
    if (central_ativa() && pode_editar_midia($u)) $filas[] = 'curadoria';
    return $filas;
}

/**
 * Números do sino. Retorna ['pessoais' => n, 'central' => n, 'equipe' => n, 'total' => n].
 * Guardado por requisição: o topo e a página de avisos pedem os mesmos números.
 */
function avisos_resumo(?array $u, bool $limpar = false): array
{
    static $cache = [];
    if ($limpar) { $cache = []; return []; }
    $vazio = ['pessoais' => 0, 'central' => 0, 'equipe' => 0, 'total' => 0];
    if (!$u || ($u['status'] ?? '') !== 'ativo') return $vazio;
    $uid = (int)$u['id'];
    if (isset($cache[$uid])) return $cache[$uid];

    $r = $vazio;
    try {
        lembretes_gerar($uid);
        $r['pessoais'] = (int)val('SELECT COUNT(*) FROM avisos WHERE usuario_id = ? AND lido_em IS NULL', [$uid]);
        if (central_ativa() && avisos_quer($uid, 'central')) {
            $r['central'] = (int)val("SELECT COUNT(*) FROM cp_noticias WHERE status = 'publicada' AND publicado_em > ?", [avisos_desde($uid, 'central')]);
        }
        $filas = avisos_quer($uid, 'equipe') ? avisos_equipe($u) : [];
        if ($filas) {
            $desde = avisos_desde($uid, 'equipe');
            foreach (avisos_filas($filas, $desde) as $f) $r['equipe'] += $f['novos'];
        }
    } catch (Throwable $e) {
        return $cache[$uid] = $vazio; // Banco ainda sem a migração
    }
    $r['total'] = $r['pessoais'] + $r['central'] + $r['equipe'];
    return $cache[$uid] = $r;
}

/** Cada fila da equipe com o total esperando e quantos chegaram depois de $desde. */
function avisos_filas(array $filas, string $desde): array
{
    $saida = [];
    if (in_array('comunidade', $filas, true)) {
        $saida[] = [
            'rotulo' => 'Moderação da Comunidade', 'link' => url('admin/comunidade'), 'icone' => 'comunidade',
            'total' => comunidade_pendencias(),
            'novos' => (int)val("SELECT COUNT(*) FROM comunidade_revisoes WHERE status = 'pendente' AND enviado_em > ?", [$desde]),
        ];
    }
    if (in_array('pedidos', $filas, true)) {
        $saida[] = [
            'rotulo' => 'Pedidos de alteração de perfil', 'link' => url('admin/solicitacoes'), 'icone' => 'editar',
            'total' => (int)val("SELECT COUNT(*) FROM solicitacoes WHERE status = 'pendente'"),
            'novos' => (int)val("SELECT COUNT(*) FROM solicitacoes WHERE status = 'pendente' AND criado_em > ?", [$desde]),
        ];
    }
    if (in_array('recomendacoes', $filas, true)) {
        $saida[] = [
            'rotulo' => 'Recomendações para revisar', 'link' => url('admin/recomendacoes'), 'icone' => 'recomendar',
            'total' => recomendacoes_pendencias(),
            'novos' => (int)val("SELECT COUNT(*) FROM recomendacoes WHERE (status = 'pendente' AND COALESCE(atualizado_em, criado_em) > ?)
                OR (status = 'publicada' AND denunciada_em > ?)", [$desde, $desde]),
        ];
    }
    if (in_array('voluntariado', $filas, true)) {
        $saida[] = [
            'rotulo' => 'Chamadas de voluntariado', 'link' => url('admin/voluntariado'), 'icone' => 'maos',
            'total' => chamadas_pendencias(),
            'novos' => (int)val("SELECT COUNT(*) FROM chamadas WHERE status = 'pendente' AND enviado_em > ?", [$desde]),
        ];
    }
    if (in_array('curadoria', $filas, true)) {
        $saida[] = [
            'rotulo' => 'Curadoria da Central Política', 'link' => url('midia'), 'icone' => 'globo',
            'total' => (int)val("SELECT COUNT(*) FROM cp_noticias WHERE status = 'aguardando_revisao'"),
            'novos' => (int)val("SELECT COUNT(*) FROM cp_noticias WHERE status = 'aguardando_revisao' AND triado_em > ?", [$desde]),
        ];
    }
    return $saida;
}

/** Avisos pessoais mais recentes, com a marca de não lido. */
function avisos_lista(int $uid, int $limite = 50): array
{
    try {
        return all('SELECT * FROM avisos WHERE usuario_id = ? ORDER BY criado_em DESC, id DESC LIMIT ' . max(1, min(200, $limite)), [$uid]);
    } catch (Throwable $e) {
        return [];
    }
}

/** Abrir a página de avisos marca tudo como visto: avisos pessoais, notícias da Central e filas da equipe. */
function avisos_marcar_vistos(int $uid): void
{
    try {
        q('UPDATE avisos SET lido_em = NOW() WHERE usuario_id = ? AND lido_em IS NULL', [$uid]);
        foreach (['central', 'equipe'] as $canal) {
            q('INSERT INTO avisos_vistos (usuario_id, canal, visto_em) VALUES (?, ?, NOW())
               ON DUPLICATE KEY UPDATE visto_em = VALUES(visto_em)', [$uid, $canal]);
        }
    } catch (Throwable $e) {
        // Banco ainda sem a migração
    }
    avisos_resumo(null, true);
}

/** Número curto para o selo do sino. */
function avisos_selo(int $n): string
{
    return $n > 99 ? '99+' : (string)$n;
}
