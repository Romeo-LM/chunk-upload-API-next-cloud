<?php

include __DIR__ . "/constant.php";

/**
 * Crée un dossier sur Nextcloud (MKCOL)
 */
function nextcloud_mkcol(string $path): bool {
    $url = NEXTCLOUD_URL . "/remote.php/dav/files/" . NEXTCLOUD_USER . "/" . ltrim($path, "/");
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => "MKCOL",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return in_array($code, [201, 405]); // 405 = existe déjà
}

/**
 * Upload chunké
 * Assemble le fichier final côté serveur via MOVE
 */
function nextcloud_upload_chunked_optimized(string $file, string $remotePath, int $chunkSize = 10485760): array {

    if (!file_exists($file)) {
        return ['success' => false, 'step' => 'init', 'message' => 'Fichier local introuvable'];
    }

    $chunkIndex = 0;
    $uploadId = uniqid('wp_', true);
    $remoteDir = dirname($remotePath);

    // Crée le dossier sur Nextcloud si nécessaire
    if ($remoteDir && $remoteDir !== '.') {
        if (!nextcloud_mkcol($remoteDir)) {
            return ['success' => false, 'step' => 'mkcol', 'message' => "Impossible de créer le dossier distant '$remoteDir'"];
        }
    }

    // Crée le dossier d'upload temporaire pour les chunks
    $uploadFolderUrl = NEXTCLOUD_URL . "/remote.php/dav/uploads/" . NEXTCLOUD_USER . "/" . $uploadId;
    $ch = curl_init($uploadFolderUrl);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => "MKCOL",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
    ]);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode != 201) {
        return ['success' => false, 'step' => 'mkcol', 'http' => $httpCode, 'message' => "Impossible de créer le dossier d'upload chunké"];
    }

    $handle = fopen($file, 'rb');
    if (!$handle) {
        return ['success' => false, 'step' => 'init', 'message' => 'Impossible d’ouvrir le fichier'];
    }

    // ---------- UPLOAD CHUNKS ----------
    while (!feof($handle)) {
        $chunk = fread($handle, $chunkSize);
        if ($chunk === false) {
            fclose($handle);
            return ['success' => false, 'step' => 'chunk_upload', 'message' => "Erreur lecture chunk $chunkIndex"];
        }

        $chunkUrl = $uploadFolderUrl . "/" . $chunkIndex;

        $ch = curl_init($chunkUrl);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $chunk,
            CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
            CURLOPT_HTTPHEADER => ["Content-Type: application/octet-stream"],
        ]);

        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            fclose($handle);
            return ['success' => false, 'step' => 'chunk_upload', 'http' => $httpCode, 'message' => "Échec upload chunk $chunkIndex ($curlErr)"];
        }

        $chunkIndex++;
    }

    fclose($handle);

    // ---------- ASSEMBLAGE CÔTÉ SERVEUR ----------
    $destination = NEXTCLOUD_URL . "/remote.php/dav/files/" . NEXTCLOUD_USER . "/" . ltrim($remotePath, "/");
    $source = $uploadFolderUrl . "/.file";

    // MOVE du fichier final côté serveur
    $ch = curl_init($source);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => "MOVE",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
        CURLOPT_HTTPHEADER => ["Destination: $destination"],
    ]);

    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if (!in_array($httpCode, [201, 204])) {
        return ['success' => false, 'step' => 'assemble', 'http' => $httpCode, 'message' => "Erreur assemblage final ($curlErr)"];
    }

    return [
        'success' => true,
        'step' => 'done',
        'http' => $httpCode,
        'message' => "Upload chunké terminé ($chunkIndex chunks) et fichier final créé dans '$remotePath'",
    ];
}

// ---------- EXEMPLE D'UTILISATION ----------

$fileToUpload = __DIR__ . '/test_chunk.bin';

// Upload du fichier
$result = nextcloud_upload_chunked_optimized( $fileToUpload, 'uploads/test_chunk.bin'
);

if ($result['success']) {
    echo "OK " . $result['message'] . " (HTTP code : " . $result['http'] . ")";
} else {
    echo "ERROR [" . $result['step'] . "] " . $result['message'];
}
