# Database Design — HRM A Choén

## 1. ERD (Mermaid)

```mermaid
erDiagram
    users ||--o{ employees : "has one"
    roles ||--o{ users : "has many"
    stores ||--o{ employees : "has many"
    stores ||--o{ work_schedules : "has many"
    stores ||--o{ shifts : "has many"
    positions ||--o{ employees : "has many"
    positions ||--o{ shifts : "has many"
    employees ||--o{ work_schedules : "has many"
    employees ||--o{ attendances : "has many"
    employees ||--o{ leave_requests : "has many"
    employees ||--o{ shift_exchange_requests : "has many"
    employees ||--o{ payrolls : "has many"
    shifts ||--o{ work_schedules : "has many"
    shifts ||--o{ attendances : "has many"
    work_schedules ||--o{ attendances : "has one"
    leave_requests ||--o{ users : "approved by"
    shift_exchange_requests ||--o{ users : "approved by"
    payroll_periods ||--o{ payrolls : "has many"
    payrolls ||--o{ payroll_details : "has many"
    users ||--o{ notifications : "has many"
    users ||--o{ audit_logs : "has many"
```

## 2. Danh sách bảng chi tiết

### users
Lưu thông tin tài khoản đăng nhập và authentication.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| name | varchar(100) | | Họ tên |
| email | varchar(150) | UK, unique | Email đăng nhập |
| password | varchar(255) | | Hash bcrypt |
| role_id | int | FK → roles | Vai trò |
| remember_token | varchar(100) | | |
| email_verified_at | timestamp | | |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### roles
Vai trò hệ thống: ADMIN, MANAGER, EMPLOYEE.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| name | varchar(50) | UK | Tên vai trò |
| slug | varchar(50) | UK | Mã slug (admin, manager, employee) |
| description | text | | Mô tả |
| created_at, updated_at | timestamp | | |

### stores
Thông tin các cửa hàng A Choén.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| name | varchar(150) | | Tên cửa hàng |
| address | varchar(255) | | Địa chỉ |
| phone | varchar(20) | | Số điện thoại |
| email | varchar(150) | | Email liên hệ |
| manager_name | varchar(100) | | Tên người quản lý |
| is_active | boolean | default true | Trạng thái hoạt động |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### positions
Chức vụ: quản lý, phục vụ, thu ngân, đầu bếp, phụ bếp...

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| name | varchar(100) | UK | Tên chức vụ |
| code | varchar(20) | UK | Mã chức vụ |
| base_salary | decimal(15,0) | | Mức lương cơ bản (VND) |
| hourly_rate | decimal(15,0) | | Mức lương theo giờ (VND) |
| description | text | | Mô tả |
| is_active | boolean | default true | |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### employees
Hồ sơ nhân viên, liên kết user, store, position.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| user_id | int | FK → users, UK | Tài khoản đăng nhập |
| store_id | int | FK → stores | Cửa hàng thuộc về |
| position_id | int | FK → positions | Chức vụ |
| employee_code | varchar(20) | UK | Mã nhân viên |
| phone | varchar(20) | | Số điện thoại |
| address | varchar(255) | | Địa chỉ |
| date_of_birth | date | | Ngày sinh |
| hire_date | date | | Ngày vào làm |
| is_active | boolean | default true | Trạng thái làm việc |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### shifts
Ca làm việc: sáng, chiều, tối, tùy chỉnh.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| store_id | int | FK → stores | Cửa hàng |
| position_id | int | FK → positions | Chức vụ áp dụng (tùy chọn) |
| name | varchar(100) | | Tên ca (ca sáng, ca chiều...) |
| code | varchar(20) | UK | Mã ca |
| start_time | time | | Giờ bắt đầu |
| end_time | time | | Giờ kết thúc |
| break_minutes | int | default 0 | Thời gian nghỉ (phút) |
| is_active | boolean | default true | |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### work_schedules
Lịch làm việc cụ thể của nhân viên trong ngày.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| employee_id | int | FK → employees | Nhân viên |
| shift_id | int | FK → shifts | Ca được phân công |
| store_id | int | FK → stores | Cửa hàng |
| work_date | date | | Ngày làm việc |
| check_in_time | time | | Giờ check-in dự kiến |
| check_out_time | time | | Giờ check-out dự kiến |
| status | varchar(20) | | scheduled, completed, absent, ... |
| notes | text | | Ghi chú |
| created_at, updated_at | timestamp | | |

