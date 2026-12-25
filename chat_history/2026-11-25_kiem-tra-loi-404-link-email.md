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


---

# Cập nhật (01/12/2026): Hoán đổi vị trí Tiêu đề và Loại hồ sơ trong thông báo Telegram hoàn tất duyệt

### Yêu cầu:
- Hoán đổi vị trí dòng `Tiêu đề` và `Loại hồ sơ` trong mẫu thông báo Telegram `PICOSAIGON THÔNG BÁO - HỒ SƠ ĐÃ ĐƯỢC DUYỆT HOÀN TẤT`, giữ nguyên nội dung.

### Giải pháp & Thay đổi:
- **`admin/application/helpers/workflow_helper.php` (dòng 816–822)** & **`application/helpers/workflow_helper.php` (dòng 815–821):**
  - Trong hàm `workflow_notify_all_depts_completed()`, đưa dòng `📄 Loại hồ sơ` lên đầu (trên `Khách hàng`) và chuyển dòng `📌 Tiêu đề` xuống dưới `Mã hồ sơ`.

### Trạng thái / Lưu ý:
- Đã cập nhật đồng bộ cả hai file helper (admin và frontend).


---

# Cập nhật (01/12/2026): Đính kèm tệp đã đóng dấu mộc đỏ "★ ĐÃ DUYỆT ★" trong thông báo Telegram hoàn tất

### Yêu cầu:
- Khắc phục việc link "Xem tệp hồ sơ" trong thông báo Telegram `HỒ SƠ ĐÃ ĐƯỢC DUYỆT HOÀN TẤT` bị trỏ về file gốc chưa có mộc đỏ `BAN QUẢN LÝ PICO PLAZA - ★ ĐÃ DUYỆT ★`.

### Nguyên nhân:
- Trước đây `workflow_dept_review()` gửi Telegram ngay khi vừa đổi `cstatus = COMPLETED`, trước khi trình duyệt load `do_dept_review/detail.php` để đóng mộc đỏ (bằng `PDFLib`/Canvas) và gọi `ajax_save_approved_file()` lưu `cfile_approved`. Vì `cfile_approved` còn rỗng tại thời điểm gửi nên hệ thống fallback về file gốc `cfile_path`.

### Giải pháp & Thay đổi:
- **`admin/application/helpers/workflow_helper.php` & `application/helpers/workflow_helper.php`:**
  - Thêm hàm dùng chung `workflow_notify_completed_telegram($submission_id)` (gửi cho cả nhóm Admin config 24 và tất cả phòng ban tham gia, chống trùng nhóm, đồng bộ thứ tự `Loại hồ sơ` / `Tiêu đề`, ưu tiên `cfile_approved`).
  - Thêm tham số `$defer_completed_telegram = false` cho `workflow_dept_review()` để hỗ trợ trì hoãn gửi Telegram chờ đóng mộc đỏ hoàn tất.
- **`admin/application/controllers/Do_dept_review.php`:**
  - `process_action()`: truyền `$defer_completed_telegram = true` và lưu cờ `$_SESSION['pending_tele_completed_sub_id']` khi hồ sơ vừa chuyển `COMPLETED`.
  - `detail()`: đọc và xóa cờ session, truyền `$pending_tele_completed` sang view.
  - `ajax_save_approved_file()`: sau khi lưu file mộc đỏ vào `cfile_approved`, nếu nhận `send_tele = 1` thì gọi `workflow_notify_completed_telegram()` ngay với link file có mộc.
  - Thêm `ajax_send_completed_telegram()`: endpoint dự phòng nếu file mộc đã có sẵn hoặc đóng dấu client gặp lỗi để không bao giờ sót thông báo Telegram.
- **`admin/application/views/do_dept_review/detail.php`:**
  - Cập nhật script tự động đóng dấu truyền `send_tele = 1` khi upload bản có mộc đỏ lên `ajax_save_approved_file`, kèm hiển thị trạng thái và fallback an toàn trong khối `finally`.

### Trạng thái / Lưu ý:
- Đã hoàn tất cập nhật đồng bộ cả Admin và Frontend helper, controller và view chi tiết thẩm định.


