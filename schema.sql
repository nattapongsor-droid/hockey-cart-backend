-- ตารางเก็บเหตุการณ์ของรถเก็บลูกฮอกกี้ (PostgreSQL / Neon)
-- รันใน Neon SQL Editor ครั้งเดียว (api.php ก็สร้างให้เองถ้ายังไม่มี)
CREATE TABLE IF NOT EXISTS ball_events (
  id          BIGSERIAL PRIMARY KEY,
  device_id   VARCHAR(32) NOT NULL,
  event       VARCHAR(10) NOT NULL CHECK (event IN ('ball', 'reset')),
  amount      INTEGER     NOT NULL DEFAULT 0,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ball_events_device_id_idx ON ball_events (device_id, id);
