<?php
// POST device, action=ball|reset, amount, key  -> บันทึกเหตุการณ์ (ต้องมี key ตรงกับ API_KEY)
// GET  ?device=cart01                          -> ยอดลูกปัจจุบัน + 20 เหตุการณ์ล่าสุด (เปิดดูได้ทุกคน)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
require __DIR__ . '/db.php';

function current_total(PDO $pdo, string $device): int {
  $sql = "SELECT COALESCE(SUM(amount), 0) FROM ball_events
          WHERE device_id = :d AND event = 'ball'
            AND id > COALESCE((SELECT MAX(id) FROM ball_events
                               WHERE device_id = :d2 AND event = 'reset'), 0)";
  $st = $pdo->prepare($sql);
  $st->execute([':d' => $device, ':d2' => $device]);
  return (int)$st->fetchColumn();
}

$device = $_REQUEST['device'] ?? 'cart01';
if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $device)) {
  http_response_code(400); echo json_encode(['error' => 'bad device']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $need = getenv('API_KEY');
  if ($need && !hash_equals($need, (string)($_POST['key'] ?? ''))) {
    http_response_code(401); echo json_encode(['error' => 'bad key']); exit;
  }
  $action = $_POST['action'] ?? '';
  $amount = (int)($_POST['amount'] ?? 0);
  if (!in_array($action, ['ball', 'reset'], true) || $amount < 0 || $amount > 1000) {
    http_response_code(400); echo json_encode(['error' => 'bad input']); exit;
  }
  $st = $pdo->prepare('INSERT INTO ball_events (device_id, event, amount) VALUES (?, ?, ?)');
  $st->execute([$device, $action, $action === 'ball' ? $amount : 0]);
  echo json_encode(['ok' => true, 'total' => current_total($pdo, $device)]);
  exit;
}

$st = $pdo->prepare("SELECT event, amount,
                            to_char(created_at AT TIME ZONE 'Asia/Bangkok', 'YYYY-MM-DD HH24:MI:SS') AS created_at
                     FROM ball_events WHERE device_id = ? ORDER BY id DESC LIMIT 20");
$st->execute([$device]);
echo json_encode([
  'device' => $device,
  'total'  => current_total($pdo, $device),
  'recent' => $st->fetchAll(),
], JSON_UNESCAPED_UNICODE);
