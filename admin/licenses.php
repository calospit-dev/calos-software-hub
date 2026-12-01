<?php
/**
 * ======================================================================
 * Calos Software Hub — Gestione Licenze & Kill-Switch Selettivo per Singolo PC
 * ======================================================================
 */

require_once __DIR__ . '/auth.php';
require_auth();

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        set_flash('error', 'Token di sicurezza scaduto.');
        header('Location: licenses.php');
        exit;
    }

    $action = $_POST['form_action'] ?? '';

    // 1. KILL-SWITCH SELETTIVO PER SINGOLO PC (Macchina Specifica)
    if ($action === 'toggle_device_killswitch') {
        $devId = (int)$_POST['device_id'];
        $newStatus = $_POST['new_status'] === 'blocked' ? 'blocked' : 'active';
        $pcName = htmlspecialchars($_POST['pc_name'] ?? 'PC');

        $up = $db->prepare("UPDATE csh_devices SET status = :st WHERE id = :id");
        $up->execute([':st' => $newStatus, ':id' => $devId]);

        $msg = $newStatus === 'blocked' 
            ? "⛔ KILL-SWITCH ATTIVATO: Il computer '{$pcName}' è stato BLOCCATO! Non potrà più avviare il software."
            : "✅ SBLOCCATO: Il computer '{$pcName}' è stato riabilitato all'uso.";
        set_flash('success', $msg);
        header('Location: licenses.php');
        exit;
    }

    // 2. Eliminazione singolo PC dalla flotta
    if ($action === 'delete_device') {
        $devId = (int)$_POST['device_id'];
        $del = $db->prepare("DELETE FROM csh_devices WHERE id = :id");
        $del->execute([':id' => $devId]);
        set_flash('success', 'Postazione PC rimossa dallo storico.');
        header('Location: licenses.php');
        exit;
    }

    // 3. Kill-Switch Globale della Licenza (Tutta l'Azienda)
    if ($action === 'toggle_killswitch') {
        $licId = (int)$_POST['license_id'];
        $newStatus = $_POST['new_status'] === 'blocked' ? 'blocked' : 'active';
        $blockMsg = trim($_POST['block_message'] ?? 'Software sospeso o licenza disattivata. Contattare Calogero Pitrone.');

        $stmt = $db->prepare("UPDATE csh_licenses SET status = :st, block_message = :msg WHERE id = :id");
        $stmt->execute([':st' => $newStatus, ':msg' => $blockMsg, ':id' => $licId]);

        $statusText = $newStatus === 'blocked' ? '🔴 BLOCCATA per tutti i PC' : '🟢 SBLOCCATA per tutti i PC';
        set_flash('success', "Stato licenza globale aggiornato: {$statusText}!");
        header('Location: licenses.php');
        exit;
    }

    // 4. Gatekeeper Download Aggiornamento
    if ($action === 'toggle_update') {
        $licId = (int)$_POST['license_id'];
        $allow = (int)$_POST['allow_update'] === 1 ? 1 : 0;

        $stmt = $db->prepare("UPDATE csh_licenses SET allow_update = :allow WHERE id = :id");
        $stmt->execute([':allow' => $allow, ':id' => $licId]);

        $allowText = $allow === 1 ? 'AUTORIZZATO al download della nuova versione' : 'SOSPESO (richiederà autorizzazione)';
        set_flash('success', "Permesso aggiornamento modificato: {$allowText}!");
        header('Location: licenses.php');
        exit;
    }

    // 5. Creazione Nuova Licenza
    if ($action === 'create_license') {
        $appKey = strtolower(trim($_POST['app_key'] ?? ''));
        $clientName = trim($_POST['client_name'] ?? '');
        $licenseKey = strtoupper(trim($_POST['license_key'] ?? ''));
        $allowUpdate = isset($_POST['allow_update']) ? 1 : 0;
        $status = $_POST['status'] === 'blocked' ? 'blocked' : 'active';

        if (empty($licenseKey)) {
            $licenseKey = 'LIC-' . strtoupper(substr($appKey, 0, 3)) . '-' . strtoupper(bin2hex(random_bytes(4)));
        }

        if (empty($appKey) || empty($clientName)) {
            set_flash('error', 'Seleziona il software e inserisci il nome del cliente/sede.');
        } else {
            try {
                $ins = $db->prepare("
                    INSERT INTO csh_licenses 
                    (app_key, client_name, license_key, status, allow_update, current_version, created_at)
                    VALUES (:app, :name, :lic, :st, :allow, '1.0.0', NOW())
                ");
                $ins->execute([
                    ':app'   => $appKey,
                    ':name'  => $clientName,
                    ':lic'   => $licenseKey,
                    ':st'    => $status,
                    ':allow' => $allowUpdate
                ]);
                set_flash('success', "Nuova licenza '{$clientName}' creata con chiave: {$licenseKey}");
                header('Location: licenses.php');
                exit;
            } catch (PDOException $e) {
                set_flash('error', "La chiave licenza '{$licenseKey}' è già presente.");
            }
        }
    }

    // 6. Eliminazione Licenza
    if ($action === 'delete_license') {
        $licId = (int)$_POST['license_id'];
        $del = $db->prepare("DELETE FROM csh_licenses WHERE id = :id");
        $del->execute([':id' => $licId]);
        set_flash('success', 'Licenza e relativi dispositivi eliminati.');
        header('Location: licenses.php');
        exit;
    }
}

