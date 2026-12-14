# Deploy — Nginx + PHP-FPM + HTTPS

คู่มือนี้ใช้ได้กับ Ubuntu 22.04/24.04 และ domain จริง 1 โดเมนที่ชี้มาที่ server แล้ว
Frontend กับ API อยู่ origin เดียวกัน จึงไม่ต้องเปิด CORS

ไฟล์ config ตัวอย่าง: [`deploy/nginx.conf.example`](../deploy/nginx.conf.example)

## Railway (Docker) — ทางเลือกไม่ต้องมี server เอง

โปรเจกต์มี `Dockerfile` (nginx + php-fpm + static frontend ใน container เดียว) พร้อม `docker/entrypoint.sh` ที่รัน migrate ทุก deploy และ retry loop ของ notification ทุก 60 วินาที

ขั้นตอนบน https://railway.app:

1. **New Project → Deploy from GitHub repo** → เลือก repo นี้ (Railway ตรวจ `Dockerfile` อัตโนมัติ)
2. **+ Create → Database → MySQL** — ตัวแปร `MYSQL*` อยู่ที่ service MySQL เท่านั้น ไม่ถูกส่งให้ service อื่นเอง
3. ที่ service เว็บ → **Settings → Networking → Generate Domain** แล้วตั้ง target port เป็น **`80`** (nginx ใน container ฟัง 80; ถ้าปล่อยเป็น 8080 จะได้ "Application failed to respond")
4. ที่ service เว็บ → **Variables → Raw Editor** ใส่ (ไม่ต้องมีเครื่องหมายคำพูด; `MySQL` คือชื่อ service ฐานข้อมูล):

   ```
   MYSQLHOST=${{MySQL.MYSQLHOST}}
   MYSQLPORT=${{MySQL.MYSQLPORT}}
   MYSQLDATABASE=${{MySQL.MYSQLDATABASE}}
   MYSQLUSER=${{MySQL.MYSQLUSER}}
   MYSQLPASSWORD=${{MySQL.MYSQLPASSWORD}}
   APP_URL=https://{domain}
   DRY_RUN=false
   MAIL_FROM=no-reply@example.com
   MAIL_FROM_NAME=Team Finder
   LINE_CHANNEL_ID=...
   LINE_CHANNEL_SECRET=...
   LINE_ACCESS_TOKEN=...
   LINE_REDIRECT_URI=https://{domain}/line/callback
   ```

   - `LINE_CHANNEL_ID` / `LINE_CHANNEL_SECRET`: channel แบบ **LINE Login** → Basic settings
   - `LINE_ACCESS_TOKEN`: channel แบบ **Messaging API** ของ OA → Messaging API → Channel access token (long-lived) → Issue
   - **อีเมล (รหัสยืนยัน + แจ้งเตือน):** plan Free/Trial/Hobby ปิด SMTP ทุก port จึงใช้ Brevo ผ่าน HTTPS API (ฟรี 300 ฉบับ/วัน): `MAIL_DSN=brevo+api://API_KEY@default` และ `MAIL_FROM` = อีเมลผู้ส่งที่ยืนยันใน Brevo แล้ว (package `symfony/brevo-mailer` อยู่ใน `composer.json`). ห้ามใช้ `smtp://` — จะรอ connect 5 วินาทีแล้วล้มทุกครั้ง
   - **Brevo → Settings → Security → Authorized IPs → "Deactivate for API keys"** — Railway ไม่มี IP ขาออกคงที่ ถ้าเปิดการบล็อก IP ไว้ Brevo จะปฏิเสธทุกครั้ง (ส่งอีเมล "Verify a new IP" มาแทน) และหน้าเว็บขึ้น "ส่งอีเมลไม่สำเร็จ"; อย่า authorize IP ทีละตัวเพราะ IP เปลี่ยนทุก deploy
   - **ไม่มี `MAIL_DSN` = ไม่มีใครยืนยันอีเมลได้ = โพสต์/สมัครไม่ได้ทั้งระบบ** — deploy ฟีเจอร์ยืนยันอีเมลพร้อมตั้ง `MAIL_DSN` เท่านั้น
   - ไม่ได้ใส่ตัวไหน = ใช้ค่า default; LINE ไม่ครบ ปุ่มเชื่อม LINE จะตอบ 503 "LINE login is not configured."
