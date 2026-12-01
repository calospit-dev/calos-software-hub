<?php
/**
 * ======================================================================
 * Calos Software Hub — Gestione Registro Applicazioni
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();
$action = $_GET['action'] ?? 'list';
$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$appToEdit = null;

// Gestione form POST (Creazione / Modifica / Cancellazione)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        set_flash('error', 'Token di sicurezza scaduto. Riprova.');
        header('Location: apps.php');
        exit;
    }

    $postAction = $_POST['form_action'] ?? '';

    if ($postAction === 'delete') {
        $delId = (int)$_POST['app_id'];
        $stmt = $db->prepare("DELETE FROM csh_apps WHERE id = :id");
        $stmt->execute([':id' => $delId]);
        set_flash('success', 'Applicazione e relative release eliminate con successo.');
        header('Location: apps.php');
        exit;
    }

    if ($postAction === 'save') {
        $appId = (int)($_POST['app_id'] ?? 0);
        $appKey = strtolower(trim($_POST['app_key'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $icon = trim($_POST['icon'] ?? '💻');

        // Normalizza la chiave: solo lettere, numeri e trattini
        $appKey = preg_replace('/[^a-z0-9\-_]/', '-', $appKey);

        if (empty($appKey) || empty($name)) {
            set_flash('error', 'La chiave identificativa e il nome dell\'applicazione sono obbligatori.');
        } else {
            try {
                if ($appId > 0) {
                    $stmt = $db->prepare("
                        UPDATE csh_apps 
                        SET app_key = :app_key, name = :name, description = :description, icon = :icon
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':app_key' => $appKey,
                        ':name' => $name,
                        ':description' => $description,
                        ':icon' => $icon,
                        ':id' => $appId
                    ]);
                    set_flash('success', "Applicazione '{$name}' aggiornata con successo.");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO csh_apps (app_key, name, description, icon, created_at)
                        VALUES (:app_key, :name, :description, :icon, NOW())
                    ");
                    $stmt->execute([
                        ':app_key' => $appKey,
                        ':name' => $name,
                        ':description' => $description,
                        ':icon' => $icon
                    ]);
                    set_flash('success', "Nuova applicazione '{$name}' registrata con successo.");
                }
                header('Location: apps.php');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    set_flash('error', "La chiave identificativa '{$appKey}' è già utilizzata da un'altra applicazione.");
                } else {
                    set_flash('error', "Errore durante il salvataggio: " . $e->getMessage());
                }
            }
        }
    }
}

if ($action === 'edit' && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM csh_apps WHERE id = :id");
    $stmt->execute([':id' => $editId]);
    $appToEdit = $stmt->fetch();
}

$apps = $db->query("
    SELECT a.*, COUNT(r.id) as release_count 
    FROM csh_apps a 
    LEFT JOIN csh_releases r ON a.id = r.app_id 
    GROUP BY a.id 
    ORDER BY a.name ASC
")->fetchAll();

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Applicazioni — Calos Software Hub</title>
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
                <a href="apps.php" class="nav-item active">Gestione App</a>
                <a href="new_release.php" class="nav-item nav-btn-primary">+ Nuova Release</a>
                <a href="profile.php" class="nav-item">Profilo</a>
                <div class="user-pill">
                    <span class="status-dot"></span>
                    <a href="profile.php" class="username" title="Modifica credenziali"><?= htmlspecialchars($_SESSION['csh_user'] ?? 'calos') ?></a>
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

        <div class="grid-2-col">
            <!-- Colonna 1: Form Registrazione / Modifica -->
            <section class="panel-section">
                <div class="panel-header">
                    <div>
                        <h3 class="panel-title"><?= $appToEdit ? 'Modifica Applicazione' : 'Registra Nuova Applicazione' ?></h3>
                        <p class="panel-subtitle">Definisci la chiave API univoca e i dettagli del software</p>
                    </div>
                </div>

                <form method="POST" action="apps.php" class="standard-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="save">
                    <input type="hidden" name="app_id" value="<?= $appToEdit ? $appToEdit['id'] : 0 ?>">

                    <div class="form-group">
                        <label for="app_key">Chiave API (`app_key`) <span class="required">*</span></label>
                        <input type="text" id="app_key" name="app_key" class="form-input mono-font" 
                               placeholder="es: enjoy-fitness, bustepaga, gest-scuola" 
                               value="<?= htmlspecialchars($appToEdit['app_key'] ?? '') ?>" required>
                        <small class="form-hint">Usata dai client nell'URL (solo lettere minuscole, numeri e trattini).</small>
                    </div>

                    <div class="form-group">
                        <label for="name">Nome Pubblico del Software <span class="required">*</span></label>
                        <input type="text" id="name" name="name" class="form-input" 
                               placeholder="es: Gym Manager, Payroll App" 
                               value="<?= htmlspecialchars($appToEdit['name'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="icon">Icona o Emoji</label>
                        <input type="text" id="icon" name="icon" class="form-input" 
                               placeholder="es: 🏋️, 💼, 🏫, 💾" 
                               value="<?= htmlspecialchars($appToEdit['icon'] ?? '💻') ?>">
                    </div>

                    <div class="form-group">
                        <label for="description">Descrizione / Scopo del Software</label>
                        <textarea id="description" name="description" class="form-input" rows="3" 
                                  placeholder="Breve panoramica delle funzionalità principali del programma..."><?= htmlspecialchars($appToEdit['description'] ?? '') ?></textarea>
                    </div>

                    <div class="form-buttons">
                        <button type="submit" class="btn btn-primary">
                            <?= $appToEdit ? 'Salva Modifiche' : 'Crea e Registra Applicazione' ?>
                        </button>
                        <?php if ($appToEdit): ?>
                            <a href="apps.php" class="btn btn-secondary">Annulla</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Colonna 2: Tabella Applicazioni Registrate -->
            <section class="panel-section">
                <div class="panel-header">
                    <div>
                        <h3 class="panel-title">Applicazioni nel Database</h3>
                        <p class="panel-subtitle"><?= count($apps) ?> software registrati</p>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>App</th>
                                <th>Chiave API</th>
                                <th>Release</th>
                                <th class="text-right">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($apps)): ?>
                                <tr>
                                    <td colspan="4" class="text-center empty-state">Nessuna app presente.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($apps as $item): ?>
                                    <tr>
                                        <td>
                                            <div class="app-info-cell">
                                                <span class="app-avatar-sm"><?= htmlspecialchars($item['icon'] ?: '💻') ?></span>
                                                <div>
                                                    <strong><?= htmlspecialchars($item['name']) ?></strong>
                                                </div>
                                            </div>
                                        </td>
                                        <td><code class="code-badge"><?= htmlspecialchars($item['app_key']) ?></code></td>
                                        <td><span class="badge-count"><?= $item['release_count'] ?></span></td>
                                        <td class="text-right table-actions">
                                            <a href="apps.php?action=edit&id=<?= $item['id'] ?>" class="btn btn-sm btn-secondary" title="Modifica">✏️</a>
                                            <form method="POST" action="apps.php" style="display:inline;" onsubmit="return confirm('Sei sicuro di voler eliminare questa applicazione e tutte le sue release?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="form_action" value="delete">
                                                <input type="hidden" name="app_id" value="<?= $item['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="Elimina">🗑️</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>
</body>
</html>
