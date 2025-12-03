<?php
/**
 * Processa a requisição de reset de senha.
 * Fluxo:
 * 1. Valida email
 * 2. Verifica se usuário existe
 * 3. Gera token de reset
 * 4. Envia email com link de reset
 * 5. Redireciona para login
 */

// ========== CONFIGURAÇÃO INICIAL ==========
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../../error.log');

// Inicia captura de output para evitar saída não intencional
ob_start();

// Handler para exceções não capturadas
set_exception_handler(function($e) {
    error_log('[request_reset] Exception: ' . $e->getMessage());
    ob_end_clean();
    die('Erro ao processar sua solicitação. Verifique o arquivo de log.');
});

// ========== INICIALIZAÇÃO ==========
try {
    // Carrega dependências
    require_once __DIR__ . '/../../includes/session_sec.php';
    require_once __DIR__ . '/../../includes/db_conexao.php';
    require_once __DIR__ . '/../../includes/bib.php';
    require_once __DIR__ . '/../../includes/email_service.php';
    
    error_log('[request_reset] Script iniciado. Method: ' . $_SERVER['REQUEST_METHOD']);
    
    // Valida método
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error_log('[request_reset] Método inválido, redirecionando para esqueci_senha.php');
        ob_end_clean();
        header('Location: ../esqueci_senha.php', true, 302);
        exit;
    }
    
    // ========== VALIDAÇÃO DO EMAIL ==========
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    error_log('[request_reset] Email fornecido: ' . $email);
    
    if (empty($email)) {
        set_flash('Por favor, informe seu email.', 'danger');
        ob_end_clean();
        header('Location: ../esqueci_senha.php', true, 302);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('Email inválido.', 'danger');
        ob_end_clean();
        header('Location: ../esqueci_senha.php', true, 302);
        exit;
    }
    
    // ========== VERIFICA USUÁRIO ==========
    $stmt = $pdo->prepare('SELECT id, nome_completo FROM usuarios WHERE email = ? LIMIT 1');
    if (!$stmt) {
        throw new Exception('Erro ao preparar query: ' . implode(', ', $pdo->errorInfo()));
    }
    
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();
    
    if (!$usuario) {
        error_log('[request_reset] Usuário não encontrado com email: ' . $email);
        set_flash('Email não encontrado em nossos registros.', 'warning');
        ob_end_clean();
        header('Location: ../esqueci_senha.php', true, 302);
        exit;
    }
    
    error_log('[request_reset] Usuário encontrado: ' . $usuario['nome_completo']);
    
    // ========== GERA TOKEN ==========
    $token = bin2hex(random_bytes(32));
    $expires_at = date('Y-m-d H:i:s', time() + 3600); // 1 hora
    
    error_log('[request_reset] Token gerado: ' . substr($token, 0, 10) . '...');
    
    // Remove tokens antigos
    $del = $pdo->prepare('DELETE FROM password_resets WHERE email = ?');
    $del->execute([$email]);
    
    // Insere novo token
    $ins = $pdo->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)');
    if (!$ins->execute([$email, $token, $expires_at])) {
        throw new Exception('Erro ao inserir token: ' . implode(', ', $ins->errorInfo()));
    }
    
    error_log('[request_reset] Token salvo no banco');
    
    // ========== CONSTRÓI LINK DE RESET ==========
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $reset_link = $protocol . '://' . $host . '/registro/reset_password.php?token=' . urlencode($token);
    
    error_log('[request_reset] Link de reset: ' . $reset_link);
    
    // ========== PREPARA EMAIL ==========
    $userName = htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8');
    $assunto = 'Redefinição de senha - Reserve Aqui';
    $mensagem = <<<HTML
<html>
<body style="font-family: Arial, sans-serif;">
<p>Olá, $userName,</p>
<p>Recebemos uma solicitação para redefinir a senha da sua conta.</p>
<p>Clique no link abaixo para alterar sua senha (válido por 1 hora):</p>
<p><a href="$reset_link" style="display: inline-block; padding: 12px 20px; background-color: #007bff; color: #ffffff; text-decoration: none; border-radius: 5px; font-weight: bold;">Redefinir Minha Senha</a></p>
<p><small>Se você não solicitou isso, ignore esta mensagem.</small></p>
</body>
</html>
HTML;
    
    error_log('[request_reset] Email preparado');
    
    // ========== ENVIA EMAIL ==========
    $enviado = false;
    try {
        $enviado = send_email_sendgrid($email, $userName, $assunto, $mensagem);
        error_log('[request_reset] Resultado do SendGrid: ' . ($enviado ? 'sucesso' : 'falha'));
    } catch (Throwable $e) {
        error_log('[request_reset] Exceção ao enviar email: ' . $e->getMessage());
        $enviado = false;
    }
    
    if ($enviado) {
        set_flash('Email de redefinição enviado com sucesso! Verifique sua caixa de entrada.', 'success');
        error_log('[request_reset] Fluxo completado com sucesso');
    } else {
        set_flash('Email enviado, mas pode estar em spam. Se não receber, contate o suporte.', 'warning');
        error_log('[request_reset] Email pode não ter sido entregue');
    }
    
    // ========== REDIRECIONA ==========
    ob_end_clean();
    header('Location: ../login.php', true, 302);
    exit;
    
} catch (Throwable $e) {
    error_log('[request_reset] Erro fatal: ' . $e->getMessage());
    error_log('[request_reset] Stack trace: ' . $e->getTraceAsString());
    ob_end_clean();
    die('Erro ao processar sua solicitação. Por favor, tente novamente mais tarde.');
}
?>