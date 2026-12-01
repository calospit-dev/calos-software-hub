<?php
/**
 * ======================================================================
 * Calos Software Hub — API v1: Controllo Versione, Licenza & Kill-Switch
 * Supporta:
 * 1. Kill-Switch Globale di Licenza
 * 2. Kill-Switch Selettivo per Singolo PC (Machine ID / Nome Host)
 * 3. Gatekeeper Pagamenti per Aggiornamenti OTA
 * ======================================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

$appKey = strtolower(trim($_GET['app'] ?? ''));
$currentVersion = trim($_GET['current_version'] ?? $_GET['v'] ?? '0.0.0');
$licenseKey = trim($_GET['license_key'] ?? $_GET['lic'] ?? '');
$machineId = trim($_GET['machine_id'] ?? $_GET['mid'] ?? '');
$pcName = trim($_GET['pc_name'] ?? $_GET['hostname'] ?? 'PC-Client');
$osUser = trim($_GET['os_user'] ?? $_GET['user'] ?? 'user');
$osInfo = trim($_GET['os_info'] ?? $_GET['os'] ?? 'Windows');
$clientName = trim($_GET['client_name'] ?? '');

if (empty($appKey)) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Parametro mancante: specificare "app" (es: ?app=bustepaga)'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $db = get_db();

    // 1. Telemetria IP
    $ipAddress = $_SERVER['HTTP_CF_CONNECTING_IP'] 
              ?? $_SERVER['HTTP_X_FORWARDED_FOR'] 
              ?? $_SERVER['REMOTE_ADDR'] 
              ?? '127.0.0.1';
    if (strpos($ipAddress, ',') !== false) {
        $ipAddress = trim(explode(',', $ipAddress)[0]);
    }
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Client', 0, 255);

    // Registra evento in csh_logs
    $logStmt = $db->prepare("
        INSERT INTO csh_logs (app_key, client_version, ip_address, user_agent, action, timestamp)
        VALUES (:app_key, :client_version, :ip_address, :user_agent, 'check', NOW())
    ");
    $logStmt->execute([
        ':app_key'        => $appKey,
        ':client_version' => $currentVersion,
        ':ip_address'     => $ipAddress,
        ':user_agent'     => $userAgent
    ]);

    // 2. Controllo Esistenza Applicazione
    $appStmt = $db->prepare("SELECT id, app_key, name FROM csh_apps WHERE app_key = :app_key LIMIT 1");
    $appStmt->execute([':app_key' => $appKey]);
    $app = $appStmt->fetch();

    if (!$app) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => "Applicazione '{$appKey}' non trovata nel registro Calos Software Hub."
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 3. Risoluzione Licenza
    $license = null;
    if (!empty($licenseKey)) {
        $licStmt = $db->prepare("SELECT * FROM csh_licenses WHERE license_key = :lic LIMIT 1");
        $licStmt->execute([':lic' => $licenseKey]);
        $license = $licStmt->fetch();
    }

    // Fallback: cerca la licenza predefinita attiva per questa app se la chiave non è stata fornita
    if (!$license) {
        $licStmt = $db->prepare("SELECT * FROM csh_licenses WHERE app_key = :app ORDER BY id ASC LIMIT 1");
        $licStmt->execute([':app' => $appKey]);
        $license = $licStmt->fetch();
    }

    if ($license) {
        // Aggiorna ultimo contatto della licenza
        $upLic = $db->prepare("UPDATE csh_licenses SET current_version = :ver, last_ip = :ip, last_seen = NOW() WHERE id = :id");
        $upLic->execute([':ver' => $currentVersion, ':ip' => $ipAddress, ':id' => $license['id']]);

        // A) LIVELLO 1: KILL-SWITCH GLOBALE DELLA LICENZA
        if ($license['status'] === 'blocked') {
            echo json_encode([
                'status'         => 'blocked',
                'kill_switch'    => true,
                'scope'          => 'license',
                'app'            => $appKey,
                'license_key'    => $license['license_key'],
                'client_name'    => $license['client_name'],
                'block_title'    => '⛔ ACCESSO PROGRAMMA SOSPESO',
                'block_message'  => $license['block_message'] ?: 'Licenza disattivata o non rinnovata. Contattare ' . VENDOR_CONTACT_NAME . ' (' . ADMIN_DEFAULT_EMAIL . ') per riattivare il software.'
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            exit;
        }

        // B) LIVELLO 2: TRACCIAMENTO & KILL-SWITCH SELETTIVO PER SINGOLO PC
        if (!empty($machineId)) {
            $devStmt = $db->prepare("SELECT * FROM csh_devices WHERE license_id = :lic_id AND machine_id = :mid LIMIT 1");
            $devStmt->execute([':lic_id' => $license['id'], ':mid' => $machineId]);
            $device = $devStmt->fetch();

            if (!$device) {
                // Registra nuovo computer associato a questa licenza
                try {
                    $insDev = $db->prepare("
                        INSERT INTO csh_devices 
                        (license_id, app_key, machine_id, pc_name, os_user, os_version, ip_address, current_version, status, first_seen, last_seen)
                        VALUES 
                        (:lic_id, :app, :mid, :pc, :user, :os, :ip, :ver, 'active', NOW(), NOW())
                    ");
                    $insDev->execute([
                        ':lic_id' => $license['id'],
                        ':app'    => $appKey,
                        ':mid'    => $machineId,
                        ':pc'     => $pcName,
                        ':user'   => $osUser,
                        ':os'     => $osInfo,
                        ':ip'     => $ipAddress,
                        ':ver'    => $currentVersion
                    ]);
                    $devId = (int)$db->lastInsertId();
                    $devStmt = $db->prepare("SELECT * FROM csh_devices WHERE id = :id");
                    $devStmt->execute([':id' => $devId]);
                    $device = $devStmt->fetch();
                } catch (Exception $e) {
                    // Ignora conflitti rari di concorrenza
                }
            } else {
                // Aggiorna dati del PC
                $upDev = $db->prepare("
                    UPDATE csh_devices 
                    SET pc_name = :pc, os_user = :user, os_version = :os, ip_address = :ip, current_version = :ver, last_seen = NOW() 
                    WHERE id = :id
                ");
                $upDev->execute([
                    ':pc'   => $pcName,
                    ':user' => $osUser,
                    ':os'   => $osInfo,
                    ':ip'   => $ipAddress,
                    ':ver'  => $currentVersion,
                    ':id'   => $device['id']
                ]);
            }

            // CONTROLLO KILL-SWITCH SELETTIVO SUL SINGOLO COMPUTER!
            if ($device && $device['status'] === 'blocked') {
                echo json_encode([
                    'status'         => 'blocked',
                    'kill_switch'    => true,
                    'scope'          => 'device',
                    'app'            => $appKey,
                    'pc_name'        => $device['pc_name'],
                    'os_user'        => $device['os_user'],
                    'license_key'    => $license['license_key'],
                    'client_name'    => $license['client_name'],
                    'block_title'    => '⛔ POSTAZIONE PC BLOCCATA',
                    'block_message'  => $device['block_message'] ?: "La postazione '{$device['pc_name']}' è stata disattivata da " . VENDOR_CONTACT_NAME . ". Contattare l'amministratore per riabilitare questo computer."
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                exit;
            }
        }
    }

    // 4. Controllo Nuove Release
    $relStmt = $db->prepare("
        SELECT id, version, release_date, changelog, file_path, sha256, is_mandatory
        FROM csh_releases
        WHERE app_id = :app_id
        ORDER BY release_date DESC, id DESC
        LIMIT 1
    ");
    $relStmt->execute([':app_id' => $app['id']]);
    $latestRelease = $relStmt->fetch();

    if (!$latestRelease) {
        echo json_encode([
            'status'                 => 'success',
            'kill_switch'            => false,
            'app'                    => $appKey,
            'app_name'               => $app['name'],
            'current_client_version' => $currentVersion,
            'has_update'             => false,
            'latest_version'         => null,
            'message'                => 'Nessuna release pubblica disponibile per questa applicazione.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 5. Verifica SemVer
    $hasUpdate = version_compare($currentVersion, $latestRelease['version'], '<');

    if ($hasUpdate) {
        $rawChangelog = trim($latestRelease['changelog'] ?? '');
        $changelogLines = [];
        if (!empty($rawChangelog)) {
            $lines = preg_split('/\r\n|\r|\n/', $rawChangelog);
            foreach ($lines as $line) {
                $trimmed = trim(ltrim(trim($line), '-*• '));
                if (!empty($trimmed)) {
                    $changelogLines[] = $trimmed;
                }
            }
        }
        if (empty($changelogLines)) {
            $changelogLines[] = "Aggiornamento alla versione " . $latestRelease['version'];
        }

        // Gatekeeper Download (autorizzazione pagamenti)
        $isAuthorized = $license ? ((int)$license['allow_update'] === 1) : false;

        $baseUrl = get_base_url();
        $downloadUrl = null;
        if ($isAuthorized) {
            $downloadUrl = $baseUrl . "/api/v1/download.php?app=" . urlencode($appKey) . "&v=" . urlencode($latestRelease['version']);
            if ($license) {
                $downloadUrl .= "&license_key=" . urlencode($license['license_key']);
            }
        }

        echo json_encode([
            'status'                 => 'success',
            'kill_switch'            => false,
            'app'                    => $appKey,
            'app_name'               => $app['name'],
            'client_name'            => $license ? $license['client_name'] : 'Postazione Client',
            'pc_name'                => $pcName,
            'license_key'            => $license ? $license['license_key'] : null,
            'current_client_version' => $currentVersion,
            'has_update'             => true,
            'latest_version'         => $latestRelease['version'],
            'release_date'           => date('Y-m-d', strtotime($latestRelease['release_date'])),
            'mandatory'              => (bool)$latestRelease['is_mandatory'],
            'changelog'              => $changelogLines,
            'update_authorized'      => $isAuthorized,
            'download_url'           => $downloadUrl,
            'sha256'                 => $latestRelease['sha256'] ?? '',
            'notice'                 => $isAuthorized 
                ? 'Aggiornamento autorizzato e pronto per il download.' 
                : "È disponibile la nuova versione v{$latestRelease['version']}! L'installazione richiede l'autorizzazione di " . VENDOR_CONTACT_NAME . ". Contattare l'amministratore per abilitare il download."
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    } else {
        echo json_encode([
            'status'                 => 'success',
            'kill_switch'            => false,
            'app'                    => $appKey,
            'app_name'               => $app['name'],
            'client_name'            => $license ? $license['client_name'] : null,
            'pc_name'                => $pcName,
            'current_client_version' => $currentVersion,
            'has_update'             => false,
            'latest_version'         => $latestRelease['version'],
            'message'                => 'Il software è aggiornato alla versione più recente.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Errore interno del server durante il controllo.',
        'debug'   => $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}
