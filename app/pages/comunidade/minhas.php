<?php
/**
 * Minhas publicações: o que a pessoa cadastrou ou representa, com a situação de cada item,
 * o motivo de rejeição e as ações de enviar rascunho e arquivar.
 */
$eu = exigir_login();
$tipos = ['iniciativa', 'organizacao', 'evento'];
$ver = in_array(input('ver'), $tipos, true) ? (string)input('ver') : 'iniciativa';

if (is_post()) {
    $tipo = in_array(input('tipo'), $tipos, true) ? (string)input('tipo') : '';
    $id = (int)input('id');
    $item = $tipo ? comunidade_item($tipo, $id) : null;
    if (!$item || !comunidade_pode_editar($eu, $tipo, $item)) nao_encontrado();
    try {
        switch ((string)input('acao')) {
            case 'enviar':
                $aberta = comunidade_revisao_aberta($tipo, $id);
                if (!$aberta || $aberta['status'] !== 'rascunho') throw new ComunidadeErro('Não há rascunho para enviar.');
                comunidade_salvar($eu, $tipo, $id, $aberta['dados'], true);
                flash('sucesso', 'Sua publicação foi enviada com sucesso! Nossa equipe realizará uma análise antes de disponibilizá-la na plataforma. Você poderá acompanhar o andamento em suas publicações.');
                break;
            case 'arquivar':
                comunidade_arquivar($eu, $tipo, $id);
                flash('sucesso', 'Publicação arquivada. Ela saiu do ar, mas continua aqui.');
                break;
            default:
                throw new ComunidadeErro('Ação desconhecida.');
        }
    } catch (ComunidadeErro $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect('conta/publicacoes', ['ver' => $tipo]);
}

$contagem = [];
foreach ($tipos as $tp) $contagem[$tp] = count(comunidade_minhas($eu, $tp));

render('comunidade/minhas', [
    'titulo' => 'Minhas publicações',
    'voltar' => url('conta'),
    'aba' => 'conta',
    'eu' => $eu,
    'ver' => $ver,
    'tipos' => $tipos,
    'contagem' => $contagem,
    'itens' => comunidade_minhas($eu, $ver),
    'podeCriar' => comunidade_pode_criar($eu),
]);
