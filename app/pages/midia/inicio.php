<?php
/**
 * Curadoria da Central Política: fila de revisão e notícias por situação.
 * Acesso: administração ou quem tem a permissão editor_midia (verificado aqui e de novo em cada ação).
 */
$eu = exigir_editor_midia();

$status = isset(CP_STATUS[(string)input('status')]) ? (string)input('status') : 'aguardando_revisao';
$f = [
    'status' => $status,
    'categoria' => (int)input('categoria', 0),
    'fonte' => (int)input('fonte', 0),
    'q' => mb_substr(trim((string)input('q')), 0, 80),
];
$w = ['n.status = ?'];
$p = [$status];
if ($f['categoria']) { $w[] = 'n.categoria_id = ?'; $p[] = $f['categoria']; }
if ($f['fonte']) { $w[] = 'n.fonte_id = ?'; $p[] = $f['fonte']; }
if ($f['q'] !== '') {
    $w[] = 'n.titulo LIKE ?';
    $p[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']) . '%';
}
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 30;
$lista = all('SELECT n.id, n.titulo, n.status, n.indice, n.contradicao, n.indice_detalhes, n.publicado_original_em, n.coletado_em,
        c.nome AS categoria, fo.nome AS fonte, (SELECT COUNT(*) FROM cp_evidencias e WHERE e.noticia_id = n.id) AS evidencias
    FROM cp_noticias n JOIN cp_fontes fo ON fo.id = n.fonte_id LEFT JOIN cp_categorias c ON c.id = n.categoria_id
    WHERE ' . implode(' AND ', $w) . ' ORDER BY n.contradicao DESC, COALESCE(n.publicado_original_em, n.coletado_em) DESC
    LIMIT ' . ($porPagina + 1) . ' OFFSET ' . (($pagina - 1) * $porPagina), $p);

$contagem = [];
foreach (all('SELECT status, COUNT(*) n FROM cp_noticias GROUP BY status') as $r) $contagem[$r['status']] = (int)$r['n'];

render('midia/inicio', [
    'titulo' => 'Curadoria da Central Política',
    'voltar' => url($eu['papel'] === 'admin' ? 'admin' : 'conta'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'f' => $f,
    'lista' => array_slice($lista, 0, $porPagina),
    'temMais' => count($lista) > $porPagina,
    'pagina' => $pagina,
    'contagem' => $contagem,
    'categorias' => all('SELECT id, nome FROM cp_categorias ORDER BY ordem, nome'),
    'fontes' => all('SELECT id, nome FROM cp_fontes ORDER BY nome'),
    'falhas' => all("SELECT nome, ultimo_erro, falhas_seguidas FROM cp_fontes WHERE falhas_seguidas > 0 OR status = 'pausada' ORDER BY nome"),
]);
