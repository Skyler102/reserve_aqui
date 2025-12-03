<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

verificar_admin();

// Validar entrada
$usuario_id = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
$novo_nome = trim(filter_input(INPUT_POST, 'novo_nome', FILTER_SANITIZE_SPECIAL_CHARS));

if (!$usuario_id || !$novo_nome) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
    exit;
}

if (strlen($novo_nome) < 3) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'O nome deve ter pelo menos 3 caracteres.']);
    exit;
}

try {
    // Atualizar nome do usuário
    $stmt = $pdo->prepare('UPDATE usuarios SET nome_completo = ? WHERE id = ?');
    $stmt->execute([$novo_nome, $usuario_id]);

    $_SESSION['flash'] = ['message' => 'Nome do usuário atualizado com sucesso!', 'type' => 'success'];
    echo json_encode(['success' => true, 'message' => 'Nome atualizado com sucesso!', 'novo_nome' => $novo_nome]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao atualizar nome: ' . $e->getMessage()]);
}
