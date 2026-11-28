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
