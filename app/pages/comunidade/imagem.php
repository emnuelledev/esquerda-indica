<?php
/**
 * Imagem de uma revisão ainda não aprovada. Fica fora da pasta pública e só é entregue
 * para quem pode editar o item ou moderar. As imagens aprovadas são servidas em /uploads/comunidade/.
 */
$u = usuario_atual();
$rev = comunidade_revisao((int)$param);
if (!$u || !$rev) nao_encontrado();
$tipo = $rev['tipo'];
$item = comunidade_item($tipo, (int)$rev[comunidade_tipo($tipo)['coluna']]);
if (!$item || (!pode_moderar($u) && !comunidade_pode_editar($u, $tipo, $item))) nao_encontrado();

$nome = (string)($rev['dados']['imagem'] ?? '');
if (!preg_match('/^[a-f0-9]{24}\.(webp|jpg)$/', $nome, $m)) nao_encontrado();
$arq = COMUNIDADE_IMG_PENDENTE . '/' . $nome;
if (!is_file($arq)) $arq = COMUNIDADE_IMG_PUBLICA . '/' . $nome;
if (!is_file($arq)) nao_encontrado();

header('Content-Type: ' . ($m[1] === 'webp' ? 'image/webp' : 'image/jpeg'));
header('Content-Length: ' . filesize($arq));
header('Cache-Control: private, no-store');
readfile($arq);
exit;
