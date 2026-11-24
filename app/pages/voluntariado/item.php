<?php
/**
 * Página de uma chamada: detalhes, inscrição e, para quem organiza, a lista de inscrições.
 * POST: acao = inscrever | cancelar | encerrar.
 */
if (!voluntariado_ativo() && !pode_moderar(usuario_atual())) nao_encontrado();
$u = comunidade_acesso();
$id = (int)$param;
$c = chamada_carregar($id);
if (!$c || !chamada_pode_ver($u, $c)) nao_encontrado();

if (is_post()) {
    $u = exigir_login();
    try {
        switch (input('acao')) {
            case 'inscrever':
                chamada_inscrever($u, $id, (string)input('mensagem'));
                flash('sucesso', 'Inscrição feita. Quem organiza vai entrar em contato. Você recebe um lembrete no sino um dia antes, se houver data.');
                break;
            case 'cancelar':
                chamada_cancelar_inscricao($u, $id);
                flash('sucesso', 'Inscrição cancelada.');
                break;
            case 'encerrar':
                chamada_encerrar($u, $id);
                flash('sucesso', 'Chamada encerrada. As pessoas inscritas foram avisadas.');
                break;
            default:
                nao_encontrado();
        }
    } catch (DomainException $e) {
        flash('erro', $e->getMessage());
    }
    redirect('voluntariado/' . $id);
}

$gerir = chamada_pode_gerir($u, $c);
[$tipoDono, $idDono] = chamada_dono($c);
$dono = $idDono ? one(comunidade_select($tipoDono, 'x') . ' WHERE x.id = ? AND ' . comunidade_sql_visivel('x'), [$idDono]) : null;

render('voluntariado/item', [
    'titulo' => $c['titulo'],
    'voltar' => url('voluntariado'),
    'aba' => 'comunidade',
    'u' => $u,
    'c' => $c,
    'visivel' => chamada_visivel($c),
    'gerir' => $gerir,
    'moderacao' => pode_moderar($u),
    'inscrito' => chamada_inscrito($u, $id),
    'inscricoes' => $gerir || pode_moderar($u) ? chamada_inscricoes($id) : [],
    'tipoDono' => $tipoDono,
    'dono' => $dono,
]);
