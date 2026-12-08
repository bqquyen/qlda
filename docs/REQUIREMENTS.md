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
| F09 | Quản lý lương | Payroll | ADMIN, EMPLOYEE | Kỳ lương, tổng hợp giờ, tính lương, trạng thái Draft/Confirmed/Paid |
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
## 5. Phase 4B — Quy tắc chấm công

- Chấm công theo lịch được phân công. Nhân viên gửi thao tác vào hoặc ra và mã lịch trên đường dẫn. Máy chủ tự xác định thời điểm; thân yêu cầu không nhận mã nhân viên, trạng thái hoặc mốc giờ.
- Ngày làm việc tính theo `Asia/Ho_Chi_Minh`. Với ca qua đêm, giờ kết thúc thuộc ngày tiếp theo. Timestamp chuẩn lưu UTC. Các cột giờ trên lịch chỉ là bản chiếu giờ địa phương phục vụ lịch cũ.
- Mặc định cho vào ca từ 30 phút trước giờ bắt đầu đến ngay trước giờ kết thúc. Giờ ra phải từ giờ vào trở đi và chậm nhất 360 phút sau giờ kết thúc. Chỉ cho nhân viên, ca và cửa hàng đang hoạt động, với nhân viên còn thuộc cửa hàng được phân công. Mọi thao tác ghi khóa hàng lịch và kiểm tra lại phân quyền.
- Chưa có giờ vào chỉ được hiển thị vắng khi đã tới giờ kết thúc. Có giờ vào nhưng chưa có giờ ra được hiển thị thiếu giờ ra sau thời hạn chấm công ra. Đây là trạng thái suy ra khi đọc, không tự sinh bản ghi, tự đóng ca hoặc tự điền giờ thiếu.
- Mặc định không có dung sai đi muộn/về sớm. Khi vượt dung sai, số phút hiển thị là toàn bộ độ lệch dương so với ca, làm tròn lên. Hai chỉ dấu có thể đồng thời xuất hiện.
- Thời lượng thực tế là chênh lệch hai timestamp theo giây. Thời lượng ca dự kiến trừ số phút nghỉ theo cấu hình ca; thời lượng thực tế không tự trừ giờ nghỉ vì chưa ghi nhận lúc nghỉ thật. Pha này không tính tiền tăng ca, khấu trừ, lương hay xử lý nghỉ phép.
- ADMIN xem tất cả. MANAGER xem và điều chỉnh theo cửa hàng ghi trên lịch, kể cả sau khi nhân viên được chuyển cửa hàng. EMPLOYEE chỉ xem lịch sử của mình và chỉ ghi giờ vào/ra qua thao tác tự phục vụ.
- Điều chỉnh cần lý do và phiên bản bản ghi. Chỉ thực hiện sau khi ca bắt đầu. Mặc định các timestamp phải trong khoảng 720 phút trước/sau ca, không ở tương lai và giờ ra không được trước giờ vào. Có thể lưu giờ vào đã xác minh và để trống giờ ra. Nhật ký lưu người sửa, cửa hàng, lịch, lý do, dữ liệu trước/sau và IP trong cùng giao dịch.
- Cấu hình ngưỡng trong `backend/config/attendance.php` qua `ATTENDANCE_CHECK_IN_LEAD_MINUTES`, `ATTENDANCE_CHECK_OUT_GRACE_MINUTES`, `ATTENDANCE_LATE_GRACE_MINUTES`, `ATTENDANCE_EARLY_GRACE_MINUTES` và `ATTENDANCE_CORRECTION_MARGIN_MINUTES`. Cửa sổ đọc các ca đang mở áp dụng cấu hình hiện hành.
- Danh sách mặc định hiển thị 30 ngày, gồm ca chưa có bản ghi. Có thể lọc khoảng ngày để xem lịch sử cũ hơn. Bản ghi cũ thiếu liên kết lịch vẫn được giữ trong DB để đối soát. API không suy đoán cửa hàng hay giờ của chúng.

### Phase 4B.1 — Toàn vẹn chấm công