---

# Cập nhật (01/12/2026): Điều chỉnh thông báo overlay khi khách hàng nộp hồ sơ

### Yêu cầu:
- Đổi nội dung thông báo khi tải tệp xong ngoài frontend từ `Tệp đã truyền tải xong. Máy chủ đang ghi lưu CSDL & gửi thông báo Telegram...` thành `Tệp đã truyền tải xong. Hệ thống đang xử lý dữ liệu, vui lòng đợi trong giây lát...`.

### Giải pháp & Thay đổi:
- **`application/views/doc_portal/submit.php` (dòng 421):** Cập nhật text gán cho `overlayDesc.innerText` khi tiến trình upload đạt 100%.

### Trạng thái / Lưu ý:
- Đã hoàn tất cập nhật.


---

# Cập nhật (01/12/2026): Hoán đổi vị trí Tiêu đề và Loại hồ sơ cho toàn bộ thông báo Telegram khác

### Yêu cầu:
- Đồng bộ hoán đổi vị trí `Tiêu đề` và `Loại hồ sơ` cho tất cả các mẫu thông báo Telegram còn lại (`HỒ SƠ MỚI CẦN THẨM ĐỊNH`, `HỒ SƠ ĐỦ ĐIỀU KIỆN CHỜ DUYỆT`).

### Giải pháp & Thay đổi:
- **`admin/application/helpers/workflow_helper.php` & `application/helpers/workflow_helper.php`:**
  - Cập nhật `workflow_notify_new_submission()` (cả bản gửi phòng ban và bản gửi Admin) và `workflow_notify_admin_waiting()` đưa `📄 Loại hồ sơ` lên đầu và `📌 Tiêu đề` xuống dưới `🏷️ Mã hồ sơ`.

### Trạng thái / Lưu ý:
- Toàn bộ các mẫu thông báo Telegram của luồng thẩm định hồ sơ đã đồng bộ 100%.


---

# Cập nhật (01/12/2026): Thêm trường ghi chú cho người duyệt và hiển thị trong thông báo

### Yêu cầu:
- Thêm ô nhập ghi chú nhỏ trên trang `/admin/index.php/do_dept_review/detail/` để người duyệt ghi chú khi phê duyệt.
- Nếu có ghi chú, hiển thị thêm dòng `$tên_người_duyệt ghi chú: $note` trong thông báo.

### Giải pháp & Thay đổi:
- **`admin/application/views/do_dept_review/detail.php`:**
  - Thêm `<textarea name="reason_note" rows="2">` (không bắt buộc) ngay trên nút `PHÊ DUYỆT THÔNG QUA (APPROVE)` (tận dụng cột `creason_note` sẵn có của bảng `tdoc_approval_step`, không cần sửa DB).
  - Hiển thị ghi chú người duyệt ngay dưới tên người duyệt trong khung "Tiến Độ Các Phòng Ban".
- **`admin/application/helpers/workflow_helper.php` & `application/helpers/workflow_helper.php`:**
  - Thêm hàm `get_doc_approval_notes($submission_id)` lấy danh sách ghi chú của các bước `APPROVED`.
  - Hiển thị `📝 {$reviewer} ghi chú: {$note}` trong thông báo Telegram hoàn tất (`workflow_notify_completed_telegram`, `workflow_notify_all_depts_completed`) và `• {$reviewer} ghi chú: {$note}` trong email kết quả (`workflow_notify_customer_status`).
  - Ghi nhận kèm nội dung ghi chú vào log `DEPT_APPROVE`.

### Trạng thái / Lưu ý:
- Không phát sinh thay đổi cấu trúc CSDL. Nếu người duyệt để trống ô ghi chú thì thông báo giữ nguyên như cũ.


---

# Cập nhật (08/12/2026): Tạm tắt (rem) toàn bộ gửi Telegram để test

### Yêu cầu:
- Tạm thời rem hết các chỗ gửi Telegram trên toàn hệ thống để người dùng tự test không bắn tin vào nhóm thật.

