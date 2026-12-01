<?php
/**
 * ======================================================================
 * Calos Software Hub — API v1: Pubblicazione Automatica da Script/CLI
 * Endpoint: POST /api/v1/publish.php
 * Autenticazione: Header 'X-CSH-Secret' oppure campo form 'secret_key'
 * ======================================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Metodo non consentito. Richiesto POST.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

// 1. Verifica Master Secret Key
$secret = $_SERVER['HTTP_X_CSH_SECRET'] ?? $_POST['secret_key'] ?? '';
if (empty(MASTER_SECRET_KEY) || empty($secret) || !hash_equals(MASTER_SECRET_KEY, $secret)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Autenticazione fallita: Secret Key non valida o assente.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$appKey = strtolower(trim($_POST['app'] ?? $_POST['app_key'] ?? ''));
$version = trim($_POST['version'] ?? '');
$changelog = trim($_POST['changelog'] ?? '');
$isMandatory = !empty($_POST['is_mandatory']) ? 1 : 0;

$version = preg_replace('/[^0-9\.]/', '', $version);

if (empty($appKey) || empty($version) || empty($changelog)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Parametri mancanti: app_key, version e changelog sono obbligatori.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_FILES['package']) || $_FILES['package']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'File pacchetto mancante o errore durante l\'upload.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $db = get_db();

    // 2. Verifica se l'applicazione esiste, altrimenti creala al volo (Auto-Discovery)
    $appStmt = $db->prepare("SELECT id, name FROM csh_apps WHERE app_key = :app_key LIMIT 1");
    $appStmt->execute([':app_key' => $appKey]);
    $app = $appStmt->fetch();

    if (!$app) {
        $appName = trim($_POST['app_name'] ?? ucfirst(str_replace(['-', '_'], ' ', $appKey)));
        $insApp = $db->prepare("
            INSERT INTO csh_apps (app_key, name, description, icon, created_at)
            VALUES (:app_key, :name, 'Applicazione registrata via CLI/Script', '💻', NOW())
        ");
        $insApp->execute([
            ':app_key' => $appKey,
            ':name' => $appName
        ]);
        $appId = (int)$db->lastInsertId();
    } else {
        $appId = (int)$app['id'];
    }

    // 3. Verifica se la versione esiste già
    $checkVer = $db->prepare("SELECT id FROM csh_releases WHERE app_id = :app_id AND version = :version");
    $checkVer->execute([':app_id' => $appId, ':version' => $version]);
    if ($checkVer->fetch()) {
        http_response_code(409);
        echo json_encode([
            'status' => 'error',
            'message' => "La versione v{$version} esiste già per questa applicazione. Incrementa la versione."
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 4. Salva il file nello storage protetto
    if (!is_dir(STORAGE_PATH)) {
        mkdir(STORAGE_PATH, 0755, true);
    }

    $extension = strtolower(pathinfo($_FILES['package']['name'], PATHINFO_EXTENSION));
    $cleanFileName = sprintf("%s_v%s_%s.%s", $appKey, $version, date('Ymd_His'), $extension);
    $destPath = STORAGE_PATH . $cleanFileName;

    if (!move_uploaded_file($_FILES['package']['tmp_name'], $destPath)) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Impossibile archiviare il file su disco.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 5. Calcola hash SHA-256 in tempo reale
    $sha256 = hash_file('sha256', $destPath);

    // 6. Registra la release nel database
    $insRel = $db->prepare("
        INSERT INTO csh_releases (app_id, version, release_date, changelog, file_path, sha256, is_mandatory, download_count)
        VALUES (:app_id, :version, NOW(), :changelog, :file_path, :sha256, :is_mandatory, 0)
    ");
    $insRel->execute([
        ':app_id'       => $appId,
        ':version'      => $version,
        ':changelog'    => $changelog,
        ':file_path'    => $cleanFileName,
        ':sha256'       => $sha256,
        ':is_mandatory' => $isMandatory
    ]);

    $releaseId = (int)$db->lastInsertId();
    $baseUrl = get_base_url();

    http_response_code(201);
    echo json_encode([
        'status' => 'success',
        'message' => "Release v{$version} pubblicata con successo per '{$appKey}'!",
        'release_id' => $releaseId,
        'app' => $appKey,
        'version' => $version,
        'sha256' => $sha256,
        'download_url' => $baseUrl . "/api/v1/download.php?app={$appKey}&v={$version}",
        'check_url' => $baseUrl . "/api/v1/check.php?app={$appKey}&current_version=0.0.0"
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Errore durante la pubblicazione: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}
