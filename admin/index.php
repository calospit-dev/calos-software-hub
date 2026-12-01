<?php
/**
 * ======================================================================
 * Calos Software Hub — Dashboard Principale Amministratore
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();
$flash = get_flash();

// 1. Metriche globali (KPI)
$totalApps = (int)$db->query("SELECT COUNT(*) FROM csh_apps")->fetchColumn();
$totalReleases = (int)$db->query("SELECT COUNT(*) FROM csh_releases")->fetchColumn();
$totalDownloads = (int)$db->query("SELECT COALESCE(SUM(download_count), 0) FROM csh_releases")->fetchColumn();
$recentChecks = (int)$db->query("SELECT COUNT(*) FROM csh_logs WHERE timestamp >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();

// 2. Elenco Applicazioni con ultima versione e statistiche aggregate
$appsQuery = "
    SELECT 
        a.id, a.app_key, a.name, a.description, a.icon, a.created_at,
        COUNT(r.id) as release_count,
        COALESCE(SUM(r.download_count), 0) as total_downloads,
        (
            SELECT r2.version 
            FROM csh_releases r2 
            WHERE r2.app_id = a.id 
            ORDER BY r2.release_date DESC, r2.id DESC 
            LIMIT 1
        ) as latest_version,
        (
            SELECT r2.release_date 
            FROM csh_releases r2 
            WHERE r2.app_id = a.id 
            ORDER BY r2.release_date DESC, r2.id DESC 
            LIMIT 1
        ) as latest_release_date
    FROM csh_apps a
    LEFT JOIN csh_releases r ON a.id = r.app_id
    GROUP BY a.id
    ORDER BY a.name ASC
";
$apps = $db->query($appsQuery)->fetchAll();

// 3. Ultimi 10 log di telemetria
$logsQuery = "
    SELECT id, app_key, client_version, ip_address, user_agent, action, timestamp
    FROM csh_logs
    ORDER BY id DESC
    LIMIT 10
";
$recentLogs = $db->query($logsQuery)->fetchAll();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Calos Software Hub</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body>
    <!-- Topbar Navigation -->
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
                <a href="index.php" class="nav-item active">Dashboard</a>
                <a href="licenses.php" class="nav-item">Licenze & Clienti</a>
                <a href="apps.php" class="nav-item">Gestione App</a>
                <a href="new_release.php" class="nav-item nav-btn-primary">+ Nuova Release</a>
                <a href="profile.php" class="nav-item">Profilo</a>
                <div class="user-pill">
                    <span class="status-dot"></span>
                    <a href="profile.php" class="username" title="Modifica credenziali"><?= htmlspecialchars($_SESSION['csh_user'] ?? 'calos') ?></a>
                    <a href="logout.php" class="logout-link" title="Disconnetti">Esci</a>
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

        <!-- KPI Metrics Grid -->
        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon icon-cyan">📦</div>
                <div class="kpi-content">
                    <span class="kpi-label">Applicazioni Registrate</span>
                    <h2 class="kpi-value"><?= number_format($totalApps) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-emerald">🚀</div>
                <div class="kpi-content">
                    <span class="kpi-label">Release Pubblicate</span>
                    <h2 class="kpi-value"><?= number_format($totalReleases) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-amber">📥</div>
                <div class="kpi-content">
                    <span class="kpi-label">Download Totali</span>
                    <h2 class="kpi-value"><?= number_format($totalDownloads) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-indigo">📡</div>
                <div class="kpi-content">
                    <span class="kpi-label">Telemetria (24h)</span>
                    <h2 class="kpi-value"><?= number_format($recentChecks) ?></h2>
                </div>
            </div>
        </section>

        <!-- Main Apps Section -->
        <section class="panel-section">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">Catalogo Software & Stato Release</h3>
                    <p class="panel-subtitle">Elenco dei software registrati con relative versioni stabili rilasciate</p>
                </div>
                <div class="panel-actions">
                    <a href="apps.php?action=new" class="btn btn-secondary">+ Nuova App</a>
                    <a href="new_release.php" class="btn btn-primary">Pubblica Aggiornamento</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Software</th>
                            <th>Chiave API (`app_key`)</th>
                            <th>Ultima Versione</th>
                            <th>Data Rilascio</th>
                            <th>Download</th>
                            <th>Release Totali</th>
                            <th class="text-right">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($apps)): ?>
                            <tr>
                                <td colspan="7" class="text-center empty-state">
                                    Nessuna applicazione registrata nel database. <a href="apps.php?action=new">Creane una ora</a>.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($apps as $app): ?>
                                <tr>
                                    <td>
                                        <div class="app-info-cell">
                                            <span class="app-avatar"><?= htmlspecialchars($app['icon'] ?: '💻') ?></span>
                                            <div>
                                                <a href="app_view.php?id=<?= $app['id'] ?>" class="app-name-link">
                                                    <?= htmlspecialchars($app['name']) ?>
                                                </a>
                                                <?php if (!empty($app['description'])): ?>
                                                    <span class="app-desc-snippet"><?= htmlspecialchars(mb_strimwidth($app['description'], 0, 50, '...')) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <code class="code-badge"><?= htmlspecialchars($app['app_key']) ?></code>
                                    </td>
                                    <td>
                                        <?php if ($app['latest_version']): ?>
                                            <span class="badge badge-success">v<?= htmlspecialchars($app['latest_version']) ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-muted">Nessuna</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= $app['latest_release_date'] ? date('d/m/Y H:i', strtotime($app['latest_release_date'])) : '—' ?>
                                    </td>
                                    <td>
                                        <strong><?= number_format($app['total_downloads']) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge-count"><?= $app['release_count'] ?></span>
                                    </td>
                                    <td class="text-right table-actions">
                                        <a href="new_release.php?app_id=<?= $app['id'] ?>" class="btn btn-sm btn-outline-cyan" title="Rilascia nuova versione">Rilascia</a>
                                        <a href="app_view.php?id=<?= $app['id'] ?>" class="btn btn-sm btn-secondary" title="Dettaglio e storico">Dettagli</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Live Telemetry Section -->
        <section class="panel-section">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">Attività Recente & Telemetria Live</h3>
                    <p class="panel-subtitle">Monitoraggio in tempo reale dei check automatici e dei download eseguiti dai client</p>
                </div>
                <div class="panel-actions">
                    <span class="live-indicator"><span class="pulse-dot"></span> In ascolto</span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Evento</th>
                            <th>Software</th>
                            <th>Versione Client</th>
                            <th>Indirizzo IP</th>
                            <th>User-Agent / Piattaforma</th>
                            <th class="text-right">Orario</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentLogs)): ?>
                            <tr>
                                <td colspan="6" class="text-center empty-state">
                                    Nessuna attività registrata finora. I log appariranno non appena i client interrogheranno l'API.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentLogs as $log): ?>
                                <tr>
                                    <td>
                                        <?php if ($log['action'] === 'download'): ?>
                                            <span class="badge badge-download">📥 Download</span>
                                        <?php else: ?>
                                            <span class="badge badge-check">🔍 Check OTA</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code class="code-badge"><?= htmlspecialchars($log['app_key']) ?></code></td>
                                    <td><span class="badge badge-neutral">v<?= htmlspecialchars($log['client_version'] ?: '0.0.0') ?></span></td>
                                    <td><span class="mono-text"><?= htmlspecialchars($log['ip_address'] ?: '—') ?></span></td>
                                    <td><span class="ua-text" title="<?= htmlspecialchars($log['user_agent']) ?>"><?= htmlspecialchars(mb_strimwidth($log['user_agent'], 0, 45, '...')) ?></span></td>
                                    <td class="text-right text-muted"><?= date('d/m H:i:s', strtotime($log['timestamp'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Quick API Documentation Box -->
        <section class="api-guide-card">
            <div class="api-guide-header">
                <h4>🔌 Endpoint REST pronti per i tuoi client</h4>
                <span class="text-muted">Host ufficiale: <code><?= htmlspecialchars(get_base_url()) ?></code></span>
            </div>
            <div class="api-examples-grid">
                <div class="api-example-box">
                    <span class="method get">GET</span>
                    <span class="api-url">/api/v1/check.php?app=<code>{app_key}</code>&current_version=<code>{v}</code></span>
                    <p class="api-help">Verifica silenziosa della disponibilità di un aggiornamento.</p>
                </div>
                <div class="api-example-box">
                    <span class="method get">GET</span>
                    <span class="api-url">/api/v1/download.php?app=<code>{app_key}</code>&v=<code>{version}</code></span>
                    <p class="api-help">Download protetto del pacchetto con streaming diretto e conteggio.</p>
                </div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; Sviluppato per la distribuzione software di Calos &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
