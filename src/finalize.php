<?php
include __DIR__ . "/constant.php";
header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);
$uploadId = $data['uploadId'] ?? null;
$fileName = $data['fileName'] ?? null;

if (!$uploadId || !$fileName) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing parameters']);
    exit;
}

$user = NEXTCLOUD_USER;
$base = NEXTCLOUD_URL . "/remote.php/dav/uploads/$user/$uploadId";

/* ---------- 1️⃣ Vérifier dossier upload ---------- */
$ch = curl_init($base);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => "PROPFIND",
    CURLOPT_HTTPHEADER => ["Depth: 0"],
    CURLOPT_USERPWD => $user . ":" . NEXTCLOUD_APP_PASSWORD,
    CURLOPT_RETURNTRANSFER => true,
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code === 404) {
    http_response_code(404);
    echo json_encode(['error' => 'Upload session not found', 'uploadId' => $uploadId]);
    exit;
}

/* ---------- 2️⃣ Vérifier .file ---------- */
$source = "$base/.file";

$ch = curl_init($source);
curl_setopt_array($ch, [
    CURLOPT_NOBODY => true,
    CURLOPT_CUSTOMREQUEST => "HEAD",
    CURLOPT_USERPWD => $user . ":" . NEXTCLOUD_APP_PASSWORD,
    CURLOPT_RETURNTRANSFER => true,
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code !== 200) {
    http_response_code(409);
    echo json_encode([
        'error' => '.file not ready (missing chunks)',
        'uploadId' => $uploadId
    ]);
    exit;
}

/* ---------- 3️⃣ MOVE ---------- */
$destination = NEXTCLOUD_URL . "/remote.php/dav/files/$user/uploads/" . basename($fileName);

$ch = curl_init($source);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => "MOVE",
    CURLOPT_USERPWD => $user . ":" . NEXTCLOUD_APP_PASSWORD,
    CURLOPT_HTTPHEADER => ["Destination: $destination"],
    CURLOPT_RETURNTRANSFER => true,
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if (!in_array($code, [201, 204])) {
    http_response_code(500);
    echo json_encode(['error' => 'MOVE failed', 'http' => $code]);
    exit;
}

echo json_encode(['success' => true]);
