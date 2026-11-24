<?php
// Arquivo de calendário (.ics) de um mutirão com data marcada.
if (!voluntariado_ativo()) nao_encontrado();
$u = comunidade_acesso();
$c = chamada_carregar((int)$param);
if (!$c || !$c['quando_em'] || !chamada_pode_ver($u, $c) || $c['status'] !== 'aberta') nao_encontrado();

ics_enviar('voluntariado-' . (int)$c['id'], ics_montar([
    'uid' => 'chamada-' . (int)$c['id'],
    'inicio' => $c['quando_em'],
    'fim' => null,
    'titulo' => $c['titulo'],
    'descricao' => $c['descricao'],
    'local' => $c['modalidade'] === 'online' ? 'Online' : trim(implode(', ', array_filter([$c['local_publico'] ?? '', chamada_local($c)]))),
    'url' => url_absoluta('voluntariado/' . $c['id']),
]));
