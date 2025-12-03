<?php
// /scripts/upload_avatar.php
// Upload de avatar com suporte a AJAX e Crop

require_once __DIR__ . '/../includes/session_sec.php';
require_once __DIR__ . '/../includes/db_conexao.php';

// Prevenir cache HTTP
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Content-Type: application/json');

try {
    $user_id = $_SESSION['id_usuario'] ?? 0;
    if (!$user_id) {
        throw new Exception('Usuário não autenticado.');
    }

    // Verifica CSRF token
    $csrf = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (empty($csrf) || $csrf !== ($_SESSION['csrf_token'] ?? '')) {
        throw new Exception('Token CSRF inválido.');
    }

    // Se é crop de base64 - SALVAR A IMAGEM FINAL
    if (!empty($_POST['crop_data'])) {
        error_log("Avatar crop iniciado para usuário: {$user_id}");
        
        $crop_data = $_POST['crop_data'];
        error_log("Crop data length: " . strlen($crop_data));
        
        // Decodificar base64 - versão mais robusta
        // Formato esperado: data:image/[mime];base64,[dados]
        if (strpos($crop_data, 'data:image/') !== 0) {
            error_log("Erro: crop_data não começa com 'data:image/'");
            throw new Exception('Formato de imagem inválido. Não é um data URL válido.');
        }
        
        // Extrair a parte base64
        $parts = explode(',', $crop_data, 2);
        if (count($parts) !== 2) {
            error_log("Erro: crop_data não contém vírgula separadora");
            throw new Exception('Formato de imagem inválido. Data URL malformado.');
        }
        
        $header = $parts[0]; // "data:image/jpeg;base64"
        $encoded = $parts[1]; // dados base64
        
        // Extrair MIME type do header
        if (!preg_match('/^data:image\/([a-z0-9+]+);base64$/i', $header, $matches)) {
            error_log("Erro: header inválido: {$header}");
            throw new Exception('Formato de imagem inválido. Header inválido.');
        }
        
        $mime_type = strtolower($matches[1]);
        error_log("MIME type extraído: {$mime_type}");
        
        // Decodificar base64
        $image_data = base64_decode($encoded, true);
        
        if ($image_data === false || empty($image_data)) {
            error_log("Erro: base64_decode falhou. Encoded length: " . strlen($encoded));
            throw new Exception('Falha ao decodificar imagem (base64 inválido ou vazio).');
        }
        
        error_log("Imagem decodificada com sucesso. Tamanho: " . strlen($image_data) . " bytes");

        // Determinar extensão
        $ext_map = ['jpeg' => 'jpg', 'jpg' => 'jpg', 'png' => 'png'];
        $ext = $ext_map[$mime_type] ?? 'jpg';
        
        // Preparar diretório
        $target_dir = __DIR__ . '/../assets/uploads/avatars';
        if (!is_dir($target_dir)) {
            if (!mkdir($target_dir, 0755, true)) {
                throw new Exception('Falha ao criar diretório de avatars.');
            }
        }
        
        $target_path = $target_dir . '/' . $user_id . '.' . $ext;
        error_log("Caminho alvo: {$target_path}");
        
        // Remover avatar antigo com QUALQUER extensão
        foreach (['jpg', 'jpeg', 'png'] as $e) {
            $old_path = $target_dir . '/' . $user_id . '.' . $e;
            if (file_exists($old_path)) {
                if (!@unlink($old_path)) {
                    error_log("Aviso: Não foi possível remover avatar antigo: {$old_path}");
                } else {
                    error_log("Avatar antigo removido: {$old_path}");
                }
            }
        }
        
        // Salvar imagem recortada
        $bytes_written = file_put_contents($target_path, $image_data);
        if ($bytes_written === false) {
            throw new Exception('Falha ao salvar arquivo de avatar.');
        }
        
        error_log("Avatar salvo com sucesso: {$target_path} ({$bytes_written} bytes)");
        
        // Validar se arquivo foi criado
        if (!file_exists($target_path)) {
            throw new Exception('Arquivo não foi criado no servidor.');
        }
        
        // Validar tamanho mínimo
        $file_size = filesize($target_path);
        error_log("Tamanho do arquivo salvo: {$file_size} bytes");
        if ($file_size < 100) {
            error_log("Erro: arquivo muito pequeno, possivelmente corrompido");
            throw new Exception('Imagem muito pequena ou corrompida.');
        }
        
        // Tentar otimizar com GD se disponível
        if (extension_loaded('gd')) {
            try {
                // Validar que é uma imagem real
                $image_info = @getimagesize($target_path);
                if ($image_info === false) {
                    error_log("Aviso: getimagesize falhou, pulando otimização");
                } else {
                    list($width, $height) = $image_info;
                    error_log("Imagem dimensions (getimagesize): {$width}x{$height}");
                    
                    // Se imagem é grande, redimensionar para máx 500x500
                    if ($width > 500 || $height > 500) {
                        if ($mime_type === 'png') {
                            $image = @imagecreatefrompng($target_path);
                        } else {
                            $image = @imagecreatefromjpeg($target_path);
                        }
                        
                        if ($image) {
                            $new_width = min(500, $width);
                            $new_height = min(500, $height);
                            
                            $resized = imagecreatetruecolor($new_width, $new_height);
                            imagecopyresampled($resized, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
                            
                            if ($mime_type === 'png') {
                                imagepng($resized, $target_path, 9);
                            } else {
                                imagejpeg($resized, $target_path, 90);
                            }
                            imagedestroy($resized);
                            imagedestroy($image);
                            error_log("Imagem redimensionada e otimizada para: {$new_width}x{$new_height}");
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("GD optimization warning (não crítico): " . $e->getMessage());
                // Não falhar se otimização falhar
            }
        }

        // Adicionar timestamp para forçar cache invalidation
        $base_url = get_base_url();
        $timestamp = time();
        $cache_buster = md5(time() . mt_rand()); // ID único para cada crop
        $avatar_url = $base_url . '/assets/uploads/avatars/' . $user_id . '.' . $ext . '?t=' . $timestamp . '&cb=' . $cache_buster;
        
        // Debug: log da URL gerada
        error_log("Avatar URL gerada: {$avatar_url}");
        error_log("Base URL: {$base_url}");
        error_log("Arquivo salvo em: {$target_path}");
        error_log("Arquivo existe: " . (file_exists($target_path) ? 'SIM' : 'NÃO'));
        
        echo json_encode([
            'success' => true,
            'mensagem' => 'Avatar atualizado com sucesso!',
            'avatar_url' => $avatar_url,
            'timestamp' => $timestamp,
            'cache_buster' => $cache_buster,
            'file' => $target_path
        ]);
        exit;
    }
    
    // Se é upload de arquivo inicial - APENAS VALIDAR
    if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
        throw new Exception('Nenhum arquivo enviado.');
    }

    $file = $_FILES['avatar'];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $err_codes = [
            1 => 'Arquivo excede max_upload_filesize do PHP',
            2 => 'Arquivo excede MAX_FILE_SIZE do formulário',
            3 => 'Upload interrompido',
            4 => 'Nenhum arquivo enviado',
            6 => 'Pasta temporária não existe',
            7 => 'Falha ao escrever arquivo',
            8 => 'Extensão PHP interrompeu o upload'
        ];
        $msg = $err_codes[$file['error']] ?? 'Erro desconhecido';
        throw new Exception('Erro no upload: ' . $msg);
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception('Arquivo muito grande. Máximo 5MB.');
    }

    // Validar MIME type com múltiplas estratégias
    $mime = null;
    
    // Estratégia 1: finfo_file (mais confiável)
    if (function_exists('finfo_file')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            error_log("MIME (finfo): {$mime}");
        }
    }
    
    // Estratégia 2: getimagesize (backup)
    if (!$mime || substr($mime, 0, 5) !== 'image') {
        $image_info = @getimagesize($file['tmp_name']);
        if ($image_info !== false) {
            $mime = $image_info['mime'];
            error_log("MIME (getimagesize): {$mime}");
        }
    }
    
    // Estratégia 3: extension do arquivo (último recurso)
    if (!$mime) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mime_map[$ext] ?? null;
        error_log("MIME (extension): {$mime}");
    }
    
    // Validar que é uma imagem
    $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];
    if (!$mime || !in_array($mime, $allowed_mimes)) {
        error_log("MIME rejeitado: {$mime}");
        throw new Exception('Arquivo não é uma imagem válida. Use JPEG ou PNG.');
    }

    error_log("Upload validado para usuário {$user_id}: MIME={$mime}, Size=" . $file['size']);

    // ✅ RETORNAR O PREVIEW EM BASE64 DIRETO (não salvar arquivo temporário)
    $file_contents = file_get_contents($file['tmp_name']);
    if ($file_contents === false) {
        throw new Exception('Falha ao ler arquivo.');
    }
    
    if (empty($file_contents)) {
        throw new Exception('Arquivo está vazio.');
    }
    
    $base64_preview = 'data:' . $mime . ';base64,' . base64_encode($file_contents);
    
    error_log("Base64 preview criado com sucesso. Tamanho: " . strlen($base64_preview) . " chars");
    
    echo json_encode([
        'success' => true,
        'preview_url' => $base64_preview,
        'mensagem' => 'Imagem carregada. Agora recorte conforme desejado.'
    ]);
    exit;

} catch (Exception $e) {
    error_log('upload_avatar error: ' . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

// Helper function
function get_base_url() {
    // Se $BASE_URL já foi definida em bib.php/config, usar isso
    if (defined('BASE_URL_DEFINED')) {
        return BASE_URL_DEFINED;
    }
    
    $script_dir = dirname($_SERVER['SCRIPT_NAME']);
    $basename = basename($script_dir);
    
    // Se estamos em /scripts ou /registro, sobe um nível
    if ($basename === 'scripts' || $basename === 'registro') {
        $base = dirname($script_dir);
        return $base === '/' || $base === '\\' ? '' : $base;
    }
    
    return $script_dir === '/' ? '' : $script_dir;
}
?>
