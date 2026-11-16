<?php
/**
 * Regras da Comunidade: publicação, moderação, permissões, vínculos, arquivamento e eventos.
 * Roda com: php bin/testes.php comunidade
 */

/* ========== Publicação ========== */

teste('quem não está logado não pode publicar', function () {
    igual(false, comunidade_pode_criar(null));
    $bloqueado = criar_usuario('usuario', 'bloqueado');
    igual(false, comunidade_pode_criar($bloqueado), 'conta bloqueada');
    igual(true, comunidade_pode_criar(criar_usuario()));
});

teste('com a Comunidade desligada ninguém publica', function () {
    cfg_salvar(['comunidade_ativa' => '0']);
    igual(false, comunidade_pode_criar(criar_usuario()));
});

teste('envio fica pendente e não aparece para o público', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    igual('pendente', $r['status']);
    igual('pendente', $r['revisao_status']);
    igual([], ids_publicos('iniciativa'));

    $item = comunidade_item('iniciativa', $r['id']);
    igual(false, comunidade_pode_ver(null, 'iniciativa', $item), 'visitante');
    igual(false, comunidade_pode_ver(criar_usuario(), 'iniciativa', $item), 'outro membro');
    igual(true, comunidade_pode_ver($autor, 'iniciativa', $item), 'autor');
    igual(true, comunidade_pode_ver(criar_usuario('admin'), 'iniciativa', $item), 'moderação');
});

teste('rascunho não entra na fila de análise', function () {
    $r = comunidade_salvar(criar_usuario(), 'evento', null, dados_evento(), false);
    igual('rascunho', $r['status']);
    igual(0, (int)val("SELECT COUNT(*) FROM comunidade_revisoes WHERE status = 'pendente'"));
});

teste('aprovação publica e o conteúdo aparece nas listagens', function () {
    $r = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar(criar_usuario('admin'), $r['revisao_id']);
    igual([$r['id']], ids_publicos('iniciativa'));
    $item = comunidade_item('iniciativa', $r['id']);
    igual('publicado', $item['status']);
    confere(!empty($item['publicado_em']), 'publicado_em preenchido');
    igual(true, comunidade_pode_ver(null, 'iniciativa', $item), 'visitante com Comunidade pública');

    cfg_salvar(['comunidade_publica' => '0']);
    igual(false, comunidade_pode_ver(null, 'iniciativa', $item), 'visitante com Comunidade só para membros');
    igual(true, comunidade_pode_ver(criar_usuario(), 'iniciativa', $item), 'membro logado');
});

teste('rejeição exige justificativa e o conteúdo continua privado', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    lanca(ComunidadeErro::class, fn() => comunidade_rejeitar($mod, $r['revisao_id'], 'curto'), 'justificativa curta');
    comunidade_rejeitar($mod, $r['revisao_id'], 'Faltam informações de contato da organização.');

    $item = comunidade_item('organizacao', $r['id']);
    igual('rejeitado', $item['status']);
    igual([], ids_publicos('organizacao'));
    igual(false, comunidade_pode_ver(null, 'organizacao', $item));
    $hist = comunidade_revisoes('organizacao', $r['id']);
    igual('rejeitada', $hist[0]['status']);
    igual('Faltam informações de contato da organização.', $hist[0]['justificativa'], 'autor consulta o motivo');
});

teste('reenvio depois de rejeição exige nova análise', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_rejeitar($mod, $r['revisao_id'], 'Descreva melhor como participar.');

    $r2 = comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(['descricao' => 'Descrição corrigida com o passo a passo.']), true);
    igual('pendente', $r2['status']);
    confere($r2['revisao_id'] !== $r['revisao_id'], 'nova revisão');
    igual([], ids_publicos('iniciativa'), 'continua fora do ar até aprovar');
    igual(2, count(comunidade_revisoes('iniciativa', $r['id'])), 'histórico preservado');
});

