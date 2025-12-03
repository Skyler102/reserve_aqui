<?php
/**
 * Teste simples de email - Não depende do banco de dados
 * Use isso para verificar rapidamente se SendGrid funciona
 */

// Define as configurações aqui (sem precisar do db_conexao.php)
define('SENDGRID_API_KEY', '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');
define('SENDGRID_FROM_EMAIL', 'contato.veredatech@gmail.com');
define('SENDGRID_FROM_NAME', 'Sistema de Reservas VeredaTech');

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Teste de Email SendGrid</h2>";

// Testa se o autoload existe
echo "<h3>1. Verificando SendGrid Library</h3>";
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo "[FAIL] Autoload não encontrado em: $autoload<br>";
    exit;
}
require_once $autoload;
echo "[OK] Autoload carregado<br>";

// Verifica se a classe existe
if (!class_exists('\SendGrid\Mail\Mail')) {
    echo "[FAIL] Classe SendGrid\Mail\Mail não encontrada<br>";
    exit;
}
echo "[OK] Classe SendGrid\Mail\Mail disponível<br>";

// Verifica configurações
echo "<h3>2. Configurações</h3>";
echo "[OK] SENDGRID_API_KEY: " . substr(SENDGRID_API_KEY, 0, 10) . "...<br>";
echo "[OK] FROM_EMAIL: " . SENDGRID_FROM_EMAIL . "<br>";
echo "[OK] FROM_NAME: " . SENDGRID_FROM_NAME . "<br>";

// Testa envio
echo "<h3>3. Teste de Envio</h3>";
try {
    $email = new \SendGrid\Mail\Mail();
    $email->setFrom(SENDGRID_FROM_EMAIL, SENDGRID_FROM_NAME);
    $email->setSubject('Teste de Email - ' . date('Y-m-d H:i:s'));
    $email->addTo('test@example.com', 'Teste');
    $email->addContent("text/html", '<p>Este é um email de teste.</p>');
    
    $sendgrid = new \SendGrid(SENDGRID_API_KEY);
    $response = $sendgrid->send($email);
    
    $status = $response->statusCode();
    echo "Status Code: $status<br>";
    
    if ($status == 202) {
        echo "[OK] Email enviado com sucesso (status 202)!<br>";
    } else {
        echo "[FAIL] Erro: Status $status<br>";
        echo "Response Body: " . $response->body() . "<br>";
    }
} catch (Throwable $e) {
    echo "[FAIL] Exceção: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
}

echo "<h3>4. Função mail() nativa</h3>";
echo "mail() disponível: " . (function_exists('mail') ? '[OK] SIM' : '[FAIL] NÃO') . "<br>";

?>
