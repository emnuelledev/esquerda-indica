<?php
/**
 * Roteador do servidor embutido do PHP usado pelos testes de HTTP (bin/testes.php).
 * É o mesmo app de public/index.php, mas ligado ao banco de 'db_teste'.
 * Só funciona com o servidor embutido e com um banco cujo nome termine em _teste.
 */
if (PHP_SAPI !== 'cli-server') exit;

$arquivo = dirname(__DIR__) . '/public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($arquivo) && !str_ends_with($arquivo, '.php')) return false;

require_once dirname(__DIR__) . '/app/bootstrap.php';
$teste = config('db_teste');
if (!is_array($teste) || !preg_match('/_teste$/', (string)($teste['name'] ?? ''))) {
    http_response_code(500);
    exit('db_teste ausente');
}
$GLOBALS['CONFIG']['db'] = $teste;

// Central Política: nos testes, nenhuma consulta sai para a internet. As respostas falsas vêm de um arquivo
// escrito pelo próprio teste (central_fake() em tests/central_test.php); sem arquivo, toda consulta falha.
$GLOBALS['CENTRAL_DNS'] = fn(string $host) => ['93.184.216.34'];
$GLOBALS['CENTRAL_HTTP'] = function (string $url): array {
    $mapa = json_decode((string)@file_get_contents(sys_get_temp_dir() . '/ei_central_fake.json'), true) ?: [];
    foreach ($mapa as $prefixo => $resposta) if (str_starts_with($url, $prefixo)) return $resposta;
    return ['status' => 503, 'corpo' => ''];
};
require dirname(__DIR__) . '/public/index.php';
