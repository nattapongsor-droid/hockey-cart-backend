-- ตารางเก็บเหตุการณ์ของรถเก็บลูกฮอกกี้ (PostgreSQL / Neon)
-- ไม่ต้องรันเอง api.php สร้างให้อัตโนมัติ (ไฟล์นี้มีไว้อ้างอิง)
CREATE TABLE IF NOT EXISTS ball_events (
  id          BIGSERIAL PRIMARY KEY,
  device_id   VARCHAR(32) NOT NULL,
  event       VARCHAR(10) NOT NULL CHECK (event IN ('ball', 'reset')),
  amount      INTEGER     NOT NULL DEFAULT 0,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
  source      VARCHAR(10) NOT NULL DEFAULT 'cart'   -- cart = จากรถ, web = จากหน้าเว็บ
);
CREATE INDEX IF NOT EXISTS ball_events_device_id_idx ON ball_events (device_id, id);
