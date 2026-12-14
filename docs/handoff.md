# Team Finder — Handoff

## สถานะปัจจุบัน (อัปเดต 2026-12-14)

ส่วนนี้คือความจริงล่าสุด ส่วน "สิ่งที่ใช้งานได้" ถึง "ไฟล์ที่เป็น local-only" ด้านล่างเป็นบันทึก ณ Day 5 (2026-11-09) เก็บไว้เป็นประวัติ ถ้าขัดกันให้เชื่อส่วนนี้และ `docs/api.md`

- **Production:** Railway (Docker container เดียว: nginx + php-fpm + frontend build) deploy อัตโนมัติจาก `main`; entrypoint รัน migration, php-fpm และ retry loop ของการแจ้งเตือน — ขั้นตอนและกับดักทั้งหมดใน `docs/deploy.md`
- **API:** 27 endpoint ใน `docs/api.md` (strict parsing)
- **บัญชี:** คณะเลือกจาก 12 คณะ มทร.ธัญบุรี หรือ `บุคคลทั่วไป` (ไม่มีชั้นปี, `year = null`), สาขาพิมพ์เองพร้อมคำแนะนำ, ชั้นปี 1–5 (5 = ปี 5 ขึ้นไป), LINE ID ห้ามซ้ำกับบัญชีอื่น (ไม่สนตัวพิมพ์)
- **อีเมล:** ส่งผ่าน Brevo HTTPS API (`MAIL_DSN=brevo+api://…`) เพราะ Railway plan ฟรี/Hobby ปิด SMTP; ต้องปิด "Blocking unauthorized IP addresses" ของ API keys ใน Brevo
  - ยืนยันอีเมลด้วยรหัส 6 หลัก — ยังไม่ยืนยัน = ดูได้แต่โพสต์/สมัครไม่ได้ (403)
  - ลืมรหัสผ่านด้วยรหัส 6 หลัก — ตั้งใหม่แล้ว revoke token ทุก session และถือว่ายืนยันอีเมลแล้ว
  - ส่งไม่สำเร็จตอบ 503 (ขอใหม่ได้ทันที); `dry_run` เขียนรหัสลง `runtime/logs/app.log` บรรทัด `dry_run: …`
- **โพสต์:** สร้าง/แก้ไขทุกช่อง/ลบ (เฉพาะเมื่อยังไม่มีใครถูกตอบรับ), ปิดและเปิดรับใหม่ (ถ้ายังไม่เต็มและยังไม่เลยเดดไลน์), feed แบ่งหน้า 20 ต่อหน้าและไม่มี N+1
- **ใบสมัคร:** ตอบรับเกิน `slots` ไม่ได้ (lock แถว post); ครบแล้วปิดโพสต์และปฏิเสธที่ค้างอัตโนมัติ; เปลี่ยนใจจาก rejected → accepted ได้ถ้ายังมีที่; accepted เปลี่ยนไม่ได้; ผู้ถูกปฏิเสธสมัครซ้ำไม่ได้
- **ทักษะ:** 57 รายการใน 9 กลุ่ม (id 1–6 เดิมคงไว้); ตัวเลือกทักษะพับเป็นกลุ่ม ค้นหาได้ และแสดงที่เลือกไว้ด้านบน
- **แจ้งเตือน:** in-app + อีเมล + LINE push สำหรับมีผู้สมัคร/ตอบรับ/ปฏิเสธ
- **ภาษา:** แอปตั้ง `language = th`; ข้อความ validation (422) เป็นไทยทั้งหมด
- **Log:** `bootstrap => ['log']` เปิดแล้ว; error/warning ขึ้นใน Railway Deploy Logs (`LOG_TO_STDERR=1`) โดยไม่เก็บ 4xx
- **Security:** rate limit (auth 5/นาที, อื่น 120/นาที ต่อ IP จาก `X-Real-IP`), logout revoke token, LINE ID เห็นเฉพาะใบสมัคร accepted