Index unique: (employee_id, work_date) — một nhân viên một lịch trong ngày.

### attendances
Lưu thực tế chấm công.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| employee_id | int | FK → employees | |
| work_schedule_id | int | FK → work_schedules | |
| shift_id | int | FK → shifts | |
| check_in_at | datetime | | Thời gian check-in thực tế |
| check_out_at | datetime | | Thời gian check-out thực tế |
| late_minutes | int | default 0 | Phút đi muộn |
| early_leave_minutes | int | default 0 | Phút về sớm |
| overtime_minutes | int | default 0 | Phút tăng ca |
| status | varchar(20) | | present, late, early_leave, absent, overtime |
| notes | text | | Ghi chú |
| created_at, updated_at | timestamp | | |

### leave_requests
Yêu cầu nghỉ phép.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| employee_id | int | FK → employees | |
| approved_by_id | int | FK → users (nullable) | Người phê duyệt |
| leave_type | varchar(50) | | annual, sick, personal, ... |
| start_date | date | | Ngày bắt đầu |
| end_date | date | | Ngày kết thúc |
| total_days | int | | Tổng số ngày |
| reason | text | | Lý do |
| status | varchar(20) | | pending, approved, rejected |
| admin_note | text | | Ghi chú admin |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### shift_exchange_requests
Yêu cầu đổi ca.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| from_employee_id | int | FK → employees | Người muốn đổi |
| to_employee_id | int | FK → employees | Người được mời đổi |
| work_schedule_id | int | FK → work_schedules | Lịch làm muốn đổi |
| approved_by_id | int | FK → users (nullable) | |
| reason | text | | Lý do |
| status | varchar(20) | | pending, approved, rejected |
| admin_note | text | | |
| created_at, updated_at | timestamp | | |
| deleted_at | timestamp | Soft delete | |

### payroll_periods
Kỳ lương.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| name | varchar(100) | | Tên kỳ (Tháng 10/2024) |
| start_date | date | | Ngày bắt đầu |
| end_date | date | | Ngày kết thúc |
| status | varchar(20) | | open, closed, locked |
| created_at, updated_at | timestamp | | |

### payrolls
Bảng lương từng nhân viên trong kỳ.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| payroll_period_id | int | FK → payroll_periods | |
| employee_id | int | FK → employees | |
| base_salary | decimal(15,0) | | Lương cơ bản |
| overtime_pay | decimal(15,0) | default 0 | Tiền tăng ca |
| allowances | decimal(15,0) | default 0 | Phụ cấp |
| deductions | decimal(15,0) | default 0 | Khấu trừ |
| total_salary | decimal(15,0) | | Tổng lương |
| status | varchar(20) | | draft, confirmed, paid |
| created_at, updated_at | timestamp | | |

Unique: (payroll_period_id, employee_id) — không tính lương trùng.

### payroll_details
Chi tiết bảng lương.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| payroll_id | int | FK → payrolls | |
| description | varchar(200) | | Mô tả khoản |
| amount | decimal(15,0) | | Số tiền |
| type | varchar(20) | | earning, deduction |
| created_at, updated_at | timestamp | | |

### notifications
Thông báo trong hệ thống.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| user_id | int | FK → users | Người nhận |
| title | varchar(200) | | Tiêu đề |
| content | text | | Nội dung |
| type | varchar(50) | | info, warning, success, error |
| is_read | boolean | default false | |
| action_url | varchar(255) | | Link hành động |
| created_at, updated_at | timestamp | | |

### audit_logs
Nhật ký thao tác quản trị.

| Cột | Kiểu | Ràng buộc | Mô tả |
|-----|------|-----------|-------|
| id | int | PK, AI | |
| user_id | int | FK → users | Người thực hiện |
| action | varchar(100) | | create, update, delete, approve, ... |
| table_name | varchar(100) | | Bảng bị tác động |
| record_id | int | | ID bản ghi |
| old_values | json | | Giá trị cũ |
| new_values | json | | Giá trị mới |
| ip_address | varchar(45) | | IP người thực hiện |
| created_at | timestamp | | |

## 3. Index và Unique Constraints

