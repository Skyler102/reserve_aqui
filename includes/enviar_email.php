<?php

// Inclui o serviço de e-mail da SendGrid e a conexão com o banco (onde as chaves da API estão)
require_once __DIR__ . '/db_conexao.php';
require_once __DIR__ . '/email_service.php';

/**
 * Função unificada para enviar e-mails.
 * Agora utiliza o serviço da SendGrid, que é mais confiável em hospedagens como a InfinityFree.
 *
 * @param string $destinatarioEmail E-mail do destinatário.
 * @param string $destinatarioNome Nome do destinatário (pode ser uma string vazia).
 * @param string $assunto Assunto do e-mail.
 * @param string $mensagem Corpo do e-mail em HTML.
 * @return bool True se o e-mail foi enviado com sucesso, false caso contrário.
 */
function enviarEmail(string $destinatarioEmail, string $destinatarioNome, string $assunto, string $mensagem): bool 
{
    // Chama a função do serviço da SendGrid que já está configurada no seu projeto.
    // A função send_email_sendgrid já possui tratamento de erro e logs.
    return send_email_sendgrid($destinatarioEmail, $destinatarioNome, $assunto, $mensagem);
}