### Tests

15 ไฟล์ใน `backend/tests/*_smoke.php` — ต้องเปิด MySQL, `php yii serve --port=8080` และตั้ง `dry_run => true` ใน `config/notifications-local.php`:

```powershell
cd backend
php yii migrate --interactive=0
Get-ChildItem tests\*_smoke.php | ForEach-Object { php $_.FullName }
cd ..\frontend
npm run lint
npm run build
```

## สิ่งที่ใช้งานได้

### API (14 endpoints)

| Method | Path | Auth | Success |
| --- | --- | --- | --- |
| POST | `/api/auth/register` | ไม่ต้อง | `201` + token + user |
| POST | `/api/auth/login` | ไม่ต้อง | `200` + token ใหม่ + user |
| GET | `/api/skills` | ไม่ต้อง | `200` + array 6 ทักษะ |
| POST | `/api/posts` | Bearer | `201` + post |
| GET | `/api/posts` | Bearer | `200` + feed (กรอง `skill/category/q`, `include_closed`) |
| GET | `/api/posts/{id}` | Bearer | `200` + post + `is_owner`/`viewer_application`, `404` ถ้าไม่พบ |
| POST | `/api/posts/{id}/applications` | Bearer | `201` + application, `409` ซ้ำ, `422` เงื่อนไขไม่ผ่าน |
| GET | `/api/posts/{id}/applications` | Bearer (owner) | `200` + รายการใบสมัคร, `403` ถ้าไม่ใช่ owner |
| PATCH | `/api/applications/{id}` | Bearer (owner) | `200` + application, `409` ถ้าประมวลผลแล้ว |
| PATCH | `/api/posts/{id}` | Bearer (owner) | `200` + post ที่ปิดรับแล้ว |
| GET | `/api/me` | Bearer | `200` + โปรไฟล์ตัวเอง |
| PUT | `/api/me` | Bearer | `200` + โปรไฟล์ที่แก้แล้ว |
| GET | `/api/me/posts` | Bearer | `200` + โพสต์ของฉัน + `pending_count` |
| GET | `/api/me/applications` | Bearer | `200` + ใบสมัครของฉัน |

Contract ฉบับเต็มอยู่ที่ [`docs/api.md`](api.md)

### Application flow

- สมัครได้ครั้งเดียวต่อโพสต์; `user_id` มาจาก token, client ส่งไม่ได้
- สมัครโพสต์ตัวเอง, โพสต์ที่ปิดแล้ว หรือโพสต์ที่เลย `deadline` ได้ `422`
- owner เห็นรายชื่อผู้สมัครและ accept/reject ได้เท่านั้น; คนอื่นได้ `403`
- accept แล้วจำนวน `accepted` ครบ `slots` → post เปลี่ยนเป็น `closed` ใน transaction เดียวกัน
- LINE ID: owner เห็น `applicant.line_id` เฉพาะ accepted; ผู้สมัครเห็น `owner.line_id` เฉพาะเมื่อใบสมัครตัวเอง accepted; pending/rejected ไม่มี key `line_id`
- Feed กรองด้วย `skill`, `category`, `q` และ `include_closed=1`; `accepted_count` ใช้แสดง "รับแล้ว x/y"

### Frontend routes

| Route | พฤติกรรม |
| --- | --- |
| `/` | feed + ตัวกรองทักษะ/ประเภท/คำค้น (ต้องมี token) |
| `/posts/new` | ฟอร์มสร้างโพสต์ (ต้องมี token) |
| `/posts/:id` | รายละเอียดโพสต์, ฟอร์มสมัคร, สถานะใบสมัคร; owner เห็นรายชื่อผู้สมัคร + accept/reject + ปิดรับ |
| `/me` | โปรไฟล์ของฉัน + แก้ไขโปรไฟล์/ทักษะ |
| `/me/posts` | โพสต์ของฉัน รวมที่ปิดแล้ว + จำนวนรอตอบ |
| `/me/applications` | ใบสมัครของฉัน + LINE ID เจ้าของเมื่อ accepted |
| `/login` | ฟอร์มเข้าสู่ระบบ, 401 แสดงข้อความไทยในฟอร์ม |
| `/register` | ฟอร์มสมัคร + เลือกทักษะจาก API จริง |
| อื่น ๆ | redirect ไป `/` หรือ `/login` ตามสถานะ token |

