<?php
/**
 * TESTE DE EMAIL SEM DEPENDÊNCIA DE BANCO DE DADOS
 * URL: https://seu-site.com/test_email_simple.php
 * 
 * REMOVA ESTE ARQUIVO APÓS DIAGNOSTICAR!
 */

header('Content-Type: text/html; charset=utf-8');
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Define as constantes direto aqui (sem carregar db_conexao.php)
define('SENDGRID_API_KEY', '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');
define('SENDGRID_FROM_EMAIL', 'contato.veredatech@gmail.com');
define('SENDGRID_FROM_NAME', 'Sistema de Reservas VeredaTech');

echo "<h1>TESTE DE EMAIL - SENDGRID</h1>";
echo "<hr>";

// ===== 1. Verifica autoload =====
echo "<h2>1. Verificando SendGrid Library</h2>";
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo "<p style='color:red;'>[ERRO] Arquivo não encontrado: $autoload</p>";
    die();
}

require_once $autoload;
echo "<p style='color:green;'>[OK] Autoload carregado</p>";

if (!class_exists('\SendGrid\Mail\Mail')) {
    echo "<p style='color:red;'>[ERRO] Classe SendGrid\\Mail\\Mail não encontrada</p>";
    die();
}
echo "<p style='color:green;'>[OK] Classe SendGrid\\Mail\\Mail disponível</p>";

// ===== 2. Carrega email_service =====
echo "<h2>2. Carregando email_service.php</h2>";
try {
    require_once __DIR__ . '/includes/email_service.php';
    echo "<p style='color:green;'>[OK] email_service.php carregado</p>";
} catch (Throwable $e) {
    echo "<p style='color:red;'>[ERRO] " . htmlspecialchars($e->getMessage()) . "</p>";
    die();
}

// ===== 3. Teste de envio =====
echo "<h2>3. Teste de Envio via send_email_sendgrid()</h2>";

$teste_email = 'seu-email@example.com';  // MUDE ISSO para seu email real
$teste_nome = 'Teste';
$teste_assunto = 'Teste de Email - ' . date('Y-m-d H:i:s');
$teste_msg = '<h3>Teste de Email</h3><p>Se você receber este email, SendGrid está funcionando!</p>';

echo "<pre style='background: #f0f0f0; padding: 10px;'>";
echo "Tentando enviar para: $teste_email\n";
echo "Assunto: $teste_assunto\n";
echo "</pre>";

// Limpa log anterior
$log_file = __DIR__ . '/error.log';
if (file_exists($log_file)) {
    $log_size = filesize($log_file);
    echo "<p>Tamanho do log antes: $log_size bytes</p>";
}

// Envia
$resultado = send_email_sendgrid($teste_email, $teste_nome, $teste_assunto, $teste_msg);

echo "<h3>Resultado: " . ($resultado ? "<span style='color:green;'>SUCESSO</span>" : "<span style='color:red;'>FALHA</span>") . "</h3>";

// ===== 4. Mostra logs =====
echo "<h2>4. Logs de Erro</h2>";
if (file_exists($log_file)) {
    $linhas = array_slice(file($log_file, FILE_IGNORE_NEW_LINES), -30);
    echo "<pre style='background: #f5f5f5; padding: 10px; max-height: 500px; overflow: auto;'>";
    foreach ($linhas as $linha) {
        if (strpos($linha, '[email_service]') !== false || strpos($linha, 'SendGrid') !== false || strpos($linha, 'Exception') !== false) {
            echo "<span style='color: #c00;'>" . htmlspecialchars($linha) . "</span>\n";
        } else {
            echo htmlspecialchars($linha) . "\n";
        }
    }
    echo "</pre>";
} else {
    echo "<p>Nenhum arquivo de log encontrado</p>";
}

echo "<hr>";
echo "<p><strong style='color:red;'>⚠️ REMOVA ESTE ARQUIVO APÓS DIAGNOSTICAR: test_email_simple.php</strong></p>";
?>
