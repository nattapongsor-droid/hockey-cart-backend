# รถเก็บลูกฮอกกี้ – ระบบหลังบ้าน

ESP32 ส่งจำนวนลูกที่ผ่านเซ็นเซอร์มาที่ `api.php` แล้วบันทึกลงฐานข้อมูล Neon (PostgreSQL)
หน้า `index.html` แสดงจำนวนลูกและประวัติ อัปเดตทุก 2 วินาที

## โครงสร้าง
```
Dockerfile        ให้ Render สร้างเว็บ PHP + Apache
schema.sql        ตารางฐานข้อมูล (api.php สร้างให้เองอยู่แล้ว)
public/
  index.html      หน้าแสดงผล
  api.php         รับ/ส่งข้อมูล
  db.php          ต่อฐานข้อมูลจากตัวแปร DATABASE_URL
```

## ตัวแปรที่ต้องตั้งใน Render (Environment)
| ชื่อ | ค่า |
|---|---|
| `DATABASE_URL` | Connection string จาก Neon |
| `API_KEY` | รหัสลับที่ตั้งเอง ต้องตรงกับในโค้ด ESP32 |

ห้ามใส่ค่าทั้งสองนี้ลงในไฟล์บน GitHub

## API
- `GET /api.php?device=cart01` → `{"total":12,"recent":[...]}`
- `POST /api.php` ฟิลด์ `device`, `action` (`ball` หรือ `reset`), `amount`, `key`
