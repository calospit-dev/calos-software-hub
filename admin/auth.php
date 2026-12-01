<?php
/**
 * ======================================================================
 * Calos Software Hub — Middleware Autenticazione & Sicurezza Admin
 * ======================================================================
 */

require_once __DIR__ . '/../config/database.php';

function is_authenticated(): bool {
    return isset($_SESSION['csh_logged_in']) && $_SESSION['csh_logged_in'] === true;
}

function require_auth(): void {
    if (!is_authenticated()) {
        header('Location: ' . get_base_url() . '/admin/login.php');
        exit;
    }
}

// Recupera i dati dell'utente autenticato dal database
function get_auth_user(): ?array {
    if (!is_authenticated()) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $db = get_db();
        $userId = $_SESSION['csh_user_id'] ?? 0;
        if ($userId > 0) {
            $stmt = $db->prepare("SELECT id, username, email, created_at FROM csh_users WHERE id = :id");
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch() ?: null;
        } else {
            // Fallback per username
            $username = $_SESSION['csh_user'] ?? ADMIN_DEFAULT_USER;
            $stmt = $db->prepare("SELECT id, username, email, created_at FROM csh_users WHERE username = :u");
            $stmt->execute([':u' => $username]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

// Generazione e validazione Token CSRF
function get_csrf_token(): string {
    if (empty($_SESSION['csh_csrf_token'])) {
        $_SESSION['csh_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csh_csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(get_csrf_token()) . '">';
}

function verify_csrf_token(?string $token): bool {
    if (empty($token) || empty($_SESSION['csh_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csh_csrf_token'], $token);
}

// Flash Messages
function set_flash(string $type, string $message): void {
    $_SESSION['csh_flash'] = [
        'type' => $type, // 'success', 'error', 'info', 'warning'
        'message' => $message
    ];
}

function get_flash(): ?array {
    if (isset($_SESSION['csh_flash'])) {
        $flash = $_SESSION['csh_flash'];
        unset($_SESSION['csh_flash']);
        return $flash;
    }
    return null;
}