เมื่อมี token จะแสดง topbar พร้อมเมนูกระดาน/โพสต์ของฉัน/ใบสมัครของฉัน/โปรไฟล์ และปุ่มออกจากระบบ

### Production artifacts

- [`deploy/nginx.conf.example`](../deploy/nginx.conf.example) — Nginx 1 domain: SPA + `/api/` ไป PHP-FPM, HTTPS, SPA fallback
- [`docs/deploy.md`](deploy.md) — ขั้นตอนติดตั้ง, ตั้ง DB, build frontend, HTTPS, อัปเดต, backup และ checklist
- `backend/web/index.php` อ่าน `YII_ENV`/`YII_DEBUG` จาก `$_SERVER` หรือ environment แล้ว; production config ส่ง `prod` + `0` ผ่าน FastCGI

## สภาพแวดล้อมที่ตรวจ

- PHP 8.2.12 (CLI, `pdo_mysql` เปิด)
- Composer 2.10.2
- Yii 2.0.55
- MariaDB 10.4.32 ที่ `127.0.0.1:3306`
- Node 20.20.2, npm 10.8.2
- Backend ทำงานที่ `http://localhost:8080`
- Frontend dev server ใช้ Vite default `http://localhost:5173`

## Schema จริง — 6 ตาราง

ทุกตารางเป็น `InnoDB`, `utf8mb4`, `utf8mb4_unicode_ci` สร้างโดย `backend/migrations/m261107_000001_create_team_finder_schema.php` ไม่มีการเปลี่ยน schema ใน Day 2

### `user`

