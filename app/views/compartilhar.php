<?php
/**
 * Enviar pelo WhatsApp e, ao lado, o compartilhar do aparelho (ou copiar o link).
 * @var string $texto @var string $endereco (absoluto) @var string $titulo @var string $classe (opcional)
 * @var bool $mais (opcional) false esconde o botão do compartilhar do aparelho, quando a tela já tem um
 */
$classe = $classe ?? 'botao botao-secundario';
?>
<a class="<?= e($classe) ?> botao-whatsapp" href="<?= e(link_whatsapp_compartilhar($texto, $endereco)) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?>Enviar no WhatsApp</a>
<?php if ($mais ?? true): ?><button type="button" class="<?= e($classe) ?> botao-so-icone" aria-label="Mais formas de compartilhar" data-compartilhar="<?= e($endereco) ?>" data-titulo="<?= e($titulo) ?>" data-texto="<?= e($texto) ?>"><?= icon('compartilhar') ?></button><?php endif; ?>
