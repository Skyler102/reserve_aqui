<?php
// /scripts/cancelar_agendamento.php
// NOVO ARQUIVO: Lida com o cancelamento feito pelo PRÓPRIO usuário.

require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

// 1. Verifica se o usuário está logado
verificar_login();

// 2. Verifica CSRF token (aceita cookie ou session)
$csrf_get = $_GET['csrf_token'] ?? '';
$csrf_cookie = $_COOKIE['csrf_token'] ?? '';
$csrf_session = $_SESSION['csrf_token'] ?? '';
if (empty($csrf_get) || !( (!empty($csrf_cookie) && hash_equals($csrf_cookie, $csrf_get)) || (!empty($csrf_session) && hash_equals($csrf_session, $csrf_get)) )) {
    set_flash('Erro de validação de segurança. Tente novamente.', 'error');
    header('Location: ../painel_agendamentos.php');
    exit;
}

// 3. Pega IDs e o ID do usuário da sessão
$id_usuario_logado = $_SESSION['id_usuario'];
$id_agendamento = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id_grupo = filter_input(INPUT_GET, 'grupo_id', FILTER_SANITIZE_SPECIAL_CHARS);

// Validação: remove valores vazios/NULL do grupo
if (!$id_grupo || empty(trim($id_grupo))) {
    $id_grupo = null;
}

// Verifica se pelo menos um parâmetro válido foi fornecido
if (!$id_agendamento && !$id_grupo) {
    set_flash('Erro de validação: Nenhum ID de agendamento ou grupo fornecido.', 'error');
    header('Location: ../painel_agendamentos.php');
    exit;
}

try {
    $pdo->beginTransaction();

    if ($id_grupo) {
        // Cancelar uma SÉRIE inteira
        $stmt = $pdo->prepare(
            "UPDATE agendamentos 
             SET status = 'cancelado' 
             WHERE grupo_recorrencia_id = :grupo_id 
               AND id_usuario = :id_usuario 
               AND status IN ('pendente', 'aprovado')"
        );
        $stmt->execute([':grupo_id' => $id_grupo, ':id_usuario' => $id_usuario_logado]);
        $afetados = $stmt->rowCount();

    } elseif ($id_agendamento) {
        // Cancelar um ÚNICO agendamento
        $stmt = $pdo->prepare(
            "UPDATE agendamentos 
             SET status = 'cancelado' 
             WHERE id = :id 
               AND id_usuario = :id_usuario 
               AND status IN ('pendente', 'aprovado')"
        );
        $stmt->execute([':id' => $id_agendamento, ':id_usuario' => $id_usuario_logado]);
        $afetados = $stmt->rowCount();
    }

    $pdo->commit();

    if ($afetados > 0) {
        set_flash('Agendamento(s) cancelado(s) com sucesso.', 'success');
    } else {
        set_flash('Nenhum agendamento encontrado ou você não tem permissão para cancelá-lo.', 'error');
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('Erro ao cancelar agendamento: ' . $e->getMessage(), 'error');
}

// Redireciona de volta para o painel
header('Location: ../painel_agendamentos.php');
exit;
