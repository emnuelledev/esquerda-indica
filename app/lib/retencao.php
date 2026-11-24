<?php
/**
 * Retenção de dados (auditoria de 03/11/2026, item 5).
 *
 * Roda todo dia pelo bin/limpeza.php e faz, nesta ordem:
 * 1. Contas excluídas há mais de retencao_excluidos_dias: apaga a foto guardada em storage/excluidos e
 *    tira os dados pessoais do histórico (perfil, pedidos, vagas, nome, e-mail e IP). Fica só o que aconteceu e quando.
 * 2. Cadastros que não confirmaram o e-mail em 7 dias: são removidos, com a foto.
 * 3. Links de senha e de confirmação vencidos, tentativas de login e limites de requisição antigos.
 * 4. Imagens da Comunidade em storage/comunidade que não estão em nenhum envio em aberto e passaram do prazo.
 * 5. Central Política: notícias rejeitadas ou arquivadas depois de central_retencao_dias, registros de coleta
 *    de mais de 90 dias, cache vencido e histórico editorial com mais do dobro do prazo.
 * 6. Avisos lidos há mais de 90 dias e qualquer aviso com mais de um ano.
 */

const RETENCAO_ROTULO_ANONIMO = 'Conta excluída (dados anonimizados)';

function limpeza_retencao(?int $dias = null): array
{
    $dias = $dias ?? max(30, (int)cfg('retencao_excluidos_dias'));
    $r = ['contas_anonimizadas' => 0, 'fotos_apagadas' => 0, 'pendentes_removidos' => 0, 'registros_vencidos' => 0, 'imagens_comunidade' => 0];

    // 1. Contas excluídas há mais tempo que o prazo
    $excluidas = all("SELECT DISTINCT usuario_id FROM historico
        WHERE acao IN ('exclusao_usuario','exclusao_admin') AND usuario_id IS NOT NULL AND criado_em < NOW() - INTERVAL ? DAY", [$dias]);
    foreach ($excluidas as $e) {
        $uid = (int)$e['usuario_id'];
        if (val('SELECT id FROM usuarios WHERE id = ?', [$uid])) continue; // número reaproveitado por outra conta: não mexe
        foreach (all('SELECT dados FROM historico WHERE usuario_id = ? AND dados IS NOT NULL', [$uid]) as $h) {
            $foto = json_decode((string)$h['dados'], true)['perfil']['foto'] ?? null;
            if (is_string($foto) && preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', $foto)) {
                $arq = APP_ROOT . '/storage/excluidos/' . $foto;
                if (is_file($arq) && @unlink($arq)) $r['fotos_apagadas']++;
            }
        }
        $n = q('UPDATE historico SET usuario_label = ?, dados = NULL, ip = NULL
            WHERE usuario_id = ? AND (dados IS NOT NULL OR ip IS NOT NULL OR usuario_label IS NULL OR usuario_label <> ?)',
            [RETENCAO_ROTULO_ANONIMO, $uid, RETENCAO_ROTULO_ANONIMO])->rowCount();
        if ($n) $r['contas_anonimizadas']++;
    }

    // 2. Cadastros não confirmados em 7 dias
    foreach (all("SELECT id, foto FROM usuarios WHERE status = 'pendente' AND criado_em < NOW() - INTERVAL 7 DAY") as $u) {
        transacao(function () use ($u) {
            q("UPDATE historico SET usuario_label = 'Cadastro não confirmado (removido)', dados = NULL, ip = NULL WHERE usuario_id = ?", [$u['id']]);
            q('DELETE FROM usuarios WHERE id = ?', [$u['id']]);
        });
        apagar_foto($u['foto']);
        $r['pendentes_removidos']++;
    }

    // 3. Registros vencidos
    $r['registros_vencidos'] += q('DELETE FROM senha_tokens WHERE expira_em < NOW() - INTERVAL 1 DAY')->rowCount();
    $r['registros_vencidos'] += q('DELETE FROM email_tokens WHERE expira_em < NOW() - INTERVAL 1 DAY')->rowCount();
    $r['registros_vencidos'] += q('DELETE FROM tentativas_login WHERE criado_em < NOW() - INTERVAL 1 DAY')->rowCount();
    $r['registros_vencidos'] += q('DELETE FROM limites_taxa WHERE criado_em < NOW() - INTERVAL 2 DAY')->rowCount();

    // 4. Imagens da Comunidade fora de envios em aberto
    if (defined('COMUNIDADE_IMG_PENDENTE') && is_dir(COMUNIDADE_IMG_PENDENTE)) {
        $emUso = [];
        foreach (all("SELECT dados FROM comunidade_revisoes WHERE status IN ('rascunho','pendente')") as $rv) {
            $img = json_decode((string)$rv['dados'], true)['imagem'] ?? null;
            if (is_string($img)) $emUso[$img] = true;
        }
        $limite = time() - $dias * 86400;
        foreach (array_merge(glob(COMUNIDADE_IMG_PENDENTE . '/*.webp') ?: [], glob(COMUNIDADE_IMG_PENDENTE . '/*.jpg') ?: []) as $arq) {
            if (isset($emUso[basename($arq)])) continue;
            if (filemtime($arq) < $limite && @unlink($arq)) $r['imagens_comunidade']++;
        }
    }

    // 5. Central Política: notícias rejeitadas ou arquivadas, registros de coleta e cache vencido
    $r['central'] = 0;
    try {
        $diasCentral = max(30, (int)cfg('central_retencao_dias'));
        $r['central'] += q("DELETE FROM cp_noticias WHERE status IN ('rejeitada','arquivada')
            AND COALESCE(atualizado_em, coletado_em) < NOW() - INTERVAL ? DAY", [$diasCentral])->rowCount();
        $r['central'] += q('DELETE FROM cp_sincronizacoes WHERE inicio < NOW() - INTERVAL 90 DAY')->rowCount();
        $r['central'] += q('DELETE FROM cp_api_cache WHERE expira_em < NOW() - INTERVAL 7 DAY')->rowCount();
        // Histórico editorial fica o dobro do prazo, para auditoria das decisões
        $r['central'] += q('DELETE FROM cp_decisoes WHERE criado_em < NOW() - INTERVAL ? DAY', [$diasCentral * 2])->rowCount();
    } catch (Throwable $e) {
        // Banco ainda sem a Central Política
    }

    // 6. Avisos: lidos há mais de 90 dias, e qualquer aviso com mais de um ano
    $r['avisos'] = 0;
    try {
        $r['avisos'] += q('DELETE FROM avisos WHERE (lido_em IS NOT NULL AND lido_em < NOW() - INTERVAL 90 DAY)
            OR criado_em < NOW() - INTERVAL 365 DAY')->rowCount();
    } catch (Throwable $e) {
        // Banco ainda sem os avisos
    }

    // 7. Engajamento: visitas com mais de 400 dias, inscrições de chamadas fechadas há mais de 1 ano
    //    e salvos de itens que não existem mais
    $r['engajamento'] = 0;
    try {
        $r['engajamento'] += q('DELETE FROM perfil_visitas WHERE dia < CURDATE() - INTERVAL 400 DAY')->rowCount();
        $r['engajamento'] += q("DELETE i FROM chamada_inscricoes i JOIN chamadas ch ON ch.id = i.chamada_id
            WHERE COALESCE(ch.quando_em, ch.atualizado_em, ch.criado_em) < NOW() - INTERVAL 365 DAY
              AND (ch.status IN ('encerrada','removida','rejeitada') OR ch.quando_em IS NOT NULL)")->rowCount();
        foreach (['perfil' => 'usuarios', 'evento' => 'eventos', 'iniciativa' => 'iniciativas', 'organizacao' => 'organizacoes', 'chamada' => 'chamadas'] as $tipo => $tabela) {
            $r['engajamento'] += q("DELETE f FROM favoritos f LEFT JOIN $tabela t ON t.id = f.alvo_id WHERE f.tipo = ? AND t.id IS NULL", [$tipo])->rowCount();
        }
    } catch (Throwable $e) {
        // Banco ainda sem a migração 0006
    }

    if (array_sum($r) > 0) {
        historico(null, null, 'retencao', 'Limpeza de dados conforme o prazo de retenção', $r + ['prazo_dias' => $dias], 'sistema');
    }
    return $r;
}