- Lịch dự kiến có thể liền kề. Một nhân viên chỉ được có một lượt chấm công đang mở trong cửa sổ chấm công ra. Hệ thống kiểm tra các khoảng chấm công thực tế trên mọi cửa hàng của nhân viên. Hai khoảng chỉ chạm mốc kết thúc/bắt đầu vẫn hợp lệ. Kiểm tra chạy dưới khóa nhân viên cho cả chấm công vào, ra và hiệu chỉnh.
- Mốc ra đúng hạn cuối được phép. Sau mốc này, lượt chưa có giờ ra chuyển sang trạng thái thiếu giờ ra. Nhân viên có thể mở lịch đủ điều kiện tiếp theo. Bản ghi thiếu giờ ra giữ nguyên mốc vào và không cung cấp thời lượng cho lương. Khi đối soát giờ ra về sau, khoảng đã xác minh vẫn phải không trùng với các khoảng thực tế khác.
- Chuyển cửa hàng hoặc vô hiệu hóa ca làm yêu cầu đối soát các lượt còn thiếu giờ ra, kể cả lượt đã hết hạn. Quản trị viên vẫn có thể ngừng tài khoản ngay và thu hồi phiên. Người quản lý có thẩm quyền có thể bổ sung giờ đã xác minh sau đó với nhật ký hiệu chỉnh.
- Sửa giờ yêu cầu đồng thời `schedule_version` (mã phiên bản lịch) và `revision` (phiên bản chấm công). API trả HTTP 409 khi dữ liệu đã đổi và giao diện yêu cầu xem lại chi tiết mới trước khi lưu. Dữ liệu có giờ ra trước giờ vào, hoặc giờ ra thiếu giờ vào, cần đối soát và không được tính là hoàn tất.

### Phase 4B.2 — Đối soát giờ thực tế trùng nhau

- Hai lượt đã ghi đủ giờ vào/ra của cùng nhân viên có xung đột nếu phần giao của hai khoảng thời gian có độ dài dương. Hai khoảng chỉ chạm đầu mút hoặc có độ dài bằng không không tạo xung đột.
- Hệ thống đối chiếu giờ thực tế trên mọi ngày, ca và cửa hàng trước khi giới hạn dữ liệu hiển thị theo ngày, bộ lọc, trang hoặc quyền người xem. Bản ghi cũ chưa liên kết lịch vẫn có thể làm phát sinh xung đột, nhưng không được liệt kê riêng hoặc dùng làm đầu vào lương.
- Mọi lượt trong xung đột có trạng thái `requires_reconciliation` và lý do `overlapping_intervals`. API giữ nguyên giờ vào/ra của lượt người dùng được phép xem, để trống thời lượng dùng để tổng hợp và chỉ trả lý do chung. Danh sách hoàn tất và dashboard loại các lượt này.
- Người có quyền xác minh và hiệu chỉnh thời gian bằng luồng chấm công có audit. Trạng thái và tư cách đầu vào lương được đánh giá lại khi đọc dữ liệu mới. Lượt đã hết xung đột trở lại danh sách hoàn tất nếu đáp ứng các điều kiện còn lại.

### Phase 4C — Nghỉ phép và đổi ca

- Nghỉ phép theo ngày lịch tại Việt Nam, tính cả hai đầu mút. Nhân viên đang hoạt động có thể gửi yêu cầu từ ngày hiện tại và hủy khi còn chờ. Loại nghỉ gồm nghỉ năm, nghỉ ốm, việc riêng, không lương và khác. Số ngày là số ngày lịch. Không có phép tự động, khấu trừ hoặc tính tiền.
- Hai yêu cầu nghỉ đang chờ hoặc đã duyệt của cùng nhân viên không được trùng ngày. Khi duyệt, ảnh hưởng được xác định bằng phần giao có thời lượng dương giữa ca và dải nghỉ theo giờ địa phương. Ví dụ ca đêm 22:00–06:00 bắt đầu hôm trước vẫn bị ảnh hưởng nếu đi vào ngày nghỉ; ca kết thúc đúng 00:00 thì không.
- Quản lý duyệt nghỉ chỉ khi cùng cửa hàng ghi trên yêu cầu, cùng cửa hàng hiện tại của nhân viên và có quyền đối với mọi lịch liên quan. Trường hợp khác cần quản trị viên. Duyệt hủy lịch đủ điều kiện bằng trạng thái `cancelled` với liên kết yêu cầu, chặn phân công mới trùng nghỉ đã duyệt và giữ lịch có dữ liệu chấm công nguyên vẹn. Giờ chấm công thực tế nằm trong kỳ nghỉ cũng làm yêu cầu duyệt bị từ chối để đối soát.
- Đổi ca dành cho hai nhân viên hoạt động cùng cửa hàng. Người gửi chọn một ca của mình và một ca của đồng nghiệp. Người nhận phải đồng ý trước khi quản lý hoặc quản trị viên duyệt. Từ chối của đồng nghiệp được ghi riêng. Người gửi có thể hủy trước quyết định cuối. Ca phải chưa bắt đầu, chưa chấm công, không trùng kỳ nghỉ và không tạo ngày làm việc trùng hoặc khoảng ca chồng nhau.
- Khi đổi ca, giữ ID lịch và nhân viên gắn với ID đó, rồi đổi ô phân công gồm ca và ngày. Lịch sử ghi lại cả hai ô trước/sau cùng người xử lý, giờ UTC và lý do. Mã phiên bản kết hợp trạng thái yêu cầu, phiên bản các lịch và dữ liệu có liên quan. Nếu dữ liệu đổi sau khi đồng ý, tạo yêu cầu mới. Bản ghi cũ chỉ có một lịch được giữ để xem, không đủ điều kiện duyệt.