// Lettura dati e statistiche
$apps = $db->query("SELECT app_key, name, icon FROM csh_apps ORDER BY name ASC")->fetchAll();

$licenses = $db->query("
    SELECT l.*, a.name as app_name, a.icon as app_icon
    FROM csh_licenses l
    LEFT JOIN csh_apps a ON l.app_key = a.app_key
    ORDER BY l.last_seen DESC, l.id DESC
")->fetchAll();

// Recupera tutti i dispositivi registrati e raggruppali per license_id
$devicesRaw = $db->query("SELECT * FROM csh_devices ORDER BY last_seen DESC")->fetchAll();
$devicesByLic = [];
foreach ($devicesRaw as $dev) {
    $devicesByLic[$dev['license_id']][] = $dev;
}

// KPI
$totalDevices = count($devicesRaw);
$activeDevices = count(array_filter($devicesRaw, fn($d) => $d['status'] === 'active'));
$blockedDevices = count(array_filter($devicesRaw, fn($d) => $d['status'] === 'blocked'));
$totalLicenses = count($licenses);

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Licenze & Kill-Switch PC — Calos Software Hub</title>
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
                <a href="licenses.php" class="nav-item active">Licenze & Clienti</a>
                <a href="apps.php" class="nav-item">Gestione App</a>
                <a href="new_release.php" class="nav-item nav-btn-primary">+ Nuova Release</a>
                <a href="profile.php" class="nav-item">Profilo</a>
                <div class="user-pill">
                    <span class="status-dot"></span>
                    <a href="profile.php" class="username"><?= htmlspecialchars($_SESSION['csh_user'] ?? 'calos') ?></a>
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

        <!-- KPI Licenze & Flotta PC -->
        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon icon-cyan">🏢</div>
                <div class="kpi-content">
                    <span class="kpi-label">Licenze Clienti Attive</span>
                    <h2 class="kpi-value"><?= number_format($totalLicenses) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-indigo">💻</div>
                <div class="kpi-content">
                    <span class="kpi-label">Computer Rilevati (Flotta)</span>
                    <h2 class="kpi-value"><?= number_format($totalDevices) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon icon-emerald">🟢</div>
                <div class="kpi-content">
                    <span class="kpi-label">PC Autorizzati</span>
                    <h2 class="kpi-value"><?= number_format($activeDevices) ?></h2>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon" style="background: rgba(244, 63, 94, 0.15); border: 1px solid rgba(244, 63, 94, 0.3);">⛔</div>
                <div class="kpi-content">
                    <span class="kpi-label">PC Bloccati da Kill-Switch</span>
                    <h2 class="kpi-value" style="color: #fb7185;"><?= number_format($blockedDevices) ?></h2>
                </div>
            </div>
        </section>

        <!-- Sezione Licenze con Dispositivi Collegati -->
        <section class="panel-section">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">Licenze Clienti & Controllo Selettivo Singoli Computer</h3>
                    <p class="panel-subtitle">Monitora i singoli computer su cui gira il software e blocca selettivamente una postazione non autorizzata</p>
                </div>
                <button type="button" class="btn btn-primary" onclick="document.getElementById('newLicenseModal').style.display='flex'">+ Aggiungi Licenza</button>
            </div>

            <?php if (empty($licenses)): ?>
                <div class="empty-state text-center" style="padding: 3rem 1rem;">
                    Nessuna licenza presente. Clicca su "+ Aggiungi Licenza" per registrarne una.
                </div>
            <?php else: ?>
                <?php foreach ($licenses as $lic): ?>
                    <?php $licDevices = $devicesByLic[$lic['id']] ?? []; ?>
                    <div class="license-block-card" style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.5rem; margin-bottom: 1.75rem;">
                        
                        <!-- Header della Licenza Aziendale -->
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; border-bottom: 1px solid var(--border-color); padding-bottom: 1.25rem;">
                            <div style="display:flex; align-items:center; gap:0.85rem;">
                                <span class="app-avatar"><?= htmlspecialchars($lic['app_icon'] ?: '💻') ?></span>
                                <div>
                                    <div style="display:flex; align-items:center; gap:0.6rem;">
                                        <h4 style="font-size:1.15rem; font-weight:800; color:#fff;"><?= htmlspecialchars($lic['client_name']) ?></h4>
                                        <span class="badge badge-neutral"><?= htmlspecialchars($lic['app_name'] ?: $lic['app_key']) ?></span>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:0.6rem; margin-top:0.3rem;">
                                        <code class="code-badge"><?= htmlspecialchars($lic['license_key']) ?></code>
                                        <button type="button" class="copy-icon-btn" data-clipboard="<?= htmlspecialchars($lic['license_key']) ?>" title="Copia Chiave Licenza">📋</button>
                                        <span class="text-muted" style="font-size:0.8rem;">&bull; Versione cliente: v<?= htmlspecialchars($lic['current_version']) ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Azioni Globali di Licenza -->
                            <div style="display:flex; align-items:center; gap:0.6rem; flex-wrap:wrap;">
                                <!-- Gatekeeper Aggiornamento -->
                                <form method="POST" action="licenses.php" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form_action" value="toggle_update">
                                    <input type="hidden" name="license_id" value="<?= $lic['id'] ?>">
                                    <?php if ((int)$lic['allow_update'] === 1): ?>
                                        <input type="hidden" name="allow_update" value="0">
                                        <button type="submit" class="btn btn-sm btn-outline-cyan" title="Revoca autorizzazione download">
                                            ✓ Aggiornamenti: Autorizzato
                                        </button>
                                    <?php else: ?>
                                        <input type="hidden" name="allow_update" value="1">
                                        <button type="submit" class="btn btn-sm btn-primary" title="Autorizza questo cliente a scaricare la nuova versione">
                                            🚀 Autorizza Download
                                        </button>
                                    <?php endif; ?>
                                </form>

                                <!-- Kill-Switch Globale -->
                                <form method="POST" action="licenses.php" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form_action" value="toggle_killswitch">
                                    <input type="hidden" name="license_id" value="<?= $lic['id'] ?>">
                                    <?php if ($lic['status'] === 'active'): ?>
                                        <input type="hidden" name="new_status" value="blocked">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Vuoi bloccare TUTTI i computer di questo cliente?');">
                                            ⛔ Blocca Licenza Globale
                                        </button>
                                    <?php else: ?>
                                        <input type="hidden" name="new_status" value="active">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            ✅ Sblocca Licenza
                                        </button>
                                        <span class="badge badge-danger">TUTTI BLOCCATI</span>
                                    <?php endif; ?>
                                </form>

                                <form method="POST" action="licenses.php" style="display:inline;" onsubmit="return confirm('Eliminare questa licenza?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form_action" value="delete_license">
                                    <input type="hidden" name="license_id" value="<?= $lic['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" title="Elimina Licenza">🗑️</button>
                                </form>
                            </div>
                        </div>

                        <!-- FLOTTA COMPUTER COLLEGATI (KILL-SWITCH SELETTIVO PER SINGOLO PC) -->
                        <div style="margin-top: 1.25rem;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.75rem;">
                                <span style="font-size:0.85rem; font-weight:700; color:var(--text-secondary); text-transform:uppercase; letter-spacing:0.04em;">
                                    💻 Computer & Postazioni Rilevate (<?= count($licDevices) ?>)
                                </span>
                                <?php if (!empty($licDevices)): ?>
                                    <small class="text-muted">Puoi disattivare un singolo PC sospetto o portatile senza fermare gli altri</small>
                                <?php endif; ?>
                            </div>

                            <?php if (empty($licDevices)): ?>
                                <div style="background:rgba(0,0,0,0.2); border:1px dashed var(--border-color); border-radius:var(--radius-md); padding:1rem; text-align:center; font-size:0.85rem; color:var(--text-muted);">
                                    Nessun computer ancora avviato con questa licenza. Appena il cliente aprirà l'eseguibile (.exe), il suo nome PC e IP appariranno qui automaticamente.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="data-table" style="background: rgba(0,0,0,0.25); border-radius: var(--radius-md);">
                                        <thead>
                                            <tr>
                                                <th>Nome Computer / Hostname</th>
                                                <th>Utente Windows</th>
                                                <th>Indirizzo IP</th>
                                                <th>Sistema Operativo</th>
                                                <th>Ultimo Avvio</th>
                                                <th>Stato PC</th>
                                                <th class="text-right">Kill-Switch Singolo PC</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($licDevices as $dev): ?>
                                                <tr>
                                                    <td>
                                                        <strong style="color:#fff; font-size:0.95rem;">💻 <?= htmlspecialchars($dev['pc_name']) ?></strong>
                                                        <small class="text-muted" style="display:block; font-family:var(--font-mono); font-size:0.75rem;">ID: <?= substr($dev['machine_id'], 0, 12) ?>...</small>
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-neutral">👤 <?= htmlspecialchars($dev['os_user'] ?: 'user') ?></span>
                                                    </td>
                                                    <td>
                                                        <code class="code-badge"><?= htmlspecialchars($dev['ip_address'] ?: '—') ?></code>
                                                    </td>
                                                    <td>
                                                        <span class="text-muted" style="font-size:0.82rem;"><?= htmlspecialchars($dev['os_version'] ?: 'Windows') ?></span>
                                                    </td>
                                                    <td>
                                                        <span style="font-size:0.85rem; color: #fff;">
                                                            <?= $dev['last_seen'] ? date('d/m/Y H:i', strtotime($dev['last_seen'])) : '—' ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if ($dev['status'] === 'active'): ?>
                                                            <span class="badge badge-success">🟢 Autorizzato</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-danger">🔴 BLOCCATO (Kill-Switch)</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-right">
                                                        <!-- FORM TOGGLE KILL-SWITCH SELETTIVO PER SINGOLO PC -->
                                                        <form method="POST" action="licenses.php" style="display:inline;">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="form_action" value="toggle_device_killswitch">
                                                            <input type="hidden" name="device_id" value="<?= $dev['id'] ?>">
                                                            <input type="hidden" name="pc_name" value="<?= htmlspecialchars($dev['pc_name']) ?>">

                                                            <?php if ($dev['status'] === 'active'): ?>
                                                                <input type="hidden" name="new_status" value="blocked">
                                                                <button type="submit" class="btn btn-sm btn-danger" 
                                                                        title="Blocca solo questo computer"
                                                                        onclick="return confirm('Vuoi bloccare l\'accesso solo sul computer <?= htmlspecialchars($dev['pc_name']) ?>? Gli altri computer continueranno a funzionare.');">
                                                                    ⛔ Blocca Questo PC
                                                                </button>
                                                            <?php else: ?>
                                                                <input type="hidden" name="new_status" value="active">
                                                                <button type="submit" class="btn btn-sm btn-primary" title="Riattiva questo computer">
                                                                    ✅ Sblocca Questo PC
                                                                </button>
                                                            <?php endif; ?>
                                                        </form>

                                                        <form method="POST" action="licenses.php" style="display:inline;" onsubmit="return confirm('Rimuovere questo PC dallo storico?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="form_action" value="delete_device">
                                                            <input type="hidden" name="device_id" value="<?= $dev['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-secondary" title="Elimina record PC">🗑️</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- Modal Registrazione Nuova Licenza -->
        <div id="newLicenseModal" class="modal-overlay" style="display:none;">
            <div class="modal-card">
                <div class="panel-header">
                    <div>
                        <h3 class="panel-title">Registra Nuova Licenza Cliente</h3>
                        <p class="panel-subtitle">Definisci il cliente e la chiave licenza</p>
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.getElementById('newLicenseModal').style.display='none'">✕</button>
                </div>

                <form method="POST" action="licenses.php" class="standard-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="create_license">

                    <div class="form-group">
                        <label for="app_key">Software <span class="required">*</span></label>
                        <select id="app_key" name="app_key" class="form-input" required>
                            <?php foreach ($apps as $a): ?>
                                <option value="<?= htmlspecialchars($a['app_key']) ?>">
                                    <?= htmlspecialchars($a['icon'] ?: '💻') ?> <?= htmlspecialchars($a['name']) ?> (<?= htmlspecialchars($a['app_key']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="client_name">Nome Cliente / Azienda <span class="required">*</span></label>
                        <input type="text" id="client_name" name="client_name" class="form-input" 
                               placeholder="es: Acme S.r.l." required>
                    </div>

                    <div class="form-group">
                        <label for="license_key">Chiave Licenza (Personalizzata o Automatica)</label>
                        <input type="text" id="license_key" name="license_key" class="form-input mono-font" 
                               placeholder="Lascia vuoto per generarla automaticamente">
                    </div>

                    <div class="form-buttons">
                        <button type="submit" class="btn btn-primary btn-block">Crea e Attiva Licenza</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <footer class="footer">
        <p><strong>Calos Software Hub</strong> &copy; <?= date('Y') ?> &bull; <a href="https://www.calospit.com/" target="_blank" rel="noopener">calospit.com</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