/* ========== Edição de conteúdo publicado ========== */

teste('edição de conteúdo publicado não substitui a versão pública', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['nome' => 'Nome aprovado']), true);
    comunidade_aprovar($mod, $r['revisao_id']);

    $r2 = comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(['nome' => 'Nome novo sem revisão']), true);
    igual('publicado', $r2['status'], 'continua no ar');
    igual('Nome aprovado', comunidade_item('iniciativa', $r['id'])['nome'], 'versão pública intacta');
    igual([$r['id']], ids_publicos('iniciativa'));

    comunidade_aprovar($mod, $r2['revisao_id']);
    igual('Nome novo sem revisão', comunidade_item('iniciativa', $r['id'])['nome'], 'muda só depois da aprovação');
});

teste('edição rejeitada mantém a versão aprovada no ar', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'evento', null, dados_evento(['nome' => 'Evento aprovado']), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    $r2 = comunidade_salvar($autor, 'evento', $r['id'], dados_evento(['nome' => 'Texto inadequado']), true);
    comunidade_rejeitar($mod, $r2['revisao_id'], 'O novo título não segue as regras da plataforma.');

    $item = comunidade_item('evento', $r['id']);
    igual('publicado', $item['status']);
    igual('Evento aprovado', $item['nome']);
});

teste('só existe uma revisão aberta por item', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), false);
    comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(['nome' => 'Outro nome']), false);
    comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(['nome' => 'Nome final']), true);
    igual(1, (int)val("SELECT COUNT(*) FROM comunidade_revisoes WHERE iniciativa_id = ? AND status IN ('rascunho','pendente')", [$r['id']]));
});

/* ========== Permissões ========== */

teste('membro não edita publicação de outra pessoa', function () {
    $r = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    $outro = criar_usuario();
    igual(false, comunidade_pode_editar($outro, 'iniciativa', comunidade_item('iniciativa', $r['id'])));
    lanca(ComunidadeErro::class, fn() => comunidade_salvar($outro, 'iniciativa', $r['id'], dados_iniciativa(['nome' => 'Invasão']), true));
    igual('Horta Comunitária', comunidade_item('iniciativa', $r['id'])['nome']);
});

teste('membro comum não aprova nem rejeita', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    lanca(ComunidadeErro::class, fn() => comunidade_aprovar($autor, $r['revisao_id']), 'autor aprovando');
    lanca(ComunidadeErro::class, fn() => comunidade_rejeitar(criar_usuario(), $r['revisao_id'], 'Motivo qualquer de teste.'));
    lanca(ComunidadeErro::class, fn() => comunidade_aprovar(criar_usuario('admin', 'bloqueado'), $r['revisao_id']), 'admin bloqueado');
    igual('pendente', comunidade_item('iniciativa', $r['id'])['status']);
});

teste('revisão já analisada não é analisada de novo', function () {
    $mod = criar_usuario('admin');
    $r = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    lanca(ComunidadeErro::class, fn() => comunidade_aprovar($mod, $r['revisao_id']));
    lanca(ComunidadeErro::class, fn() => comunidade_rejeitar($mod, $r['revisao_id'], 'Tentando rejeitar depois.'));
    igual('publicado', comunidade_item('iniciativa', $r['id'])['status']);
});

teste('transições de status seguem a tabela', function () {
    igual(true, comunidade_transicao_permitida('rascunho', 'pendente'));
    igual(true, comunidade_transicao_permitida('pendente', 'publicado'));
    igual(true, comunidade_transicao_permitida('rejeitado', 'pendente'));
    igual(false, comunidade_transicao_permitida('rascunho', 'publicado'), 'rascunho não publica direto');
    igual(false, comunidade_transicao_permitida('rejeitado', 'publicado'), 'rejeitado não publica direto');
    igual(false, comunidade_transicao_permitida('publicado', 'rascunho'));

    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    $item = comunidade_item('iniciativa', $r['id']);
    igual(false, comunidade_pode_transicionar($autor, 'iniciativa', $item, 'publicado'), 'autor não publica');
    igual(true, comunidade_pode_transicionar(criar_usuario('admin'), 'iniciativa', $item, 'publicado'));
});