| Bảng | Index/Unique | Cột |
|------|-------------|-----|
| users | UNIQUE | email |
| users | INDEX | role_id |
| roles | UNIQUE | name, slug |
| stores | INDEX | is_active |
| positions | UNIQUE | name, code |
| employees | UNIQUE | employee_code, user_id |
| employees | INDEX | store_id, position_id, is_active |
| shifts | UNIQUE | code |
| shifts | INDEX | store_id, is_active |
| work_schedules | UNIQUE | employee_id, work_date |
| work_schedules | INDEX | store_id, work_date, shift_id |
| attendances | INDEX | employee_id, work_schedule_id, shift_id |
| leave_requests | INDEX | employee_id, status |
| shift_exchange_requests | INDEX | from_employee_id, to_employee_id, status |
| payrolls | UNIQUE | payroll_period_id, employee_id |
| payrolls | INDEX | payroll_period_id, status |
| notifications | INDEX | user_id, is_read |
| audit_logs | INDEX | user_id, created_at, table_name |

## 4. Referential Integrity

Tất cả foreign key sử dụng `ON DELETE CASCADE` hoặc `ON DELETE RESTRICT` tùy mức độ quan trọng:
- `users.role_id` → `roles.id`: RESTRICT
- `employees.user_id` → `users.id`: CASCADE
- `employees.store_id` → `stores.id`: RESTRICT
- `employees.position_id` → `positions.id`: RESTRICT
- `work_schedules.employee_id` → `employees.id`: CASCADE
- `attendances.employee_id` → `employees.id`: CASCADE
- `payrolls.employee_id` → `employees.id`: RESTRICT

## 5. Soft Delete

Áp dụng cho: `users`, `stores`, `positions`, `shifts`, `employees`, `leave_requests`, `shift_exchange_requests`.

Không áp dụng cho: `work_schedules`, `attendances`, `payrolls`, `payroll_details`, `audit_logs`, `notifications` (dữ liệu lịch sử cần giữ nguyên).

## 6. Múi giờ và tiền tệ

- Múi giờ: `Asia/Ho_Chi_Minh` (UTC+7)
- Tiền tệ: VND (Vietnamese Đồng)
- Kiểu tiền: `DECIMAL(15, 0)` không sử dụng float/double cho tiền.

## 7. Lý do bổ sung bảng

- `payroll_periods`: Quản lý kỳ lương để tránh tính lương trùng và hỗ trợ lọc báo cáo theo kỳ.
- `payroll_details`: Chi tiết từng khoản lương (phụ cấp, khấu trừ...) để tính minh bạch.
- `audit_logs`: Theo dõi các thao tác quản trị quan trọng (an ninh, giữימים).
- `notifications`: Thông báo trong ứng dụng cho yêu cầu nghỉ phép, đổi ca, lương...
### Phase 4B — Lịch sử và snapshot chấm công

Migration `2026_12_03_000002_add_attendance_snapshots` thêm ràng buộc duy nhất cho `attendances.work_schedule_id`, giữ nguyên các hàng cũ. Nếu có nhiều hàng liên kết cùng một lịch, migration dừng trước khi thay đổi schema để đối soát thủ công.

Các cột mới gồm `scheduled_start_at` và `scheduled_end_at` (UTC), `scheduled_break_minutes`, `actual_work_seconds` và `revision`. Khi ghi chấm công lần đầu, snapshot giữ mốc lịch dự kiến để sửa định nghĩa ca sau này không làm thay đổi kết quả lịch sử. Cửa hàng lịch sử lấy từ `work_schedules.store_id`, được giữ bằng ràng buộc tham chiếu và khóa sửa lịch sau khi có dữ liệu chấm công. Bản ghi thiếu snapshot cũ hiển thị giờ dự kiến theo định nghĩa ca hiện có cho đến khi được điều chỉnh. Không backfill timestamp thực tế chưa biết.

Bản ghi mới lưu vòng đời `checked_in` hoặc `completed`. Lịch được chuyển tương ứng sang `in_progress` hoặc `completed`. Các trạng thái vắng/thiếu giờ ra được suy ra khi đọc. `late_minutes` và `early_leave_minutes` là chỉ dấu độc lập. `audit_logs` lưu lịch sử hiệu chỉnh theo `action = attendance.corrected`, `table_name = attendances` và `record_id`.

### Phase 4B.1 — Phiên bản lịch và rollback

Migration `2026_12_03_000003_add_attendance_schedule_version` bổ sung bộ đếm `work_schedules.attendance_version`. Các ghi lịch nghiệp vụ tăng bộ đếm khi thay đổi dữ liệu liên quan. API dùng bộ đếm cùng thời gian ca hiệu lực để tạo `schedule_version` và kiểm tra mã này cùng `attendances.revision` dưới khóa trước khi hiệu chỉnh.

