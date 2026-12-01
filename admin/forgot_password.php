<?php
/**
 * ======================================================================
 * Calos Software Hub — Richiesta Reset Password via Email
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrf)) {
        $error = "Sessione non valida o scaduta. Riprova.";
    } elseif (empty($identifier)) {
        $error = "Inserisci il tuo nome utente o indirizzo email.";
    } else {
        $db = get_db();
        $stmt = $db->prepare("SELECT id, username, email FROM csh_users WHERE username = :u OR email = :e LIMIT 1");
        $stmt->execute([':u' => $identifier, ':e' => $identifier]);
        $user = $stmt->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $up = $db->prepare("
                UPDATE csh_users 
                SET reset_token = :token, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) 
                WHERE id = :id
            ");
            $up->execute([
                ':token' => $token,
                ':id'    => $user['id']
            ]);

            $resetUrl = get_base_url() . "/admin/reset_password.php?token=" . $token;

            // Invia email di recupero password tramite sendmail Aruba
            $to = $user['email'];
            $subject = "=?UTF-8?B?" . base64_encode("Reimposta la tua password — Calos Software Hub") . "?=";
            
            $message = "<!DOCTYPE html>
            <html>
            <head><meta charset='UTF-8'></head>
            <body style='font-family: sans-serif; background-color: #0b0f19; color: #f3f4f6; padding: 24px;'>
                <div style='max-width: 520px; margin: 0 auto; background-color: #111827; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 28px;'>
                    <div style='text-align: center; margin-bottom: 20px;'>
                        <span style='font-size: 36px;'>🏛️</span>
                        <h2 style='color: #fff; margin: 10px 0 4px;'>Calos Software Hub</h2>
                        <span style='color: #9ca3af; font-size: 13px;'>Richiesta di ripristino password</span>
                    </div>
                    <p style='color: #d1d5db; line-height: 1.6;'>Ciao <strong>" . htmlspecialchars($user['username']) . "</strong>,</p>
                    <p style='color: #d1d5db; line-height: 1.6;'>Abbiamo ricevuto una richiesta per reimpostare la password di accesso al tuo pannello di controllo.</p>
                    <div style='text-align: center; margin: 28px 0;'>
                        <a href='" . $resetUrl . "' style='background-color: #10b981; color: #061e14; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: bold; display: inline-block;'>Reimposta Password Ora →</a>
                    </div>
                    <p style='color: #9ca3af; font-size: 12px; line-height: 1.5;'>Questo link rimarrà valido per <strong>60 minuti</strong>.<br>Se non hai richiesto tu il ripristino, puoi ignorare questo messaggio in totale sicurezza.</p>
                    <hr style='border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 20px 0;'>
                    <p style='color: #6b7280; font-size: 11px; text-align: center;'>Calos Software Hub &bull; <a href='https://www.calospit.com/' style='color: #06b6d4;'>calospit.com</a></p>
                </div>
            </body>
            </html>";

            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $headers .= "From: Calos Software Hub <" . MAIL_FROM_EMAIL . ">\r\n";
            $headers .= "Reply-To: " . ADMIN_DEFAULT_EMAIL . "\r\n";
            $headers .= "X-Mailer: PHP/" . phpversion();

            @mail($to, $subject, $message, $headers);

            $success = "Ti abbiamo inviato un'email con il link di reimpostazione a: <strong>" . htmlspecialchars($to) . "</strong>. Controlla la tua casella di posta (e lo spam).";
        } else {
            // Messaggio generico per evitare user enumeration
            $success = "Se l'account o l'indirizzo email esiste nei nostri registri, riceverai a breve un'email con il link di ripristino.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recupero Password — Calos Software Hub</title>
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
                    <span class="logo-icon">🔑</span>
                </div>
                <h1 class="auth-title">Recupero Password</h1>
                <p class="auth-subtitle">Ricevi il link sicuro sulla tua email ufficiale</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success">
                    <span><?= $success ?></span>
                </div>
                <div style="text-align: center; margin-top: 1.5rem;">
                    <a href="login.php" class="btn btn-secondary btn-block">Torna alla schermata di Accesso</a>
                </div>
            <?php else: ?>
                <form method="POST" action="forgot_password.php" class="auth-form">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label for="identifier">Nome Utente o Indirizzo Email</label>
                        <input type="text" id="identifier" name="identifier" class="form-input" 
                               placeholder="admin oppure admin@example.com" required autofocus>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <span>Invia Link di Ripristino</span>
                        <span class="btn-arrow">✉️</span>
                    </button>

                    <div style="text-align: center; margin-top: 0.5rem;">
                        <a href="login.php" class="forgot-link">← Torna al Login</a>
                    </div>
                </form>
            <?php endif; ?>

            <div class="auth-footer">
                <p>Proprietà riservata di <strong>Calogero Pitrone (Calos)</strong></p>
            </div>
        </div>
    </div>
</body>
</html>
