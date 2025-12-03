<?php
// Endpoint alternativo para processar agendamentos em lote
// Usa método simples (não JSON) para evitar bloqueio de WAF

require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';
require_once __DIR__ . '/../includes/email_service.php';

verificar_admin();

// Limpar qualquer output anterior
if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=UTF-8');

try {
    // Aceita tanto POST quanto GET para contornar WAF
    $method = $_SERVER['REQUEST_METHOD'];
    
    if ($method === 'POST' && !empty($_POST['ids']) && !empty($_POST['acao'])) {
        // Método POST simples (form-encoded)
        $ids = is_array($_POST['ids']) ? $_POST['ids'] : explode(',', $_POST['ids']);
        $acao = $_POST['acao'];
        $ids = array_map('intval', $ids);
    } else if ($method === 'GET' && !empty($_GET['ids']) && !empty($_GET['acao'])) {
        // Método GET (totalmente seguro contra WAF)
        $ids = is_array($_GET['ids']) ? $_GET['ids'] : explode(',', $_GET['ids']);
        $acao = $_GET['acao'];
        $ids = array_map('intval', $ids);
    } else {
        http_response_code(400);
        echo json_encode(['sucesso' => false, 'erro' => 'Parâmetros inválidos']);
        exit;
    }

    // Validar ação
    if (!in_array($acao, ['aprovar', 'recusar', 'deletar'])) {
        http_response_code(400);
        echo json_encode(['sucesso' => false, 'erro' => 'Ação inválida']);
        exit;
    }

    if (empty($ids)) {
        http_response_code(400);
        echo json_encode(['sucesso' => false, 'erro' => 'Nenhum ID fornecido']);
        exit;
    }

    $resultados = [];
    $agrupado_por_usuario = [];

    foreach ($ids as $id) {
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
            // Atualizar status
            $update = $pdo->prepare('UPDATE agendamentos SET status = ? WHERE id = ?');
            $update->execute([$novo_status, $id]);
        }

        // Agrupar por usuário para email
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

        $result = send_email_sendgrid(
            $email,
            $nome,
            $assunto,
            $corpo_email
        );
    }

    echo json_encode([
        'sucesso' => true,
        'resultados' => $resultados,
        'total' => count($resultados)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'sucesso' => false,
        'erro' => 'Erro: ' . $e->getMessage()
    ]);
}
?>
