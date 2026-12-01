<?php
/**
 * ======================================================================
 * Calos Software Hub — API v1: Download Sicuro & Tracciato del Pacchetto
 * Endpoint: /api/v1/download.php?app={app_key}&v={version}
 * ======================================================================
 */

require_once __DIR__ . '/../../config/database.php';

$appKey = trim($_GET['app'] ?? '');
$version = trim($_GET['v'] ?? $_GET['version'] ?? '');
$releaseId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$licenseKey = trim($_GET['license_key'] ?? $_GET['lic'] ?? '');

if (empty($appKey) && $releaseId <= 0) {
    http_response_code(400);
    die("Parametri richiesta non validi. Specificare 'app' e 'v' oppure 'id'.");
}

try {
    $db = get_db();

    // Verifica autorizzazione licenza se fornita
    if (!empty($licenseKey)) {
        $lStmt = $db->prepare("SELECT * FROM csh_licenses WHERE license_key = :lic LIMIT 1");
        $lStmt->execute([':lic' => $licenseKey]);
        $lic = $lStmt->fetch();

        if ($lic) {
            if ($lic['status'] === 'blocked') {
                http_response_code(403);
                die("Accesso bloccato: questa licenza è stata sospesa. Contattare " . VENDOR_CONTACT_NAME . ".");
            }
            if ((int)$lic['allow_update'] !== 1) {
                http_response_code(403);
                die("Download non autorizzato. Contattare " . VENDOR_CONTACT_NAME . " per abilitare l'aggiornamento.");
            }
        }
    }

    // 1. Trova la release richiesta
    if ($releaseId > 0) {
        $stmt = $db->prepare("
            SELECT r.*, a.app_key, a.name as app_name
            FROM csh_releases r
            JOIN csh_apps a ON r.app_id = a.id
            WHERE r.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $releaseId]);
    } else {
        $stmt = $db->prepare("
            SELECT r.*, a.app_key, a.name as app_name
            FROM csh_releases r
            JOIN csh_apps a ON r.app_id = a.id
            WHERE a.app_key = :app_key AND r.version = :version
            ORDER BY r.id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':app_key' => $appKey,
            ':version' => $version
        ]);
    }

    $release = $stmt->fetch();

    if (!$release) {
        http_response_code(404);
        die("Release non trovata per l'applicazione e versione specificata.");
    }

    // 2. Risolvi il percorso fisico del file e previeni Path Traversal
    $fileName = basename($release['file_path']);
    $fullPath = STORAGE_PATH . $fileName;

    // Se per caso file_path era assoluto o relativo personalizzato
    if (!file_exists($fullPath) && file_exists($release['file_path'])) {
        $fullPath = $release['file_path'];
    }

    if (!file_exists($fullPath) || !is_readable($fullPath)) {
        http_response_code(404);
        die("Il pacchetto di installazione richiesto non è presente nello storage del server.");
    }

    // 3. Incrementa il contatore download
    $upStmt = $db->prepare("UPDATE csh_releases SET download_count = download_count + 1 WHERE id = :id");
    $upStmt->execute([':id' => $release['id']]);

    // 4. Registra l'evento di download in csh_logs
    $ipAddress = $_SERVER['HTTP_CF_CONNECTING_IP'] 
              ?? $_SERVER['HTTP_X_FORWARDED_FOR'] 
              ?? $_SERVER['REMOTE_ADDR'] 
              ?? '127.0.0.1';
    if (strpos($ipAddress, ',') !== false) {
        $ipAddress = trim(explode(',', $ipAddress)[0]);
    }
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Client', 0, 255);

    $logStmt = $db->prepare("
        INSERT INTO csh_logs (app_key, client_version, ip_address, user_agent, action, timestamp)
        VALUES (:app_key, :client_version, :ip_address, :user_agent, 'download', NOW())
    ");
    $logStmt->execute([
        ':app_key' => $release['app_key'],
        ':client_version' => $release['version'],
        ':ip_address' => $ipAddress,
        ':user_agent' => $userAgent
    ]);

    // 5. Invia gli Header HTTP per il download binario protetto
    $fileSize = filesize($fullPath);
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    $contentTypes = [
        'zip' => 'application/zip',
        'exe' => 'application/octet-stream',
        'tar' => 'application/x-tar',
        'gz'  => 'application/gzip',
        '7z'  => 'application/x-7z-compressed',
    ];
    $contentType = $contentTypes[$extension] ?? 'application/octet-stream';

    // Pulisce il buffer di output per evitare byte spuri
    if (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Content-Length: ' . $fileSize);

    // Se è disponibile l'hash sha256 nei metadati della release, invialo anche negli header HTTP!
    if (!empty($release['sha256'])) {
        header('X-Checksum-SHA256: ' . $release['sha256']);
    }

    // 6. Streaming del file a blocchi da 64KB (memory-safe per file grandi)
    $handle = fopen($fullPath, 'rb');
    if ($handle === false) {
        http_response_code(500);
        die("Errore durante l'apertura dello stream del file.");
    }

    while (!feof($handle)) {
        echo fread($handle, 65536);
        flush();
    }
    fclose($handle);
    exit;

} catch (Exception $e) {
    http_response_code(500);
    die("Errore interno durante il download: " . htmlspecialchars($e->getMessage()));
}
