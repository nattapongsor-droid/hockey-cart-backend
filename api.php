<?php
// GET  ?device=cart01[&ping=1&key=...&rssi=-60]
//      -> ยอดรอบปัจจุบัน, สถานะบอร์ด, เวลาเริ่มรอบ, สรุป 10 รอบล่าสุด, 20 เหตุการณ์ล่าสุด (เปิดดูได้ทุกคน)
// POST device, action=ball|reset, amount, key, source=cart|web
//      -> บันทึกเหตุการณ์ ข้อมูลจากรถต้องมี key ตรงกับ API_KEY ที่ตั้งใน Render
//         ส่วนการจบรอบจากหน้าเว็บ (action=reset, source=web) กดได้โดยไม่ต้องใช้รหัส
// GET  ?device=cart01&full=1 -> ทุกรอบและทุกเหตุการณ์ (ใช้ในหน้า table.html)
// GET  ?device=cart01&export=rounds|events -> ดาวน์โหลดไฟล์ CSV (เปิดใน Excel ได้)
// POST device, action=wipe, source=web   -> ลบประวัติทั้งหมด (ไม่ต้องใช้ key)
// POST device, action=compact, source=web
//      -> ล้างรายการเหตุการณ์: รวมลูกทีละลูกของแต่ละรอบให้เหลือรายการเดียว (ยอดแต่ละรอบไม่เปลี่ยน)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
date_default_timezone_set('Asia/Bangkok');
require __DIR__ . '/db.php';

const TF = "'YYYY-MM-DD HH24:MI:SS'";