5. กด **Deploy** — entrypoint จะ migrate schema ให้เอง (log ต้องมี `Migrated up successfully` และ `fpm is running`)
6. LINE Developers Console:
   - LINE Login channel → แท็บ **LINE Login** → Callback URL = `https://{domain}/line/callback` (ต้องตรงกับ `LINE_REDIRECT_URI` ทุกตัวอักษร)
   - LINE Login channel → Basic settings → **Linked LINE Official Account** = OA ของ Messaging API channel (เพื่อให้หน้าเชื่อมบัญชีชวนเพิ่มเพื่อน)
   - ทั้งสอง channel ต้องอยู่ **provider เดียวกัน** ไม่งั้น user ID ไม่ตรงกันและ push ไม่ถึง
   - channel สถานะ Developing ใช้ได้เฉพาะ admin/tester — Publish เมื่อเปิดให้คนอื่นใช้

หมายเหตุ:

- secrets ใส่เฉพาะใน Railway Variables — ห้าม commit ทุกกรณี
- error/warning ของ PHP ขึ้นใน **Deploy Logs** (image ตั้ง `LOG_TO_STDERR=1`) เป็นบรรทัดที่มี `[error]` — ดูตรงนี้ก่อนเมื่อ API ตอบ 500/503
- `db.php`/`notifications.php` ใช้ลำดับ default < env < ไฟล์ local (`*-local.php`) — dev ที่มีไฟล์ local ทำงานเหมือนเดิม; env ที่ว่างหรือไม่ได้ตั้งไม่ทับ default
- ลบ service หรือ volume ของ Railway = ข้อมูล MySQL หาย และ volume backup ของ Railway ต้องใช้ plan Pro — สำรองเองด้วย `php scripts/backup-db.php` (เปิด tunnel ด้วย `railway connect MySQL --tunnel-only` แล้วตั้ง `$env:MYSQL_PUBLIC_URL` เป็น URL ที่มันพิมพ์ออกมา — ไม่ต้องเปิด public access; ไฟล์ลง `backups/` ซึ่ง git ignore เพราะมีอีเมลและ LINE ID ของผู้ใช้)

## 1. ติดตั้ง packages

```bash
sudo apt update
sudo apt install -y nginx mariadb-server git unzip curl \
  php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  certbot
```

- ตรวจสอบ socket ของ PHP-FPM จริงก่อนใช้ config: `ls /run/php/`
- Ubuntu 24.04 ใช้ `php8.3-fpm.sock`; ถ้าใช้ PHP 8.2 ให้แก้ path ใน config
- ต้องมี Composer 2 และ Node 20+ สำหรับ build frontend (ติดตั้งตามเอกสารทางการ)

## 2. วางโค้ดและตั้งค่า backend

```bash
sudo mkdir -p /var/www
sudo git clone https://github.com/Littlebluebies/team-finder.git /var/www/team-finder
cd /var/www/team-finder/backend
sudo composer install --no-dev --optimize-autoloader
sudo cp config/db-local.example.php config/db-local.php
sudo nano config/db-local.php   # ใส่ dsn/username/password ของ production
```

สร้างฐานข้อมูลและ user แยก (อย่าใช้ `root`):

```bash
sudo mysql -e "CREATE DATABASE team_finder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'teamfinder'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG';"
sudo mysql -e "GRANT ALL ON team_finder.* TO 'teamfinder'@'localhost'; FLUSH PRIVILEGES;"
sudo -u www-data php yii migrate --interactive=0
```

