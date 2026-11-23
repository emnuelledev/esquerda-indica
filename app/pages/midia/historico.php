<?php
/**
 * Histórico de decisões da curadoria: quem fez, o quê, quando, por quê e o que mudou.
 * Visível só para a curadoria. Guarda o número da conta, não dados pessoais.
 */
$eu = exigir_editor_midia();
$pagina = max(1, (int)input('pagina', 1));
$porPagina = 50;
$sistema = input('sistema') === '1';
$lista = all('SELECT d.*, u.responsavel AS usuario_nome, n.titulo AS noticia, f.nome AS fonte
    FROM cp_decisoes d LEFT JOIN usuarios u ON u.id = d.usuario_id LEFT JOIN cp_noticias n ON n.id = d.noticia_id LEFT JOIN cp_fontes f ON f.id = d.fonte_id
    ' . ($sistema ? '' : 'WHERE d.usuario_id IS NOT NULL') . '
    ORDER BY d.id DESC LIMIT ' . ($porPagina + 1) . ' OFFSET ' . (($pagina - 1) * $porPagina));

render('midia/historico', [
    'titulo' => 'Histórico de decisões',
    'voltar' => url('midia'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'lista' => array_slice($lista, 0, $porPagina),
    'temMais' => count($lista) > $porPagina,
    'pagina' => $pagina,
    'sistema' => $sistema,
]);