Sao lưu cơ sở dữ liệu và xác minh khả năng khôi phục trước khi rollback. Rollback migration snapshot 4B giữ các cột giờ vào/ra gốc nhưng xóa snapshot ca, số giây thực tế và phiên bản bản ghi. Rollback 4B.1 xóa bộ đếm phiên bản lịch. Khi chạy lại migration, các cột này không tự khôi phục nội dung trước rollback. Đối chiếu bản sao lưu và nhật ký để phục hồi metadata đã xác minh trước khi dùng dữ liệu làm đầu vào lương. Tải lại mọi hộp thoại hiệu chỉnh đã mở trong thời gian triển khai.

Giữ nguyên các hàng cũ không liên kết lịch để đối soát thủ công. Không suy đoán lịch, cửa hàng hoặc mốc giờ thiếu. Migration snapshot dừng trước khi thay đổi schema nếu có nhiều hàng cùng liên kết với một lịch. Đối soát và xử lý bản ghi trùng theo hồ sơ gốc trước khi chạy lại migration.

### Phase 4B.2 — Điều kiện dữ liệu chấm công dùng cho Phase 5

Quy tắc dùng chung tại `AttendanceClock::applyPayrollEligibility(Attendance::query())` yêu cầu bản ghi gắn với lịch chưa hủy và khớp nhân viên, ca; có cặp giờ vào/ra hợp lệ; và không giao dương với khoảng thực tế đã đóng của cùng nhân viên. Predicate `AttendanceClock::overlappingIntervals()` được dùng cho cả phân loại chi tiết, bộ lọc và tổng số hoàn tất. Các bộ lọc ngày, cửa hàng và phân quyền chỉ giới hạn hàng trả về; predicate đối chiếu vẫn xét mọi khoảng thực tế có liên quan.

Dùng query đủ điều kiện thay vì cộng trực tiếp `attendances.actual_work_seconds` hoặc lọc theo cột `attendances.status` đã lưu. API trả `payroll_eligible: false` và `actual_work_seconds: null` cho lượt trùng; timestamp gốc được giữ để đối soát. Migration `2026_12_03_000004_index_attendance_intervals` chỉ thêm index trên nhân viên, giờ ra và giờ vào. Không backfill, gộp hoặc sửa các bản ghi cũ.

### Phase 4C — Nghỉ phép và đổi ca

Migration `2026_12_03_000005_add_workforce_request_metadata` mở rộng hai bảng hiện có bằng cửa hàng lịch sử, thời điểm quyết định UTC, ảnh chụp lịch trước/sau và index lọc. Đổi ca thêm lịch thứ hai, mã phiên bản khi gửi và thời điểm phản hồi của đồng nghiệp. Lịch bị hủy vì nghỉ có liên kết `cancelled_by_leave_request_id` để giữ lịch sử và chặn sửa bằng thao tác xếp lịch thông thường. Dữ liệu cũ giữ nguyên; trường chưa có thông tin vẫn có thể rỗng.

Phê duyệt khóa lịch theo ID, sau đó khóa nhân viên theo ID và đọc lại dữ liệu liên quan. Đổi ca cập nhật hai ô phân công trong một giao dịch giữ nguyên khóa duy nhất nhân viên/ngày. Phép đã duyệt được kiểm tra dưới khóa nhân viên ở luồng xếp lịch, nên giao dịch thua phải đọc lại điều kiện. Các thao tác có thể tranh khóa với lịch kề ngày dùng retry giao dịch; audit và quyết định cùng commit với lịch. Phase 5 có thể dùng lịch sử này cùng quy tắc đủ điều kiện chấm công 4B.2.

Phase 4C.1 dùng index hiện có trên `leave_requests(employee_id, status)`. Điều kiện truy vấn tương quan so sánh khoảng giờ thực tế UTC với ngày nghỉ đã duyệt tại Việt Nam (UTC+07:00), kể cả dữ liệu cũ và yêu cầu ở cửa hàng khác. Kết quả đối soát được suy ra khi đọc và chỉ trả mã `approved_leave_overlap`. Giờ vào/ra và quyết định nghỉ được giữ nguyên. Không cần migration hay backfill.

### Phase 5 — Bản chụp bảng lương và phân bổ chấm công

