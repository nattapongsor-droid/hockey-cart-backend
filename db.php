<?php
// อ่านลิงก์ฐานข้อมูลจากตัวแปร DATABASE_URL ที่ตั้งไว้ใน Render
// รูปแบบจาก Neon: postgresql://user:password@host/dbname?sslmode=require
$url = getenv('DATABASE_URL');
if (!$url) {
  http_response_code(500);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['error' => 'DATABASE_URL is not set']);
  exit;
}
$p = parse_url($url);
parse_str($p['query'] ?? '', $q);
$dsn = sprintf(
  'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
  $p['host'],
  $p['port'] ?? 5432,
  ltrim($p['path'] ?? '/neondb', '/'),
  $q['sslmode'] ?? 'require'
);
$pdo = new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''), [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// สร้างตารางให้อัตโนมัติถ้ายังไม่มี
$pdo->exec("CREATE TABLE IF NOT EXISTS ball_events (
  id BIGSERIAL PRIMARY KEY,
  device_id VARCHAR(32) NOT NULL,
  event VARCHAR(10) NOT NULL CHECK (event IN ('ball','reset')),
  amount INTEGER NOT NULL DEFAULT 0,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now())");
// คอลัมน์บอกว่าเหตุการณ์มาจากรถหรือจากหน้าเว็บ (เพิ่มให้ตารางเดิมอัตโนมัติ)
$pdo->exec("ALTER TABLE ball_events ADD COLUMN IF NOT EXISTS source VARCHAR(10) NOT NULL DEFAULT 'cart'");
// สถานะบอร์ด: เวลาที่บอร์ดติดต่อมาล่าสุดและความแรงสัญญาณ Wi-Fi
$pdo->exec("CREATE TABLE IF NOT EXISTS device_status (
  device_id VARCHAR(32) PRIMARY KEY,
  last_seen TIMESTAMPTZ NOT NULL DEFAULT now(),
  rssi INTEGER)");
