<?php
/**
 * Central Política pela linha de comando (agendado pelo publicar.sh).
 *   php bin/central.php coletar [--fonte=ID] [--forcar]   coleta as fontes no prazo e faz a triagem do que chegou
 *   php bin/central.php triar                             faz a triagem do que está coletado ou em triagem
 *   php bin/central.php sincronizar-votacoes [--dias=30]  atualiza as votações da Câmara e do Senado
 *   php bin/central.php demo                              cria notícias FICTÍCIAS para testar o painel (só com debug ligado)
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';

$cmd = $argv[1] ?? '';
$op = [];
foreach (array_slice($argv, 2) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) $op[$m[1]] = $m[2] ?? true;
}
$agora = fn() => date('Y-m-d H:i:s');

if (!central_ativa() && $cmd !== 'demo') {
    echo $agora() . " Central Política desligada nas configurações.\n";
    exit(0);
}

switch ($cmd) {
    case 'coletar':
        foreach (central_coletar(isset($op['fonte']) ? (int)$op['fonte'] : null, isset($op['forcar'])) as $nome => $r) {
            echo $agora() . " $nome: " . ($r['ok'] ? $r['novas'] . ' nova(s) de ' . $r['itens'] . ' no feed' : 'ERRO ' . $r['erro']) . "\n";
        }
        $t = central_triar_pendentes();
        echo $agora() . " triagem: {$t['triadas']} notícia(s), {$t['erros']} erro(s)\n";
        break;

    case 'triar':
        $t = central_triar_pendentes(500);
        echo $agora() . " triagem: {$t['triadas']} notícia(s), {$t['erros']} erro(s)\n";
        break;

    case 'sincronizar-votacoes':
        $dias = max(1, min(90, (int)($op['dias'] ?? 30)));
        foreach (central_sincronizar_votacoes($dias) as $casa => $r) {
            echo $agora() . ' ' . central_casa_nome($casa) . ': ' . ($r['ok'] ? $r['itens'] . ' votação(ões)' : 'ERRO ' . $r['erro']) . "\n";
        }
        break;

    case 'demo':
        if (!config('debug')) exit("Ative 'debug' => true no app/config.php para criar dados de demonstração.\n");
        echo central_criar_demo() . " notícia(s) fictícia(s) criadas na fila de revisão.\n";
        break;

    default:
        echo "Uso: php bin/central.php coletar|triar|sincronizar-votacoes|demo\n";
        exit(1);
}