// สรุปเป็นรอบ: ทุกครั้งที่รีเซ็ตคือจบรอบเดิมและเริ่มรอบใหม่
function sessions(PDO $pdo, string $device, int $limit = 10): array {
  $sql = "WITH e AS (
            SELECT id, event, amount, created_at,
                   SUM(CASE WHEN event = 'reset' THEN 1 ELSE 0 END) OVER (ORDER BY id) AS seg
            FROM ball_events WHERE device_id = :d
          ), s AS (
            SELECT seg,
                   SUM(CASE WHEN event = 'ball' THEN amount ELSE 0 END) AS balls,
                   MIN(created_at) AS seg_begin,
                   MIN(created_at) FILTER (WHERE event = 'ball') AS first_ball
            FROM e GROUP BY seg
          ), t AS (
            -- เวลาเริ่มรอบ = ลูกแรกของรอบ (ถ้ายังไม่มีลูก ใช้เวลาที่รีเซ็ต) · เวลาจบ = ตอนกดจบรอบถัดไป
            SELECT seg, balls, first_ball, COALESCE(first_ball, seg_begin) AS started,
                   LEAD(seg_begin) OVER (ORDER BY seg) AS ended FROM s
          )
          SELECT seg + 1 AS round, balls,
                 to_char(started AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS started,
                 to_char(ended   AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS ended,
                 CASE WHEN first_ball IS NULL THEN 0
                      ELSE GREATEST(0, ROUND(EXTRACT(EPOCH FROM (COALESCE(ended, now()) - started)) / 60.0))::int END AS minutes
          FROM t ORDER BY seg DESC LIMIT " . (int)$limit;
  $st = $pdo->prepare($sql);
  $st->execute([':d' => $device]);
  $rows = $st->fetchAll();
  foreach ($rows as &$r) { $r['balls'] = (int)$r['balls']; $r['round'] = (int)$r['round']; $r['minutes'] = (int)$r['minutes']; }
  return $rows;
}

// บันทึกว่าบอร์ดเพิ่งติดต่อมา
function board_seen(PDO $pdo, string $device, $rssi): void {
  $st = $pdo->prepare("INSERT INTO device_status (device_id, last_seen, rssi) VALUES (?, now(), ?)
                       ON CONFLICT (device_id) DO UPDATE SET last_seen = now(), rssi = EXCLUDED.rssi");
  $st->execute([$device, is_numeric($rssi) ? (int)$rssi : null]);
}

function key_ok(): bool {
  $need = getenv('API_KEY');
  return !$need || hash_equals($need, (string)($_REQUEST['key'] ?? ''));
}

function current_total(PDO $pdo, string $device): int {
  $s = sessions($pdo, $device, 1);
  return $s ? $s[0]['balls'] : 0;
}

// รวมรายการลูกของแต่ละรอบเป็นแถวเดียว โดยแก้ยอดในแถวแรกของรอบ แล้วลบแถวที่เหลือ
// (คงลำดับ id และเวลาของแถวแรกไว้ การแบ่งรอบและสรุปรอบจึงไม่เปลี่ยน)
function compact_events(PDO $pdo, string $device): int {
  $pdo->beginTransaction();
  $st = $pdo->prepare("WITH e AS (
      SELECT id, event, amount,
             SUM(CASE WHEN event = 'reset' THEN 1 ELSE 0 END) OVER (ORDER BY id) AS seg
      FROM ball_events WHERE device_id = :d)
    SELECT seg, MIN(id) AS keep_id, SUM(amount) AS total, COUNT(*) AS n
    FROM e WHERE event = 'ball' GROUP BY seg HAVING COUNT(*) > 1");
  $st->execute([':d' => $device]);
  $removed = 0;
  $upd = $pdo->prepare('UPDATE ball_events SET amount = ? WHERE id = ?');
  $del = $pdo->prepare("DELETE FROM ball_events WHERE device_id = :d AND event = 'ball' AND id IN (
      SELECT id FROM (
        SELECT id, event, SUM(CASE WHEN event = 'reset' THEN 1 ELSE 0 END) OVER (ORDER BY id) AS seg
        FROM ball_events WHERE device_id = :d2) x
      WHERE x.event = 'ball' AND x.seg = :seg AND x.id <> :keep)");
  foreach ($st->fetchAll() as $r) {
    $upd->execute([(int)$r['total'], (int)$r['keep_id']]);
    $del->execute([':d' => $device, ':d2' => $device, ':seg' => (int)$r['seg'], ':keep' => (int)$r['keep_id']]);
    $removed += $del->rowCount();
  }
  $pdo->commit();
  return $removed;
}

$device = $_REQUEST['device'] ?? 'cart01';
if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $device)) {
  http_response_code(400); echo json_encode(['error' => 'bad device']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  $amount = (int)($_POST['amount'] ?? 0);
  $source = ($_POST['source'] ?? 'cart') === 'web' ? 'web' : 'cart';
  $webReset = ($action === 'reset' && $source === 'web');
  if ($action === 'wipe' && $source === 'web') {           // ลบประวัติทั้งหมดของรถคันนี้ (เริ่มรอบ 1 ใหม่)
    $st = $pdo->prepare('DELETE FROM ball_events WHERE device_id = ?');
    $st->execute([$device]);
    echo json_encode(['ok' => true, 'removed' => $st->rowCount(), 'total' => 0]);
    exit;
  }
  if ($action === 'compact' && $source === 'web') {
    echo json_encode(['ok' => true, 'removed' => compact_events($pdo, $device), 'total' => current_total($pdo, $device)]);
    exit;
  }
  if (!$webReset && !key_ok()) {
    http_response_code(401); echo json_encode(['error' => 'bad key']); exit;
  }
  if ($source === 'cart') board_seen($pdo, $device, $_POST['rssi'] ?? null);
  if (!in_array($action, ['ball', 'reset'], true) || $amount < 0 || $amount > 1000) {
    http_response_code(400); echo json_encode(['error' => 'bad input']); exit;
  }
  $ended = null;
  if ($action === 'reset') { $s = sessions($pdo, $device, 1); $ended = $s[0] ?? null; }
  $st = $pdo->prepare('INSERT INTO ball_events (device_id, event, amount, source) VALUES (?, ?, ?, ?)');
  $st->execute([$device, $action, $action === 'ball' ? $amount : 0, $source]);
  echo json_encode(['ok' => true, 'total' => current_total($pdo, $device), 'ended_round' => $ended], JSON_UNESCAPED_UNICODE);
  exit;
}

// ===== ข้อมูลทั้งหมดสำหรับหน้าตาราง (table.html) =====
if (isset($_GET['full'])) {
  $st = $pdo->prepare("SELECT to_char(created_at AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS t, event, amount, source
                       FROM ball_events WHERE device_id = ? ORDER BY id");
  $st->execute([$device]);
  echo json_encode(['device' => $device, 'rounds' => array_reverse(sessions($pdo, $device, 100000)), 'events' => $st->fetchAll()],
                   JSON_UNESCAPED_UNICODE);
  exit;
}

// ===== ดาวน์โหลดผลเป็นไฟล์ CSV (เปิดด้วย Excel / Google Sheets ได้) =====
if (isset($_GET['export'])) {
  $kind = $_GET['export'] === 'events' ? 'events' : 'rounds';
  $name = "hockey-$device-" . ($kind === 'events' ? 'events' : 'rounds') . '-' . date('Ymd-Hi') . '.csv';
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $name . '"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");                       // BOM ให้ Excel อ่านภาษาไทยถูก
  if ($kind === 'rounds') {
    fputcsv($out, ['รอบที่', 'จำนวนลูก', 'วันที่', 'เวลาเริ่ม', 'เวลาจบ', 'ใช้เวลา (นาที)', 'ลูกต่อนาที', 'สถานะ']);
    $rows = array_reverse(sessions($pdo, $device, 100000));   // เรียงจากรอบแรก
    foreach ($rows as $r) {
      $rate = $r['minutes'] > 0 ? round($r['balls'] / $r['minutes'], 2) : '';
      fputcsv($out, [$r['round'], $r['balls'], substr($r['started'], 0, 10), substr($r['started'], 11, 8),
                     $r['ended'] ? substr($r['ended'], 11, 8) : '', $r['minutes'], $rate, $r['ended'] ? 'จบแล้ว' : 'กำลังเก็บ']);
    }
  } else {
    fputcsv($out, ['ลำดับ', 'วันที่', 'เวลา', 'เหตุการณ์', 'จำนวน', 'จาก']);
    $st = $pdo->prepare("SELECT id, to_char(created_at AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS t, event, amount, source
                         FROM ball_events WHERE device_id = ? ORDER BY id");
    $st->execute([$device]);
    $i = 0;
    while ($e = $st->fetch()) {
      fputcsv($out, [++$i, substr($e['t'], 0, 10), substr($e['t'], 11, 8),
                     $e['event'] === 'ball' ? 'ลูกผ่านเซ็นเซอร์' : 'จบรอบ / รีเซ็ต', $e['event'] === 'ball' ? $e['amount'] : '',
                     $e['source'] === 'web' ? 'หน้าเว็บ' : 'รถ']);
    }
  }
  fclose($out);
  exit;
}

if (!empty($_GET['ping']) && key_ok()) board_seen($pdo, $device, $_GET['rssi'] ?? null);

$bs = $pdo->prepare("SELECT to_char(last_seen AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS last_seen,
                            EXTRACT(EPOCH FROM (now() - last_seen))::int AS ago, rssi
                     FROM device_status WHERE device_id = ?");
$bs->execute([$device]);
$board = $bs->fetch() ?: null;

$st = $pdo->prepare("SELECT event, amount, source,
                            to_char(created_at AT TIME ZONE 'Asia/Bangkok', " . TF . ") AS created_at
                     FROM ball_events WHERE device_id = ? ORDER BY id DESC LIMIT 20");
$st->execute([$device]);
$rounds = sessions($pdo, $device, 10);
echo json_encode([
  'device'  => $device,
  'total'   => $rounds ? $rounds[0]['balls'] : 0,
  'current' => $rounds[0] ?? null,
  'rounds'  => $rounds,
  'board'   => $board,
  'recent'  => $st->fetchAll(),
], JSON_UNESCAPED_UNICODE);
