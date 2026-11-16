<?php
/**
 * Gestão de um item da Comunidade pela moderação: situação, quem cadastrou, histórico de análises,
 * representantes (organizações), arquivamento com motivo e restauração. Nada é apagado.
 */
$eu = exigir_admin();
$tipo = (string)input('tipo');
if (!isset(COMUNIDADE_TIPOS[$tipo])) nao_encontrado();
$t = comunidade_tipo($tipo);
$id = (int)input('id');
$item = comunidade_item($tipo, $id);
if (!$item) nao_encontrado();
$aqui = ['tipo' => $tipo, 'id' => $id];

if (is_post()) {
    try {
        switch ((string)input('acao')) {
            case 'arquivar':
                comunidade_arquivar($eu, $tipo, $id, (string)input('motivo'));
                flash('sucesso', 'Publicação arquivada. Ela saiu do ar e quem cadastrou vê o motivo.');
                break;
            case 'restaurar':
                comunidade_restaurar($eu, $tipo, $id);
                flash('sucesso', 'Publicação restaurada com a última versão aprovada.');
                break;
            case 'confirmar':
            case 'recusar':
            case 'revogar':
                if ($tipo !== 'organizacao') throw new ComunidadeErro('Só organizações têm representantes.');
                comunidade_decidir_representacao($eu, $id, (int)input('usuario_id'), (string)input('acao'));
                flash('sucesso', 'Representação atualizada.');
                break;
            default:
                throw new ComunidadeErro('Ação desconhecida.');
        }
    } catch (ComunidadeErro $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect('admin/comunidade/item', $aqui);
}

$cadastro = $item['cadastrado_por'] ? one('SELECT id, responsavel, email FROM usuarios WHERE id = ?', [$item['cadastrado_por']]) : null;
$membros = $tipo === 'organizacao'
    ? all('SELECT m.*, u.responsavel, u.email FROM organizacao_membros m JOIN usuarios u ON u.id = m.usuario_id WHERE m.organizacao_id = ? ORDER BY m.status, m.solicitado_em', [$id])
    : [];

render('admin/comunidade_item', [
    'titulo' => $t['rotulo'],
    'voltar' => url('admin/comunidade', ['ver' => 'conteudos', 'tipo' => $tipo, 'status' => $item['status']]),
    'aba' => 'admin',
    'tipo' => $tipo,
    'item' => $item,
    'cadastro' => $cadastro,
    'membros' => $membros,
    'historico' => comunidade_revisoes($tipo, $id),
    'aberta' => comunidade_revisao_aberta($tipo, $id),
    'acao' => url('admin/comunidade/item', $aqui),
]);
