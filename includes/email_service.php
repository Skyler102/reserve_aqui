<?php
// /includes/email_service.php
// Serviço de envio de e-mail via SendGrid API (HTTP direto, sem biblioteca)
// Fallback para mail() nativa

/**
 * Envia um e-mail usando a API HTTP do SendGrid (sem dependência de biblioteca).
 * Fallback para mail() nativa se SendGrid falhar.
 *
 * @param string $toEmail O e-mail do destinatário.
 * @param string $toName O nome do destinatário.
 * @param string $subject O assunto do e-mail.
 * @param string $htmlContent O conteúdo do e-mail em HTML.
 * @return bool True se o e-mail foi enviado com sucesso, false caso contrário.
 */
function send_email_sendgrid(string $toEmail, string $toName, string $subject, string $htmlContent): bool
{
    error_log('[email_service] ===== INICIANDO ENVIO =====');
    error_log('[email_service] Para: ' . $toEmail . ' | Nome: ' . $toName);
    
    // Sanitiza inputs básicos
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('[email_service] Email inválido: ' . $toEmail);
        return false;
    }

    // MÉTODO 1: Tenta SendGrid via API HTTP (sem biblioteca)
    if (defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== '' && SENDGRID_API_KEY !== 'SUA_API_KEY_AQUI') {
        error_log('[email_service] MÉTODO 1: Tentando SendGrid API (HTTP direto)...');
        $sendgrid_success = _send_via_sendgrid_http($toEmail, $toName, $subject, $htmlContent);
        if ($sendgrid_success) {
            error_log('[email_service] ✓ MÉTODO 1 SUCESSO: Email enviado via SendGrid');
            return true;
        }
        error_log('[email_service] ✗ MÉTODO 1 FALHOU');
    } else {
        error_log('[email_service] SendGrid não configurado, pulando método 1');
    }

    // MÉTODO 2: Tenta mail() nativa
    error_log('[email_service] MÉTODO 2: Tentando mail() nativa...');
    $mail_success = _send_via_mail($toEmail, $toName, $subject, $htmlContent);
    if ($mail_success) {
        error_log('[email_service] ✓ MÉTODO 2 SUCESSO: Email enviado via mail()');
        return true;
    }
    error_log('[email_service] ✗ MÉTODO 2 FALHOU');

    error_log('[email_service] ✗ TODOS OS MÉTODOS FALHARAM para: ' . $toEmail);
    return false;
}

/**
 * Envia e-mail via SendGrid API HTTP (usando curl ou file_get_contents).
 * Não requer biblioteca PHP - usa apenas chamadas HTTP diretas.
 */
function _send_via_sendgrid_http(string $toEmail, string $toName, string $subject, string $htmlContent): bool
{
    try {
        error_log('[email_service] [sendgrid_http] Iniciando...');
        
        // Verifica constantes
        if (!defined('SENDGRID_FROM_EMAIL') || !defined('SENDGRID_FROM_NAME')) {
            error_log('[email_service] [sendgrid_http] Constantes FROM não configuradas');
            return false;
        }
        
        if (!defined('SENDGRID_API_KEY') || empty(SENDGRID_API_KEY)) {
            error_log('[email_service] [sendgrid_http] API KEY não configurada');
            return false;
        }
        
        error_log('[email_service] [sendgrid_http] Constantes OK');
        
        // Monta o payload JSON
        $payload = [
            'personalizations' => [
                [
                    'to' => [
                        [
                            'email' => $toEmail,
                            'name'  => $toName ?: ''
                        ]
                    ],
                    'subject' => $subject
                ]
            ],
            'from' => [
                'email' => SENDGRID_FROM_EMAIL,
                'name'  => SENDGRID_FROM_NAME
            ],
            'content' => [
                [
                    'type'  => 'text/plain',
                    'value' => strip_tags($htmlContent)
                ],
                [
                    'type'  => 'text/html',
                    'value' => $htmlContent
                ]
            ]
        ];
        
        $json = json_encode($payload);
        error_log('[email_service] [sendgrid_http] Payload preparado');
        
        // Tenta enviar via curl se disponível
        if (function_exists('curl_init')) {
            error_log('[email_service] [sendgrid_http] Usando curl_init');
            return _sendgrid_curl($json);
        }
        
        // Fallback: tenta stream context
        if (function_exists('stream_context_create')) {
            error_log('[email_service] [sendgrid_http] Usando stream_context');
            return _sendgrid_stream($json);
        }
        
        error_log('[email_service] [sendgrid_http] Nenhum método de HTTP disponível');
        return false;
        
    } catch (Throwable $e) {
        error_log('[email_service] [sendgrid_http] Exceção: ' . $e->getMessage());
        return false;
    }
}