## 3. Build frontend

```bash
cd /var/www/team-finder/frontend
sudo npm ci
sudo npm run build
```

ค่าเริ่มต้น `VITE_API_URL=/api` จึงเรียก API ผ่าน origin เดียวกัน ไม่ต้องตั้ง `.env`
ถ้าแยกโดเมน API ต้องเปิด CORS ฝั่ง backend ซึ่งยังไม่มีในรอบนี้

## 4. สิทธิ์ไฟล์

```bash
sudo chown -R www-data:www-data \
  /var/www/team-finder/backend/runtime \
  /var/www/team-finder/backend/web/assets
sudo chown root:www-data /var/www/team-finder/backend/config/db-local.php
sudo chmod 640 /var/www/team-finder/backend/config/db-local.php
```

`backend/config/db-local.php` ต้องไม่อยู่ใน Git และไม่ควร readable by everyone

## 5. Nginx + HTTPS

1. แก้ `deploy/nginx.conf.example`: `server_name`, `root`, path ใต้ `fastcgi_param SCRIPT_FILENAME`, และ PHP socket
2. ขอ certificate ก่อนเปิด nginx (standalone ต้องใช้ port 80 ว่าง):

```bash
sudo systemctl stop nginx
sudo certbot certonly --standalone -d teamfinder.example.com
```

3. ติดตั้ง config แล้วเปิด service:

```bash
sudo cp /var/www/team-finder/deploy/nginx.conf.example /etc/nginx/sites-available/team-finder
sudo ln -s /etc/nginx/sites-available/team-finder /etc/nginx/sites-enabled/team-finder
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl start nginx
sudo systemctl reload php8.3-fpm
```

4. ต่ออายุ certificate อัตโนมัติ:

```bash
sudo certbot renew --dry-run
```

Config ตัวอย่างส่ง `YII_ENV=prod` และ `YII_DEBUG=0` ผ่าน FastCGI โดยตรง
จึงไม่ต้องแก้ `backend/web/index.php` ตอน deploy

## 6. ตรวจหลัง deploy

```bash
curl -i https://teamfinder.example.com/api/skills
curl -I http://teamfinder.example.com          # ต้องได้ 301 ไป https
curl -I https://teamfinder.example.com/me      # SPA fallback ต้องได้ 200
```

ทดสอบ flow จริงบนเบราว์เซอร์: สมัคร → สร้างโพสต์ → สมัครด้วยอีกบัญชี → accept → เห็น LINE ID เฉพาะ accepted

## 7. อัปเดตเวอร์ชัน

```bash
cd /var/www/team-finder
sudo git pull
cd backend && sudo composer install --no-dev --optimize-autoloader && sudo -u www-data php yii migrate --interactive=0
cd ../frontend && sudo npm ci && sudo npm run build
sudo systemctl reload php8.3-fpm nginx
```

ก่อน migrate ทุกครั้งให้ backup:

```bash
mysqldump -u teamfinder -p team_finder > team_finder-$(date +%F).sql
```

## Checklist ความปลอดภัย

- [ ] เปลี่ยนรหัส DB เป็นค่าสุ่มที่ยาว และไม่ commit `db-local.php`
- [ ] ลบ demo user `demo@teamfinder.local` ออกจากฐานข้อมูล production
- [ ] ตรวจว่า `YII_ENV=prod`, `YII_DEBUG=0` มีผล (error ไม่แสดง stack trace)
- [ ] จำกัดสิทธิ์ `db-local.php` เป็น `640` และเจ้าของเป็น `root:www-data`
- [ ] เปิด HTTPS และตรวจ `certbot renew --dry-run`
- [ ] ตั้ง backup ฐานข้อมูลรายวัน
- [ ] ยังไม่มี rate limit / email verification / password reset — อย่าเปิดสาธารณะก่อนเพิ่มถ้าจำเป็น
