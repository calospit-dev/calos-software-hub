<?php
/**
 * ======================================================================
 * Calos Software Hub — Pubblicazione Nuova Release & Upload Pacchetto
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();
$selectedAppId = isset($_GET['app_id']) ? (int)$_GET['app_id'] : 0;

// Lista di tutte le app per il menu a tendina
$apps = $db->query("SELECT id, app_key, name, icon FROM csh_apps ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        set_flash('error', 'Token di sicurezza scaduto. Riprova.');
        header('Location: new_release.php');
        exit;
    }

    $appId = (int)($_POST['app_id'] ?? 0);
    $version = trim($_POST['version'] ?? '');
    $changelog = trim($_POST['changelog'] ?? '');
    $isMandatory = isset($_POST['is_mandatory']) ? 1 : 0;

    // Normalizza la versione
    $version = preg_replace('/[^0-9\.]/', '', $version);

    if ($appId <= 0 || empty($version) || empty($changelog)) {
        set_flash('error', 'Tutti i campi (Applicazione, Versione e Changelog) sono obbligatori.');
    } elseif (!isset($_FILES['package_file']) || $_FILES['package_file']['error'] !== UPLOAD_ERR_OK) {
        $uploadError = $_FILES['package_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Il file supera il limite massimo consentito da PHP (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE  => 'Il file supera la dimensione specificata nel form.',
            UPLOAD_ERR_PARTIAL    => 'Il file è stato caricato solo parzialmente.',
            UPLOAD_ERR_NO_FILE    => 'Nessun file selezionato per l\'upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'Manca la cartella temporanea sul server.',
            UPLOAD_ERR_CANT_WRITE => 'Impossibile salvare il file sul disco del server.',
        ];
        $msg = $errorMessages[$uploadError] ?? 'Errore sconosciuto durante il caricamento del file.';
        set_flash('error', $msg);
    } else {
        // Recupera i dati dell'applicazione per il naming del file
        $stmtApp = $db->prepare("SELECT app_key, name FROM csh_apps WHERE id = :id");
        $stmtApp->execute([':id' => $appId]);
        $appData = $stmtApp->fetch();

        if (!$appData) {
            set_flash('error', 'Applicazione non valida.');
        } else {
            // Verifica che la versione non esista già per questa app
            $checkVer = $db->prepare("SELECT id FROM csh_releases WHERE app_id = :app_id AND version = :version");
            $checkVer->execute([':app_id' => $appId, ':version' => $version]);
            if ($checkVer->fetch()) {
                set_flash('error', "La versione v{$version} esiste già per {$appData['name']}. Incrementa il numero di versione.");
            } else {
                // Procedi con l'archiviazione del file
                $origName = $_FILES['package_file']['name'];
                $extension = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $tmpPath = $_FILES['package_file']['tmp_name'];

                $allowedExtensions = ['zip', 'exe', 'msi', 'tar', 'gz', '7z', 'rar'];
                if (!in_array($extension, $allowedExtensions)) {
                    set_flash('error', 'Estensione file non consentita. Formati supportati: .zip, .exe, .msi, .tar, .gz, .7z');
                } else {
                    // Crea directory storage se non esiste
                    if (!is_dir(STORAGE_PATH)) {
                        mkdir(STORAGE_PATH, 0755, true);
                    }

                    // Nome file sicuro e tracciabile
                    $cleanFileName = sprintf("%s_v%s_%s.%s", $appData['app_key'], $version, date('Ymd_His'), $extension);
                    $destPath = STORAGE_PATH . $cleanFileName;

                    if (move_uploaded_file($tmpPath, $destPath)) {
                        // Calcola automaticamente l'hash SHA-256
                        $sha256 = hash_file('sha256', $destPath);

                        // Inserisci record nel database
                        $insStmt = $db->prepare("
                            INSERT INTO csh_releases (app_id, version, release_date, changelog, file_path, sha256, is_mandatory, download_count)
                            VALUES (:app_id, :version, NOW(), :changelog, :file_path, :sha256, :is_mandatory, 0)
                        ");
                        $insStmt->execute([
                            ':app_id'       => $appId,
                            ':version'      => $version,
                            ':changelog'    => $changelog,
                            ':file_path'    => $cleanFileName,
                            ':sha256'       => $sha256,
                            ':is_mandatory' => $isMandatory
                        ]);

                        set_flash('success', "Release v{$version} pubblicata con successo! Hash SHA-256 calcolato automaticamente.");
                        header("Location: app_view.php?id=" . $appId);
                        exit;
                    } else {
                        set_flash('error', 'Impossibile salvare il pacchetto nella directory storage. Verifica i permessi di scrittura.');
                    }
                }
            }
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
    <title>Nuova Release — Calos Software Hub</title>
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
                <a href="new_release.php" class="nav-item active nav-btn-primary">+ Nuova Release</a>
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

        <div class="form-container-card">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">Pubblica una Nuova Versione (OTA Release)</h3>
                    <p class="panel-subtitle">Carica il pacchetto ZIP o EXE, compila il changelog e distribuisci l'aggiornamento a tutti i client</p>
                </div>
                <a href="index.php" class="btn btn-secondary">Torna alla Dashboard</a>
            </div>

            <form method="POST" action="new_release.php" enctype="multipart/form-data" class="standard-form">
                <?= csrf_field() ?>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="app_id">Applicazione di Destinazione <span class="required">*</span></label>
                        <select id="app_id" name="app_id" class="form-input" required>
                            <option value="">-- Seleziona il software --</option>
                            <?php foreach ($apps as $a): ?>
                                <option value="<?= $a['id'] ?>" <?= ($selectedAppId === (int)$a['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($a['icon'] ?: '💻') ?> <?= htmlspecialchars($a['name']) ?> (<?= htmlspecialchars($a['app_key']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="version">Numero Versione Semantica <span class="required">*</span></label>
                        <input type="text" id="version" name="version" class="form-input mono-font" 
                               placeholder="es: 4.1.0" required>
                        <small class="form-hint">Formato raccomandato: MAJOR.MINOR.PATCH (es. 1.0.0, 4.1.2).</small>
                    </div>
                </div>

                <div class="form-group">
                    <label for="package_file">Pacchetto di Aggiornamento (.ZIP / .EXE) <span class="required">*</span></label>
                    <div class="file-drop-area" id="fileDropArea">
                        <input type="file" id="package_file" name="package_file" class="file-input-hidden" required>
                        <div class="drop-content">
                            <span class="drop-icon">📦</span>
                            <p class="drop-title" id="dropFileName">Trascina qui il file ZIP/EXE o <strong>clicca per sfogliare</strong></p>
                            <span class="drop-sub">Il server calcolerà in tempo reale l'hash SHA-256 e ne verificherà l'integrità</span>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="changelog">Note di Rilascio / Changelog <span class="required">*</span></label>
                    <textarea id="changelog" name="changelog" class="form-input mono-font" rows="6" 
                              placeholder="- Nuovo motore di calcolo ottimizzato&#10;- Risolto bug di sincronizzazione email&#10;- Migliorata la sicurezza e l'interfaccia grafica" required></textarea>
                    <small class="form-hint">Inserisci un punto elenco per riga: l'API lo trasformerà automaticamente in un elenco ordinato per i tuoi software desktop.</small>
                </div>

                <div class="form-group checkbox-group">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="is_mandatory" value="1">
                        <span class="checkbox-box"></span>
                        <span class="checkbox-label">
                            <strong>Aggiornamento Bloccante / Obbligatorio (Mandatory)</strong><br>
                            <small class="text-muted">Se selezionato, il software client richiederà obbligatoriamente l'aggiornamento prima di consentire l'utilizzo.</small>
                        </span>
                    </label>
                </div>

                <div class="form-buttons">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <span>Pubblica ed Emetti Aggiornamento OTA</span>
                        <span class="btn-arrow">🚀</span>
                    </button>
                    <a href="index.php" class="btn btn-secondary btn-lg">Annulla</a>
                </div>
            </form>
        </div>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
