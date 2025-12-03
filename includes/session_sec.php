<?php
// Secure session initializer: configures cookie params and starts session if needed
// Use this include at the top of any script that needs sessions.

// Determine if connection is secure (safe default false)
$secure = false;
if (isset($_SERVER['HTTPS']) && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    $secure = true;
} elseif (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) {
    $secure = true;
}

// Helper: safe header writer (skip if headers already sent or header() unavailable)
function _safe_header_write($str)
{
    if (!function_exists('headers_sent') || !function_exists('header')) return false;
    if (headers_sent()) {
        error_log('[session_sec] headers already sent, skipping: ' . $str);
        return false;
    }
    @header($str);
    return true;
}

// Security headers (minimal set, safe for most pages)
_safe_header_write('X-Frame-Options: SAMEORIGIN');
_safe_header_write('X-Content-Type-Options: nosniff');
_safe_header_write('Referrer-Policy: no-referrer-when-downgrade');
if ($secure) {
    // HSTS only when connection is HTTPS
    _safe_header_write('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Start session safely (guard for old PHP or disabled sessions)
if (function_exists('session_status')) {
    $sess_active = (session_status() === PHP_SESSION_ACTIVE);
} else {
    // Older PHP: assume not active
    $sess_active = false;
}

// Set cookie params (lifetime 0 = session cookie)
// NOTA: InfinityFree pode ter limitações - removemos 'domain' para melhor compatibilidade
if (function_exists('session_set_cookie_params')) {
    if (defined('PHP_VERSION_ID') && PHP_VERSION_ID >= 70300) {
        // use array form when available
        try {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        } catch (Throwable $e) {
            error_log('[session_sec] session_set_cookie_params(array) failed: ' . $e->getMessage());
        }
    } else {
        // Fallback para PHP < 7.3: usa assinatura antiga
        try {
            session_set_cookie_params(0, '/', '', $secure, true);
        } catch (Throwable $e) {
            error_log('[session_sec] session_set_cookie_params() fallback failed: ' . $e->getMessage());
        }
    }
} else {
    error_log('[session_sec] session_set_cookie_params not available on this PHP build');
}

if (!$sess_active) {
    if (function_exists('session_start')) {
        try {
            @session_start();
        } catch (Throwable $e) {
            error_log('[session_sec] session_start failed: ' . $e->getMessage());
        }
    } else {
        error_log('[session_sec] session_start not available on this PHP build');
    }
}

// Prevent caching of secure pages
if ((function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['id_usuario'])) || (!function_exists('session_status') && isset($_SESSION['id_usuario']))) {
    _safe_header_write('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    _safe_header_write('Pragma: no-cache');
    _safe_header_write('Expires: 0');
}

// Ensure we have a CSRF token available
if (!isset($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
    // Generate token with best available entropy functions
    $token = null;
    if (function_exists('random_bytes')) {
        try {
            $token = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            error_log('[session_sec] random_bytes failed: ' . $e->getMessage());
            $token = null;
        }
    }
    if ($token === null && function_exists('openssl_random_pseudo_bytes')) {
        try {
            $token = bin2hex(openssl_random_pseudo_bytes(32));
        } catch (Throwable $e) {
            error_log('[session_sec] openssl_random_pseudo_bytes failed: ' . $e->getMessage());
            $token = null;
        }
    }
    if ($token === null) {
        // Último fallback: gera token usando tempo + mt_rand
        $token = bin2hex(pack('N', time() + mt_rand())) . bin2hex(pack('N', mt_rand())) . bin2hex(pack('N', mt_rand()));
    }
    $_SESSION['csrf_token'] = $token;
    // Log para debug (parcial)
    if (function_exists('error_log')) {
        error_log('[session_sec] CSRF token gerado: ' . substr($_SESSION['csrf_token'], 0, 10) . '...');
    }

    // Armazena também em cookie (double-submit cookie) para compatibilidade com hosts que
    // não preservam sessões entre requests. 'httponly' deve ser false para leitura por JS.
    if (function_exists('setcookie')) {
        $cookieOptions = [
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax'
        ];
        if (defined('PHP_VERSION_ID') && PHP_VERSION_ID >= 70300) {
            try {
                setcookie('csrf_token', $_SESSION['csrf_token'], $cookieOptions);
            } catch (Throwable $e) {
                error_log('[session_sec] setcookie(options) failed: ' . $e->getMessage());
            }
        } else {
            try {
                setcookie('csrf_token', $_SESSION['csrf_token'], 0, '/', '', $secure, false);
            } catch (Throwable $e) {
                error_log('[session_sec] setcookie(fallback) failed: ' . $e->getMessage());
            }
        }
    } else {
        // As a last resort, expose token to $_COOKIE so application JS that checks $_COOKIE
        // can still find it (useful if setcookie fails silently on host).
        $_COOKIE['csrf_token'] = $_SESSION['csrf_token'];
        error_log('[session_sec] setcookie not available; token placed into $_COOKIE as fallback');
    }
}

// Compatibilidade: normalizar mensagens legadas para o formato único $_SESSION['flash']
// Aceita chaves antigas: 'mensagem' + 'mensagem_tipo' | 'tipo_mensagem', 'erro_login', 'login_error', 'register_error'
if (!isset($_SESSION['flash'])) {
    $flashMsg = null;
    $flashType = null;

    if (isset($_SESSION['mensagem'])) {
        $flashMsg = $_SESSION['mensagem'];
        // procurar tipo nas duas chaves usadas no projeto
        if (isset($_SESSION['mensagem_tipo'])) {
            $flashType = $_SESSION['mensagem_tipo'];
        } elseif (isset($_SESSION['tipo_mensagem'])) {
            $flashType = $_SESSION['tipo_mensagem'];
        }
    } elseif (isset($_SESSION['erro_login'])) {
        $flashMsg = $_SESSION['erro_login'];
        $flashType = 'danger';
    } elseif (isset($_SESSION['login_error'])) {
        $flashMsg = $_SESSION['login_error'];
        $flashType = 'danger';
    } elseif (isset($_SESSION['register_error'])) {
        $flashMsg = $_SESSION['register_error'];
        $flashType = 'danger';
    } elseif (isset($_SESSION['register_success'])) {
        $flashMsg = $_SESSION['register_success'];
        $flashType = 'success';
    }

    if ($flashMsg !== null) {
        // Normaliza tipos comuns
        $t = strtolower((string)($flashType ?? 'info'));
        if (in_array($t, ['error', 'erro', 'danger', 'dangero'], true)) $t = 'danger';
        if (in_array($t, ['success', 'sucesso'], true)) $t = 'success';
        if (in_array($t, ['warning', 'warn'], true)) $t = 'warning';
        if (in_array($t, ['info', 'information'], true)) $t = 'info';

        $_SESSION['flash'] = ['message' => $flashMsg, 'type' => $t];

        // Limpa chaves antigas para evitar dupla exibição
        unset($_SESSION['mensagem'], $_SESSION['mensagem_tipo'], $_SESSION['tipo_mensagem']);
        unset($_SESSION['erro_login'], $_SESSION['login_error'], $_SESSION['register_error']);
    }
}

// ======================================================================
// 🗑️ LIMPEZA AUTOMÁTICA DE AGENDAMENTOS EXPIRADOS
// ======================================================================
// Incluir e executar a função de limpeza de agendamentos expirados
require_once __DIR__ . '/limpar_agendamentos_expirados.php';

// Executar a limpeza apenas se a conexão PDO estiver disponível
if (isset($pdo)) {
    limpar_agendamentos_expirados();
}

?>
