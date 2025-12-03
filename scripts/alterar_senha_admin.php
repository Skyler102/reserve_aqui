<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

verificar_admin();

// Validar se é POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['flash'] = ['message' => 'Método inválido.', 'type' => 'danger'];
    header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
    exit;
}

// Validar dados
$usuario_id = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
$nova_senha = trim($_POST['nova_senha'] ?? '');
$confirmar_senha = trim($_POST['confirmar_senha'] ?? '');

if (!$usuario_id) {
    $_SESSION['flash'] = ['message' => 'Usuário inválido.', 'type' => 'danger'];
    header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
    exit;
}

if ($nova_senha !== $confirmar_senha) {
    $_SESSION['flash'] = ['message' => 'As senhas não coincidem!', 'type' => 'danger'];
    header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
    exit;
}

if (strlen($nova_senha) < 8) {
    $_SESSION['flash'] = ['message' => 'A senha deve ter no mínimo 8 caracteres!', 'type' => 'danger'];
    header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
    exit;
}

// Verificar se o usuário existe
$stmt = $pdo->prepare('SELECT id, nome_completo FROM usuarios WHERE id = ?');
$stmt->execute([$usuario_id]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    $_SESSION['flash'] = ['message' => 'Usuário não encontrado.', 'type' => 'danger'];
    header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
    exit;
}

// Hash da nova senha
$senha_hash = password_hash($nova_senha, PASSWORD_BCRYPT);

// Atualizar no banco
try {
    $stmt_update = $pdo->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
    $stmt_update->execute([$senha_hash, $usuario_id]);
    
    $_SESSION['flash'] = [
        'message' => 'Senha de ' . htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8') . ' alterada com sucesso!',
        'type' => 'success'
    ];
} catch (Exception $e) {
    error_log('Erro ao alterar senha: ' . $e->getMessage());
    $_SESSION['flash'] = ['message' => 'Erro ao alterar a senha. Tente novamente.', 'type' => 'danger'];
}

header('Location: ' . get_base_url() . '/gerenciar_usuarios.php');
exit;
?>
