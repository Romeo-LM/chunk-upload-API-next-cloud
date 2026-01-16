<?php
include __DIR__ . "/constant.php";

$uploadId = $_POST['uploadId'];
$chunkIndex = (int)$_POST['chunkIndex'];

$chunk = file_get_contents($_FILES['chunk']['tmp_name']);
$base = NEXTCLOUD_URL . "/remote.php/dav/uploads/" . NEXTCLOUD_USER;
$dir = "$base/$uploadId";

// MKCOL (safe)
$ch = curl_init($dir);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => "MKCOL",
    CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
    CURLOPT_RETURNTRANSFER => true
]);
curl_exec($ch);
curl_close($ch);

// PUT chunk
$ch = curl_init("$dir/$chunkIndex");
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => "PUT",
    CURLOPT_POSTFIELDS => $chunk,
    CURLOPT_USERPWD => NEXTCLOUD_USER . ":" . NEXTCLOUD_APP_PASSWORD,
    CURLOPT_HTTPHEADER => ["Content-Type: application/octet-stream"]
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

http_response_code($code >= 200 && $code < 300 ? 200 : 500);
