<?php
require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';
require_once __DIR__ . '/../includes/bib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../painel_agendamentos.php');
    exit;
}

$base_url = get_base_url();
$redirect = $_SERVER['HTTP_REFERER'] ?? ($base_url . '/painel_agendamentos.php');

// CSRF
$csrf = $_POST['csrf_token'] ?? '';
if (empty($csrf) || $csrf !== ($_SESSION['csrf_token'] ?? '')) {
    set_flash('Token CSRF inválido.', 'danger');
    header('Location: ' . $redirect);
    exit;
}

$user_id = $_SESSION['id_usuario'] ?? 0;
if (!$user_id) {
    set_flash('Usuário não autenticado.', 'danger');
    header('Location: ' . $redirect);
    exit;
}

$nome = trim($_POST['nome_completo'] ?? '');
$senha = $_POST['senha'] ?? '';
$senha_confirm = $_POST['senha_confirm'] ?? '';

if (empty($nome)) {
    set_flash('O nome não pode ficar em branco.', 'danger');
    header('Location: ' . $redirect);
    exit;
}

try {
    // Atualiza nome (sempre)
    $sql = "UPDATE usuarios SET nome_completo = :nome WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':nome' => $nome, ':id' => $user_id]);

    // Atualiza senha se informada
    if (!empty($senha)) {
        if ($senha !== $senha_confirm) {
            set_flash('As senhas não coincidem.', 'danger');
            header('Location: ' . $redirect);
            exit;
        }
        if (strlen($senha) < 8) {
            set_flash('A senha deve ter no mínimo 8 caracteres.', 'danger');
            header('Location: ' . $redirect);
            exit;
        }
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $sql = "UPDATE usuarios SET senha_hash = :hash WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':hash' => $hash, ':id' => $user_id]);
    }

    // Trata upload de avatar (APENAS se enviado via formulário, não via AJAX)
    if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Erro no upload do arquivo.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new Exception('Arquivo muito grande. Máx 2MB.');
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/jpg' => 'jpg'];
        if (!isset($allowed[$mime])) throw new Exception('Formato de imagem não suportado. Use JPG ou PNG.');

        $ext = $allowed[$mime];
        $target_dir = __DIR__ . '/../assets/uploads/avatars';
        if (!is_dir($target_dir)) mkdir($target_dir, 0755, true);
        $target_path = $target_dir . '/' . $user_id . '.' . $ext;

        // Remove arquivos antigos com outras extensões
        foreach (['jpg','jpeg','png'] as $e) {
            $old = $target_dir . '/' . $user_id . "." . $e;
            if (file_exists($old) && $old !== $target_path) @unlink($old);
        }

        if (!move_uploaded_file($file['tmp_name'], $target_path)) {
            throw new Exception('Falha ao mover o arquivo enviado.');
        }
        
        // Adicionar cache buster
        $_SESSION['avatar_updated'] = time();
    }

    // Atualiza sessão com novo nome (para mostrar imediatamente)
    $_SESSION['nome_completo'] = $nome;
    set_flash('Perfil atualizado com sucesso.', 'success');
    header('Location: ' . $redirect);
    exit;

} catch (Exception $e) {
    error_log('update_profile error: ' . $e->getMessage());
    set_flash('Erro ao atualizar perfil: ' . $e->getMessage(), 'danger');
    header('Location: ' . $redirect);
    exit;
}
