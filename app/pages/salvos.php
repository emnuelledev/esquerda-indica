<?php
// Salvar ou tirar dos salvos. Volta para a página do item (endereço montado aqui, nunca vindo do pedido).
$eu = exigir_login();
if (!is_post()) redirect('conta/salvos');

$tipo = (string)input('tipo');
$id = (int)input('id');
if (!isset(FAVORITOS_TIPOS[$tipo]) || $id < 1) nao_encontrado();

$destino = favorito_alvo($eu, $tipo, $id);
if ($destino === null && !favorito_salvo($eu, $tipo, $id)) nao_encontrado();

try {
    $salvo = favorito_alternar($eu, $tipo, $id);
    flash('sucesso', $salvo ? 'Salvo. Veja seus itens em Minha conta, Salvos.' : 'Tirado dos salvos.');
} catch (DomainException $e) {
    flash('erro', $e->getMessage());
}

// Item que saiu do ar só pode ser tirado dos salvos: volta para a lista
if ($destino === null || input('voltar') === 'lista') redirect('conta/salvos');
header('Location: ' . $destino, true, 303);
exit;
