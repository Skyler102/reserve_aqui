<?php
/**
 * Diagnosticador de Email - Use isso para testar o envio de email
 * URL: https://seu-site.com/diag_email.php
 * 
 * REMOVA ESTE ARQUIVO APÓS DIAGNOSTICAR (por segurança)
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Diagnóstico de Email</h2>";

// 1. Verifica configurações
echo "<h3>1. Configurações</h3>";
require_once __DIR__ . '/includes/db_conexao.php';

echo "SENDGRID_API_KEY definida: " . (defined('SENDGRID_API_KEY') ? 'SIM' : 'NÃO') . "<br>";
echo "SENDGRID_FROM_EMAIL: " . (defined('SENDGRID_FROM_EMAIL') ? SENDGRID_FROM_EMAIL : 'NÃO DEFINIDO') . "<br>";
echo "SENDGRID_FROM_NAME: " . (defined('SENDGRID_FROM_NAME') ? SENDGRID_FROM_NAME : 'NÃO DEFINIDO') . "<br>";

// 2. Testa autoload
echo "<h3>2. Autoload SendGrid</h3>";
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    echo "Autoload carregado: OK<br>";
    echo "Classe Mail disponível: " . (class_exists('\SendGrid\Mail\Mail') ? 'SIM' : 'NÃO') . "<br>";
} else {
    echo "Arquivo autoload não encontrado!<br>";
}

// 3. Testa função mail()
echo "<h3>3. Função mail() nativa</h3>";
echo "mail() disponível: " . (function_exists('mail') ? 'SIM' : 'NÃO') . "<br>";

// 4. Tenta enviar um email de teste
echo "<h3>4. Teste de Envio</h3>";

require_once __DIR__ . '/includes/email_service.php';

$email_teste = 'test@example.com';
$nome_teste = 'Teste';
$assunto_teste = 'Teste de Email - ' . date('Y-m-d H:i:s');
$msg_teste = '<p>Este é um email de teste do seu sistema de reservas.</p>';

echo "Tentando enviar para: $email_teste<br>";

$resultado = send_email_sendgrid($email_teste, $nome_teste, $assunto_teste, $msg_teste);
echo "Resultado: " . ($resultado ? 'SUCESSO' : 'FALHA') . "<br>";

// 5. Mostra erro log
echo "<h3>5. Error Log Recentes</h3>";
$error_log = __DIR__ . '/error.log';
if (file_exists($error_log)) {
    $linhas = array_slice(file($error_log, FILE_IGNORE_NEW_LINES), -10);
    echo "<pre>";
    foreach ($linhas as $linha) {
        echo htmlspecialchars($linha) . "\n";
    }
    echo "</pre>";
} else {
    echo "Arquivo error.log não encontrado.<br>";
}

echo "<hr>";
echo "<p><strong>⚠️ REMOVA ESTE ARQUIVO APÓS DIAGNOSTICAR (arquivo: diag_email.php)</strong></p>";
?>
