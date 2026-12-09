# HRM A Choén — Hệ thống Quản lý Nhân sự

Hệ thống quản lý nhân sự nội bộ cho chuỗi nhà hàng bò nướng A Choén. Đây không phải website bán hàng, đặt món hay giới thiệu nhà hàng.

## Tech Stack

**Frontend:** Next.js (App Router), TypeScript, Tailwind CSS, shadcn/ui, Lucide React, Recharts, FullCalendar, TanStack Query, React Hook Form, Zod.

**Backend:** PHP Laravel, RESTful API, Laravel Sanctum, RBAC, Eloquent ORM, Form Request Validation.

**Database:** MySQL 8.0.

**Infrastructure:** Docker Desktop, Docker Compose, Git, Windows PowerShell.

## Cấu trúc repository

```
qlda/
├── docker-compose.yml
├── .gitignore
├── README.md
├── docs/
│   ├── REQUIREMENTS.md          # Ánh xạ F01–F17
│   ├── IMPLEMENTATION_PLAN.md   # Kế hoạch 7 phase
│   ├── architecture.md          # Kiến trúc hệ thống
│   └── database.md              # ERD & thiết kế CSDL
├── frontend/                    # Next.js App Router
└── backend/                     # Laravel REST API
```

## Cài đặt trên Windows

Dùng PowerShell và cài các công cụ sau trên Windows:

- Git for Windows
- Node.js ≥ 20.9 và npm
- PHP ≥ 8.3 và Composer 2. Thêm PHP vào `PATH` và dùng `php --ini` để tìm file `php.ini`. Bật các extension `pdo_mysql`, `mbstring`, `openssl` và `fileinfo` nếu chưa bật.
- Docker Desktop với WSL 2 backend. Khởi động Docker Desktop trước khi chạy các lệnh bên dưới.

### 1. Clone và khởi động dịch vụ

```powershell
git clone https://github.com/bqquyen/qlda.git
Set-Location qlda
docker compose up -d --wait
```

### 2. Cài đặt backend

Từ thư mục gốc repository, tạo file cấu hình nếu chưa có rồi mở bằng Notepad:

```powershell
Set-Location backend
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
notepad .env
```

Cập nhật các biến sau trong `backend/.env` để Laravel kết nối với MySQL của Docker Compose:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=qlda
DB_USERNAME=qlda_user
DB_PASSWORD=qlda_password
```

Lưu file rồi chạy các lệnh sau. Chỉ chạy `php artisan key:generate` khi `APP_KEY` còn trống.

```powershell
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=localhost --port=8000
```

Giữ cửa sổ PowerShell này mở để chạy API tại http://localhost:8000.

### 3. Cài đặt frontend

Mở cửa sổ PowerShell thứ hai tại thư mục gốc repository:

```powershell
Set-Location frontend
if (-not (Test-Path .env.local)) { Copy-Item .env.example .env.local }
npm.cmd ci
npm.cmd run dev
```

Mở http://localhost:3000 và đăng nhập bằng tài khoản demo bên dưới.

## Tài khoản demo (chỉ trong môi trường development)

| Vai trò | Email | Mật khẩu |
|---------|-------|----------|
| ADMIN | admin@achoen.com | password |
| MANAGER | manager@achoen.com | password |
| EMPLOYEE | employee@achoen.com | password |

## Các phpMyAdmin / Mailhog

- phpMyAdmin: http://localhost:8080
- Mailhog UI: http://localhost:8025

## Roadmap

| Phase | Tên | Trạng thái |
|-------|-----|------------|
| Phase 1 | Project Initialization | Hoàn thành |
| Phase 2 | Foundation | Đang lên kế hoạch |
| Phase 3 | Core Management | Chưa bắt đầu |
| Phase 4 | Workforce Management | Hoàn thành đến 4C |
| Phase 5 | Payroll and Reports | Chưa bắt đầu |
| Phase 6 | Employee Portal | Chưa bắt đầu |
| Phase 7 | Testing and Deployment | Chưa bắt đầu |

Xem chi tiết tại `docs/IMPLEMENTATION_PLAN.md`.

## Giấy phép

Trong nội bộ dự án A Choén.

## Local production deployment and demo

Use the separate Phase 7 Compose deployment for a production build at
`http://localhost:8077`. The [deployment guide](docs/deployment.md) includes setup,
synthetic demo accounts, backup and restore, and the optional public HTTPS demo.