### Giải pháp & Thay đổi:
- **`application/helpers/ap_module_helper.php`** (`send_telegram_core`, `send_telegram_multi`): Comment toàn bộ phần gửi cURL và trả về `TRUE` ngay lập tức.
- **`admin/application/helpers/ap_object_helper.php`** (`send_telegram_core`, `send_telegram_multi`): Comment toàn bộ phần gửi cURL và trả về `TRUE` ngay lập tức.

### Trạng thái / Lưu ý:
- Đang ở chế độ **TẠM TẮT TELEGRAM** (có đánh dấu `// [TẠM TẮT GỬI TELEGRAM ĐỂ TEST]`). Nhớ mở lại sau khi test xong / trước khi đưa lên bản chính thức.


---

# Cập nhật (08/12/2026): Hỗ trợ upload Word (DOC, DOCX) và tối đa 3 tệp khi khách hàng nộp hồ sơ

### Yêu cầu:
- Kiểm tra và bổ sung cho phép khách hàng upload tệp Word (`.doc`, `.docx`), thêm nhãn Word/DOC trên giao diện, và nâng giới hạn upload lên tối đa 3 tệp/hồ sơ.

### Giải pháp & Thay đổi:
- **CSDL (SQL):** Thêm cột `cfile_attachments` (`TEXT NULL`) vào bảng `picoplaza_tdoc_submission` (file SQL: `chat_history/sql/2026-12-08_add-cfile-attachments-doc-submission.sql`). Tệp 1 giữ nguyên ở `cfile_path`, tệp 2–3 lưu JSON ở `cfile_attachments`.
- **`application/views/doc_portal/submit.php` & `index.php`:**
  - Cập nhật nhãn `PDF, DOC, DOCX, JPG, PNG` và `Tối đa 3 tệp (Mỗi tệp tối đa 15MB)`.
  - Nâng cấp input `file_document[]` (`multiple`), quản lý mảng tệp đã chọn (hỗ trợ chọn nhiều lần hoặc kéo thả, đếm số lượng `X/3`, icon theo định dạng, nút xóa từng tệp).
- **`application/controllers/Doc_portal.php`:**
  - `process_submit()`: chấp nhận `.pdf, .doc, .docx, .jpg, .jpeg, .png`, kiểm tra tối đa 3 tệp và 15MB/tệp, lưu tệp 1 vào `cfile_path` và tệp 2–3 vào `cfile_attachments`.
- **`application/helpers/workflow_helper.php` & `admin/application/helpers/workflow_helper.php`:**
  - Lưu `cfile_attachments` trong `workflow_submit_document()`, thêm `get_doc_submission_files()` và `build_telegram_files_line()` để hiển thị đủ link 1–3 tệp trong thông báo Telegram.
- **`application/views/doc_portal/track.php`, `admin/application/views/do_dept_review/detail.php`, `admin/application/views/do_doc_submission/detail.php`:**
  - Hiển thị đầy đủ danh sách 1–3 tệp (có tab chuyển tệp trực tiếp trong CMS Admin).
  - Xử lý hiển thị thẻ tải tệp Word gọn đẹp thay vì vỡ ảnh `<img>`, bỏ qua đóng dấu canvas/PDF với file Word nhưng vẫn đảm bảo kích hoạt thông báo Telegram.

### Trạng thái / Lưu ý:
- Cần chạy câu SQL `ALTER TABLE picoplaza_tdoc_submission ADD COLUMN cfile_attachments ...` trên cả DB local và host demo trước khi test upload 2–3 tệp.


---

# Cập nhật (14/12/2026): Duyệt hồ sơ trực tiếp trên Telegram bằng Webhook

### Yêu cầu:
- Thêm checkbox **Cho phép duyệt hồ sơ trực tiếp trên Telegram** cho nhân sự có vai trò `Phê duyệt hồ sơ (Thẩm định phòng ban)`.
- Khi gửi thông báo `HỒ SƠ MỚI CẦN THẨM ĐỊNH` kèm nút `✅ Chấp nhận` / `❌ Từ chối`.
- Webhook kiểm tra `ID Telegram` (`ctelegram_chat_id`) + quyền duyệt: bấm **Chấp nhận** thì kích hoạt `workflow_dept_review()` như CMS Admin và xóa nút không cho duyệt lại; bấm **Từ chối** thì bỏ qua.

