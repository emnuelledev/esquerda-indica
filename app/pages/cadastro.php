<?php
if (usuario_atual()) redirect('/');

if (is_post()) {
    // Armadilha para robôs: campo invisível que pessoas não preenchem
    if (!empty($_POST['site'])) redirect('/');

    [$d, $erros, $extras] = validar_perfil($_POST);
    [$emp, $errosEmp] = validar_empresa($_POST);
    $erros += $errosEmp;

    $confirmar = confirmacao_email_ligada();
    $email = mb_strtolower(trim((string)input('email')));
    $jaExiste = false;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $erros['email'] = 'Informe um e-mail válido.';
    } elseif (val('SELECT id FROM usuarios WHERE email = ?', [$email])) {
        // Com a confirmação ligada, a resposta é a mesma de um cadastro novo (não revela quem faz parte da rede)
        if ($confirmar) $jaExiste = true;
        else $erros['email'] = 'Já existe uma conta com este e-mail. Tente entrar ou recuperar a senha.';
    }

    $senha = (string)($_POST['senha'] ?? '');
    if (mb_strlen($senha) < 8) $erros['senha'] = 'A senha precisa ter pelo menos 8 caracteres.';
    elseif ($senha !== (string)($_POST['senha2'] ?? '')) $erros['senha2'] = 'As senhas não são iguais.';

    if (empty($_POST['lgpd'])) $erros['lgpd'] = 'Para participar, é preciso aceitar a política de privacidade.';

    [$foto, $erroFoto] = processar_foto($_FILES['foto'] ?? null);
    if ($erroFoto) $erros['foto'] = $erroFoto;

    if ($erros) {
        apagar_foto($foto);
        guardar_form($_POST, $erros);
        flash('erro', 'Revise os campos destacados.');
        redirect('cadastro');
    }

    // Limite por conexão: só conta envios completos (erros de digitação não gastam o limite)
    if (!limite_consumir('cadastro', ip(), 10, 60)) {
        apagar_foto($foto);
        guardar_form($_POST, []);
        flash('erro', 'Muitos cadastros feitos a partir desta conexão. Tente de novo em uma hora.');
        redirect('cadastro');
    }

    $hash = password_hash($senha, PASSWORD_DEFAULT);

    if ($jaExiste) {
        // Nada é criado. Quem tem a conta recebe um aviso (no máximo 3 por dia).
        apagar_foto($foto);
        if (limite_consumir('aviso_cadastro_existente', $email, 3, 24 * 60)) avisar_email_ja_cadastrado($email);
        $_SESSION['cadastro_email'] = $email;
        redirect('cadastro/enviado');
    }

    $uid = transacao(function () use ($d, $emp, $extras, $email, $hash, $foto, $confirmar) {
        q('INSERT INTO usuarios (email, senha_hash, status, responsavel, edicoes_limite, lgpd_aceite_em, foto) VALUES (?,?,?,?,?,NOW(),?)', [
            $email, $hash, $confirmar ? 'pendente' : 'ativo', $d['responsavel'], (int)cfg('edicoes_padrao'), $foto,
        ]);
        $uid = (int)db()->lastInsertId();
        salvar_perfil($uid, $d + $emp, $extras);
        q('UPDATE usuarios SET atualizado_em = NULL WHERE id = ?', [$uid]);
        return $uid;
    });

    $u = one('SELECT * FROM usuarios WHERE id = ?', [$uid]);
    $snap = perfil_snapshot($uid);
    historico($uid, label_usuario($u), 'cadastro', 'Criou a conta e aceitou a política de privacidade', ['perfil' => $snap], 'usuario');

    if ($confirmar) {
        // A conta só entra e aparece nas buscas depois de confirmar o e-mail
        enviar_confirmacao_email($u);
        $_SESSION['cadastro_email'] = $email;
        redirect('cadastro/enviado');
    }

    fazer_login($u);
    if ($emp['cnpj'] && direito_vagas($u)['habilitado']) {
        flash('sucesso', 'Cadastro feito. Seu perfil já aparece nas buscas e você já pode anunciar vagas.');
        redirect('conta/vagas');
    }
    flash('sucesso', 'Cadastro feito. Seu perfil já aparece nas buscas.');
    redirect('/');
}

render('cadastro', ['titulo' => 'Criar conta', 'voltar' => url('/')]);
