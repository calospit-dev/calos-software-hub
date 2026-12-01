<?php
/**
 * ======================================================================
 * Calos Software Hub — Login Amministratore
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';

if (is_authenticated()) {
    header('Location: ' . get_base_url() . '/admin/index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrf)) {
        $error = "Sessione scaduta o richiesta non valida. Riprova.";
    } elseif (empty($identifier) || empty($password)) {
        $error = "Inserisci nome utente / email e password.";
    } else {
        $db = get_db();
        // Cerca per username o email
        $stmt = $db->prepare("SELECT * FROM csh_users WHERE username = :u OR email = :e LIMIT 1");
        $stmt->execute([':u' => $identifier, ':e' => $identifier]);
        $user = $stmt->fetch();

        $valid = false;

        if ($user) {
            // Verifica password con hash bcrypt
            if (password_verify($password, $user['password_hash'])) {
                $valid = true;
            } 
            // Fallback password di default se non ancora modificata
            elseif (defined('ADMIN_DEFAULT_PASSWORD') && $password === ADMIN_DEFAULT_PASSWORD && $user['username'] === ADMIN_DEFAULT_USER) {
                $valid = true;
            }
        } elseif ($identifier === ADMIN_DEFAULT_USER && defined('ADMIN_DEFAULT_PASSWORD') && $password === ADMIN_DEFAULT_PASSWORD) {
            $valid = true;
        }

        if ($valid) {
            session_regenerate_id(true);
            $_SESSION['csh_logged_in'] = true;
            $_SESSION['csh_user_id'] = $user ? $user['id'] : 1;
            $_SESSION['csh_user'] = $user ? $user['username'] : ADMIN_DEFAULT_USER;
            $_SESSION['csh_login_time'] = time();

            header('Location: ' . get_base_url() . '/admin/index.php');
            exit;
        } else {
            $error = "Credenziali non valide. Riprova o usa il recupero password.";
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accedi — Calos Software Hub</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body class="auth-body">
    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <div class="auth-logo">
                    <span class="logo-icon">🏛️</span>
                </div>
                <h1 class="auth-title">Calos Software Hub</h1>
                <p class="auth-subtitle">Centralized Distribution & OTA Engine</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <span class="alert-icon">⚠️</span>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="auth-form">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="username">Nome Utente o Email</label>
                    <input type="text" id="username" name="username" class="form-input" 
                           placeholder="admin oppure admin@example.com" required autofocus 
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <div class="label-with-link">
                        <label for="password">Password Master</label>
                        <a href="forgot_password.php" class="forgot-link">Password dimenticata?</a>
                    </div>
                    <input type="password" id="password" name="password" class="form-input" placeholder="••••••••••••" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    <span>Accedi al Centro di Controllo</span>
                    <span class="btn-arrow">→</span>
                </button>
            </form>

            <div class="auth-footer">
                <p>Proprietà riservata di <strong>Calogero Pitrone (Calos)</strong></p>
                <p class="auth-footnote"><a href="https://www.calospit.com/" target="_blank" rel="noopener">www.calospit.com</a></p>
            </div>
        </div>
    </div>
</body>
</html>