/* ========== Organizações e vínculos ========== */

teste('cadastrar organização não comprova representação', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    $m = comunidade_membro($r['id'], (int)$autor['id']);
    igual('pendente', $m['status']);
    igual('responsavel', $m['papel']);
    igual(false, comunidade_eh_representante($r['id'], (int)$autor['id']));
    igual('nao_verificada', comunidade_item('organizacao', $r['id'])['verificacao']);

    comunidade_aprovar(criar_usuario('admin'), $r['revisao_id']);
    igual(false, comunidade_eh_representante($r['id'], (int)$autor['id']), 'aprovar o conteúdo não confirma o vínculo');
});

teste('moderação pode confirmar quem cadastrou como responsável', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar(criar_usuario('admin'), $r['revisao_id'], ['representacao' => true]);
    igual(true, comunidade_eh_representante($r['id'], (int)$autor['id']));
});

teste('ninguém declara vínculo com organização que não representa', function () {
    $mod = criar_usuario('admin');
    $org = comunidade_salvar(criar_usuario(), 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $estranho = criar_usuario();
    igual('nao', comunidade_vinculo_organizacao($estranho, $org['id']));
    lanca(ComunidadeErro::class, fn() => comunidade_salvar($estranho, 'iniciativa', null, dados_iniciativa(['organizacao_id' => $org['id']]), true));
    igual(0, (int)val('SELECT COUNT(*) FROM iniciativas'), 'nada foi gravado');
});

teste('vínculo pendente precisa ser confirmado ou removido na aprovação', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    igual('confirmar', comunidade_vinculo_organizacao($autor, $org['id']));

    $ini = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(['organizacao_id' => $org['id']]), true);
    lanca(ComunidadeErro::class, fn() => comunidade_aprovar($mod, $ini['revisao_id']), 'sem decidir o vínculo');
    igual('pendente', comunidade_item('iniciativa', $ini['id'])['status'], 'nada mudou');

    comunidade_aprovar($mod, $ini['revisao_id'], ['vinculo' => 'confirmar']);
    igual(true, comunidade_eh_representante($org['id'], (int)$autor['id']));
    igual($org['id'], (int)comunidade_item('iniciativa', $ini['id'])['organizacao_id']);
});

teste('moderação pode publicar sem o vínculo declarado', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $ev = comunidade_salvar($autor, 'evento', null, dados_evento(['organizacao_id' => $org['id']]), true);
    comunidade_aprovar($mod, $ev['revisao_id'], ['vinculo' => 'remover']);
    $item = comunidade_item('evento', $ev['id']);
    igual('publicado', $item['status']);
    igual(null, $item['organizacao_id']);
    igual(false, comunidade_eh_representante($org['id'], (int)$autor['id']));
});

teste('representante ativo edita o conteúdo da organização', function () {
    $mod = criar_usuario('admin');
    $org = comunidade_salvar(criar_usuario(), 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $rep = criar_usuario();
    q("INSERT INTO organizacao_membros (organizacao_id, usuario_id, papel, status) VALUES (?, ?, 'editor', 'ativo')", [$org['id'], $rep['id']]);

    igual(true, comunidade_pode_editar($rep, 'organizacao', comunidade_item('organizacao', $org['id'])));
    $ini = comunidade_salvar($rep, 'iniciativa', null, dados_iniciativa(['organizacao_id' => $org['id']]), true);
    comunidade_aprovar($mod, $ini['revisao_id']);
    igual($org['id'], (int)comunidade_item('iniciativa', $ini['id'])['organizacao_id'], 'vínculo válido sem confirmação extra');

    q("UPDATE organizacao_membros SET status = 'revogado' WHERE usuario_id = ?", [$rep['id']]);
    igual(false, comunidade_pode_editar($rep, 'organizacao', comunidade_item('organizacao', $org['id'])), 'vínculo revogado');
});

teste('evento só se liga a iniciativa que a pessoa administra', function () {
    $mod = criar_usuario('admin');
    $ini = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $ini['revisao_id']);
    lanca(ComunidadeErro::class, fn() => comunidade_salvar(criar_usuario(), 'evento', null, dados_evento(['iniciativa_id' => $ini['id']]), true));
});

