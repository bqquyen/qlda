# API tính lương và báo cáo

Các đường dẫn dùng tiền tố `/api` và phiên đăng nhập Sanctum. Gửi CSRF cho yêu cầu thay đổi dữ liệu. Quy tắc tính lương và phạm vi được ghi tại [REQUIREMENTS.md](REQUIREMENTS.md#phase-5--tính-lương-và-báo-cáo).

| Yêu cầu | Hành vi |
|---|---|
| `GET /payroll-periods?page=1` | Danh sách kỳ lương phân trang cho admin. |
| `POST /payroll-periods` | Admin nhập `name`, `start_date`, `end_date`. Bao gồm hai đầu mút. Từ chối kỳ trùng ngày. |
| `PATCH /payroll-periods/{period}` | Admin chuyển `status` sang `closed` sau khi mọi bản hiện có đã xác nhận hoặc thanh toán. Chuyển sang `locked` sau khi mọi bản đã thanh toán. |
| `GET /payrolls?page=1&payroll_period_id=1` | Admin xem toàn bộ theo quyền. Nhân viên chỉ nhận bảng đã xác nhận hoặc thanh toán của mình. Có thể bỏ bộ lọc kỳ. |
| `POST /payrolls` | Admin tạo hoặc tính lại bản nháp. Trả HTTP 201 cho bản mới, 200 cho lần tính lại. |
| `GET /payrolls/{payroll}` | Chi tiết bảng lương trong phạm vi quyền. Admin nhận bằng chứng nguồn cùng cờ `source_changed`. Giá trị `null` biểu thị bản lương cũ chưa có bản chụp. |
| `PATCH /payrolls/{payroll}` | Admin gửi `{"status":"confirmed","review_version":"…"}` để xác nhận bản nháp đã xem, hoặc `{"status":"paid"}` để ghi nhận đã thanh toán. Yêu cầu lặp cùng trạng thái trả kết quả hiện hữu và giữ nguyên audit. |
| `GET /reports/stats?start_date=2026-12-01&end_date=2026-12-31` | Admin xem toàn hệ thống hoặc lọc theo `store_id`. Quản lý xem báo cáo vận hành của cửa hàng được phân công. Nhân viên nhận 403. Khoảng lọc tối đa 366 ngày, gồm hai đầu mút. |

Tạo nháp với `payroll_period_id`, `employee_id`, `payroll_store_id` đã xác minh và `pay_basis` bằng `hourly` hoặc `fixed`. Cung cấp `period_rate` theo VND/giờ hoặc VND/tháng và `compensation_reason` làm căn cứ xác minh cho kỳ. Với lương cố định cần xem xét riêng, có thể dùng `manual_fixed_amount` cùng lý do thay cho đơn giá. Có thể nhập `allowances`, `deductions` và `adjustment_reason`. Các khoản tiền gửi dưới dạng số nguyên hoặc chuỗi chữ số nguyên có tối đa 15 chữ số.

Bản nháp có thể lưu khi dữ liệu nguồn cần đối soát. `reconciliation_count` và chi tiết `calculation_inputs.issues` cho admin biết mục cần xử lý trước khi xác nhận. `zero_rate` phân biệt mức 0 đã xác minh với khoản cần đối soát. Trạng thái xác nhận trả 409 nếu bản nháp hoặc nguồn thay đổi và 422 nếu còn mục cần đối soát hay thời gian đã được tính trong bảng khác.

Báo cáo chấm công nhóm theo ngày của lịch. Chỉ ca đủ điều kiện mới được tính hoàn tất, và mục đúng giờ là số ca hoàn tất có `late_minutes = 0`. Thống kê nghỉ phép đếm các yêu cầu giao với khoảng lọc. Số nhân viên là ảnh chụp hiện tại. Báo cáo tài chính cộng toàn bộ số tiền của kỳ giao với khoảng lọc theo cửa hàng trên bản chụp bảng lương. Trả riêng số đã xác nhận và số đã ghi thanh toán, bỏ bản nháp. Quản lý chỉ nhận số liệu vận hành của cửa hàng được phân công; trường `payroll` trả `null` và các API bảng lương trả 403.
