<?php
/**
 * ======================================================================
 * Calos Software Hub — Profilo Amministratore & Modifica Credenziali
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();
$user = get_auth_user();

if (!$user) {
    die("Utente non trovato nel database.");
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        $error = "Token di sicurezza non valido. Riprova.";
    } else {
        $formAction = $_POST['form_action'] ?? '';

        // 1. Modifica Anagrafica (Username ed Email)
        if ($formAction === 'update_profile') {
            $newUsername = trim($_POST['username'] ?? '');
            $newEmail = strtolower(trim($_POST['email'] ?? ''));

            if (empty($newUsername) || empty($newEmail)) {
                $error = "Nome utente ed email sono obbligatori.";
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $error = "Formato email non valido.";
            } else {
                try {
                    $upStmt = $db->prepare("
                        UPDATE csh_users 
                        SET username = :username, email = :email, updated_at = NOW() 
                        WHERE id = :id
                    ");
                    $upStmt->execute([
                        ':username' => $newUsername,
                        ':email'    => $newEmail,
                        ':id'       => $user['id']
                    ]);
                    $_SESSION['csh_user'] = $newUsername;
                    set_flash('success', 'Profilo e indirizzo email aggiornati con successo!');
                    header('Location: profile.php');
                    exit;
                } catch (PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $error = "Il nome utente specificato è già in uso.";
                    } else {
                        $error = "Errore durante l'aggiornamento: " . $e->getMessage();
                    }
                }
            }
        }

        // 2. Modifica Password
        if ($formAction === 'update_password') {
            $currentPass = (string)($_POST['current_password'] ?? '');
            $newPass = (string)($_POST['new_password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');

            // Recupera l'hash attuale dal DB
            $pStmt = $db->prepare("SELECT password_hash FROM csh_users WHERE id = :id");
            $pStmt->execute([':id' => $user['id']]);
            $currentHash = $pStmt->fetchColumn();

            $isCurrentValid = false;
            if (password_verify($currentPass, $currentHash)) {
                $isCurrentValid = true;
            } elseif (defined('ADMIN_DEFAULT_PASSWORD') && $currentPass === ADMIN_DEFAULT_PASSWORD) {
                $isCurrentValid = true;
            }

            if (!$isCurrentValid) {
                $error = "La password attuale inserita non è corretta.";
            } elseif (strlen($newPass) < 8) {
                $error = "La nuova password deve contenere almeno 8 caratteri.";
            } elseif ($newPass !== $confirmPass) {
                $error = "La nuova password e la conferma non coincidono.";
            } else {
                $newHash = password_hash($newPass, PASSWORD_BCRYPT);
                $upP = $db->prepare("
                    UPDATE csh_users 
                    SET password_hash = :hash, updated_at = NOW() 
                    WHERE id = :id
                ");
                $upP->execute([
                    ':hash' => $newHash,
                    ':id'   => $user['id']
                ]);
                set_flash('success', 'Password modificata con successo!');
                header('Location: profile.php');
                exit;
            }
        }
    }
}

// Ricarica dati aggiornati
$stmtU = $db->prepare("SELECT * FROM csh_users WHERE id = :id");
$stmtU->execute([':id' => $user['id']]);
$user = $stmtU->fetch();

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profilo & Credenziali — Calos Software Hub</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">
                <span class="brand-badge">🏛️</span>
                <div>
                    <h1 class="brand-title">Calos Software Hub</h1>
                    <span class="brand-tag">Centralized Distribution & OTA Engine</span>
                </div>
            </div>
            <nav class="nav-links">
                <a href="index.php" class="nav-item">Dashboard</a>
                <a href="licenses.php" class="nav-item">Licenze & Clienti</a>
                <a href="apps.php" class="nav-item">Gestione App</a>
                <a href="new_release.php" class="nav-item nav-btn-primary">+ Nuova Release</a>
                <a href="profile.php" class="nav-item active">Profilo</a>
                <div class="user-pill">
                    <span class="status-dot"></span>
                    <span class="username"><?= htmlspecialchars($_SESSION['csh_user'] ?? 'calos') ?></span>
                    <a href="logout.php" class="logout-link">Esci</a>
                </div>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
                <span><?= htmlspecialchars($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <div class="grid-2-col">
            <!-- Colonna 1: Modifica Anagrafica ed Email -->
            <section class="panel-section">
                <div class="panel-header">
                    <div>
                        <h3 class="panel-title">Profilo Amministratore</h3>
                        <p class="panel-subtitle">Modifica il nome utente e l'email associata al recupero password</p>
                    </div>
                </div>

                <form method="POST" action="profile.php" class="standard-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="update_profile">

                    <div class="form-group">
                        <label for="username">Nome Utente Login <span class="required">*</span></label>
                        <input type="text" id="username" name="username" class="form-input" 
                               value="<?= htmlspecialchars($user['username']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Indirizzo Email Ufficiale <span class="required">*</span></label>
                        <input type="email" id="email" name="email" class="form-input" 
                               value="<?= htmlspecialchars($user['email'] ?? ADMIN_DEFAULT_EMAIL) ?>" required>
                        <small class="form-hint">A questa email verranno inviati i link per il reset della password.</small>
                    </div>

                    <div class="form-buttons">
                        <button type="submit" class="btn btn-primary">Salva Modifiche Profilo</button>
                    </div>
                </form>

                <hr style="border:none; border-top: 1px solid var(--border-color); margin: 2rem 0;">

                <div class="panel-header">
                    <div>
                        <h4 class="panel-title" style="font-size:1.05rem;">Master Secret Key API</h4>
                        <p class="panel-subtitle">Usata dagli script CLI per caricare e pubblicare release direttamente da remoto</p>
                    </div>
                </div>
                <div class="copy-url-bar">
                    <input type="text" readonly class="form-input mono-font copy-input" value="<?= htmlspecialchars(MASTER_SECRET_KEY) ?>">
                    <button type="button" class="btn btn-secondary copy-btn" data-clipboard="<?= htmlspecialchars(MASTER_SECRET_KEY) ?>">Copia Key</button>
                </div>
            </section>

            <!-- Colonna 2: Modifica Password -->
            <section class="panel-section">
                <div class="panel-header">
                    <div>
                        <h3 class="panel-title">Modifica Password</h3>
                        <p class="panel-subtitle">Aggiorna la tua password master di accesso al pannello</p>
                    </div>
                </div>

                <form method="POST" action="profile.php" class="standard-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="update_password">

                    <div class="form-group">
                        <label for="current_password">Password Attuale <span class="required">*</span></label>
                        <input type="password" id="current_password" name="current_password" class="form-input" placeholder="••••••••••••" required>
                    </div>

                    <div class="form-group">
                        <label for="new_password">Nuova Password <span class="required">*</span></label>
                        <input type="password" id="new_password" name="new_password" class="form-input" placeholder="Minimo 8 caratteri" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Conferma Nuova Password <span class="required">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input" placeholder="Ripeti la nuova password" required>
                    </div>

                    <div class="form-buttons">
                        <button type="submit" class="btn btn-primary">Aggiorna Password</button>
                    </div>
                </form>
            </section>
        </div>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
