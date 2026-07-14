<?php
/**
 * save.php — menerima POST JSON dari Arsiruang.Com dan menyimpan ke dbase.json
 *
 * Endpoint:   POST  ./save.php
 * Body:       application/json   isi: { "_type":"arsiruang_full_db", ... }
 * Response:   { "ok": true, "saved_at": "...", "bytes": 123, "clients": 5 }
 *
 * Catatan keamanan:
 *  - File ini WAJIB diletakkan di folder yang sama dengan Arsiruang.html
 *    DAN dbase.json (yang akan dibuat otomatis di lokasi yang sama).
 *  - Untuk mencegah orang lain meng-overwrite database, set ARSIRUANG_TOKEN di bawah
 *    dan kirimkan token yang sama dari HTML (header X-Arsiruang-Token).
 *    Kalau dibiarkan kosong = endpoint terbuka (cocok untuk akses internal).
 *  - Versi dbase.json sebelumnya disimpan otomatis ke dbase.json.bak (rotasi 1 langkah).
 */

// ============ KONFIG ============
$ARSIRUANG_TOKEN = '';   // <- isi string rahasia (misal: 'rab1tS3cr3t'). Kosongkan kalau tidak pakai auth.
$DBFILE       = __DIR__ . '/dbase.json';
$BAKFILE      = __DIR__ . '/dbase.json.bak';
$MAX_BYTES    = 50 * 1024 * 1024; // 50 MB hard limit, lebih dari cukup
// ===================================

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
// CORS — same-origin biasanya cukup; longgarkan kalau perlu.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Arsiruang-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok'=>false,'error'=>'method_not_allowed']); exit;
}

// Auth (opsional)
if ($ARSIRUANG_TOKEN !== '') {
  $sent = isset($_SERVER['HTTP_X_ARSIRUANG_TOKEN']) ? $_SERVER['HTTP_X_ARSIRUANG_TOKEN'] : '';
  if (!hash_equals($ARSIRUANG_TOKEN, $sent)) {
    http_response_code(401);
    echo json_encode(['ok'=>false,'error'=>'unauthorized']); exit;
  }
}

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '') {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'empty_body']); exit;
}
if (strlen($raw) > $MAX_BYTES) {
  http_response_code(413);
  echo json_encode(['ok'=>false,'error'=>'payload_too_large']); exit;
}

// Validasi JSON
$parsed = json_decode($raw, true);
if ($parsed === null && json_last_error() !== JSON_ERROR_NONE) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'invalid_json','detail'=>json_last_error_msg()]); exit;
}
// Sanity-check struktur minimal
if (!is_array($parsed) || (!isset($parsed['db']) && !isset($parsed['clients']))) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'unexpected_shape','hint'=>'expected key db or clients']); exit;
}

// Backup file lama (rotasi 1 step) sebelum overwrite
if (file_exists($DBFILE)) {
  @copy($DBFILE, $BAKFILE);
}

// Tulis dengan lock supaya tidak tabrakan kalau ada 2 user nge-save bersamaan
$tmp = $DBFILE . '.tmp';
$h = @fopen($tmp, 'wb');
if (!$h) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'cannot_open_tmp']); exit;
}
if (!flock($h, LOCK_EX)) { fclose($h); http_response_code(500); echo json_encode(['ok'=>false,'error'=>'cannot_lock']); exit; }
$written = fwrite($h, $raw);
fflush($h);
flock($h, LOCK_UN);
fclose($h);

if ($written === false) {
  @unlink($tmp);
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'write_failed']); exit;
}

// Atomic rename
if (!@rename($tmp, $DBFILE)) {
  @unlink($tmp);
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'rename_failed']); exit;
}

$clients = 0;
if (isset($parsed['db']['clients']) && is_array($parsed['db']['clients'])) $clients = count($parsed['db']['clients']);
elseif (isset($parsed['clients']) && is_array($parsed['clients'])) $clients = count($parsed['clients']);

echo json_encode([
  'ok'       => true,
  'saved_at' => date('c'),
  'bytes'    => $written,
  'clients'  => $clients,
  'file'     => basename($DBFILE),
]);
