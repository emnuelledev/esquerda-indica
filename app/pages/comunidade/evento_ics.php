<?php
// Arquivo de calendário (.ics) de um evento publicado, para pôr na agenda do celular.
$u = comunidade_acesso();
$item = comunidade_item('evento', (int)$param);
if (!$item || $item['status'] !== 'publicado' || !comunidade_pode_ver($u, 'evento', $item)) nao_encontrado();
$x = one(comunidade_select('evento') . ' WHERE x.id = ?', [(int)$param]);

$local = $x['modalidade'] === 'online' ? 'Online' : trim(implode(', ', array_filter([$x['local_publico'] ?? '', comunidade_local($x)])));
ics_enviar('evento-' . (int)$x['id'], ics_montar([
    'uid' => 'evento-' . (int)$x['id'],
    'inicio' => $x['inicio_em'],
    'fim' => $x['fim_em'],
    'titulo' => $x['nome'],
    'descricao' => $x['descricao'],
    'local' => $local,
    'url' => url_absoluta(comunidade_tipo('evento')['rota'] . '/' . $x['id']),
]));
