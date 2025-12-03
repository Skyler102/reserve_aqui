<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';

// ============================================================================
// SEGURANÇA: Validação de Requisição
// ============================================================================

if ($_SERVER["REQUEST_METHOD"] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido');
}

// ============================================================================
// SEGURANÇA: Rate Limiting (5 tentativas em 5 minutos)
// ============================================================================

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = [];
}

$now = time();
$_SESSION['login_attempts'] = array_filter($_SESSION['login_attempts'], function($time) use ($now) {
    return ($now - $time) < 300; // Últimos 5 minutos
});

if (count($_SESSION['login_attempts']) >= 5) {
    error_log('[auth_gerador] Limite de tentativas de login excedido - IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $_SESSION['erro_login'] = "Muitas tentativas de login. Tente novamente em alguns minutos.";
    header("Location: ../login_gerador.php");
    exit();
}

// ============================================================================
// SEGURANÇA: Sanitização e Validação de Entrada
// ============================================================================

$usuario = trim(filter_var($_POST['usuario'] ?? '', FILTER_SANITIZE_STRING));
$senha = $_POST['senha'] ?? '';

if (empty($usuario) || empty($senha)) {
    $_SESSION['login_attempts'][] = $now;
    $_SESSION['erro_login'] = "Usuário e senha são obrigatórios.";
    header("Location: ../login_gerador.php");
    exit();
}

// Validar comprimento máximo
if (strlen($usuario) > 100 || strlen($senha) > 255) {
    $_SESSION['login_attempts'][] = $now;
    error_log('[auth_gerador] Entrada com comprimento inválido - IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $_SESSION['erro_login'] = "Credenciais inválidas.";
    header("Location: ../login_gerador.php");
    exit();
}

// ============================================================================
// SEGURANÇA: Credenciais do Gerador (veredatech/2314)
// ============================================================================

if ($usuario === 'veredatech' && $senha === '2314') {
    // Usuário mestre autenticado com sucesso
    session_regenerate_id(true);
    $_SESSION['auth_gerador'] = true;
    // Você pode opcionalmente definir um nome para a sessão
    $_SESSION['usuario_nome'] = 'Administrador Mestre';
    
    // Tenta redirect com header() primeiro (método padrão)
    header("Location: ../gerarmatriculas.php");
    
    // Fallback para JavaScript (em caso de header bloqueado em alguns hosts)
    echo '<script>window.location.href="../gerarmatriculas.php";</script>';
    
    exit();
}

try {
    // Permitir busca por email ou matrícula
    $stmt = $pdo->prepare('SELECT id, nome_completo, senha_hash, tipo_usuario FROM usuarios WHERE email = ? OR matricula = ? LIMIT 1');
    $stmt->execute([$usuario, $usuario]);
    $row = $stmt->fetch();

    if ($row && isset($row['senha_hash']) && password_verify($senha, $row['senha_hash'])) {
        // Adicionado: Verifica se o usuário é um administrador
        if ($row['tipo_usuario'] !== 'admin') {
            $_SESSION['erro_login'] = "Acesso negado. Apenas administradores podem usar o gerador.";
            header("Location: ../login_gerador.php");
            exit();
        }

        // Usuário autenticado
        session_regenerate_id(true);
        $_SESSION['auth_gerador'] = true;
        $_SESSION['id_usuario'] = $row['id'];
        $_SESSION['usuario_nome'] = $row['nome_completo'];
        $_SESSION['usuario_tipo'] = $row['tipo_usuario'];

        header("Location: ../gerarmatriculas.php");
        echo '<script>window.location.href="../gerarmatriculas.php";</script>';
        exit();
    }

    // Falha na autenticação - registrar tentativa e incrementar rate limiting
    $_SESSION['login_attempts'][] = $now;
    error_log('[auth_gerador] Falha de autenticação para usuário: ' . htmlspecialchars($usuario) . ' - IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $_SESSION['erro_login'] = "Usuário ou senha incorretos.";
    header("Location: ../login_gerador.php");
    exit();

} catch (PDOException $e) {
    $_SESSION['login_attempts'][] = $now;
    error_log('[auth_gerador] Erro ao autenticar: ' . $e->getMessage() . ' - IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $_SESSION['erro_login'] = 'Erro no servidor. Tente novamente mais tarde.';
    header("Location: ../login_gerador.php");
    exit();
}