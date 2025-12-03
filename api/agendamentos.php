<?php
// /api/agendamentos.php
// ATUALIZADO para usar SendGrid (email_service.php)

require_once '../includes/session_sec.php';
require_once '../includes/db_conexao.php';
require_once '../includes/bib.php';
// 🔔 MUDANÇA: Trocamos o PHPMailer (enviar_email.php) pelo SendGrid
require_once '../includes/email_service.php'; 

verificar_admin();

header('Content-Type: application/json');

try {
    $acao = $_GET['acao'] ?? null;
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $grupo_id = filter_input(INPUT_GET, 'grupo_id', FILTER_SANITIZE_SPECIAL_CHARS);

    // ... (A rota 'calendar_events' não muda) ...
    if ($acao === 'calendar_events') {
        $stmt = $pdo->query("
            SELECT 
                a.id, a.motivo, a.data_hora_inicio, a.data_hora_fim, a.status,
                u.nome_completo as usuario_nome, r.nome as recurso_nome
            FROM agendamentos a
            JOIN usuarios u ON a.id_usuario = u.id
            JOIN recursos r ON a.id_recurso = r.id
            ORDER BY a.data_hora_inicio
        ");

        $events = [];
        while ($ag = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $color = '';
            if ($ag['status'] === 'aprovado') $color = '#28a745';
            else if ($ag['status'] === 'pendente') $color = '#ffc107';
            else if ($ag['status'] === 'recusado') $color = '#dc3545';
            else if ($ag['status'] === 'cancelado') $color = '#6c757d';

            $events[] = [
                'id' => $ag['id'],
                'title' => $ag['recurso_nome'] . ' (' . ucfirst($ag['status']) . ')',
                'start' => $ag['data_hora_inicio'],
                'end' => $ag['data_hora_fim'],
                'color' => $color,
                'extendedProps' => [
                    'motivo' => $ag['motivo'],
                    'usuario' => $ag['usuario_nome']
                ]
            ];
        }

        echo json_encode($events);
        exit;
    }


    // 🔹 Aprovar agendamento ou série
    if ($acao === 'aprovar') {
        if (!$grupo_id || empty(trim($grupo_id))) $grupo_id = null;
        if (!$id && !$grupo_id) throw new Exception('Nenhum ID de agendamento ou grupo fornecido.');
        
        $pdo->beginTransaction();
        
        // Obter dados dos agendamentos ANTES de atualizar
        if ($grupo_id) {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim, 
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.grupo_recorrencia_id = :grupo_id AND a.status = 'pendente'
            ");
            $stmtGet->execute([':grupo_id' => $grupo_id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Atualizar status
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='aprovado' WHERE grupo_recorrencia_id = :grupo_id AND status = 'pendente'");
            $stmt->execute([':grupo_id' => $grupo_id]);
            $afetados = $stmt->rowCount();
        } else {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim, 
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.id = :id AND a.status = 'pendente'
            ");
            $stmtGet->execute([':id' => $id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Atualizar status
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='aprovado' WHERE id = :id AND status = 'pendente'");
            $stmt->execute([':id' => $id]);
            $afetados = $stmt->rowCount();
        }
        
        $pdo->commit();

        // Enviar email customizado com detalhes da reserva
        foreach ($agendamentos as $ag) {
            $nome = htmlspecialchars($ag['nome_completo'], ENT_QUOTES, 'UTF-8');
            $recurso = htmlspecialchars($ag['recurso'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $finalidade = htmlspecialchars($ag['finalidade'] ?? 'Sem finalidade', ENT_QUOTES, 'UTF-8');
            $tipo = ucfirst($ag['tipo_agendamento'] ?? 'único');
            $data_inicio = date('d/m/Y H:i', strtotime($ag['data_hora_inicio']));
            $data_fim = date('d/m/Y H:i', strtotime($ag['data_hora_fim']));
            
            $assunto = "Sua reserva foi aprovada!";
            $mensagem = <<<HTML
<html>
<body style="font-family: Arial, sans-serif; color: #333;">
    <h2 style="color: #28a745;">Reserva Aprovada!</h2>
    <p>Olá, <strong>$nome</strong>,</p>
    <p>Temos o prazer de informar que sua reserva foi <strong style="color: #28a745;">APROVADA</strong>!</p>
    
    <h3 style="color: #0066cc;">Detalhes da Reserva:</h3>
    <table style="border-collapse: collapse; width: 100%; margin: 15px 0;">
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Recurso:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$recurso</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Finalidade:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$finalidade</td>
        </tr>
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Tipo:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$tipo</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Data e Hora:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$data_inicio às $data_fim</td>
        </tr>
    </table>
    
    <p>Você já pode acessar o sistema para visualizar sua reserva aprovada.</p>
    <p style="margin-top: 20px;">Atenciosamente,<br><strong>Equipe Reserve Aqui</strong></p>
</body>
</html>
HTML;
            send_email_sendgrid($ag['email'], $ag['nome_completo'], $assunto, $mensagem);
        }

        echo json_encode(['success' => true, 'mensagem' => "{$afetados} agendamento(s) aprovado(s) com sucesso."]);
        exit;
    }

    // 🔹 Recusar agendamento ou série
    if ($acao === 'recusar') {
        if (!$grupo_id || empty(trim($grupo_id))) $grupo_id = null;
        if (!$id && !$grupo_id) throw new Exception('Nenhum ID de agendamento ou grupo fornecido.');

        // Obter dados dos agendamentos ANTES de atualizar
        if ($grupo_id) {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim,
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.grupo_recorrencia_id = :grupo_id AND a.status = 'pendente'
            ");
            $stmtGet->execute([':grupo_id' => $grupo_id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Atualizar status
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='recusado' WHERE grupo_recorrencia_id = :grupo_id AND status = 'pendente'");
            $stmt->execute([':grupo_id' => $grupo_id]);
            $afetados = $stmt->rowCount();
        } else {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim,
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.id = :id AND a.status = 'pendente'
            ");
            $stmtGet->execute([':id' => $id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Atualizar status
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='recusado' WHERE id = :id AND status = 'pendente'");
            $stmt->execute([':id' => $id]);
            $afetados = $stmt->rowCount();
        }

        // Enviar email customizado com detalhes da reserva
        foreach ($agendamentos as $ag) {
            $nome = htmlspecialchars($ag['nome_completo'], ENT_QUOTES, 'UTF-8');
            $recurso = htmlspecialchars($ag['recurso'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $finalidade = htmlspecialchars($ag['finalidade'] ?? 'Sem finalidade', ENT_QUOTES, 'UTF-8');
            $tipo = ucfirst($ag['tipo_agendamento'] ?? 'único');
            $data_inicio = date('d/m/Y H:i', strtotime($ag['data_hora_inicio']));
            $data_fim = date('d/m/Y H:i', strtotime($ag['data_hora_fim']));
            
            $assunto = "Sua reserva foi recusada";
            $mensagem = <<<HTML
<html>
<body style="font-family: Arial, sans-serif; color: #333;">
    <h2 style="color: #dc3545;">Reserva Recusada</h2>
    <p>Olá, <strong>$nome</strong>,</p>
    <p>Informamos que sua reserva foi <strong style="color: #dc3545;">RECUSADA</strong>. Você pode solicitar uma nova reserva ou entrar em contato com o administrador para mais informações.</p>
    
    <h3 style="color: #0066cc;">Detalhes da Reserva Recusada:</h3>
    <table style="border-collapse: collapse; width: 100%; margin: 15px 0;">
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Recurso:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$recurso</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Finalidade:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$finalidade</td>
        </tr>
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Tipo:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$tipo</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Data e Hora Solicitada:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$data_inicio às $data_fim</td>
        </tr>
    </table>
    
    <p>Atenciosamente,<br><strong>Equipe Veredatech</strong></p>
</body>
</html>
HTML;
            send_email_sendgrid($ag['email'], $ag['nome_completo'], $assunto, $mensagem);
        }
        
        echo json_encode(['success' => true, 'mensagem' => "{$afetados} agendamento(s) recusado(s) com sucesso."]);
        exit;
    }

    // 🔹 Deletar agendamento ou série (COM EMAIL)
    if ($acao === 'deletar') {
        if (!$grupo_id || empty(trim($grupo_id))) $grupo_id = null;
        if (!$id && !$grupo_id) throw new Exception('Nenhum ID de agendamento ou grupo fornecido.');
        
        // Obter dados ANTES de deletar para enviar email
        if ($grupo_id) {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim,
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.grupo_recorrencia_id = :grupo_id
            ");
            $stmtGet->execute([':grupo_id' => $grupo_id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Deletar
            $stmt = $pdo->prepare("DELETE FROM agendamentos WHERE grupo_recorrencia_id = :grupo_id");
            $stmt->execute([':grupo_id' => $grupo_id]);
            $afetados = $stmt->rowCount();
        } else {
            $stmtGet = $pdo->prepare("
                SELECT a.id, a.data_hora_inicio, a.data_hora_fim,
                       r.nome as recurso, d.nome as finalidade, a.tipo_agendamento,
                       u.id as user_id, u.email, u.nome_completo
                FROM agendamentos a
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                JOIN usuarios u ON a.id_usuario = u.id
                WHERE a.id = :id
            ");
            $stmtGet->execute([':id' => $id]);
            $agendamentos = $stmtGet->fetchAll(PDO::FETCH_ASSOC);
            
            // Deletar
            $stmt = $pdo->prepare("DELETE FROM agendamentos WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $afetados = $stmt->rowCount();
        }

        // Enviar email sobre deleção com detalhes completos
        foreach ($agendamentos as $ag) {
            $nome = htmlspecialchars($ag['nome_completo'], ENT_QUOTES, 'UTF-8');
            $recurso = htmlspecialchars($ag['recurso'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $finalidade = htmlspecialchars($ag['finalidade'] ?? 'Sem finalidade', ENT_QUOTES, 'UTF-8');
            $tipo = ucfirst($ag['tipo_agendamento'] ?? 'único');
            $data_inicio = date('d/m/Y H:i', strtotime($ag['data_hora_inicio']));
            $data_fim = date('d/m/Y H:i', strtotime($ag['data_hora_fim']));
            $id_agendamento = $ag['id'];
            
            $assunto = "Sua reserva foi deletada";
            $mensagem = <<<HTML
<html>
<body style="font-family: Arial, sans-serif; color: #333;">
    <h2 style="color: #6c757d;">Reserva Deletada</h2>
    <p>Olá, <strong>$nome</strong>,</p>
    <p>Informamos que sua reserva foi <strong style="color: #6c757d;">DELETADA</strong> do sistema. Se isso foi um erro, entre em contato com o administrador.</p>
    
    <h3 style="color: #0066cc;">Detalhes da Reserva Deletada:</h3>
    <table style="border-collapse: collapse; width: 100%; margin: 15px 0;">
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">ID da Reserva:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$id_agendamento</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Recurso:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$recurso</td>
        </tr>
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Finalidade:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$finalidade</td>
        </tr>
        <tr>
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Tipo de Reserva:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$tipo</td>
        </tr>
        <tr style="background-color: #f0f0f0;">
            <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">Data e Hora:</td>
            <td style="padding: 10px; border: 1px solid #ddd;">$data_inicio até $data_fim</td>
        </tr>
    </table>
    
    <p style="margin-top: 20px; color: #666;">Se você tem dúvidas sobre a deleção desta reserva, entre em contato com o administrador do sistema.</p>
    <p>Atenciosamente,<br><strong>Equipe Reserve Aqui</strong></p>
</body>
</html>
HTML;
            send_email_sendgrid($ag['email'], $ag['nome_completo'], $assunto, $mensagem);
        }

        if ($afetados > 0) {
            echo json_encode(['success' => true, 'mensagem' => "{$afetados} agendamento(s) deletado(s) com sucesso e notificação(ões) enviada(s)."]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Agendamento(s) não encontrado(s).']);
        }
        exit;
    }

    echo json_encode(['error' => 'Ação inválida ou parâmetros ausentes.']);
} catch (Exception $e) {
    if($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log("Erro em api/agendamentos.php: " . $e->getMessage());
    echo json_encode(['error' => $e->getMessage()]);
}
?>