### Giải pháp & Thay đổi:
- **CSDL (SQL):** Thêm cột `nis_tele_approve TINYINT(1) NOT NULL DEFAULT 0` vào `picoplaza_tuser` (`chat_history/sql/2026-12-14_add-nis-tele-approve-tuser.sql`).
- **CMS Nhân sự (`admin/application/controllers/Do_staff.php`, `admin/application/views/staff_view/staff.php`):** Thêm và lưu checkbox `nis_tele_approve` hiển thị khi chọn vai trò `doc_reviewer`.
- **Gửi nút duyệt (`ap_module_helper.php`, `ap_object_helper.php`, `workflow_helper.php`):** Hỗ trợ `$reply_markup` trong `send_telegram_core()` và gắn 2 nút `doc_approve:{submission_id}:{dept_id}` / `doc_reject:{submission_id}:{dept_id}` cho tin nhắn gửi phòng ban duyệt.
- **Webhook (`application/controllers/Telegram_webhook.php`):** Xác thực `ctelegram_chat_id`, kiểm tra `nis_tele_approve = 1` & đúng phòng ban, kiểm tra trạng thái `PENDING`/`IN_REVIEW`, gọi `workflow_dept_review()` và xóa nút bấm sau khi duyệt.

### Trạng thái / Lưu ý:
- Cần chạy file SQL `2026-12-14_add-nis-tele-approve-tuser.sql`, đăng ký Webhook URL `https://domain/telegram_webhook` với Telegram Bot, và bật lại `send_telegram_core()` khi test thực tế.
- Đã bổ sung thêm luồng **Từ chối trực tiếp trên Telegram** qua `ForceReply` trong `Telegram_webhook.php` (hỏi lý do từ chối -> gọi `workflow_dept_review(..., 'REJECTED', $reason)` -> xóa prompt & nút bấm -> cập nhật tin nhắn gốc kèm lý do từ chối).


---

# Cập nhật (14/12/2026): Đã bật lại gửi Telegram trên toàn hệ thống

- Đã gỡ bỏ đoạn tạm tắt (`// [TẠM TẮT GỬI TELEGRAM ĐỂ TEST]`) trong `send_telegram_core()` và `send_telegram_multi()` tại `application/helpers/ap_module_helper.php` và `admin/application/helpers/ap_object_helper.php`.


---

# Cập nhật (14/12/2026): Tách 1 tệp hồ sơ chính (đóng mộc) và tối đa 5 tệp đính kèm

- **`application/views/doc_portal/submit.php` & `index.php`:** Tách thành 2 ô upload:
  1. `Tệp Hồ Sơ Scan / Ảnh (PDF, DOC, DOCX, JPG, PNG) *` (bắt buộc 1 tệp — lưu vào `cfile_path` để đóng dấu mộc đỏ).
  2. `Hồ Sơ Đính Kèm` (không bắt buộc — tối đa 5 tệp, lưu JSON vào `cfile_attachments`).
- **`application/controllers/Doc_portal.php`:** Cập nhật `process_submit()` xử lý riêng `file_document` (1 tệp chính) và `file_attachments[]` (0–5 tệp đính kèm).


---

# Cập nhật (16/12/2026): Chuyển cấu hình Bot Token về tên miền chính https://picoplaza.vn/

- Đã đổi lại `$bot_token` về token chính thức `8829107476:AAEJlU-4xdYDBffuMmNM5LDTyXN6L9VUD5A` tại:
  - `application/helpers/ap_module_helper.php`
  - `admin/application/helpers/ap_object_helper.php`
  - `application/controllers/Telegram_webhook.php`
- Khi deploy lên `https://picoplaza.vn/`, chạy lại `setWebhook` trỏ về `https://picoplaza.vn/telegram_webhook` và chạy 2 file SQL mới (`2026-12-08_add-cfile-attachments-doc-submission.sql`, `2026-12-14_add-nis-tele-approve-tuser.sql`) trên DB production.


