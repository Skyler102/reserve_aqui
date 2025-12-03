<?php
// Debug simples - escreve em arquivo
$output = "Test: " . date('Y-m-d H:i:s') . "\n";
$output .= "PHP Version: " . phpversion() . "\n";
$output .= "Curl exists: " . (function_exists('curl_init') ? 'SIM' : 'NÃO') . "\n";
$output .= "Stream context: " . (function_exists('stream_context_create') ? 'SIM' : 'NÃO') . "\n";

file_put_contents(__DIR__ . '/debug.log', $output, FILE_APPEND);

header('Content-Type: text/plain');
echo "Teste gravado em debug.log\n";
echo $output;
?>
