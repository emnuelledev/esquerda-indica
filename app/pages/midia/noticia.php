<?php
/**
 * Revisão de uma notícia: original, afirmações, evidências, índice interno, ações e histórico.
 * Toda ação passa pelas funções de app/lib/central.php, que conferem permissão e transição.
 */
$eu = exigir_editor_midia();
$id = (int)input('id');
$n = one('SELECT n.*, fo.nome AS fonte_nome, fo.dominio, fo.tipo AS fonte_tipo FROM cp_noticias n JOIN cp_fontes fo ON fo.id = n.fonte_id WHERE n.id = ?', [$id]);
if (!$n) nao_encontrado();
$aqui = ['id' => $id];

if (is_post()) {
    try {
        $j = (string)input('justificativa');
        switch ((string)input('acao')) {
            case 'status':
                central_mudar_status($eu, $id, (string)input('para'), $j);
                if (input('para') === 'triagem') central_triar($id);
                flash('sucesso', 'Situação atualizada.');
                break;
            case 'afirmacao':
                central_adicionar_afirmacao($eu, $id, (string)input('texto'));
                flash('sucesso', 'Afirmação registrada.');
                break;
            case 'remover_afirmacao':
                central_remover_afirmacao($eu, $id, (int)input('afirmacao_id'));
                flash('sucesso', 'Afirmação removida.');
                break;
            case 'evidencia':
                central_adicionar_evidencia($eu, $id, $_POST);
                flash('sucesso', 'Evidência registrada.');
                break;
            case 'avaliar':
                central_avaliar_evidencia($eu, $id, (int)input('evidencia_id'), (string)input('relacao'), (int)input('afirmacao_id'));
                flash('sucesso', 'Evidência avaliada. O índice foi recalculado.');
                break;
            case 'metadados':
                central_corrigir_metadados($eu, $id, $_POST, $j);
                flash('sucesso', 'Dados corrigidos. O antes e o depois ficaram no histórico.');
                break;
            default:
                throw new CentralErro('Ação desconhecida.');
        }
    } catch (CentralErro $ex) {
        guardar_form($_POST, []);
        flash('erro', $ex->getMessage());
    }
    redirect('midia/noticia', $aqui);
}

$af = all('SELECT * FROM cp_afirmacoes WHERE noticia_id = ? ORDER BY id', [$id]);
$ev = all('SELECT * FROM cp_evidencias WHERE noticia_id = ? ORDER BY tipo, id', [$id]);
$dec = all('SELECT d.*, u.responsavel AS usuario_nome FROM cp_decisoes d LEFT JOIN usuarios u ON u.id = d.usuario_id WHERE d.noticia_id = ? ORDER BY d.id DESC LIMIT 50', [$id]);

render('midia/noticia', [
    'titulo' => 'Revisar notícia',
    'voltar' => url('midia', ['status' => $n['status']]),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'n' => $n,
    'afirmacoes' => $af,
    'evidencias' => $ev,
    'decisoes' => $dec,
    'indice' => json_decode((string)$n['indice_detalhes'], true) ?: [],
    'categorias' => all('SELECT id, nome FROM cp_categorias ORDER BY ordem, nome'),
    'repetidas' => all('SELECT id, titulo FROM cp_noticias WHERE duplicada_de = ?', [$id]),
    'original' => $n['duplicada_de'] ? one('SELECT id, titulo FROM cp_noticias WHERE id = ?', [$n['duplicada_de']]) : null,
    'acao' => url('midia/noticia', $aqui),
]);
