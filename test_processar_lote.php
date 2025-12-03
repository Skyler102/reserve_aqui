<?php
// Garantir JSON desde o início
if (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/json');

// Handler global
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    http_response_code(500);
    echo json_encode(['tipo' => 'ERRO', 'mensagem' => $errstr, 'arquivo' => $errfile, 'linha' => $errline]);
    exit;
});

set_exception_handler(function($e) {
    http_response_code(500);
    echo json_encode(['tipo' => 'EXCEÇÃO', 'mensagem' => $e->getMessage(), 'arquivo' => $e->getFile(), 'linha' => $e->getLine()]);
    exit;
});

// Test includes
$result = ['testes' => []];

try {
    require_once __DIR__ . '/includes/session_sec.php';
    $result['testes'][] = 'session_sec OK';
} catch (Throwable $e) {
    $result['erro'] = 'session_sec: ' . $e->getMessage();
    echo json_encode($result);
    exit;
}

try {
    require_once __DIR__ . '/includes/db_conexao.php';
    $result['testes'][] = 'db_conexao OK';
} catch (Throwable $e) {
    $result['erro'] = 'db_conexao: ' . $e->getMessage();
    echo json_encode($result);
    exit;
}

try {
    require_once __DIR__ . '/includes/bib.php';
    $result['testes'][] = 'bib OK';
} catch (Throwable $e) {
    $result['erro'] = 'bib: ' . $e->getMessage();
    echo json_encode($result);
    exit;
}

try {
    require_once __DIR__ . '/includes/email_service.php';
    $result['testes'][] = 'email_service OK';
} catch (Throwable $e) {
    $result['erro'] = 'email_service: ' . $e->getMessage();
    echo json_encode($result);
    exit;
}

$result['status'] = 'TODOS OS INCLUDES CARREGADOS COM SUCESSO';
echo json_encode($result);
?>
