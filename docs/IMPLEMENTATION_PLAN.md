# IMPLEMENTATION_PLAN.md — Kế hoạch triển khai 7 Phase

## Trạng thái hiện tại

**Đã nghiệm thu Phase 5.** Mốc kiểm tra build và phụ thuộc dùng baseline `ef6e1a8`.

| Phase | Tên | Trạng thái | Ghi chú |
|-------|-----|-----------|---------|
| Phase 1 | Project Initialization | **HOÀN TẤT** | Khởi tạo repo, Docker, Next.js, Laravel |
| Phase 2 | Foundation | **HOÀN TẤT** | DB schema, Auth, RBAC, Design system, Layout |
| Phase 3 | Core Management | Chưa bắt đầu | Employee, Store, Position |
| Phase 4 | Workforce Management | Hoàn thành đến 4C | Shift, Schedule, Attendance, Leave, Shift Exchange |
| Phase 5 | Payroll and Reports | **HOÀN TẤT** | F09, F10 và F17 |
| Phase 6 | Employee Portal | Chưa bắt đầu | Profile, Schedule, Attendance, Requests, Payroll |
| Phase 7 | Testing and Deployment | Chưa bắt đầu | Unit/Feature tests, Responsive UI, Build, Docs |

## Phase 1 — Project Initialization (Chi tiết)

### Mục tiêu
Thiết lập cơ sở hạ tầng, cấu trúc repository, container dev, và scaffold hai dự án frontend/backend.

### Công việc
1. [x] Tạo cấu trúc thư mục: `frontend/`, `backend/`, `docs/`
2. [x] Tạo `docker-compose.yml`: MySQL 8.0, Redis, Mailhog, phpMyAdmin
3. [x] Tạo `.gitignore` cho Next.js + Laravel + Docker
4. [x] Tạo `README.md` với hướng dẫn cài đặt và tài khoản demo
5. [x] Tạo `docs/REQUIREMENTS.md` — ánh xạ F01–F17
6. [x] Tạo `docs/IMPLEMENTATION_PLAN.md` — theo dõi tiến độ
7. [x] Tạo `docs/architecture.md` — kiến trúc hệ thống
8. [x] Tạo `docs/database.md` — ERD Mermaid, thiết kế CSDL
9. [ ] Khởi tạo Next.js (App Router, TypeScript, Tailwind, shadcn/ui)
10. [ ] Khởi tạo Laravel (Sanctum, RBAC, MySQL)
11. [ ] Commit lần đầu

### Kiểm tra điểm dừng (Checkpoint)
Sau khi xong Phase 1, dừng lại để người dùng kiểm tra và xác nhận trước khi sang Phase 2.

## Phase 2 — Foundation (HOÀN TẤT)

### Công việc
- [x] Tạo migrations cho tất cả 14 bảng + pivot tables
- [x] Tạo Eloquent Models với relationships
- [x] Tạo factories và seeders (5 cửa hàng, 50 nhân viên, 3 vai trò, 15 ca làm)
- [x] Xác thực Laravel Sanctum (login, logout, get user, change password)
- [x] Middleware RBAC (EnsureRole, CheckStoreAccess)
- [x] CORS configuration cho frontend domain
- [x] Rate limiting cho login
- [x] Design system shadcn/ui: Button, Input, Card, Badge, Skeleton, Toast, Dialog, DropdownMenu
- [x] Layout dashboard: Sidebar (thu gọn), Topbar, dark mode, responsive
- [x] Trang đăng nhập với validation Zod + React Hook Form
- [x] Trang đổi mật khẩu
- [x] Trang unauthorized
- [x] Dashboard hiển thị trạng thái "chưa có dữ liệu" cho các tính năng chưa triển khai
- [x] Middleware auth Next.js (redirect login/dashboard)
- [x] Kết nối frontend ↔ backend qua axios + cookie-based session

### Kiểm tra điểm dừng (Checkpoint)
Sau khi xong Phase 2, dừng lại để người dùng kiểm tra giao diện và chức năng trước khi sang Phase 3.

## Phase 3 — Core Management

- F02: Employee Management (CRUD, soft delete, tìm kiếm lọc)
- F03: Store Management (CRUD, danh sách nhân viên theo cửa hàng)
- F04: Position Management (CRUD, mức lương cơ bản/giờ)

## Phase 4 — Workforce Management

- F05: Shift Management (ca sáng/chiều/tối, kiểm tra trùng lịch)
- F06: Work Schedule (FullCalendar, phân công ca, kéo thả)
- F07: Attendance (check-in/out, lịch sử, tính giờ)
- F08: Leave Management (yêu cầu, phê duyệt/từ chối)
- F12: Shift Exchange (yêu cầu đổi ca, kiểm tra hợp lệ)

## Phase 5 — Payroll and Reports

- F09: Payroll (kỳ lương, tổng hợp, Draft/Confirmed/Paid). Dùng điều kiện chung `AttendanceClock::applyPayrollEligibility()` trước khi tổng hợp giờ thực tế. Loại bỏ bản ghi còn cần đối soát, bao gồm khoảng giờ thực tế giao với kỳ nghỉ đã duyệt, ngay cả khi kỳ nghỉ ở cửa hàng khác hoặc ngoài kỳ truy vấn.
- F10: Báo cáo có khoảng lọc, phạm vi cửa hàng, biểu đồ ca và chấm công, thống kê nghỉ phép và tiền lương theo trạng thái. Dashboard bổ sung ca hoàn tất có giờ vào đúng hạn.
- F17: Nhân viên xem bảng lương đã xác nhận hoặc thanh toán của mình.
- [Quy tắc lương](REQUIREMENTS.md#phase-5--tính-lương-và-báo-cáo) và [API Phase 5](payroll-api.md) ghi rõ dữ liệu nguồn, đối soát và thao tác được phép.
- Đã kiểm tra Laravel, rollback và áp dụng lại migration trên MySQL 8, các ca tranh chấp khi xác nhận, Webpack production và ba vai trò trong Chromium. Quản lý xem báo cáo vận hành theo cửa hàng; admin quản lý lương và xem báo cáo tài chính.

## Phase 6 — Employee Portal

- F13: Hồ sơ cá nhân
- F14: Lịch làm việc cá nhân
- F15: Chấm công cá nhân (check-in/out)
- F16: Đăng ký nghỉ phép
- [x] F17 — Xem bảng lương cá nhân đã xác nhận hoặc thanh toán, triển khai trong Phase 5.

## Phase 7 — Testing and Deployment

- Unit tests, Feature tests, API tests, Authorization tests
- Responsive UI testing (desktop, tablet, mobile)
- Build verification (Next.js build, Laravel optimize)
- Hoàn thiện tài liệu
