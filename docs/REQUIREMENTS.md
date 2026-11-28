# REQUIREMENTS.md — Ánh xạ chức năng F01–F17

Dokument này mô tả các yêu cầu chức năng của hệ thống HRM A Choén và ánh xạ từng chức năng F01–F17 vào module nghiệp vụ tương ứng.

## 1. Danh sách chức năng

| Mã | Tên chức năng | Module nghiệp vụ | Vai trò được phép | Mô tả |
|----|--------------|------------------|-------------------|-------|
| F01 | Đăng nhập và phân quyền | Authentication | ADMIN, MANAGER, EMPLOYEE | Đăng nhập, xác thực, phân quyền RBAC, đổi mật khẩu, truy cập bị từ chối |
| F02 | Quản lý nhân viên | Employee Management | ADMIN, MANAGER | Danh sách, chi tiết, thêm/sửa/xóa/ngừng hoạt động, tìm kiếm lọc |
| F03 | Quản lý cửa hàng | Store Management | ADMIN | Danh sách, thông tin, CRUD cửa hàng, nhân viên thuộc cửa hàng |
| F04 | Quản lý chức vụ | Position Management | ADMIN | Danh sách chức vụ, mức lương, CRUD |
| F05 | Quản lý ca làm | Shift Management | ADMIN, MANAGER | Tạo ca, thiết lập thời gian, phân công, kiểm tra trùng lịch |
| F06 | Quản lý lịch làm việc | Work Schedule | ADMIN, MANAGER, EMPLOYEE | Calendar ngày/tuần/tháng, phân công ca, trạng thái ca |
| F07 | Quản lý chấm công | Attendance | ADMIN, MANAGER, EMPLOYEE | Check-in/check-out, lịch sử, giờ làm, muộn/sớm/tăng ca/vắng |
| F08 | Quản lý nghỉ phép | Leave Management | ADMIN, MANAGER, EMPLOYEE | Tạo yêu cầu, phê duyệt/từ chối, lịch sử, trạng thái |
| F09 | Quản lý lương | Payroll | ADMIN, MANAGER, EMPLOYEE | Kỳ lương, tổng hợp giờ, tính lương, trạng thái Draft/Confirmed/Paid |
| F10 | Báo cáo và thống kê | Reports | ADMIN, MANAGER | Thống kê nhân viên, chấm công, nghỉ phép, ca làm, tiền lương |
| F11 | Tra cứu và tìm kiếm | Search | ADMIN, MANAGER, EMPLOYEE | Tìm kiếm toàn hệ thống, lọc nâng cao |
| F12 | Đăng ký đổi ca | Shift Exchange | ADMIN, MANAGER, EMPLOYEE | Gửi yêu cầu, kiểm tra hợp lệ, phê duyệt/từ chối, cập nhật lịch |
| F13 | Xem thông tin cá nhân | Employee Portal | EMPLOYEE | Hồ sơ cá nhân, thông tin công việc |
| F14 | Xem lịch làm việc cá nhân | Employee Portal | EMPLOYEE | Lịch làm việc của bản thân |
| F15 | Nhân viên thực hiện chấm công | Employee Portal | EMPLOYEE | Check-in/check-out, lịch sử chấm công cá nhân |
| F16 | Nhân viên đăng ký nghỉ phép | Employee Portal | EMPLOYEE | Gửi yêu cầu nghỉ phép, theo dõi trạng thái |
| F17 | Nhân viên xem thông tin lương | Employee Portal | EMPLOYEE | Xem bảng lương cá nhân |

## 2. Ánh xạ trang yêu cầu

### Authentication
- Login → F01
- Change password → F01
- Unauthorized / Access denied → F01

### Dashboard
- Thống kê tổng quan → F10
- Biểu đồ chấm công, lương → F10
- Lịch làm việc hôm nay → F06
- Yêu cầu chờ phê duyệt → F08, F12

### Employee Management
- Tất cả trang quản lý nhân viên → F02

### Store Management
- Tất cả trang quản lý cửa hàng → F03

### Position Management
- Tất cả trang quản lý chức vụ → F04

### Shift Management
- Tất cả trang quản lý ca làm → F05

### Work Schedule
- Calendar, phân công ca → F06

### Attendance
- Check-in/out, lịch sử → F07

### Leave Management
- Yêu cầu nghỉ phép, phê duyệt → F08

### Shift Exchange
- Yêu cầu đổi ca → F12

### Payroll
- Quản lý lương, bảng lương → F09

### Reports
- Báo cáo thống kê → F10

### Employee Portal
- Dashboard cá nhân → F13, F14, F15, F16, F17

## 3. Ràng buộc nghiệp vụ (Business Rules)

1. Một nhân viên không được phân công hai ca trùng thời gian.
2. Không check-in nhiều lần cho cùng một ca đang mở.
3. Không check-out khi chưa check-in.
4. Độ trễ và về sớm tính dựa trên ca được phân công.
5. Backend xác định thời gian chấm công (không tin tưởng client timestamp).
6. Nghỉ phép phải có quy trình phê duyệt.
7. Đổi ca chỉ cập nhật lịch sau khi phê duyệt hợp lệ.
8. Không tính lương trùng cho cùng nhân viên trong cùng kỳ.
9. Manager không truy cập dữ liệu cửa hàng khác.
10. Employee không truy cập dữ liệu nhân viên khác.
11. Sử dụng database transaction cho nghiệp vụ cần tính nhất quán.

## 4. Phạm vi ngoài yêu cầu (Out of Scope)

Không triển khai: bán hàng/POS, quản lý thực đơn, kho hàng, nguyên vật liệu, tuyển dụng, đào tạo, kế toán doanh nghiệp, bảo hiểm xã hội, thuế thu nhập cá nhân, nhận diện khuôn mặt, thiết bị chấm công vật lý, tích hợp thanh toán ngân hàng.