Migration `2026_12_08_000001_add_payroll_calculation_snapshot` thêm cửa hàng của kỳ (`store_id`), thời lượng hợp lệ tính theo giây, cách tính, đơn giá giờ, bản chụp JSON `calculation_inputs` và `source_hash`. Bản chụp chứa phiên bản quy tắc, kỳ lương, người lao động, cửa hàng khai báo cho kỳ, nguồn vị trí và mức hiện tại để đối chiếu, mức lương đã thẩm định, lý do điều chỉnh, lượt chấm công cùng phiên bản, giờ vào/ra và phân loại đối soát. Số tiền lưu ở các cột `DECIMAL(15,0)` hiện có. Dữ liệu cũ chưa có bản chụp giữ giá trị `NULL`.

Bảng `payroll_attendance_allocations` liên kết mỗi lượt được tính với một bảng lương khi xác nhận. Khóa chính theo `attendance_id` ngăn phân bổ lại khi ngày hoặc ca thay đổi. Khóa ngoại giữ lịch sử tham chiếu. Khóa duy nhất `(payroll_period_id, employee_id)` ngăn lặp bản lương trong kỳ. Xác nhận còn kiểm tra giao nhau giữa các kỳ đã xác nhận của cùng nhân viên.

Tạo kỳ khóa hàng vai trò admin để tuần tự hóa kiểm tra chồng ngày. Ghi bảng lương khóa kỳ, nhân viên và bảng lương; khi tính hoặc xác nhận, khóa thêm chức vụ trước khi đọc nguồn. Khóa nhân viên đồng bộ với cập nhật chấm công, duyệt phép và chuyển cửa hàng hiện có. Xác nhận, phân bổ chấm công và audit cùng commit. Đọc chi tiết đối chiếu nguồn với bản chụp và báo chênh lệch mà giữ nguyên số đã xác nhận. Rollback migration xóa metadata và bảng phân bổ, nên dùng bản sao lưu và thử trên schema dùng một lần.

### Phase 5.1 — Lịch sử lương và kiểm tra cuối kỳ

Migration `2026_12_08_000002_add_employee_pay_basis` thêm loại lương có thể bỏ trống cho nhân viên và chỉ mục tra cứu lịch sử trong `audit_logs`. Sự kiện `compensation.observed` lưu trước/sau, thời điểm hiệu lực UTC và người ghi nhận khi tạo hoặc đổi chức vụ, mức lương, loại lương hay trạng thái làm việc. Migration giữ dữ liệu cũ ở trạng thái chưa có bằng chứng. Thao tác xác minh xác lập dữ liệu từ ngày thực hiện.

Bản chụp lương phiên bản 2 lưu lịch phân công, mốc kết thúc kỳ, mốc chờ ca chưa hoàn tất và chứng cứ lương liên quan. Xác nhận khóa kỳ, nhân viên, bảng lương và chức vụ trước khi đọc nguồn. Các thao tác phân công, chuyển người và hủy lịch khóa hàng lịch khi có sẵn rồi khóa những nhân viên liên quan theo thứ tự ID. Các thay đổi nguồn sau xác nhận được phát hiện khi đọc chi tiết; bản chụp và số tiền đã chốt được giữ nguyên. Bản nháp phiên bản 1 cần tính lại. Bản đã xác nhận trước đây tiếp tục đối chiếu bằng định dạng bản chụp tương ứng.

### Phase 5.2 — Đối chiếu lịch sử đơn giá giờ

Bản chụp phiên bản 3 đối chiếu chuỗi sự kiện theo thời điểm và ID. Xét trạng thái trước kỳ, các sự kiện trong kỳ và giá trị trước của quan sát kế tiếp để xác minh chức vụ, loại lương và đơn giá riêng biệt. Khi chuỗi thiếu dữ liệu hoặc không liên tục, giữ bản nháp để đối soát. Không lấy chức vụ hiện tại làm nguồn lương cho kỳ trước. Mã chức vụ đã xác minh, các quan sát liên quan và đơn giá áp dụng nằm trong dấu vân tay dữ liệu. Khi tính nháp hoặc xác nhận, khóa các chức vụ hiện tại và lịch sử liên quan theo ID, sau khóa kỳ và nhân viên.

Phase 5.2 dùng các sự kiện audit hiện có mà không thêm migration hay tạo lịch sử thay cho dữ liệu bị thiếu. Bảng nháp cũ cần tính lại. Bản đã xác nhận hoặc thanh toán đối chiếu theo phiên bản ảnh chụp lúc xác nhận và giữ nguyên số tiền.