---

# Cập nhật (17/12/2026): Đảm bảo tệp hồ sơ trong Telegram hoàn tất luôn có mộc "★ ĐÃ DUYỆT ★" khi duyệt qua Telegram

### Nguyên nhân:
- Khi duyệt trực tiếp qua Telegram Webhook (`Telegram_webhook.php`), không có trình duyệt mở trang `do_dept_review/detail` để chạy JS đóng mộc, nên `cfile_approved` còn trống và Telegram trỏ về file gốc `cfile_path`.

### Giải pháp & Thay đổi:
- **`application/helpers/workflow_helper.php` & `admin/application/helpers/workflow_helper.php`:**
  - Thêm `workflow_stamp_image_server()` dùng PHP GD đóng dấu mộc đỏ trực tiếp lên tệp ảnh (JPG/PNG) ngay trên server khi duyệt qua Telegram.
  - Với tệp PDF chưa có `cfile_approved`, `build_telegram_files_line()` trỏ link sang `doc_portal/view_approved/{ccode}`.
- **`application/controllers/Doc_portal.php` & `application/views/doc_portal/view_approved.php`:**
  - Tạo trang `view_approved` tự động đóng dấu mộc đỏ PDF bằng `PDFLib`, hiển thị trực tiếp và lưu ngầm `cfile_approved` lên server.


---

# Cập nhật (18/12/2026): Triển khai Module Xin Nghỉ Phép / Đi Trễ qua Bot Telegram & CMS Admin

### Giải pháp & Thay đổi:
- **CSDL (`chat_history/sql/2026-12-18_create-tleave-request.sql`):** Tạo bảng `picoplaza_tleave_request` và thêm cấu hình `nid = 27` (`Telegram Group ID Xin Nghỉ Phép`) vào `picoplaza_tconfig`.
- **Telegram Webhook (`application/controllers/Telegram_webhook.php`):**
  - Nhận cú pháp `xin_nghi: ma_nv MK, nội dung, ngày nghỉ` (tự xóa tin nhắn chứa MK trong group, hỗ trợ fallback nhận diện theo `ctelegram_chat_id`).
  - Gửi thẻ đơn vào Group Xin Nghỉ Phép (config 27) kèm nút `✅ Duyệt` / `❌ Từ chối`.
  - Chỉ tài khoản `admin` (`ctelegram_chat_id` khớp) mới bấm duyệt/từ chối được, nhập ghi chú/lý do qua `ForceReply`, cập nhật thẻ đơn và gửi thông báo kết quả tới người xin nghỉ.
- **CMS Admin (`admin/application/controllers/Do_leave_listview.php`, `admin/application/views/leave_view/list.php`, `mod_header.php`):**
  - Thêm mục **Quản Lý Xin Nghỉ Phép**, cho phép cấu hình Group ID, lọc/xem danh sách và duyệt/từ chối trực tiếp trên web.
- Bổ sung form nộp & theo dõi đơn xin nghỉ phép trên CMS Admin cho nhân viên không phải admin (`admin/application/controllers/Do_leave.php`, `admin/application/views/leave_view/submit.php`), tự động bắn thẻ đơn kèm nút duyệt sang Group Telegram khi nộp.


---

# Cập nhật (18/12/2026): Triển khai Module Đánh giá & Báo cáo KPI cuối tháng (Giai đoạn 2)

### Giải pháp & Thay đổi:
- **CSDL (`chat_history/sql/2026-12-18_create-tkpi-report.sql`):** Tạo bảng `picoplaza_tkpi_report` và thêm cấu hình `ccode = 'kpi_cron_key'` vào `picoplaza_tconfig`.
- **Frontend (`application/controllers/Kpi_portal.php`, `application/views/kpi_portal/submit.php`):**
  - `cron_remind()`: Đường dẫn Cronjob gửi tin nhắn Telegram tới toàn bộ nhân viên có `ctelegram_chat_id` kèm link cá nhân hóa mở form báo cáo KPI.
  - `submit()`: Form nộp báo cáo KPI (nội dung đánh giá + file đính kèm), lưu DB và bắn thông báo kèm link tải file về Telegram của các tài khoản `admin`.