### Phase 4C.1 — Đối soát nghỉ phép và chấm công

- Kỳ nghỉ đã duyệt tính từ 00:00 ngày bắt đầu đến trước 00:00 ngày sau ngày kết thúc theo giờ Việt Nam. Hệ thống so sánh với giờ chấm công UTC theo mã nhân viên, kể cả khi kỳ nghỉ ở cửa hàng hoặc ngày khác. Hai khoảng chỉ chạm đầu mút không trùng nhau. Yêu cầu đang chờ, bị từ chối hoặc đã hủy không chặn chấm công.
- Chấm công vào trong kỳ nghỉ đã duyệt trả HTTP 422. Chấm công ra hợp lệ vẫn lưu nguyên giờ máy chủ. Nếu khoảng thực tế trùng kỳ nghỉ, lượt chấm công hiển thị cần đối soát, không vào bộ lọc hoặc tổng đã hoàn tất và không cung cấp thời lượng đủ điều kiện tính lương.
- Chỉ điều chỉnh có audit bằng giờ thực tế đã xác minh và không trùng kỳ nghỉ. Nếu cả giờ chấm công và quyết định nghỉ đều đúng, giữ nguyên hai bản ghi và chuyển người có thẩm quyền xử lý nghiệp vụ ngoài luồng hiện tại. Khoảng xung đột vẫn bị loại khỏi dữ liệu tính lương trong lúc chờ xử lý.
- Hai lịch có cùng ngày và cùng ca không tạo yêu cầu đổi ca. Hai ca khác nhau trong cùng ngày có thể đổi nếu đáp ứng các điều kiện còn lại.

## Phase 5 — Tính lương và báo cáo

- Tính và lưu bằng VND với số nguyên hoặc số thập phân chính xác. Tổng hợp giây chấm công đủ điều kiện trước khi tính, sau đó làm tròn đến VND theo `ROUND_HALF_UP`. Lương theo giờ bằng tổng số giây đủ điều kiện nhân đơn giá VND/giờ và chia cho 3.600.
- Lương cố định là mức lương tháng VND đã xác minh, áp dụng cho trọn một tháng lịch. Dùng số tiền được người có thẩm quyền xác minh, kèm lý do, khi kỳ không trọn tháng hoặc nhân viên vào làm, nghỉ việc, đổi loại lương hay đổi mức lương trong tháng. Phần mềm hỗ trợ nhập số đã duyệt và lưu audit. Quy tắc phân bổ theo ngày hoặc theo giờ nằm ngoài phạm vi.
- Trường mức lương đã xác minh bằng `NULL` cần xử lý trước khi xác nhận. Số 0 là mức hợp lệ, có cảnh báo riêng. Từ chối mức âm. Hồ sơ chức vụ chỉ lưu mức hiện tại. Đối với kỳ lương, người có thẩm quyền phải cung cấp mức đã kiểm chứng hoặc số cố định đã duyệt, kèm căn cứ và cửa hàng của kỳ.
- Gắn toàn bộ thời gian của ca qua đêm vào ngày làm việc của lịch theo `Asia/Ho_Chi_Minh`. Giữ nguyên giây thực tế của mô-đun chấm công. Hệ thống chưa ghi nhận giờ nghỉ thực tế nên lương dùng thời lượng vào/ra mà không trừ giờ nghỉ dự kiến.
- Giờ làm hợp lệ của người hưởng lương giờ dùng đơn giá thông thường, kể cả giờ tăng ca. Lương cố định giữ nguyên theo mức đã duyệt. Ngoài phạm vi gồm hệ số tăng ca theo luật, tiền nghỉ phép, tính tự động thưởng, phụ cấp, khoản phạt, thuế, bảo hiểm và các khoản theo luật. Phép đã duyệt không phát sinh giờ lương theo giờ và không tự làm giảm lương cố định. Khoảng giờ thực tế giao với phép đã duyệt vẫn cần đối soát.
- Phụ cấp hoặc khấu trừ thủ công dùng số nguyên VND, yêu cầu lý do và lưu người thao tác cùng giá trị cũ và mới trong audit. Tổng lương bằng lương theo quy tắc đã chọn cộng phụ cấp rồi trừ khấu trừ. Các quy tắc này phục vụ đồ án HRM.
- Trạng thái bảng lương theo F09 là `draft → confirmed → paid`. Bản nháp có thể tính lại. Chặn xác nhận nếu còn dữ liệu chưa đủ điều kiện hoặc nguồn đã thay đổi. Các trạng thái sau xác nhận giữ nguyên số tiền và nguồn đã chụp. Ghi nhận thanh toán là thao tác cập nhật trạng thái có audit.
- Admin quản lý kỳ và bảng lương, xác nhận, ghi nhận thanh toán và xem số liệu tài chính. Theo F17, nhân viên chỉ xem bảng lương của mình sau khi xác nhận. Quản lý chỉ xem báo cáo vận hành của cửa hàng được phân công. Xem [API tính lương và báo cáo](payroll-api.md) để biết quyền và quy trình xác minh.

