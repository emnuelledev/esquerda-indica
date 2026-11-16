<?php
/**
 * Análise de um envio da Comunidade: conteúdo proposto, o que muda em relação à versão no ar,
 * quem enviou, vínculos a confirmar e as ações de aprovar ou rejeitar com justificativa.
 */
$eu = exigir_admin();
$rev = comunidade_revisao((int)$param);
if (!$rev || $rev['status'] === 'rascunho') nao_encontrado();
$tipo = $rev['tipo'];
$t = comunidade_tipo($tipo);
$itemId = (int)$rev[$t['coluna']];
$item = comunidade_item($tipo, $itemId);
if (!$item) nao_encontrado();
$aqui = 'admin/comunidade/revisoes/' . $rev['id'];

if (is_post()) {
    try {
        switch ((string)input('decisao')) {
            case 'aprovar':
                comunidade_aprovar($eu, (int)$rev['id'], [
                    'vinculo' => (string)input('vinculo'),
                    'representacao' => input('representacao') === '1',
                    'nota' => (string)input('nota'),
                ]);
                flash('sucesso', 'Publicação aprovada. Ela já está no ar.');
                break;
            case 'rejeitar':
                comunidade_rejeitar($eu, (int)$rev['id'], (string)input('justificativa'));
                flash('sucesso', 'Publicação rejeitada. Quem enviou vê o motivo em Minhas publicações.');
                break;
            default:
                throw new ComunidadeErro('Escolha aprovar ou rejeitar.');
        }
    } catch (ComunidadeErro $ex) {
        guardar_form($_POST, []);
        flash('erro', $ex->getMessage());
        redirect($aqui);
    }
    redirect('admin/comunidade', ['tipo' => input('voltar_tipo')]);
}

$dados = comunidade_filtrar_campos($tipo, $rev['dados']);
$autor = $rev['autor_id'] ? one('SELECT id, responsavel, empresa, email, status FROM usuarios WHERE id = ?', [$rev['autor_id']]) : null;
$moderador = $rev['decidido_por'] ? one('SELECT responsavel FROM usuarios WHERE id = ?', [$rev['decidido_por']]) : null;

// Edição de conteúdo já aprovado: mostra só o que muda. Primeiro envio: mostra tudo.
$edicao = !empty($item['publicado_em']) && !$rev['primeiro_envio'];
$campos = [];
foreach (COMUNIDADE_CAMPOS[$tipo] as $c) {
    $novo = comunidade_valor_legivel($c, $dados[$c] ?? null, $dados);
    $antigo = $edicao ? comunidade_valor_legivel($c, $item[$c] ?? null, $item) : '';
    if ($edicao && (string)($dados[$c] ?? '') === (string)($item[$c] ?? '')) continue;
    if (!$edicao && $novo === '') continue;
    $campos[] = ['rotulo' => COMUNIDADE_ROTULOS[$c] ?? $c, 'campo' => $c, 'antes' => $antigo, 'depois' => $novo];
}

$precisaVinculo = $rev['status'] === 'pendente' && comunidade_precisa_confirmar_vinculo($tipo, $dados, $rev['autor_id'] !== null ? (int)$rev['autor_id'] : null);
$membroVinculo = $precisaVinculo && $rev['autor_id'] ? comunidade_membro((int)$dados['organizacao_id'], (int)$rev['autor_id']) : null;
$representacao = $rev['status'] === 'pendente' && $tipo === 'organizacao' && $rev['autor_id']
    ? comunidade_membro($itemId, (int)$rev['autor_id']) : null;

render('admin/comunidade_revisao', [
    'titulo' => ($rev['primeiro_envio'] ? 'Novo envio' : 'Alteração') . ': ' . mb_strtolower($t['rotulo']),
    'voltar' => url('admin/comunidade'),
    'aba' => 'admin',
    'rev' => $rev,
    'tipo' => $tipo,
    'item' => $item,
    'autor' => $autor,
    'moderador' => $moderador,
    'edicao' => $edicao,
    'campos' => $campos,
    'imagem' => !empty($dados['imagem']) ? url('comunidade/imagem/' . $rev['id']) : null,
    'precisaVinculo' => $precisaVinculo,
    'membroVinculo' => $membroVinculo,
    'representacao' => $representacao,
    'historico' => comunidade_revisoes($tipo, $itemId),
    'acao' => url($aqui),
]);
