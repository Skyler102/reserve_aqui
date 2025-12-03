<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

$token = isset($_GET['token']) ? trim($_GET['token']) : '';
if (empty($token)) {
    set_flash('Token inválido ou expirado.', 'danger');
    header('Location: login.php');
    exit();
}

// Verifica token no banco
$stmt = $pdo->prepare('SELECT email, expires_at FROM password_resets WHERE token = ? LIMIT 1');
$stmt->execute([$token]);
$row = $stmt->fetch();
if (!$row) {
    set_flash('Token inválido ou expirado.', 'danger');
    header('Location: login.php');
    exit();
}

// Verifica expiração
if (strtotime($row['expires_at']) < time()) {
    // Remove token expirado
    $del = $pdo->prepare('DELETE FROM password_resets WHERE token = ?');
    $del->execute([$token]);
    set_flash('O link expirou. Solicite um novo link.', 'warning');
    header('Location: esqueci_senha.php');
    exit();
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <link rel="shortcut icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <link rel="icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redefinir senha - Reserve Aqui</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../registro/global.css">
</head>
<body>

    <main class="conteudo-principal">
        <div class="container-login">
            <div class="secao-info">
                <img src="../assets/logos/reserve_aqui_logo2.png" alt="Logo Reserve Aqui" class="logo-imagem">
                <p class="slogan">
                    A plataforma definitiva para a gestão e controle de reservas, simplificando o acesso e otimizando o uso dos recursos. <br>
                </p>
                <div class="container-ilustracao">
                    <img src="../assets/ilustracao.png" alt="Ilustração" class="ilustracao">
                </div>
            </div>

            <div class="container-formulario">
                <img src="../assets/logos/reserve_aqui_logo2.png" alt="Logo Reserve Aqui" class="logo-movel">
                
                <div class="formulario-login">
                    <h2>Redefinir senha</h2>
                    <p class="subtitulo-form">Digite sua nova senha abaixo.</p>
                    
                    <?php render_flash(); ?>

                    <form action="scripts/reset_password.php" method="post" autocomplete="off">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="grupo-input mb-3">
                            <label for="password" class="rotulo-campo">Nova senha</label>
                            <input type="password" name="password" id="password" class="campo-input" required minlength="8">
                        </div>

                        <div class="grupo-input mb-3">
                            <label for="password_confirm" class="rotulo-campo">Confirme a nova senha</label>
                            <input type="password" name="password_confirm" id="password_confirm" class="campo-input" required minlength="8">
                        </div>

                        <button type="submit" class="botao-acessar">Alterar senha</button>
                    </form>

                    <a href="login.php" class="link-alternativo">Voltar ao login</a>
                </div>
            </div>
        </div>
    </main>

    <footer class="rodape-pagina">
        <span><a href="../login_gerador.php" id="link-instituto" style="color:inherit; text-decoration:none;"><span><i class="far fa-copyright"></i> 2025 Reserve Aqui - Desenvolvido por VeredaTech</span>
    </footer>

</body>
</html>
