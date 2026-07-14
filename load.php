<?php
/**
 * load.php — membaca dbase.json dan mengirimkannya ke browser.
 *
 * Endpoint:   GET   ./load.php
 * Response:   isi dbase.json apa adanya (application/json) ATAU
 *             { "_empty": true, "saved_at": null } kalau file belum ada.
 *
 * Catatan:
 *  - Kalau ARSIRUANG_TOKEN di save.php diisi, isi juga di sini supaya konsisten.
 *  - File ini WAJIB diletakkan di folder yang sama dengan dbase.json.
 */

// ============ KONFIG ============
$ARSIRUANG_TOKEN = '';   // <- harus identik dengan save.php
$DBFILE       = __DIR__ . '/dbase.json';
// ===================================

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Arsiruang-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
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

if (!file_exists($DBFILE)) {
  // File belum dibuat — kembalikan struktur kosong, biarkan client tahu.
  echo json_encode([
    '_type'    => 'arsiruang_full_db',
    '_empty'   => true,
    '_saved_at'=> null,
    'db'       => ['clients'=>[], 'settings'=>new stdClass()],
  ]);
  exit;
}

$size = @filesize($DBFILE);
header('Content-Length: ' . $size);

// Stream file langsung — cepat & hemat memori
$fp = @fopen($DBFILE, 'rb');
if (!$fp) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'cannot_open']); exit;
}
flock($fp, LOCK_SH);
fpassthru($fp);
flock($fp, LOCK_UN);
fclose($fp);
