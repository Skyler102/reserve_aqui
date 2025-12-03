<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

verificar_admin();

// Validar entrada
$usuario_id = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);

if (!$usuario_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'ID de usuário inválido.']);
    exit;
}

try {
    // Iniciar transação
    $pdo->beginTransaction();

    // Deletar agendamentos do usuário
    $stmt = $pdo->prepare('DELETE FROM agendamentos WHERE id_usuario = ?');
    $stmt->execute([$usuario_id]);

    // Deletar o usuário
    $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id = ?');
    $stmt->execute([$usuario_id]);

    // Deletar avatar se existir
    $avatar_path = __DIR__ . '/../assets/uploads/avatars/' . $usuario_id . '.jpg';
    if (file_exists($avatar_path)) {
        unlink($avatar_path);
    }

    $pdo->commit();

    $_SESSION['flash'] = ['message' => 'Usuário deletado com sucesso!', 'type' => 'success'];
    echo json_encode(['success' => true, 'message' => 'Usuário deletado com sucesso!']);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao deletar usuário: ' . $e->getMessage()]);
}