/* ========== Arquivamento ========== */

teste('autor arquiva, conteúdo sai do ar e só a moderação restaura', function () {
    $autor = criar_usuario();
    $mod = criar_usuario('admin');
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $r['revisao_id']);

    comunidade_arquivar($autor, 'iniciativa', $r['id']);
    igual([], ids_publicos('iniciativa'));
    lanca(ComunidadeErro::class, fn() => comunidade_restaurar($autor, 'iniciativa', $r['id']), 'autor não restaura');

    comunidade_restaurar($mod, 'iniciativa', $r['id']);
    igual([$r['id']], ids_publicos('iniciativa'));
});

teste('moderação precisa informar o motivo ao arquivar', function () {
    $mod = criar_usuario('admin');
    $r = comunidade_salvar(criar_usuario(), 'evento', null, dados_evento(), true);
    comunidade_aprovar($mod, $r['revisao_id']);
    lanca(ComunidadeErro::class, fn() => comunidade_arquivar($mod, 'evento', $r['id']));
    comunidade_arquivar($mod, 'evento', $r['id'], 'Evento cancelado pela organização.');
    igual('Evento cancelado pela organização.', comunidade_item('evento', $r['id'])['arquivado_motivo']);
});

teste('conteúdo nunca aprovado não pode ser restaurado como publicado', function () {
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_arquivar($autor, 'iniciativa', $r['id']);
    lanca(ComunidadeErro::class, fn() => comunidade_restaurar(criar_usuario('admin'), 'iniciativa', $r['id']));
    igual('descartada', comunidade_revisoes('iniciativa', $r['id'])[0]['status'], 'envio em aberto descartado');
});

teste('nada é apagado: moderação gera revisões e histórico', function () {
    $mod = criar_usuario('admin');
    $autor = criar_usuario();
    $r = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_rejeitar($mod, $r['revisao_id'], 'Faltam detalhes sobre a atuação.');
    $r2 = comunidade_salvar($autor, 'iniciativa', $r['id'], dados_iniciativa(), true);
    comunidade_aprovar($mod, $r2['revisao_id']);
    comunidade_arquivar($mod, 'iniciativa', $r['id'], 'Iniciativa encerrada.');
    igual(1, (int)val('SELECT COUNT(*) FROM iniciativas'));
    igual(2, (int)val('SELECT COUNT(*) FROM comunidade_revisoes'));
    igual(3, (int)val("SELECT COUNT(*) FROM historico WHERE acao = 'comunidade_moderacao'"), 'rejeição, aprovação e arquivamento');
});

/* ========== Política configurável ========== */

teste('política padrão é aprovação prévia para os três tipos', function () {
    $u = criar_usuario();
    foreach (array_keys(COMUNIDADE_TIPOS) as $tipo) igual('previa', comunidade_politica($tipo, $u), $tipo);
});

teste('política automática publica sem fila, por tipo', function () {
    cfg_salvar(['comunidade_moderacao_evento' => 'automatica']);
    $u = criar_usuario();
    $ev = comunidade_salvar($u, 'evento', null, dados_evento(), true);
    igual('publicado', $ev['status']);
    $ini = comunidade_salvar($u, 'iniciativa', null, dados_iniciativa(), true);
    igual('pendente', $ini['status'], 'iniciativas continuam com aprovação prévia');
});

