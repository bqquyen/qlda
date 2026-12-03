# Kiến trúc hệ thống HRM A Choén

## 1. Tổng quan

Hệ thống được xây dựng theo kiến trúc **tách biệt Frontend và Backend** trong cùng một repository, giao tiếp qua **RESTful API**.

```
┌─────────────────────────────────────────────────────────────┐
│                      Client (Browser)                       │
│              Next.js App Router (TypeScript)                │
│              Tailwind + shadcn/ui + TanStack Query          │
└─────────────────────────────────────────────────────────────┘
                              │ HTTPS/REST
                              ▼
┌─────────────────────────────────────────────────────────────┐
│                  Backend (Laravel PHP)                      │
│  API Routes → Controllers → Services → Eloquent → MySQL     │
│  Sanctum Authentication + RBAC Middleware                   │
└─────────────────────────────────────────────────────────────┘
                              │
              ┌───────────────┴───────────────┐
              ▼                               ▼
         MySQL 8.0                        Redis (Cache/Queue)
```

## 2. Frontend Architecture

### Cấu trúc thư mục (module-based)

```
frontend/
├── app/                    # Next.js App Router
│   ├── (auth)/             # Login, change password
│   ├── (dashboard)/        # Layout dashboard (sidebar, topbar)
│   │   ├── dashboard/      # Trang chủ
│   │   ├── employees/      # Quản lý nhân viên
│   │   ├── stores/         # Quản lý cửa hàng
│   │   ├── positions/      # Quản lý chức vụ
│   │   ├── shifts/         # Quản lý ca làm
│   │   ├── schedules/      # Lịch làm việc
│   │   ├── attendance/     # Chấm công
│   │   ├── leaves/         # Nghỉ phép
│   │   ├── exchanges/      # Đổi ca
│   │   ├── payroll/        # Bảng lương
│   │   ├── reports/        # Báo cáo
│   │   └── profile/        # Hồ sơ cá nhân
│   ├── api/                # API routes (nếu cần proxy)
│   └── layout.tsx          # Root layout
├── components/             # Components chia theo module
│   ├── ui/                 # shadcn/ui base components
│   ├── layout/             # Sidebar, Topbar, Breadcrumb
│   ├── employees/          # Employee components
│   ├── stores/             # Store components
│   └── ...
├── lib/                    # Utils, API client, validators
│   ├── api.ts              # Axios/TanStack Query setup
│   ├── utils.ts            # Helper functions
│   └── validations/        # Zod schemas
├── hooks/                  # Custom React hooks
├── types/                  # TypeScript type definitions
├── stores/                 # Zustand state management (nếu cần)
└── public/                 # Static assets
```

### Nguyên tắc thiết kế
- **Module-based**: Mã nguồn tổ chức theo nghiệp vụ, không tập trung logic.
- **Server Components mặc định**, Client Components chỉ khi cần interactivity.
- **TanStack Query** cho server state management (cache, synchronization).
- **React Hook Form + Zod** cho form validation.
- **Lucide React** cho icons.
- **Recharts** cho biểu đồ thống kê.
- **FullCalendar** cho lịch làm việc.

## 3. Backend Architecture

### Cấu trúc thư mục (module-based)

```
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── V1/
│   │   │   │   │   ├── AuthController.php
│   │   │   │   │   ├── EmployeeController.php
│   │   │   │   │   ├── StoreController.php
│   │   │   │   │   ├── ...
│   │   │   │   └── EmployeePortalController.php
│   │   ├── Middleware/
│   │   │   ├── EnsureRole.php
│   │   │   ├── CheckStoreAccess.php
│   │   │   └── ...
│   │   ├── Requests/
│   │   │   ├── EmployeeRequest.php
│   │   │   ├── StoreRequest.php
│   │   │   └── ...
│   │   └── Resources/
│   │       ├── EmployeeResource.php
│   │       └── ...
│   ├── Models/
│   │   ├── User.php
│   │   ├── Employee.php
│   │   ├── Store.php
│   │   ├── ...
│   ├── Services/
│   │   ├── AttendanceService.php
│   │   ├── PayrollService.php
│   │   ├── LeaveService.php
│   │   └── ...
│   ├── Policies/
│   │   ├── EmployeePolicy.php
│   │   ├── StorePolicy.php
│   │   └── ...
│   ├── Observers/
│   │   └── AuditLogObserver.php
│   └── ...
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── factories/
├── routes/
│   ├── api.php
│   └── web.php
└── config/
```

### Nguyên tắc thiết kế
- **Service Layer**: Logic nghiệp vụ nằm trong Services, Controller chỉ xử lý request/response.
- **Form Request Validation**: Validation tách biệt khỏi Controller.
- **Eloquent Resources**: Định dạng response API chuẩn hóa.
- **Policies + Middleware**: Phân quyền RBAC nghiêm ngặt ở backend.
- **Observers**: Ghi audit log cho các thao tác quan trọng.
- **Database Transactions**: Đảm bảo tính nhất quán cho nghiệp vụ phức tạp (payroll, attendance).