| Column | Type | Constraints |
| --- | --- | --- |
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT |
| `email` | VARCHAR(190) | NOT NULL, unique `uq_user_email` |
| `password_hash` | VARCHAR(255) | NOT NULL |
| `display_name` | VARCHAR(100) | NOT NULL |
| `faculty` | VARCHAR(150) | NOT NULL |
| `major` | VARCHAR(150) | NOT NULL |
| `year` | TINYINT UNSIGNED | NOT NULL, CHECK 1–8 (`ck_user_year`) |
| `line_id` | VARCHAR(50) | NOT NULL |
| `bio` | TEXT | NULL |
| `access_token_hash` | CHAR(64) | NULL, unique `uq_user_access_token_hash` |
| `access_token_expires_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL, DEFAULT `CURRENT_TIMESTAMP` |

### `skill`

| Column | Type | Constraints |
| --- | --- | --- |
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT |
| `name` | VARCHAR(100) | NOT NULL, unique `uq_skill_name` |

Seed เรียงตาม `id`: 1 `ตัดต่อ`, 2 `เขียนเว็บ`, 3 `ถ่ายภาพ`, 4 `UI/UX`, 5 `เขียนคอนเทนต์`, 6 `วิเคราะห์ข้อมูล`

### `user_skill`

| Column | Type | Constraints |
| --- | --- | --- |
| `user_id` | INT UNSIGNED | NOT NULL, PK ร่วม |
| `skill_id` | INT UNSIGNED | NOT NULL, PK ร่วม |

- PK `(user_id, skill_id)`
- index `idx_user_skill_skill (skill_id)`
- FK `user_id` → `user.id` ON DELETE CASCADE ON UPDATE CASCADE
- FK `skill_id` → `skill.id` ON DELETE CASCADE ON UPDATE CASCADE

### `post`

| Column | Type | Constraints |
| --- | --- | --- |
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT |
| `owner_id` | INT UNSIGNED | NOT NULL, index `idx_post_owner` |
| `title` | VARCHAR(200) | NOT NULL |
| `description` | TEXT | NOT NULL |
| `category` | VARCHAR(20) | NOT NULL, CHECK `course` / `contest` / `personal` |
| `slots` | SMALLINT UNSIGNED | NOT NULL, CHECK > 0 |
| `deadline` | DATE | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL, DEFAULT `open`, CHECK `open` / `closed` |
| `created_at` | DATETIME | NOT NULL, DEFAULT `CURRENT_TIMESTAMP` |

FK `owner_id` → `user.id` ON DELETE RESTRICT ON UPDATE CASCADE

### `post_skill`

| Column | Type | Constraints |
| --- | --- | --- |
| `post_id` | INT UNSIGNED | NOT NULL, PK ร่วม |
| `skill_id` | INT UNSIGNED | NOT NULL, PK ร่วม |

- PK `(post_id, skill_id)`
- index `idx_post_skill_skill (skill_id)`
- FK `post_id` → `post.id` CASCADE/CASCADE
- FK `skill_id` → `skill.id` CASCADE/CASCADE

### `application`

| Column | Type | Constraints |
| --- | --- | --- |
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT |
| `post_id` | INT UNSIGNED | NOT NULL |
| `user_id` | INT UNSIGNED | NOT NULL |
| `message` | TEXT | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL, DEFAULT `pending`, CHECK `pending` / `accepted` / `rejected` |
| `created_at` | DATETIME | NOT NULL, DEFAULT `CURRENT_TIMESTAMP` |

- unique `uq_application_post_user (post_id, user_id)`
- index `idx_application_user (user_id)`
- FK `post_id` → `post.id` RESTRICT/CASCADE
- FK `user_id` → `user.id` RESTRICT/CASCADE

## Auth, token, password และ LINE ID

- Token ดิบ 64 ตัวอักษรจาก `Yii::$app->security->generateRandomString(64)`; เก็บเฉพาะ `hash('sha256', $token)` ใน `access_token_hash`
- อายุ 7 วัน = 604800 วินาที; คำนวณด้วย `date()` ของแอป timezone `Asia/Bangkok`
- Protected endpoint ใช้ `yii\filters\auth\HttpBearerAuth`; token หาย/ผิด/หมดอายุได้ `401`
- Register ใช้ `generatePasswordHash()` และ login ใช้ `validatePassword()`; ไม่มี plaintext password
- Login สำเร็จทุกครั้งออก token ใหม่ทับ token เดิม; token เดิมใช้ไม่ได้ทันที
- `POST /api/posts` derives `owner_id` จาก token; `POST /api/posts/{id}/applications` derives `user_id` จาก token; `PUT /api/me` แก้ได้เฉพาะ user ของ token
- Feed ไม่คืน `line_id` ของใครทั้งสิ้น
- Detail คืน `owner.line_id` เฉพาะเมื่อใบสมัครของผู้เรียกสถานะ `accepted`
- Owner list คืน `applicant.line_id` เฉพาะใบสมัครที่ `accepted`
- `GET /api/me` และ `PUT /api/me` คืน `line_id` ของเจ้าของบัญชีเท่านั้น
- `GET /api/me/applications` คืน `post.owner.line_id` เฉพาะใบสมัครที่ `accepted`
- Pending/rejected/ไม่มีใบสมัคร: ไม่มี key `line_id` เลย
- Response register/login คืน `line_id` ของเจ้าของบัญชีเท่านั้น
- Logout ฝั่งเว็บล้าง `localStorage` key `team_finder_token` เท่านั้น ไม่มี server-side revoke
- API เป็น stateless: `enableSession = false`, `enableCsrfCookie = false`

## คำสั่งที่รันจริงและผล

### Backend (จาก `backend`)

| Command | ผล |
| --- | --- |
| `php tests/schema_smoke.php` | PASS 6 บรรทัด: tables, seed, email uniqueness, application uniqueness, foreign keys, constraints; `Schema smoke test passed`; exit 0 |
| `php tests/auth_model_smoke.php` | `Auth model smoke test passed`; exit 0 |
| `php tests/api_smoke.php` | `API smoke test passed`; exit 0 |
| `php tests/post_smoke.php` | `Post smoke test passed`; exit 0 |
| `php tests/application_smoke.php` | `Application smoke test passed`; exit 0 |
| `php tests/me_smoke.php` | `Me smoke test passed`; exit 0 |
| `php -l` กับไฟล์ PHP 28 ไฟล์ใน `controllers`, `models`, `config`, `migrations`, `tests`, `web` | `No syntax errors detected` ทุกไฟล์; 0 failures |

`post_smoke.php` ตรวจ: 401 เมื่อไม่มี/ใช้ token ผิด, create 201 และ owner มาจาก token, `status=open`, title/deadline/skills ตรง, ไม่มี `owner.line_id` หลุด, 422 สำหรับ title หาย/category ผิด/slots 0/skill ซ้ำ, 400 สำหรับ JSON เสีย, feed 200 เรียงใหม่สุดก่อน, filter `category`/`skill`/`skill` ซ้ำ/`q`, `include_closed=1`, `accepted_count`, โพสต์เลย deadline ถือว่าปิดและสมัครไม่ได้, detail 200, 404 สำหรับ id ที่ไม่มี, 404 สำหรับ bare path `/post/index`, และ 404 สำหรับ `DELETE /api/posts`

`application_smoke.php` ตรวจ: 401 ทุก application endpoint, apply 201, duplicate 409, own post 422, message หาย 422, non-owner list/update 403, owner list 200, detail `is_owner`/`viewer_application`, pending ไม่มี `line_id`, accept 200 + auto-close เมื่อ slots ครบ, accepted เห็น `line_id` ทั้งสองฝั่ง, reject ไม่มี `line_id`, apply โพสต์ปิด 422, close post idempotent 200, unknown post/application 404, malformed JSON 400

`me_smoke.php` ตรวจ: 401 ทุก `/api/me*`, `GET /me` 200, `PUT /me` 200 + แทนที่ทักษะ, 422 year ผิด/display_name หาย/skill ไม่มีจริง, 400 JSON เสีย, `/me/posts` 200 + `pending_count` + โพสต์ปิดยังอยู่, `/me/applications` 200 + owner `line_id` เฉพาะ accepted และไม่หลุดตอน pending/rejected

### Frontend (จาก `frontend`)

| Command | ผล |
| --- | --- |
| `npm run lint` | `oxlint` ไม่มี error/warning; exit 0 |
| `npm run build` | Vite 8.3.6, 39 modules transformed, `built in 181ms`; `dist/index.html` 0.53 kB, CSS 5.84 kB, JS 290.37 kB; exit 0 |

### HTTP ที่ตรวจซ้ำในรอบ handoff

| Request | ผล |
| --- | --- |
| `GET /api/skills` | 200, JSON 6 ทักษะเรียงถูก |
| `GET /api/posts` ไม่มี token | 401 |
| `GET /skill/index` | 404 เพราะ `enableStrictParsing` เปิดแล้ว |
| `GET /api/posts/999999` ไม่มี token | 401 (auth ทำงานก่อนตรวจ resource) |
| `GET /api/posts/999999` พร้อม token | 404 (ตรวจใน `post_smoke.php`) |

หลังรัน smoke tests: `user` = 1 (demo account), `post` = 1 (โพสต์ที่ผู้ใช้สร้างเอง ไม่ใช่ข้อมูลจาก test), `application` = 0

### Secret และ source scan

- `frontend` มีเฉพาะ `.env.example`; ไม่มี `.env` จริง
- `backend/config/db-local.php` มีอยู่จริงแต่ SHA-256 เท่ากับ `db-local.example.php` (placeholder ไม่มี secret)
- ไม่พบ pattern `sk-*`, `AIza*`, `ghp_*`, `AKIA*`, private key หรือ registry token
- Source scan `backend/controllers`, `backend/models`, `backend/config`, `backend/migrations`, `backend/tests`, `backend/web`, `frontend/src` สำหรับ `console.log`, `console.debug`, `dangerouslySetInnerHTML`: ไม่พบ match
- `.gitignore` ยัง ignore `backend/config/db-local.php`, `.env`, `backend/vendor/`, `backend/runtime/*`, `frontend/node_modules/`, `frontend/dist/`

## Browser flows ที่เคยทดสอบจริง

Day 1 (Task 6 reviewer รัน Chromium จริงกับ backend + Vite dev server):

- routing ระหว่าง `/`, `/login`, `/register`
- เปิด `/` โดยไม่มี token → ไป `/login`
- Logout → ล้าง token → ไป `/login`
- Reload ขณะมี token → หน้า `/` แสดงสถานะล็อกอินแบบไม่ระบุชื่อ (เพราะยังไม่มี `/api/me`)
- Login รหัสผิด → 401 → ข้อความไทย `อีเมลหรือรหัสผ่านไม่ถูกต้อง` ไม่เกิด redirect loop
- สมัครด้วย email ซ้ำ → 422 → error แสดงใต้ช่อง email
- เดินด้วย keyboard ผ่าน controls ทั้งหมดได้ และมี focus ring
- ความกว้าง 375px → ไม่มี horizontal overflow

Day 2 frontend (feed/create/detail) ยังไม่ได้รัน browser flow ในรอบนี้; ตรวจด้วย `npm run lint`, `npm run build`, `post_smoke.php` และ HTTP จริงเท่านั้น

Day 3 (apply/owner list/accept/reject/close) ยังไม่ได้รัน browser flow เช่นกัน; ตรวจด้วย `application_smoke.php`, `npm run lint` และ `npm run build`

Day 4 (feed filter, `/me`, `/me/posts`, `/me/applications`) ยังไม่ได้รัน browser flow ในรอบนั้น; ตรวจด้วย `post_smoke.php`, `me_smoke.php`, `npm run lint` และ `npm run build`

Day 5 รัน browser flow จริงครบวงจรบน Chromium กับ backend `:8080` และ Vite `:5173` โดยใช้ผู้ใช้ชั่วคราว 2 บัญชีและโพสต์ชั่วคราว 2 โพสต์ (ลบข้อมูลทดสอบออกหลังจบ):

- register ผ่านฟอร์มจริง 2 บัญชี (owner + applicant) สำเร็จ และ topbar แสดงชื่อผู้ใช้
- feed โหลดโพสต์จริง, กรองด้วย `q` แล้วเหลือเฉพาะโพสต์ที่ตรง, คำค้นที่ไม่ตรงแสดง empty state, ปุ่มล้างตัวกรองกลับมาแสดงรายการปกติ
- สร้างโพสต์ผ่านฟอร์มจริง (category `contest`, 2 slots, deadline, 2 skills) → redirect ไป `/posts/44` พร้อมป้าย “โพสต์ของคุณ”
- applicant สมัครโพสต์ → detail แสดง “สถานะใบสมัครของคุณ: รอการตอบรับ”, `/me/applications` แสดงสถานะ pending และ **ไม่แสดง** LINE ID เจ้าของ
- owner เห็น “ผู้สมัคร (1)” พร้อมปุ่มตอบรับ/ปฏิเสธ และ **ไม่เห็น** LINE ID ผู้สมัครตอน pending; กดตอบรับแล้วเห็น `LINE: e2e.applicant.line`
- applicant เปิด `/me/applications` อีกครั้ง: ใบสมัคร accepted แสดง `LINE: e2e.owner.line`
- สร้างโพสต์ที่สอง → applicant สมัคร → owner กดปฏิเสธ → ทั้งฝั่ง owner และ `/me/applications` แสดง “ไม่ได้รับเลือก” และไม่มี LINE ID
- owner กด “ปิดรับสมัคร” → หลัง reload ป้ายเปลี่ยนเป็น “ปิดรับ”, ปุ่มปิดหาย, DB `post.status=closed`
- `/me` แสดงโปรไฟล์จริง, แก้ bio ผ่านฟอร์มแล้วบันทึกสำเร็จ; `/me/posts` แสดง `รอตอบ 1` และ `รับแล้ว 0/2`
- console ไม่มี error/warning; ข้อมูลทดสอบถูกลบจนเหลือ demo user 1 คน, post 22, application 0

## ไฟล์ที่เป็น local-only และไม่ควร commit

| Path | เหตุผล / ignore rule |
| --- | --- |
| `backend/config/db-local.php` | credential เครื่องตัวเอง; `.gitignore` บรรทัด `backend/config/db-local.php` |
| `backend/vendor/` | Composer dependencies |
| `backend/runtime/*` | runtime cache/log (ยกเว้น `.gitignore` ในโฟลเดอร์) |
| `backend/web/assets/*` | generated assets (ยกเว้น `.gitignore`) |
| `frontend/node_modules/` | npm dependencies |
| `frontend/dist/` | production build output |
| `.env`, `.env.*` | secrets; อนุญาตเฉพาะ `.env.example` |
| `*.log`, `.DS_Store`, `Thumbs.db` | local/system files |

ไฟล์ที่ commit ได้: `backend/config/db-local.example.php`, `frontend/.env.example` (placeholder เท่านั้น)

## ข้อจำกัดที่รู้อยู่

- Token เก็บใน `localStorage`; รู้ว่าหมดอายุเมื่อมี request ที่ใช้ token
- อ่าน feed/detail ต้องล็อกอิน ยังไม่มี public read
- ไม่มี backup ฐานข้อมูลอัตโนมัติ (Railway volume backup ต้องใช้ plan Pro) — สำรองด้วยมือด้วย `php scripts/backup-db.php`; ลบ service/volume = ข้อมูลหาย
- โดเมน `*.up.railway.app` ถูก Chrome Safe Browsing เตือน "Dangerous" บางครั้ง; แก้ได้ด้วยโดเมนของตัวเอง
- ลบโพสต์: ใบสมัครที่ค้างได้แจ้งเตือนทางอีเมล/LINE ก่อน แต่การแจ้งเตือนในแอปหายไปพร้อมโพสต์ และลิงก์ในแจ้งเตือนเดิมจะเปิดไม่เจอ
- Rate limit ใช้ file cache — ใช้ได้กับ container เดียวเท่านั้น
- message ของ 401/403/404/409 จาก API ยังเป็นภาษาอังกฤษ (หน้าเว็บแปลงเป็นไทยตาม status)
- ยังไม่ได้ทดสอบกับผู้ใช้จริง 3–5 คน

## งานถัดไป

1. ทดสอบกับผู้ใช้จริง 3–5 คน เก็บปัญหา UI/UX แล้วแก้รอบถัดไป
2. Backup อัตโนมัติ (ฟรี: GitHub Actions รัน `mysqldump` รายวันแบบเข้ารหัส) ก่อนเปิดให้คนจำนวนมากใช้ — ตอนนี้มี `php scripts/backup-db.php` สำหรับสำรองด้วยมือ
3. พิจารณาโดเมนของตัวเอง

## สถานะ Git

- Repository: `https://github.com/Littlebluebies/team-finder.git` (mirror: GitLab)
- Branch หลัก: `main` — Railway deploy จาก `main`
- commit ล่าสุด: `git log --oneline -1`
- commit ในชื่อ Thanakorn Pengklin; การกระทำกับ Git ทุกชนิดต้องได้รับการยืนยันจากผู้ใช้ก่อน (ดู `AGENTS.md`)