/* ========== Eventos ========== */

teste('eventos encerrados são identificados', function () {
    igual(true, evento_encerrado(['inicio_em' => '2020-01-01 10:00:00', 'fim_em' => null]));
    igual(false, evento_encerrado(['inicio_em' => date('Y-m-d H:i:s', strtotime('+1 day')), 'fim_em' => null]));
    igual(false, evento_encerrado(['inicio_em' => '2020-01-01 10:00:00', 'fim_em' => date('Y-m-d H:i:s', strtotime('+1 day'))]), 'em andamento');
    igual(false, evento_encerrado(['inicio_em' => date('Y-m-d 00:00:01'), 'fim_em' => null]), 'sem término: vale até o fim do dia');

    $mod = criar_usuario('admin');
    $u = criar_usuario();
    $passado = comunidade_salvar($u, 'evento', null, dados_evento(['inicio_em' => '2020-05-01 19:00:00']), true);
    $futuro = comunidade_salvar($u, 'evento', null, dados_evento(), true);
    comunidade_aprovar($mod, $passado['revisao_id']);
    comunidade_aprovar($mod, $futuro['revisao_id']);
    $encerrados = array_map('intval', array_column(all('SELECT e.id FROM eventos e WHERE ' . comunidade_sql_visivel('e') . ' AND ' . evento_sql_encerrado('e')), 'id'));
    igual([$passado['id']], $encerrados, 'mesma regra no SQL');
    igual(2, count(ids_publicos('evento')), 'encerrado continua consultável como histórico');
});

/* ========== Privacidade e integridade ========== */

teste('colunas públicas não revelam quem cadastrou', function () {
    foreach (array_keys(COMUNIDADE_TIPOS) as $tipo) {
        $cols = comunidade_colunas_publicas($tipo, 'x');
        confere(!str_contains($cols, 'cadastrado_por'), "$tipo expõe cadastrado_por");
        confere(!str_contains($cols, 'arquivado_motivo'), "$tipo expõe motivo de arquivamento");
    }
    lanca(InvalidArgumentException::class, fn() => comunidade_sql_visivel('x; DROP'));
});

teste('exclusão de conta arquiva o que só aquela pessoa mantinha', function () {
    $mod = criar_usuario('admin');
    $autor = criar_usuario();
    $sozinho = comunidade_salvar($autor, 'iniciativa', null, dados_iniciativa(), true);
    comunidade_aprovar($mod, $sozinho['revisao_id']);

    $org = comunidade_salvar($autor, 'organizacao', null, dados_organizacao(), true);
    comunidade_aprovar($mod, $org['revisao_id']);
    $outro = criar_usuario();
    q("INSERT INTO organizacao_membros (organizacao_id, usuario_id, papel, status) VALUES (?, ?, 'responsavel', 'ativo')", [$org['id'], $outro['id']]);

    excluir_usuario((int)$autor['id'], 'usuario', 'Teste de exclusão');
    igual('arquivado', comunidade_item('iniciativa', $sozinho['id'])['status']);
    $o = comunidade_item('organizacao', $org['id']);
    igual('publicado', $o['status'], 'organização com outro representante continua');
    igual(null, $o['cadastrado_por'], 'vínculo com a conta excluída removido');
});

teste('revisão aponta para exatamente um item', function () {
    $r = comunidade_salvar(criar_usuario(), 'iniciativa', null, dados_iniciativa(), true);
    lanca(PDOException::class, fn() => q("INSERT INTO comunidade_revisoes (tipo, iniciativa_id, evento_id, dados) VALUES ('iniciativa', ?, NULL, '{}')", [null]));
    lanca(PDOException::class, fn() => q("INSERT INTO comunidade_revisoes (tipo, organizacao_id, dados) VALUES ('iniciativa', ?, '{}')", [$r['id']]));
});
