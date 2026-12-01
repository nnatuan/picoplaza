# Nhật ký: Sửa lỗi 404 đường link tải văn bản trong email

### Yêu cầu:
- Khắc phục lỗi 404 khi người dùng nhấn vào nút "TẢI VĂN BẢN XÁC NHẬN" trong email kết quả phê duyệt hồ sơ (`admin/doc_portal/track/...`).

### Giải pháp & Thay đổi:
- **File đã sửa:**
  - `admin/application/helpers/workflow_helper.php` (dòng 910)
  - `application/helpers/workflow_helper.php` (dòng 909)
- **Nội dung sửa:** Chuẩn hóa `$track_url` bằng `$frontend_base` (loại bỏ hậu tố `/admin` nếu đang chạy trong trang Admin CMS) để đường link trỏ chính xác về frontend: `https://picoplaza.vn/doc_portal/track/{ccode}`.

### Trạng thái / Lưu ý:
- Đã hoàn tất cập nhật mã nguồn ở cả hai file helper. Các email gửi đi khi phê duyệt hồ sơ từ nay sẽ có đường dẫn tải văn bản chính xác, không còn dính `/admin/` gây lỗi 404.


---

# Cập nhật: Cho phép upload biểu mẫu PDF / Word & Đổi nút "Tải File Mẫu"

### Yêu cầu:
- Cho phép upload biểu mẫu hồ sơ định dạng PDF hoặc Word (.doc, .docx) trong CMS Cấu hình Loại Hồ Sơ & Biểu Mẫu.
- Đổi nút "Tải PDF" ngoài frontend (`/doc_portal`) thành "Tải File Mẫu" và hiển thị icon tương ứng với loại file.

### Giải pháp & Thay đổi:
- **`admin/application/views/doc_type_view/edit.php`:**
  - Sửa nhãn thành "Tệp Biểu Mẫu Chuẩn (PDF / Word)".
  - Hiển thị icon động (Word `fa-file-word-o` màu xanh dương, PDF `fa-file-pdf-o` màu đỏ) cho tệp hiện tại.
- **`admin/application/views/doc_type_view/list.php`:**
  - Đổi tiêu đề cột thành "Tệp Biểu Mẫu" và nút hành động thành "Tải File Mẫu" kèm icon nhận diện theo định dạng file.
- **`admin/application/controllers/Do_doc_type.php`:**
  - Chuẩn hóa thông báo lỗi upload chỉ chấp nhận PDF hoặc Word (DOC, DOCX).
- **`application/views/doc_portal/index.php`:**
  - Đổi nút "Tải PDF" thành "Tải File Mẫu", tự động đổi icon FontAwesome (`fa-solid fa-file-word`, `fa-solid fa-file-pdf`).
  - Cập nhật mô tả bước 1 quy trình thành tải file biểu mẫu chuẩn (Word/PDF).
- **`application/views/doc_portal/submit.php`:**
  - Bổ sung link "Tải File Mẫu" ngay dưới loại hồ sơ đã chọn để khách hàng tiện tải về điền trước khi nộp.

### Trạng thái / Lưu ý:
- Đã hoàn tất cập nhật đồng bộ cả Admin CMS và Frontend.


---

# Cập nhật: Đổi icon nút Tải File Mẫu thành fa-solid fa-file

### Yêu cầu:
- Đổi icon của nút "Tải File Mẫu" thành `fa-solid fa-file`.

### Giải pháp & Thay đổi:
- **`application/views/doc_portal/index.php` (dòng 514):** Cập nhật thẻ icon nút tải mẫu thành `<i class="fa-solid fa-file"></i> Tải File Mẫu`.
- **`application/views/doc_portal/submit.php` (dòng 173):** Đồng bộ icon link tải mẫu thành `<i class="fa-solid fa-file"></i> Tải File Mẫu`.

### Trạng thái / Lưu ý:
- Đã hoàn tất thay đổi icon đồng nhất trên toàn bộ frontend portal.
