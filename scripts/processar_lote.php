<?php
// Garantir JSON response
header('Content-Type: application/json; charset=utf-8');

// Incluir arquivos necessários
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';
require_once __DIR__ . '/../includes/email_service.php';

try {
    verificar_admin();
    
    // Recebe dados (JSON via php://input OU FormData)
    $input = null;

    // Tenta primeiro FormData (vem em $_POST)
    if (!empty($_POST['agendamentos'])) {
        $input = [
            'agendamentos' => json_decode($_POST['agendamentos'], true)
        ];
    } else {
        // Tenta JSON via php://input
        $input = json_decode(file_get_contents('php://input'), true);
    }

    if (!$input || empty($input['agendamentos']) || !is_array($input['agendamentos'])) {
        http_response_code(400);
        echo json_encode(['sucesso' => false, 'erro' => 'Dados inválidos']);
        exit;
    }

    // Validar CSRF Token (se enviado via FormData)
    if (!empty($_POST['csrf_token'])) {
        $csrf_token_recebido = $_POST['csrf_token'];
        $csrf_token_sessao = $_SESSION['csrf_token'] ?? '';
        if (!hash_equals($csrf_token_recebido, $csrf_token_sessao)) {
            http_response_code(403);
            echo json_encode(['sucesso' => false, 'erro' => 'CSRF Token inválido']);
            exit;
        }
    }

    $agendamentos_para_processar = $input['agendamentos']; // Array de {id ou grupoId, acao}
    $resultados = [];
    $agrupado_por_usuario = [];

    foreach ($agendamentos_para_processar as $item) {
        $acao = $item['acao']; // 'aprovar', 'recusar', 'deletar'
        $ids_para_processar = [];

        // Se tem grupoId, buscar todos os agendamentos do grupo. Senão, usar o id individual
        if (!empty($item['grupoId'])) {
            $stmt_grupo = $pdo->prepare('SELECT id FROM agendamentos WHERE grupo_recorrencia_id = ?');
            $stmt_grupo->execute([$item['grupoId']]);
            $ids_para_processar = $stmt_grupo->fetchAll(PDO::FETCH_COLUMN);
        } elseif (!empty($item['id'])) {
            $ids_para_processar = [(int)$item['id']];
        }

        // Processar cada agendamento da série ou agendamento único
        foreach ($ids_para_processar as $id) {
            // Buscar agendamento
            $stmt = $pdo->prepare('
                SELECT 
                    a.id, a.status, a.data_hora_inicio, a.data_hora_fim, a.motivo,
                    u.id as usuario_id, u.nome_completo, u.email,
                    r.nome as recurso_nome,
                    d.nome as disciplina_nome,
                    t.nome as turma_nome
                FROM agendamentos a
                JOIN usuarios u ON a.id_usuario = u.id
                JOIN recursos r ON a.id_recurso = r.id
                LEFT JOIN disciplinas d ON a.id_disciplina = d.id
                LEFT JOIN turmas t ON a.id_turma = t.id
                WHERE a.id = ?
            ');
            $stmt->execute([$id]);
            $agendamento = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$agendamento) {
                $resultados[] = ['id' => $id, 'sucesso' => false, 'motivo' => 'Agendamento não encontrado'];
                continue;
            }

            // Se a ação for deletar, remove do banco de dados
            if ($acao === 'deletar') {
                $delete = $pdo->prepare('DELETE FROM agendamentos WHERE id = ?');
                $delete->execute([$id]);
                $novo_status = 'deletado';
            } else {
                $novo_status = $acao === 'aprovar' ? 'aprovado' : 'recusado';
                // Atualizar status no banco
                $update = $pdo->prepare('UPDATE agendamentos SET status = ? WHERE id = ?');
                $update->execute([$novo_status, $id]);
            }

            // Agrupar por usuário para enviar email único depois
            $usuario_id = $agendamento['usuario_id'];
            if (!isset($agrupado_por_usuario[$usuario_id])) {
                $agrupado_por_usuario[$usuario_id] = [
                    'nome' => $agendamento['nome_completo'],
                    'email' => $agendamento['email'],
                    'agendamentos' => []
                ];
            }

            $agrupado_por_usuario[$usuario_id]['agendamentos'][] = [
                'id' => $agendamento['id'],
                'acao' => $acao,
                'data' => $agendamento['data_hora_inicio'],
                'recurso' => $agendamento['recurso_nome'],
                'disciplina' => $agendamento['disciplina_nome'],
                'turma' => $agendamento['turma_nome'],
                'motivo' => $agendamento['motivo'],
                'status_anterior' => $agendamento['status'],
                'status_novo' => $novo_status
            ];

            $resultados[] = ['id' => $id, 'sucesso' => true, 'acao' => $acao];
        }
    }

    // Enviar um EMAIL ÚNICO por usuário com TODAS as ações agrupadas
    foreach ($agrupado_por_usuario as $usuario_id => $dados_usuario) {
        $nome = htmlspecialchars($dados_usuario['nome']);
        $email = $dados_usuario['email'];

        // Separar agendamentos por ação
        $aprovados = [];
        $recusados = [];
        $deletados = [];

        foreach ($dados_usuario['agendamentos'] as $agendamento) {
            if ($agendamento['acao'] === 'aprovar') {
                $aprovados[] = $agendamento;
            } elseif ($agendamento['acao'] === 'recusar') {
                $recusados[] = $agendamento;
            } elseif ($agendamento['acao'] === 'deletar') {
                $deletados[] = $agendamento;
            }
        }

        // Função auxiliar para gerar tabela HTML
        $gerar_tabela = function($items, $titulo, $cor) {
            if (empty($items)) return '';
            
            $html = '<h3 style="margin-top: 25px; margin-bottom: 15px; color: ' . $cor . '; border-bottom: 2px solid ' . $cor . '; padding-bottom: 10px; font-size: 16px;">' . $titulo . '</h3>';
            $html .= '<table style="width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 14px;">';
            
            foreach ($items as $agendamento) {
                $recurso = htmlspecialchars($agendamento['recurso']);
                $disciplina = htmlspecialchars($agendamento['disciplina'] ?? '—');
                $data_formatada = date('d/m/Y H:i', strtotime($agendamento['data']));
                
                $html .= '<tr style="border-bottom: 1px solid #eee;">';
                $html .= '<td style="padding: 10px 8px; width: 35%;">' . $recurso . '</td>';
                $html .= '<td style="padding: 10px 8px; width: 30%;">' . $disciplina . '</td>';
                $html .= '<td style="padding: 10px 8px; width: 35%; text-align: right; color: #666;">' . $data_formatada . '</td>';
                $html .= '</tr>';
            }
            
            $html .= '</table>';
            return $html;
        };

        // Montar corpo do email compacto
        $assunto = 'Resumo de Agendamentos - Reserve Aqui';
        
        $tabelas = '';
        if (!empty($aprovados)) {
            $tabelas .= $gerar_tabela($aprovados, '✓ Aprovado', 'rgb(40, 167, 69)');
        }
        if (!empty($recusados)) {
            $tabelas .= $gerar_tabela($recusados, '✗ Recusado', 'rgb(255, 193, 7)');
        }
        if (!empty($deletados)) {
            $tabelas .= $gerar_tabela($deletados, '✗ Deletado', 'rgb(220, 53, 69)');
        }

        $corpo_email = "
        <html>
        <head>
            <meta charset='UTF-8'>
        </head>
        <body style='font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto;'>
            <h2 style='color: #333;'>Olá, $nome!</h2>
            <p>Suas solicitações de agendamento foram processadas:</p>
            
            $tabelas
            
            <hr style='margin-top: 30px; border: none; border-top: 1px solid #ddd;'>
            <p style='font-size: 12px; color: #666;'>
                Este é um e-mail automático. Por favor, não responda.
            </p>
        </body>
        </html>
        ";

        // Enviar email ÚNICO por usuário
        try {
            $result = enviar_notificacao(
                $email,
                $assunto,
                $corpo_email
            );
            error_log("Email enviado com sucesso para $email");
        } catch (Exception $e) {
            // Log mas não falha o processamento
            error_log("Falha ao enviar email para $email: " . $e->getMessage());
        }
    }

    echo json_encode([
        'sucesso' => true,
        'resultados' => $resultados,
        'total' => count($resultados)
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'sucesso' => false,
        'erro' => 'Erro ao processar: ' . $e->getMessage(),
        'arquivo' => $e->getFile(),
        'linha' => $e->getLine()
    ]);
}
?>
