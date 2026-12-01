<?php
/**
 * ======================================================================
 * Calos Software Hub — Reimpostazione Nuova Password
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$user = null;

if (empty($token)) {
    $error = "Token di recupero non specificato.";
} else {
    $db = get_db();
    $stmt = $db->prepare("
        SELECT id, username, email 
        FROM csh_users 
        WHERE reset_token = :token AND reset_expires >= NOW() 
        LIMIT 1
    ");
    $stmt->execute([':token' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        $error = "Il link di recupero è scaduto o non è più valido. Richiedine uno nuovo.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $csrf = $_POST['csrf_token'] ?? '';
    $newPass = (string)($_POST['new_password'] ?? '');
    $confirmPass = (string)($_POST['confirm_password'] ?? '');

    if (!verify_csrf_token($csrf)) {
        $error = "Sessione non valida. Riprova.";
    } elseif (strlen($newPass) < 8) {
        $error = "La nuova password deve contenere almeno 8 caratteri.";
    } elseif ($newPass !== $confirmPass) {
        $error = "Le due password inserite non coincidono.";
    } else {
        $db = get_db();
        $hash = password_hash($newPass, PASSWORD_BCRYPT);
        $up = $db->prepare("
            UPDATE csh_users 
            SET password_hash = :hash, reset_token = NULL, reset_expires = NULL, updated_at = NOW() 
            WHERE id = :id
        ");
        $up->execute([
            ':hash' => $hash,
            ':id'   => $user['id']
        ]);

        set_flash('success', 'Password reimpostata con successo! Ora puoi accedere con la nuova password.');
        header('Location: login.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Imposta Nuova Password — Calos Software Hub</title>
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
                    <span class="logo-icon">🛡️</span>
                </div>
                <h1 class="auth-title">Nuova Password</h1>
                <p class="auth-subtitle">Crea una nuova password per il tuo account</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
                <div style="text-align: center; margin-top: 1rem;">
                    <a href="forgot_password.php" class="btn btn-secondary btn-block">Richiedi un nuovo link</a>
                </div>
            <?php elseif ($user): ?>
                <form method="POST" action="reset_password.php" class="auth-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <div class="form-group">
                        <label for="new_password">Nuova Password Master <span class="required">*</span></label>
                        <input type="password" id="new_password" name="new_password" class="form-input" 
                               placeholder="Minimo 8 caratteri" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Conferma Nuova Password <span class="required">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input" 
                               placeholder="Ripeti la password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <span>Salva e Accedi Subito</span>
                        <span class="btn-arrow">✓</span>
                    </button>
                </form>
            <?php endif; ?>

            <div class="auth-footer">
                <p>Proprietà riservata di <strong>Calogero Pitrone (Calos)</strong></p>
            </div>
        </div>
    </div>
</body>
</html>
