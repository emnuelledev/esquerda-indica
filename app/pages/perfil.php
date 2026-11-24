<?php
$eu = exigir_login();
$p = carregar_perfil((int)$param);
$admin = $eu['papel'] === 'admin';
if (!$p || $p['papel'] !== 'usuario' || ($p['status'] !== 'ativo' && !$admin)) nao_encontrado();
perfil_registrar_visita($eu, $p);
$meu = (int)$eu['id'] === (int)$p['id'];

render('perfil', [
    'u' => $eu,
    'recomendacoes' => recomendacoes_ativas() ? recomendacoes_publicadas((int)$p['id']) : [],
    'minhaRecomendacao' => recomendacoes_ativas() && !$meu ? recomendacao_da_pessoa((int)$p['id'], (int)$eu['id']) : null,
    'podeRecomendar' => recomendacao_pode_escrever($eu, $p),
    'visitas' => $meu ? perfil_visitas_30d((int)$p['id']) : 0,
    'titulo' => nome_exibicao($p),
    'voltar' => (isset($_SERVER['HTTP_REFERER']) && str_contains($_SERVER['HTTP_REFERER'], '/buscar')) ? $_SERVER['HTTP_REFERER'] : url('/'),
    'aba' => 'buscar',
    'p' => $p,
    'meu' => $meu,
    'admin' => $admin,
    'vagas' => all(VAGA_SELECT . ' WHERE v.usuario_id = ? AND ' . VAGA_VISIVEL . ' ORDER BY v.publicada_em DESC', [$p['id']]),
]);
