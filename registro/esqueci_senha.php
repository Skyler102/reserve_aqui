<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/bib.php';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <link rel="shortcut icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <link rel="icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Esqueceu a senha - Reserve Aqui</title>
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
                    <h2>Esqueceu a senha?</h2>
                    <p class="subtitulo-form">Informe seu email para receber o link de redefinição.</p>
                    
                    <?php render_flash(); ?>

                    <form action="scripts/request_reset.php" method="post" autocomplete="off">
                        <div class="grupo-input mb-3">
                            <label for="email" class="rotulo-campo">Email</label>
                            <input type="email" name="email" class="campo-input" id="email" required>
                        </div>

                        <button type="submit" class="botao-acessar">Enviar link de redefinição</button>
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