/**
 * Envia via CURL
 */
function _sendgrid_curl(string $json): bool
{
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.sendgrid.com/v3/mail/send');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . SENDGRID_API_KEY,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        error_log('[email_service] [curl] HTTP Code: ' . $http_code);
        
        if ($curl_error) {
            error_log('[email_service] [curl] Error: ' . $curl_error);
            return false;
        }
        
        // SendGrid retorna 202 para sucesso
        if ($http_code == 202) {
            error_log('[email_service] [curl] ✓ Sucesso (202)');
            return true;
        } elseif ($http_code >= 200 && $http_code < 300) {
            error_log('[email_service] [curl] ✓ Sucesso (status ' . $http_code . ')');
            return true;
        } else {
            error_log('[email_service] [curl] ✗ Erro (status ' . $http_code . '): ' . $response);
            return false;
        }
    } catch (Throwable $e) {
        error_log('[email_service] [curl] Exceção: ' . $e->getMessage());
        return false;
    }
}

/**
 * Envia via stream_context (file_get_contents com opções HTTP)
 */
function _sendgrid_stream(string $json): bool
{
    try {
        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => [
                    "Authorization: Bearer " . SENDGRID_API_KEY,
                    "Content-Type: application/json",
                    "Content-Length: " . strlen($json)
                ],
                'content' => $json,
                'timeout' => 10,
                'ignore_errors' => true
            ],
            'ssl' => [
                'verify_peer' => true
            ]
        ]);
        
        error_log('[email_service] [stream] Enviando via file_get_contents...');
        
        $response = @file_get_contents('https://api.sendgrid.com/v3/mail/send', false, $context);
        $http_code = 0;
        
        // Tenta extrair o código HTTP dos headers
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('/^HTTP\/[\d.]+\s+(\d+)/', $header, $matches)) {
                    $http_code = (int)$matches[1];
                    break;
                }
            }
        }
        
        error_log('[email_service] [stream] HTTP Code: ' . $http_code);
        
        if ($http_code == 202) {
            error_log('[email_service] [stream] ✓ Sucesso (202)');
            return true;
        } elseif ($http_code >= 200 && $http_code < 300) {
            error_log('[email_service] [stream] ✓ Sucesso (status ' . $http_code . ')');
            return true;
        } else {
            error_log('[email_service] [stream] ✗ Erro (status ' . $http_code . '): ' . $response);
            return false;
        }
    } catch (Throwable $e) {
        error_log('[email_service] [stream] Exceção: ' . $e->getMessage());
        return false;
    }
}

/**
 * Envia e-mail via função mail() nativa do PHP.
 */
function _send_via_mail(string $toEmail, string $toName, string $subject, string $htmlContent): bool
{
    try {
        error_log('[email_service] [mail] Iniciando...');
        
        // Verifica se function existe
        if (!function_exists('mail')) {
            error_log('[email_service] [mail] Função mail() não disponível');
            return false;
        }
        
        error_log('[email_service] [mail] mail() disponível');
        
        // Constrói "To"
        $to = (!empty($toName)) ? "$toName <$toEmail>" : $toEmail;
        error_log('[email_service] [mail] To: ' . $to);
        
        // Constrói headers
        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8" . "\r\n";
        $headers .= "From: " . (defined('SENDGRID_FROM_EMAIL') ? SENDGRID_FROM_EMAIL : 'noreply@sistema.local') . "\r\n";
        $headers .= "Reply-To: " . (defined('SENDGRID_FROM_EMAIL') ? SENDGRID_FROM_EMAIL : 'noreply@sistema.local') . "\r\n";
        
        error_log('[email_service] [mail] Headers preparados');
        
        // Envia
        $result = @mail($to, $subject, $htmlContent, $headers);
        
        if ($result) {
            error_log('[email_service] [mail] ✓ mail() retornou true');
            return true;
        } else {
            error_log('[email_service] [mail] ✗ mail() retornou false');
            return false;
        }
        
    } catch (Throwable $e) {
        error_log('[email_service] [mail] Exceção: ' . $e->getMessage());
        return false;
    }
}
?>

