<?php
// Controlador frontal: todas as rotas passam por aqui.

if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    // Só no servidor de desenvolvimento: confere se é um arquivo estático dentro de public/
    if ($f !== __DIR__ . '/' && is_file($f)) return false; // nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = config('base_path') ?: '';
if ($base && str_starts_with($caminho, $base)) $caminho = substr($caminho, strlen($base));
$caminho = '/' . trim($caminho, '/');

$rotas = [
    '/'                          => 'inicio',
    '/entrar'                    => 'entrar',
    '/cadastro'                  => 'cadastro',
    '/cadastro/enviado'          => 'cadastro_enviado',
    '/confirmar-email'           => 'confirmar_email',
    '/confirmar-email/reenviar'  => 'confirmar_reenviar',
    '/conta/sessoes'             => 'conta_sessoes',
    '/avisos'                    => 'avisos',
    '/avisos/preferencias'       => 'avisos_preferencias',
    '/salvos'                    => 'salvos',
    '/conta/salvos'              => 'conta_salvos',
    '#^/p/(\d+)/recomendar$#'    => 'recomendar',
    '/recomendacoes/denunciar'   => 'recomendacao_denunciar',
    '/voluntariado'              => 'voluntariado/lista',
    '#^/voluntariado/(\d+)$#'    => 'voluntariado/item',
    '#^/voluntariado/(\d+)/agenda\.ics$#' => 'voluntariado/ics',
    '/conta/voluntariado'        => 'voluntariado/minhas',
    '/conta/voluntariado/nova'   => 'voluntariado/form',
    '#^/conta/voluntariado/(\d+)$#' => 'voluntariado/form',
    '/comunidade/agenda'         => 'comunidade/agenda',
    '#^/comunidade/eventos/(\d+)/agenda\.ics$#' => 'comunidade/evento_ics',
    '/sair'                      => 'sair',
    '/esqueci-senha'             => 'esqueci_senha',
    '/redefinir-senha'           => 'redefinir_senha',
    '/buscar'                    => 'buscar',
    '/api/cidades'               => 'api_cidades',
    '#^/p/(\d+)$#'               => 'perfil',
    '#^/p/(\d+)/contato\.vcf$#'  => 'vcard',
    '/conta'                     => 'conta',
    '/conta/editar'              => 'conta_editar',
    '/conta/senha'               => 'conta_senha',
    '/conta/solicitar'           => 'conta_solicitar',
    '/conta/excluir'             => 'conta_excluir',
    '/conta/empresa'             => 'conta_empresa',
    '/conta/vagas'               => 'conta_vagas',
    '/conta/vagas/nova'          => 'conta_vaga_form',
    '#^/conta/vagas/(\d+)$#'     => 'conta_vaga_form',
    '/vagas'                     => 'vagas',
    '#^/vagas/(\d+)$#'           => 'vaga',
    '/comunidade'                         => 'comunidade/inicio',
    '/comunidade/iniciativas'             => 'comunidade/lista_iniciativas',
    '#^/comunidade/iniciativas/(\d+)$#'   => 'comunidade/item_iniciativa',
    '/comunidade/organizacoes'            => 'comunidade/lista_organizacoes',
    '#^/comunidade/organizacoes/(\d+)$#'  => 'comunidade/item_organizacao',
    '/comunidade/eventos'                 => 'comunidade/lista_eventos',
    '#^/comunidade/eventos/(\d+)$#'       => 'comunidade/item_evento',
    '#^/comunidade/imagem/(\d+)$#'        => 'comunidade/imagem',
    '/conta/publicacoes'                  => 'comunidade/minhas',
    '/conta/publicacoes/nova'             => 'comunidade/nova',
    '/conta/iniciativas/nova'             => 'comunidade/form_iniciativa',
    '#^/conta/iniciativas/(\d+)$#'        => 'comunidade/form_iniciativa',
    '/conta/organizacoes/nova'            => 'comunidade/form_organizacao',
    '#^/conta/organizacoes/(\d+)$#'       => 'comunidade/form_organizacao',
    '/conta/eventos/nova'                 => 'comunidade/form_evento',
    '#^/conta/eventos/(\d+)$#'            => 'comunidade/form_evento',
    '/privacidade'               => 'privacidade',
    '/offline'                   => 'offline',
    '/politica'                  => 'politica/inicio',
    '/politica/noticias'         => 'politica/noticias',
    '/politica/projetos'         => 'politica/projetos',
    '/politica/projeto'          => 'politica/projeto',
    '/politica/votacoes'         => 'politica/votacoes',
    '/politica/votacao'          => 'politica/votacao',
    '/midia'                     => 'midia/inicio',
    '/midia/noticia'             => 'midia/noticia',
    '/midia/fontes'              => 'midia/fontes',
    '/midia/fonte'               => 'midia/fonte',
    '/midia/categorias'          => 'midia/categorias',
    '/midia/historico'           => 'midia/historico',
    '/admin'                     => 'admin/painel',
    '/admin/usuarios'            => 'admin/usuarios',
    '#^/admin/usuarios/(\d+)$#'  => 'admin/usuario',
    '/admin/solicitacoes'        => 'admin/solicitacoes',
    '/admin/historico'           => 'admin/historico',
    '#^/admin/historico/(\d+)$#' => 'admin/historico_item',
    '/admin/servicos'            => 'admin/servicos',
    '/admin/vagas'               => 'admin/vagas',
    '/admin/comunidade'                     => 'admin/comunidade',
    '#^/admin/comunidade/revisoes/(\d+)$#'  => 'admin/comunidade_revisao',
    '/admin/comunidade/item'                => 'admin/comunidade_item',
    '/admin/recomendacoes'       => 'admin/recomendacoes',
    '/admin/voluntariado'        => 'admin/voluntariado',
    '/admin/numeros'             => 'admin/numeros',
    '/admin/planos'              => 'admin/planos',
    '/admin/configuracoes'       => 'admin/configuracoes',
];

$pagina = null;
$param = null;
foreach ($rotas as $padrao => $arquivo) {
    if ($padrao[0] === '#') {
        if (preg_match($padrao, $caminho, $m)) { $pagina = $arquivo; $param = (int)$m[1]; break; }
    } elseif ($padrao === $caminho) {
        $pagina = $arquivo;
        break;
    }
}

try {
    if (is_post()) csrf_verificar();
    carregar_form_sessao();
    if (!$pagina) nao_encontrado();
    require APP_DIR . '/pages/' . $pagina . '.php';
} catch (Throwable $e) {
    error_log('[pp] ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    if (config('debug')) {
        echo '<pre>' . e((string)$e) . '</pre>';
        exit;
    }
    render('erro', ['titulo' => 'Algo deu errado', 'texto' => 'Não conseguimos concluir essa ação. Tente de novo em alguns instantes.']);
}
