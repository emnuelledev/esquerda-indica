<?php
/**
 * Abrir ou editar uma chamada. Nova: /conta/voluntariado/nova?iniciativa=ID ou ?organizacao=ID.
 * Edição: /conta/voluntariado/{id}. Sempre (re)envia para a análise da equipe.
 */
if (!voluntariado_ativo()) nao_encontrado();
$eu = exigir_login();
$c = $param ? chamada_carregar((int)$param) : null;
if ($param && (!$c || !chamada_pode_gerir($eu, $c))) nao_encontrado();

if ($c) {
    [$tipoDono, $idDono] = chamada_dono($c);
} else {
    $tipoDono = (int)input('iniciativa') ? 'iniciativa' : 'organizacao';
    $idDono = (int)input($tipoDono);
}
$dono = $idDono ? comunidade_item($tipoDono, $idDono) : null;
if (!$dono || $dono['status'] !== 'publicado' || !comunidade_pode_editar($eu, $tipoDono, $dono)) {
    flash('erro', 'Para pedir voluntários, abra a página de uma iniciativa ou organização publicada que você mantém.');
    redirect('conta/voluntariado');
}
$acao = $c ? url('conta/voluntariado/' . $c['id']) : url('conta/voluntariado/nova', [$tipoDono => $idDono]);

if (is_post()) {
    [$d, $erros] = chamada_validar($_POST);
    if (!$erros) {
        try {
            $id = chamada_salvar($eu, $c, [$tipoDono, $idDono], $d);
            flash('sucesso', 'Chamada enviada. Ela abre para inscrições depois da análise da equipe.');
            redirect('voluntariado/' . $id);
        } catch (DomainException $e) {
            $erros['geral'] = $e->getMessage();
        }
    }
    guardar_form(array_intersect_key($_POST, array_flip(['tipo', 'titulo', 'descricao', 'modalidade', 'estado_id', 'cidade_id', 'local_publico', 'data', 'hora', 'inscricoes_ate', 'vagas'])), $erros);
    if (isset($erros['geral'])) flash('erro', $erros['geral']);
    header('Location: ' . $acao, true, 303);
    exit;
}

render('voluntariado/form', [
    'titulo' => $c ? 'Editar chamada' : 'Pedir voluntários',
    'voltar' => $c ? url('voluntariado/' . $c['id']) : comunidade_url($tipoDono, $idDono),
    'aba' => 'comunidade',
    'eu' => $eu,
    'c' => $c,
    'donoNome' => $dono['nome'],
    'acao' => $acao,
]);
