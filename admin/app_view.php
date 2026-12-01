<?php
/**
 * ======================================================================
 * Calos Software Hub — Scheda Dettaglio Software & Storico Release
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();
$appId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Gestione cancellazione singola release
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_release') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        set_flash('error', 'Token di sicurezza non valido.');
    } else {
        $releaseId = (int)$_POST['release_id'];
        // Trova il file prima di cancellare
        $relStmt = $db->prepare("SELECT file_path FROM csh_releases WHERE id = :id AND app_id = :app_id");
        $relStmt->execute([':id' => $releaseId, ':app_id' => $appId]);
        $rel = $relStmt->fetch();

        if ($rel) {
            $filePath = STORAGE_PATH . basename($rel['file_path']);
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
            $delStmt = $db->prepare("DELETE FROM csh_releases WHERE id = :id");
            $delStmt->execute([':id' => $releaseId]);
            set_flash('success', 'Release e file associato rimossi con successo.');
        }
    }
    header("Location: app_view.php?id=" . $appId);
    exit;
}

// Dati applicazione
$appStmt = $db->prepare("SELECT * FROM csh_apps WHERE id = :id");
$appStmt->execute([':id' => $appId]);
$app = $appStmt->fetch();

if (!$app) {
    set_flash('error', 'Applicazione non trovata.');
    header('Location: index.php');
    exit;
}

// Storico release
$releasesStmt = $db->prepare("
    SELECT * FROM csh_releases 
    WHERE app_id = :app_id 
    ORDER BY release_date DESC, id DESC
");
$releasesStmt->execute([':app_id' => $appId]);
$releases = $releasesStmt->fetchAll();

// Statistiche specifiche
$totalDownloads = array_sum(array_column($releases, 'download_count'));
$latestVersion = !empty($releases) ? $releases[0]['version'] : null;

$baseUrl = get_base_url();
$checkApiUrl = $baseUrl . "/api/v1/check.php?app=" . urlencode($app['app_key']) . "&current_version=0.0.0";
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($app['name']) ?> — Calos Software Hub</title>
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
                <a href="new_release.php?app_id=<?= $app['id'] ?>" class="nav-item nav-btn-primary">+ Nuova Release</a>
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

        <!-- App Overview Header Card -->
        <div class="app-detail-header-card">
            <div class="app-detail-main">
                <span class="app-detail-avatar"><?= htmlspecialchars($app['icon'] ?: '💻') ?></span>
                <div>
                    <div class="app-title-row">
                        <h2 class="app-detail-name"><?= htmlspecialchars($app['name']) ?></h2>
                        <code class="code-badge-lg"><?= htmlspecialchars($app['app_key']) ?></code>
                    </div>
                    <p class="app-detail-desc"><?= htmlspecialchars($app['description'] ?: 'Nessuna descrizione impostata.') ?></p>
                </div>
            </div>

            <div class="app-detail-actions">
                <a href="new_release.php?app_id=<?= $app['id'] ?>" class="btn btn-primary">+ Pubblica Versione</a>
                <a href="apps.php?action=edit&id=<?= $app['id'] ?>" class="btn btn-secondary">Modifica Scheda</a>
            </div>
        </div>

        <!-- App Specific KPI -->
        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon icon-cyan">🏷️</div>
                <div class="kpi-content">
                    <span class="kpi-label">Ultima Versione OTA</span>
                    <h2 class="kpi-value"><?= $latestVersion ? 'v' . htmlspecialchars($latestVersion) : 'Nessuna' ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-emerald">📦</div>
                <div class="kpi-content">
                    <span class="kpi-label">Release Archiviate</span>
                    <h2 class="kpi-value"><?= count($releases) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-amber">📥</div>
                <div class="kpi-content">
                    <span class="kpi-label">Download Ricevuti</span>
                    <h2 class="kpi-value"><?= number_format($totalDownloads) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-indigo">📅</div>
                <div class="kpi-content">
                    <span class="kpi-label">Data Creazione</span>
                    <h2 class="kpi-value text-sm"><?= date('d/m/Y', strtotime($app['created_at'])) ?></h2>
                </div>
            </div>
        </section>

        <!-- API Testing & Client Integration Snippet -->
        <section class="api-guide-card">
            <div class="api-guide-header">
                <h4>🔗 Endpoint di Test per i tuoi Client</h4>
                <a href="<?= htmlspecialchars($checkApiUrl) ?>" target="_blank" class="btn btn-sm btn-outline-cyan">Esegui Test Check JSON ↗</a>
            </div>
            <div class="copy-url-bar">
                <input type="text" readonly class="form-input mono-font copy-input" value="<?= htmlspecialchars($checkApiUrl) ?>">
                <button type="button" class="btn btn-secondary copy-btn" data-clipboard="<?= htmlspecialchars($checkApiUrl) ?>">Copia URL</button>
            </div>
        </section>

        <!-- Historical Releases List -->
        <section class="panel-section">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">Storico Versioni e Pacchetti</h3>
                    <p class="panel-subtitle">Tutti i rilasci pubblicati per questo software con hash SHA-256 e statistiche</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Versione</th>
                            <th>Data Rilascio</th>
                            <th>Tipo</th>
                            <th>Integrità SHA-256</th>
                            <th>Download</th>
                            <th>Changelog</th>
                            <th class="text-right">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($releases)): ?>
                            <tr>
                                <td colspan="7" class="text-center empty-state">
                                    Nessuna versione ancora rilasciata per questa applicazione.<br>
                                    <a href="new_release.php?app_id=<?= $app['id'] ?>" class="btn btn-primary mt-2">Pubblica la versione 1.0.0</a>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($releases as $rel): ?>
                                <tr>
                                    <td>
                                        <span class="badge badge-success text-bold">v<?= htmlspecialchars($rel['version']) ?></span>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= date('d/m/Y H:i', strtotime($rel['release_date'])) ?></span>
                                    </td>
                                    <td>
                                        <?php if ($rel['is_mandatory']): ?>
                                            <span class="badge badge-danger">Obbligatorio</span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">Facoltativo</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($rel['sha256'])): ?>
                                            <div class="sha-box" title="<?= htmlspecialchars($rel['sha256']) ?>">
                                                <span class="mono-hash"><?= substr($rel['sha256'], 0, 8) ?>...<?= substr($rel['sha256'], -8) ?></span>
                                                <button type="button" class="copy-icon-btn" data-clipboard="<?= htmlspecialchars($rel['sha256']) ?>" title="Copia Hash Completo">📋</button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= number_format($rel['download_count']) ?></strong>
                                    </td>
                                    <td>
                                        <div class="changelog-preview" title="<?= htmlspecialchars($rel['changelog']) ?>">
                                            <?= nl2br(htmlspecialchars(mb_strimwidth($rel['changelog'], 0, 70, '...'))) ?>
                                        </div>
                                    </td>
                                    <td class="text-right table-actions">
                                        <a href="../api/v1/download.php?id=<?= $rel['id'] ?>" class="btn btn-sm btn-outline-cyan" title="Scarica pacchetto">Scarica</a>
                                        <form method="POST" action="app_view.php?id=<?= $app['id'] ?>" style="display:inline;" onsubmit="return confirm('Vuoi davvero eliminare la versione v<?= htmlspecialchars($rel['version']) ?>? Il file ZIP/EXE verrà cancellato dallo storage.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_release">
                                            <input type="hidden" name="release_id" value="<?= $rel['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="Elimina Release">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
