<?php
// Minhas inscrições e as chamadas que eu abri ou mantenho.
if (!voluntariado_ativo()) nao_encontrado();
$eu = exigir_login();

// Iniciativas e organizações publicadas que a pessoa mantém: atalho para abrir uma chamada
$uid = (int)$eu['id'];
$reps = "(SELECT organizacao_id FROM organizacao_membros WHERE usuario_id = $uid AND status = 'ativo')";
$donos = array_merge(
    array_map(fn($r) => $r + ['tipo' => 'iniciativa'], all("SELECT id, nome FROM iniciativas WHERE status = 'publicado' AND (cadastrado_por = ? OR organizacao_id IN $reps) ORDER BY nome LIMIT 50", [$uid])),
    array_map(fn($r) => $r + ['tipo' => 'organizacao'], all("SELECT id, nome FROM organizacoes WHERE status = 'publicado' AND (cadastrado_por = ? OR id IN $reps) ORDER BY nome LIMIT 50", [$uid]))
);

render('voluntariado/minhas', [
    'titulo' => 'Voluntariado',
    'voltar' => url($eu['papel'] === 'admin' ? 'admin' : 'conta'),
    'aba' => $eu['papel'] === 'admin' ? 'admin' : 'conta',
    'inscricoes' => inscricoes_da_pessoa($eu),
    'chamadas' => chamadas_da_pessoa($eu),
    'donos' => $donos,
]);