## 4. Database Architecture

- MySQL 8.0 với InnoDB engine.
- Múi giờ `Asia/Ho_Chi_Minh`.
- Tiền tệ VND, kiểu `DECIMAL(15, 0)`.
- Soft delete cho dữ liệu nghiệp vụ (employees, stores, positions, shifts).
- Index cho các cột thường xuyên truy vấn (store_id, position_id, user_id, created_at).
- Foreign key với `ON DELETE CASCADE` / `ON DELETE RESTRICT` phù hợp.

## 5. Authentication & Authorization

- **Laravel Sanctum** cho API token-based authentication.
- **3 vai trò**: ADMIN, MANAGER, EMPLOYEE.
- **Middleware RBAC**: Kiểm tra role trước khi vào route.
- **Policies**: Kiểm tra quyền truy cập tài liệu (store-level isolation cho MANAGER).
- **CSRF**: Bật cho các route web, Sanctum cho API.
- **CORS**: Cấu hình cho frontend domain.
- **Rate limiting**: Giới hạn số lần login, request API.

## 6. Security

- Mật khẩu được hash bằng `bcrypt` (Laravel Hash).
- Không lưu secret trong Git (dùng `.env`).
- Validation tất cả input (Form Request + Zod).
- Prepared statements qua Eloquent (chống SQL injection).
- Escape output (chống XSS).
- Audit log cho các thao tác quản trị quan trọng.
- Không ghi dữ liệu nhạy cảm vào log.

### API chấm công Phase 4B

`/api/attendances` dùng phiên Sanctum, middleware kiểm tra tài khoản và cùng cơ chế CSRF với các API ghi khác. Người quản lý xem từng ca và hiệu chỉnh theo cửa hàng lịch sử. Nhân viên dùng điều khiển chấm công cá nhân và có thể tải lịch sử của mình. Xem [đặc tả API](attendance.openapi.yaml) và [quy tắc chấm công](REQUIREMENTS.md#5-phase-4b--quy-tắc-chấm-công).

Kiểm thử chạy thường lệ dùng `php artisan test`. Để chạy kiểm thử khóa hàng, tạo schema MySQL 8 dùng riêng có tên `qlda_phase4b_test` hoặc hậu tố dạng `qlda_phase4b_test_...`, cấp kết nối bằng biến môi trường, rồi chạy từ `backend`:

```sh
ATTENDANCE_MYSQL_RACE=1 DB_CONNECTION=mysql DB_DATABASE=qlda_phase4b_test \
  ./vendor/bin/phpunit tests/Integration/AttendanceMySqlRaceTest.php
```

Kiểm thử dùng `pcntl` để mở kết nối độc lập, dùng migration gia tăng và giữ hai yêu cầu cạnh tranh trên cùng một lịch cho từng thao tác vào và ra.

Phase 4B.1 thêm kiểm thử migration trên MySQL cho dữ liệu đã có. Dùng schema **rỗng** riêng `qlda_phase4b_test_migration` và chạy `ATTENDANCE_MYSQL_MIGRATION=1 DB_CONNECTION=mysql DB_DATABASE=qlda_phase4b_test_migration ./vendor/bin/phpunit tests/Integration/AttendanceMigrationTest.php` từ `backend`. Bộ race ở trên kiểm tra cả chấm công đồng thời ở hai lịch, thay đổi lịch, chuyển cửa hàng, vô hiệu ca và hiệu chỉnh.

Smoke test Chromium dùng SQLite tạm, cookie đăng nhập thật và đồng hồ thử nghiệm. Từ `backend`, đặt `ATTENDANCE_BROWSER_FIXTURE_DIR` thành thư mục riêng trong `/tmp`, đặt `DB_CONNECTION=sqlite`, `DB_DATABASE=$ATTENDANCE_BROWSER_FIXTURE_DIR/browser.sqlite`, xóa giá trị `DB_URL` trong môi trường lệnh, tạo tệp SQLite rỗng rồi chạy `php artisan migrate --seed --force`. Chạy `php tests/Fixtures/AttendanceBrowser/seed.php` và lưu JSON vào `browser-ids.json` trong thư mục thử nghiệm. Khởi tạo `browser-time` bằng `2026-12-03T22:00:00+07:00`.

Chạy PHP local với tệp router thử nghiệm `tests/Fixtures/AttendanceBrowser/router.php`, cấu hình `FRONTEND_URL` và `SANCTUM_STATEFUL_DOMAINS` theo cổng Next.js local. Chạy Next.js production đã build với `NEXT_PUBLIC_API_URL` trỏ tới PHP local. Từ thư mục repo, đặt `ATTENDANCE_BROWSER_FRONTEND` và `ATTENDANCE_BROWSER_API` thành hai origin localhost rồi chạy `node frontend/tests/attendance-integrity-smoke.mjs`. Dùng Playwright có Chromium, đặt `PLAYWRIGHT_MODULE` nếu Playwright được cài ở thư mục công cụ riêng. Tạo fixture SQLite mới cho mỗi lượt chạy vì smoke test ghi dữ liệu.