### Phase 5.1 — Bảo mật và toàn vẹn bảng lương

| Dữ liệu và thao tác | ADMIN | MANAGER | EMPLOYEE |
|---|---|---|---|
| Mức lương chức vụ, loại lương nhân viên và cấu hình liên quan | Xem và cập nhật | Chỉ xem thông tin vận hành của chức vụ và nhân viên trong phạm vi quyền | Chỉ xem thông tin hồ sơ được phép, không có cấu hình lương |
| Tạo, tính lại, xác nhận và ghi nhận thanh toán bảng lương | Có | Không | Không |
| Bảng lương cá nhân | Theo quyền quản trị | Không | Chỉ bảng đã xác nhận hoặc thanh toán của mình |
| Báo cáo | Vận hành và tài chính | Vận hành của cửa hàng được phân công, không có số liệu lương | Không |

- Lưu nháp trước khi kết thúc kỳ. Xác nhận từ 00:00 ngày sau ngày kết thúc theo giờ Việt Nam, sau khi ca liên quan đã đủ dữ liệu. Ca qua đêm thuộc toàn bộ ngày lịch phân công. Ca chưa chấm công hoặc chưa có giờ ra vẫn chặn xác nhận trong cửa sổ xử lý. Khi hết cửa sổ, ca chưa vào hợp lệ có thể tính là vắng; ca có giờ vào mà thiếu giờ ra phải đối soát. Ca hủy đúng quy trình và phép đã duyệt không sinh giờ lương.
- Mức lương theo tháng chỉ được tính tự động khi bản ghi có hiệu lực chứng minh cả kỳ có cùng loại lương, chức vụ, mức lương và thời gian làm việc đủ tháng. Thiếu bằng chứng hoặc có thay đổi trong kỳ thì admin nhập số lương cố định đã duyệt và lý do. Xác minh riêng chức vụ, loại lương và đơn giá giờ của kỳ từ lịch sử. Chức vụ tại thời điểm tính không thay thế dữ liệu kỳ cũ. Thiếu loại lương vẫn phải đối chiếu với đơn giá lịch sử đã biết; đơn giá nhập khác mức đã xác minh không được dùng để xác nhận. Thiếu chứng cứ, có mâu thuẫn hoặc có nhiều mức lương giờ thì giữ bảng lương ở trạng thái nháp để đối soát. Phase 5.2 không phân bổ đơn giá theo từng đoạn và không cung cấp lối ghi đè lương giờ bằng lương cố định nhập tay.
- Trường tiền tệ nhận JSON số nguyên không âm hoặc chuỗi chữ số, với giới hạn 999.999.999.999.999 ₫. Chuẩn hóa số 0 ở đầu. Các giá trị boolean, số thực, chuỗi có dấu, số dạng mũ và đầu vào sai định dạng bị từ chối. Mức lương 0 có cảnh báo; thiếu mức lương cần xác minh.
