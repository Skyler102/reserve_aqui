<?php
// Este arquivo processa o formulário enviado de registro/reset_password.php

require_once __DIR__ . '/../../includes/session_sec.php';
require_once __DIR__ . '/../../includes/db_conexao.php';
require_once __DIR__ . '/../../includes/bib.php';

// Caminhos para redirecionamento
$login_path = '../login.php';
$form_path = '../reset_password.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $login_path);
    exit();
}

// 1. Coleta e valida dados do formulário
$token = $_POST['token'] ?? '';
$senha = $_POST['password'] ?? '';
$senha_confirm = $_POST['password_confirm'] ?? '';

if (empty($token) || empty($senha) || empty($senha_confirm)) {
    set_flash('Todos os campos são obrigatórios.', 'danger');
    header('Location: ' . $form_path . '?token=' . urlencode($token));
    exit();
}

if ($senha !== $senha_confirm) {
    set_flash('As senhas não coincidem.', 'danger');
    header('Location: ' . $form_path . '?token=' . urlencode($token));
    exit();
}

if (strlen($senha) < 8) {
    set_flash('A senha deve ter no mínimo 8 caracteres.', 'danger');
    header('Location: ' . $form_path . '?token=' . urlencode($token));
    exit();
}

try {
    // 2. Verifica o token no banco de dados
    $stmt = $pdo->prepare('SELECT email, expires_at FROM password_resets WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $reset_request = $stmt->fetch();

    if (!$reset_request) {
        set_flash('Token inválido ou expirado.', 'danger');
        header('Location: ' . $login_path);
        exit();
    }

    // 3. Verifica a expiração do token
    if (strtotime($reset_request['expires_at']) < time()) {
        $del = $pdo->prepare('DELETE FROM password_resets WHERE token = ?');
        $del->execute([$token]);
        set_flash('O link expirou. Solicite um novo link.', 'warning');
        header('Location: ../esqueci_senha.php');
        exit();
    }

    // 4. Token é válido e não expirou. Atualiza a senha do usuário.
    $email_usuario = $reset_request['email'];
    $nova_senha_hash = password_hash($senha, PASSWORD_DEFAULT);

    $pdo->beginTransaction();

    // Atualiza a senha na tabela 'usuarios'
    $stmt_update = $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE email = ?');
    $stmt_update->execute([$nova_senha_hash, $email_usuario]);

    // Remove o token da tabela 'password_resets'
    $stmt_delete = $pdo->prepare('DELETE FROM password_resets WHERE token = ?');
    $stmt_delete->execute([$token]);

    $pdo->commit();

    // 5. Redireciona para o login com sucesso
    set_flash('Sua senha foi redefinida com sucesso! Você já pode fazer o login.', 'success');
    header('Location: ' . $login_path);
    exit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('reset_password script error: ' . $e->getMessage());
    set_flash('Erro no servidor ao tentar redefinir a senha.', 'danger');
    header('Location: ' . $form_path . '?token=' . urlencode($token));
    exit();
}
?>