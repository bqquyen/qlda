# HRM A Choén — Hệ thống Quản lý Nhân sự

Hệ thống quản lý nhân sự nội bộ cho chuỗi nhà hàng bò nướng A Choén. Đây không phải website bán hàng, đặt món hay giới thiệu nhà hàng.

## Tech Stack

**Frontend:** Next.js (App Router), TypeScript, Tailwind CSS, shadcn/ui, Lucide React, Recharts, FullCalendar, TanStack Query, React Hook Form, Zod.

**Backend:** PHP Laravel, RESTful API, Laravel Sanctum, RBAC, Eloquent ORM, Form Request Validation.

**Database:** MySQL 8.0.

**Infrastructure:** Docker & Docker Compose, Git, Environment variables, Ubuntu Linux.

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

## Yêu cầu hệ thống

- Node.js ≥ 18
- PHP ≥ 8.2
- Composer ≥ 2.0
- Docker & Docker Compose
- MySQL 8.0 (nếu không dùng Docker)

## Cài đặt nhanh (Docker)

```bash
# Clone repository
git clone <repo-url>
cd qlda

# Khởi tạo các dịch vụ infra (MySQL, Redis, Mailhog, phpMyAdmin)
docker compose up -d

# Sao chép file env (tùy chọn)
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env.local

# Cài đặt dependencies backend
cd backend && composer install
cd ../frontend && npm install
```

## Cài đặt Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

## Cài đặt Frontend (Next.js)

```bash
cd frontend
npm install
cp .env.example .env.local
npm run dev
```

Truy cập: http://localhost:3000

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