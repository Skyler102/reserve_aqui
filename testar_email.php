<?php
require 'includes/enviar_email.php';

if (enviarEmail('seuemaildestino@gmail.com', 'Teste de e-mail', '<p>Funcionou!</p>')) {
    echo "✅ E-mail enviado com sucesso!";
} else {
    echo "❌ Falha ao enviar e-mail.";
}
