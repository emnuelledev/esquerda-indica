<?php
/**
 * Limpeza diária de dados (retenção). Agendada pelo publicar.sh para rodar todo dia de madrugada.
 *   php bin/limpeza.php
 * O que é apagado ou anonimizado está descrito em app/lib/retencao.php.
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';

$r = limpeza_retencao();
echo date('Y-m-d H:i:s') . ' limpeza: '
    . $r['contas_anonimizadas'] . ' conta(s) excluída(s) anonimizada(s), '
    . $r['fotos_apagadas'] . ' foto(s) apagada(s), '
    . $r['pendentes_removidos'] . ' cadastro(s) não confirmado(s) removido(s), '
    . $r['registros_vencidos'] . ' registro(s) vencido(s), '
    . $r['imagens_comunidade'] . ' imagem(ns) da Comunidade, '
    . $r['central'] . ' registro(s) da Central Política, '
    . $r['avisos'] . ' aviso(s) antigo(s), '
    . $r['engajamento'] . " registro(s) de visitas, inscrições e salvos.\n";