- **CMS Admin (`admin/application/controllers/Do_kpi_listview.php`, `admin/application/views/kpi_view/list.php`, `mod_header.php`):**
  - Thêm mục **Báo Cáo KPI Cuối Tháng**, lọc theo tháng/từ khóa, tải file báo cáo và nút chạy gửi nhắc KPI trực tiếp.
- Đã chuyển toàn bộ luồng nộp KPI & Cron nhắc KPI vào CMS Admin (`admin/application/controllers/Do_kpi.php`, `admin/application/views/kpi_view/submit.php`), cập nhật đường dẫn cron `/admin/index.php/do_kpi/cron_remind?key=...` và thêm menu `Nộp Báo Cáo KPI` cho nhân viên.


---

# Cập nhật (21/12/2026): Đóng toàn bộ luồng phòng ban ngay khi có 1 phòng ban từ chối

- **`admin/application/helpers/workflow_helper.php` & `application/helpers/workflow_helper.php`:** Trong `workflow_dept_review()` khi `$action === 'REJECTED'`, tự động cập nhật tất cả các bước còn đang `PENDING` của các phòng ban khác thành `REJECTED` (dừng thẩm định ngay, không đợi các phòng ban khác).
- **`admin/application/views/do_dept_review/list.php` & `detail.php`:** Ưu tiên hiển thị trạng thái `TỪ CHỐI` và thông báo lý do ngay khi `tdoc_submission.cstatus === 'REJECTED'`.


---

# Cập nhật (21/12/2026): Đồng bộ bộ lọc Trạng thái thẩm định và cột Trạng Thái

- **`admin/application/views/do_dept_review/list.php`:** Bổ sung tùy chọn `Theo dõi` (`VIEW`) vào dropdown `Trạng thái thẩm định`.
- **`admin/application/helpers/workflow_helper.php`:** Cập nhật `get_dept_review_count()` và `get_dept_review_list()` để khi lọc `Chờ thẩm định` (`PENDING`) không bị lẫn các phòng ban chỉ xem (`THEO DÕI`) hoặc hồ sơ đã `TỪ CHỐI`.


---

# Cập nhật (22/12/2026): Bỏ trạng thái "THEO DÕI", chuẩn hóa 3 trạng thái Chờ duyệt / Đã duyệt / Từ chối

- **`admin/application/views/do_dept_review/list.php` & `admin/application/helpers/workflow_helper.php`:** Bỏ nhãn `THEO DÕI` ở cột Trạng Thái và tùy chọn `Theo dõi` trong bộ lọc; mọi dòng (kể cả phòng Chỉ xem) hiển thị đồng nhất theo 3 trạng thái chuẩn: `CHỜ DUYỆT`, `ĐÃ DUYỆT`, `TỪ CHỐI`.



---

# Cập nhật (23/12/2026): Thêm bộ lọc Loại hồ sơ vào trang Thẩm định & Chỉ xem phòng ban

- **Yêu cầu:** Thêm cột lọc **Loại hồ sơ** vào trang `do_dept_review_listview`.
- **Giải pháp & Thay đổi:**
  - `admin/application/helpers/workflow_helper.php`: Tách `_build_dept_review_where()` dùng chung cho `get_dept_review_count()` và `get_dept_review_list()`, bổ sung tham số `$filter_doc_type` lọc theo `s.nid_doc_type`.
  - `admin/application/controllers/Do_dept_review_listview.php` & `Do_dept_view_listview.php`: Thêm `$m_doc_type_id` (lưu cookie, nhận `GET doc_type_id` và `POST cbof_doc_type_id`), truyền `$doc_types = get_all_active_doc_types()` và `$selected_doc_type` ra view.
  - `admin/application/views/do_dept_review/list.php`: Thêm dropdown `cbof_doc_type_id` (`Loại hồ sơ`) vào thanh bộ lọc và cân chỉnh lại grid 12 cột.
- **Trạng thái / Lưu ý:** Đã cập nhật xong code; chưa kiểm thử trực tiếp trên trình duyệt.