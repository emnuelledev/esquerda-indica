<?php
/**
 * Números da rede, para a administração. Tudo vem do próprio banco: nada é enviado para fora.
 * Visitas aos perfis são contadas por dia, sem guardar quem visitou.
 */
exigir_admin();

/** Consulta que pode falhar antes da migração 0006: devolve o padrão. */
function numeros_seguro(callable $f, $padrao)
{
    try {
        return $f();
    } catch (Throwable $e) {
        return $padrao;
    }
}

// Cadastros por semana: 12 semanas, começando na segunda-feira
$semanas = [];
$seg = strtotime('monday this week');
for ($i = 11; $i >= 0; $i--) $semanas[date('Y-m-d', strtotime("-$i week", $seg))] = 0;
$primeira = array_key_first($semanas);
foreach (all("SELECT DATE(criado_em) AS dia, COUNT(*) AS n FROM usuarios WHERE papel = 'usuario' AND criado_em >= ? GROUP BY DATE(criado_em)", [$primeira]) as $r) {
    $s = date('Y-m-d', strtotime('monday this week', strtotime($r['dia'])));
    if (isset($semanas[$s])) $semanas[$s] += (int)$r['n'];
}

/** Média e quantidade de decisões em 90 dias, em horas. */
$tempo = fn(string $sql) => numeros_seguro(function () use ($sql) {
    $r = one($sql);
    return ['n' => (int)($r['n'] ?? 0), 'horas' => $r['n'] ? round((float)$r['media'] / 3600, 1) : null];
}, ['n' => 0, 'horas' => null]);

$moderacao = [
    'Comunidade' => $tempo("SELECT COUNT(*) n, AVG(TIMESTAMPDIFF(SECOND, enviado_em, decidido_em)) media FROM comunidade_revisoes
        WHERE status IN ('aprovada','rejeitada') AND enviado_em IS NOT NULL AND decidido_em > NOW() - INTERVAL 90 DAY"),
    'Pedidos de alteração' => $tempo("SELECT COUNT(*) n, AVG(TIMESTAMPDIFF(SECOND, criado_em, resolvido_em)) media FROM solicitacoes
        WHERE status <> 'pendente' AND resolvido_em > NOW() - INTERVAL 90 DAY"),
    'Recomendações' => $tempo("SELECT COUNT(*) n, AVG(TIMESTAMPDIFF(SECOND, COALESCE(atualizado_em, criado_em), decidido_em)) media FROM recomendacoes
        WHERE status IN ('publicada','rejeitada') AND denunciada_em IS NULL AND decidido_em > NOW() - INTERVAL 90 DAY"),
    'Voluntariado' => $tempo("SELECT COUNT(*) n, AVG(TIMESTAMPDIFF(SECOND, enviado_em, decidido_em)) media FROM chamadas
        WHERE status IN ('aberta','rejeitada','encerrada') AND decidido_em > NOW() - INTERVAL 90 DAY"),
];

$maisVistos = numeros_seguro(fn() => all("SELECT u.id, u.responsavel, u.empresa, SUM(v.total) AS n FROM perfil_visitas v
    JOIN usuarios u ON u.id = v.perfil_id WHERE v.dia > CURDATE() - INTERVAL 30 DAY AND u.status = 'ativo'
    GROUP BY u.id, u.responsavel, u.empresa ORDER BY n DESC, u.id LIMIT 10"), []);

$fontes = central_ativa() ? numeros_seguro(fn() => all("SELECT fo.nome, COUNT(*) AS n FROM cp_noticias n JOIN cp_fontes fo ON fo.id = n.fonte_id
    WHERE n.status = 'publicada' AND n.publicado_em > NOW() - INTERVAL 30 DAY GROUP BY fo.id, fo.nome ORDER BY n DESC LIMIT 10"), []) : [];

$tiles = [
    ['Membros ativos', (int)val("SELECT COUNT(*) FROM usuarios WHERE papel = 'usuario' AND status = 'ativo'"), url('admin/usuarios', ['status' => 'ativo'])],
    ['Novos em 30 dias', (int)val("SELECT COUNT(*) FROM usuarios WHERE papel = 'usuario' AND criado_em > NOW() - INTERVAL 30 DAY"), url('admin/usuarios', ['ordem' => 'recentes'])],
    ['Visitas a perfis em 30 dias', (int)numeros_seguro(fn() => val('SELECT COALESCE(SUM(total), 0) FROM perfil_visitas WHERE dia > CURDATE() - INTERVAL 30 DAY'), 0), null],
    ['Recomendações publicadas', (int)numeros_seguro(fn() => val("SELECT COUNT(*) FROM recomendacoes WHERE status = 'publicada'"), 0), url('admin/recomendacoes')],
    ['Chamadas abertas', (int)numeros_seguro(fn() => val('SELECT COUNT(*) FROM (' . CHAMADA_SELECT . ' WHERE ' . CHAMADA_VISIVEL . ') t'), 0), url('admin/voluntariado', ['ver' => 'abertas'])],
    ['Inscrições em 30 dias', (int)numeros_seguro(fn() => val('SELECT COUNT(*) FROM chamada_inscricoes WHERE criado_em > NOW() - INTERVAL 30 DAY'), 0), null],
    ['Itens salvos', (int)numeros_seguro(fn() => val('SELECT COUNT(*) FROM favoritos'), 0), null],
];

render('admin/numeros', [
    'titulo' => 'Números da rede',
    'voltar' => url('admin'),
    'aba' => 'admin',
    'tiles' => $tiles,
    'semanas' => $semanas,
    'moderacao' => $moderacao,
    'maisVistos' => $maisVistos,
    'fontes' => $fontes,
]);
