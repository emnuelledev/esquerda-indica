<?php
/**
 * Moderação da Comunidade: fila de análise, pedidos de representação, conteúdos e histórico de decisões.
 * Todas as decisões passam pelas funções de app/lib/comunidade.php, que conferem a permissão de novo.
 */
$eu = exigir_admin();
$abas = ['fila' => 'Em análise', 'representacoes' => 'Representações', 'conteudos' => 'Conteúdos', 'decisoes' => 'Decisões'];
$ver = isset($abas[input('ver')]) ? (string)input('ver') : 'fila';
$tipo = isset(COMUNIDADE_TIPOS[(string)input('tipo')]) ? (string)input('tipo') : '';

if (is_post()) {
    try {
        $decisao = (string)input('decisao');
        comunidade_decidir_representacao($eu, (int)input('organizacao_id'), (int)input('usuario_id'), $decisao);
        flash('sucesso', $decisao === 'confirmar' ? 'Representação confirmada.' : ($decisao === 'recusar' ? 'Pedido de representação recusado.' : 'Representação revogada.'));
    } catch (ComunidadeErro $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect('admin/comunidade', ['ver' => 'representacoes']);
}

$pagina = max(1, (int)input('pagina', 1));
$porPagina = 40;
$status = '';
$q = '';
$lista = [];
switch ($ver) {
    case 'fila':
        $lista = comunidade_revisoes_moderacao('pendente', $tipo, 200);
        break;
    case 'decisoes':
        $lista = comunidade_revisoes_moderacao('decididas', $tipo, $porPagina + 1, ($pagina - 1) * $porPagina);
        break;
    case 'representacoes':
        $lista = comunidade_representacoes('pendente');
        break;
    case 'conteudos':
        $tipo = $tipo ?: 'iniciativa';
        $status = isset(COMUNIDADE_STATUS[(string)input('status')]) ? (string)input('status') : 'publicado';
        $q = mb_substr(trim((string)input('q')), 0, 80);
        $t = comunidade_tipo($tipo);
        $w = ['x.status = ?'];
        $p = [$status];
        if ($q !== '') {
            $w[] = 'x.nome LIKE ?';
            $p[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
        }
        $lista = all("SELECT x.id, x.nome, x.status, x.publicado_em, x.arquivado_motivo, x.criado_em, x.atualizado_em
            FROM {$t['tabela']} x WHERE " . implode(' AND ', $w) . ' ORDER BY COALESCE(x.atualizado_em, x.criado_em) DESC LIMIT 100', $p);
        break;
}

render('admin/comunidade', [
    'titulo' => 'Comunidade',
    'voltar' => url('admin'),
    'aba' => 'admin',
    'abas' => $abas,
    'ver' => $ver,
    'tipo' => $tipo,
    'status' => $status,
    'q' => $q,
    'lista' => $ver === 'decisoes' ? array_slice($lista, 0, $porPagina) : $lista,
    'temMais' => $ver === 'decisoes' && count($lista) > $porPagina,
    'pagina' => $pagina,
    'nFila' => (int)val("SELECT COUNT(*) FROM comunidade_revisoes WHERE status = 'pendente'"),
    'nRep' => count(comunidade_representacoes('pendente')),
]);
