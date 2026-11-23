<?php
/**
 * Sair dos outros aparelhos: encerra todas as sessões da conta, menos a atual.
 */
$eu = exigir_login();
if (!is_post()) redirect($eu['papel'] === 'admin' ? 'admin' : 'conta');

encerrar_sessoes((int)$eu['id']);
historico((int)$eu['id'], label_usuario($eu), 'sessoes', 'Saiu da conta nos outros aparelhos');
flash('sucesso', 'Pronto. Sua conta foi desconectada dos outros aparelhos.');
redirect($eu['papel'] === 'admin' ? 'admin' : 'conta');
