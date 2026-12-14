<?php 
	$this->load->view('header');
	$this->load->view('header_end');
	$this->load->view('modules/mod_header'); 
?>

<div class="right_col" role="main">
    <div class="">
        <div class="page-title">
            <div class="title_left">
                <h3><small></small></h3>
            </div>
            <div class="title_right text-right" style="margin-bottom: 10px;">
                <a href="<?php echo base_url('index.php/do_doc_submission_listview'); ?>" class="btn btn-secondary btn-sm" style="float: right;"><i class="fa fa-arrow-left"></i> Trở về danh sách</a>
            </div>
        </div>
        <div class="clearfix"></div>

        <?php if(isset($_SESSION['flash_msg'])): ?>
            <div class="alert alert-success">
                <i class="fa fa-check-circle"></i> <?php echo $_SESSION['flash_msg']; unset($_SESSION['flash_msg']); ?>
            </div>
        <?php endif; ?>
        <?php if(isset($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger">
                <i class="fa fa-exclamation-triangle"></i> <?php echo $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Cột trái: Trình xem tài liệu & Thông tin -->
            <div class="col-md-7 col-sm-12">
                <div class="x_panel">
                    <div class="x_title">
                        <h2>QUẢN TRỊ HỒ SƠ: #<?php echo htmlspecialchars($submission['ccode']); ?> — TỆP ĐÍNH KÈM</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <?php 
                            $has_approved = (!empty($submission['cfile_approved']) && file_exists(FCPATH . '../' . $submission['cfile_approved']));
                            $file_to_load = $has_approved ? $submission['cfile_approved'] : $submission['cfile_path'];
                            $file_ext = strtolower(pathinfo($file_to_load, PATHINFO_EXTENSION));
                            $file_url = base_url('../' . $file_to_load);
                            $all_sub_files = function_exists('get_doc_submission_files') ? get_doc_submission_files($submission, $has_approved) : array($file_to_load);
                        ?>
                        <div style="margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <span class="badge badge-secondary" id="subFileFormat">Định dạng: <?php echo strtoupper($file_ext); ?></span>
                                <?php if (count($all_sub_files) > 1): ?>
                                    <span class="badge badge-info" style="background:#0284c7; margin-left:4px;"><?php echo count($all_sub_files); ?> tệp đính kèm</span>
                                <?php endif; ?>
                                <?php if ($has_approved): ?>
                                    <span class="badge badge-success" style="background:#16a34a; font-size:11.5px; padding:3px 7px; margin-left:6px;"><i class="fa fa-certificate"></i> ĐÃ ĐÓNG DẤU MỘC ĐỎ</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo $file_url; ?>" id="subDownloadBtn" target="_blank" class="btn btn-sm btn-outline-primary" download><i class="fa fa-download"></i> Tải về</a>
                        </div>

                        <?php if (count($all_sub_files) > 1): ?>
                            <div style="margin-bottom: 10px; display: flex; flex-wrap: wrap; gap: 6px;">
                                <?php foreach ($all_sub_files as $f_idx => $f_rel): 
                                    $f_ext = strtolower(pathinfo($f_rel, PATHINFO_EXTENSION));
                                    $f_url = base_url('../' . $f_rel);
                                    $f_icon = ($f_ext === 'pdf') ? 'fa-file-pdf-o' : (in_array($f_ext, array('doc', 'docx')) ? 'fa-file-word-o' : 'fa-file-image-o');
                                ?>
                                    <button type="button"
                                            class="btn btn-xs <?php echo $f_idx === 0 ? 'btn-primary' : 'btn-default'; ?> sub-file-tab-btn"
                                            data-url="<?php echo htmlspecialchars($f_url); ?>"
                                            data-ext="<?php echo htmlspecialchars($f_ext); ?>"
                                            data-name="<?php echo htmlspecialchars(basename($f_rel)); ?>"
                                            onclick="switchSubDocTab(this)"
                                            style="font-weight:600; padding:5px 10px;">
                                        <i class="fa <?php echo $f_icon; ?>"></i> Tệp <?php echo ($f_idx + 1); ?> (<?php echo strtoupper($f_ext); ?>)
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div id="subDocViewerWrap" style="background: #1e293b; border-radius: 8px; padding: 10px; min-height: 500px; display: flex; align-items: center; justify-content: center;">
                            <?php if ($file_ext === 'pdf'): ?>
                                <iframe src="<?php echo $file_url; ?>" style="width: 100%; height: 550px; border: none; border-radius: 6px;"></iframe>
                            <?php elseif (in_array($file_ext, array('doc', 'docx'))): ?>
                                <div style="text-align:center; color:#e2e8f0; padding:40px 20px;">
                                    <div style="font-size:64px; color:#60a5fa; margin-bottom:14px;"><i class="fa fa-file-word-o"></i></div>
                                    <h4 style="color:#ffffff; font-weight:700; margin-bottom:8px;">Tệp Văn Bản Word (.<?php echo strtoupper($file_ext); ?>)</h4>
                                    <p style="color:#94a3b8; font-size:13.5px; margin-bottom:18px;"><?php echo htmlspecialchars(basename($file_to_load)); ?><br>Trình duyệt không hỗ trợ xem trực tiếp tệp Word. Vui lòng tải về máy để xem chi tiết.</p>
                                    <a href="<?php echo $file_url; ?>" target="_blank" download class="btn btn-primary" style="font-weight:700; padding:9px 22px;"><i class="fa fa-download"></i> Tải Tệp Word Về Xem</a>
                                </div>
                            <?php else: ?>
                                <img src="<?php echo $file_url; ?>" alt="Hồ sơ" style="max-width: 100%; max-height: 550px; object-fit: contain; border-radius: 6px;">
                            <?php endif; ?>
                        </div>

                        <?php if (count($all_sub_files) > 1): ?>
                        <script type="text/javascript">
                        function switchSubDocTab(btn) {
                            var url = btn.getAttribute('data-url');
                            var ext = (btn.getAttribute('data-ext') || '').toLowerCase();
                            var fname = btn.getAttribute('data-name') || '';

                            var allBtns = document.querySelectorAll('.sub-file-tab-btn');
                            for (var i = 0; i < allBtns.length; i++) {
                                allBtns[i].classList.remove('btn-primary');
                                allBtns[i].classList.add('btn-default');
                            }
                            btn.classList.remove('btn-default');
                            btn.classList.add('btn-primary');

                            var fmt = document.getElementById('subFileFormat');
                            if (fmt) fmt.innerText = 'Định dạng: ' + ext.toUpperCase();
                            var dl = document.getElementById('subDownloadBtn');
                            if (dl) { dl.href = url; dl.setAttribute('download', fname); }

                            var wrap = document.getElementById('subDocViewerWrap');
                            if (!wrap) return;
                            if (ext === 'pdf') {
                                wrap.innerHTML = '<iframe src="' + url + '" style="width: 100%; height: 550px; border: none; border-radius: 6px;"></iframe>';
                            } else if (ext === 'doc' || ext === 'docx') {
                                wrap.innerHTML = '<div style="text-align:center; color:#e2e8f0; padding:40px 20px;">'
                                    + '<div style="font-size:64px; color:#60a5fa; margin-bottom:14px;"><i class="fa fa-file-word-o"></i></div>'
                                    + '<h4 style="color:#ffffff; font-weight:700; margin-bottom:8px;">Tệp Văn Bản Word (.' + ext.toUpperCase() + ')</h4>'
                                    + '<p style="color:#94a3b8; font-size:13.5px; margin-bottom:18px;">' + fname + '<br>Trình duyệt không hỗ trợ xem trực tiếp tệp Word. Vui lòng tải về máy để xem chi tiết.</p>'
                                    + '<a href="' + url + '" target="_blank" download class="btn btn-primary" style="font-weight:700; padding:9px 22px;"><i class="fa fa-download"></i> Tải Tệp Word Về Xem</a>'
                                    + '</div>';
                            } else {
                                wrap.innerHTML = '<img src="' + url + '" alt="Hồ sơ" style="max-width: 100%; max-height: 550px; object-fit: contain; border-radius: 6px;">';
                            }
                        }
                        </script>
                        <?php endif; ?>

                        <?php if(!empty($submission['cfile_approved'])): ?>
                            <div style="margin-top: 15px; padding: 12px; background: #ecfdf5; border: 1px solid #10b981; border-radius: 8px;">
                                <strong style="color:#065f46;"><i class="fa fa-file-pdf-o"></i> Tệp văn bản chính thức đã xác nhận:</strong>
                                <a href="<?php echo base_url('../' . $submission['cfile_approved']); ?>" target="_blank" class="btn btn-sm btn-success" style="margin-left: 10px; margin-bottom:0;"><i class="fa fa-download"></i> Xem / Tải về</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Audit Log -->
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Nhật Ký Kiểm Toán (Audit Trail)</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Thời gian</th>
                                    <th>Vai trò</th>
                                    <th>Hành động</th>
                                    <th>Nội dung chi tiết</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($logs as $log): ?>
                                    <tr>
                                        <td><small><?php echo date('d/m/Y H:i', strtotime($log['ddate_log'])); ?></small></td>
                                        <td><span class="badge badge-secondary"><?php echo $log['cuser_role']; ?></span></td>
                                        <td><strong><?php echo $log['caction']; ?></strong></td>
                                        <td><?php echo htmlspecialchars($log['cnote']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Cột phải: Trạng thái các phòng & Các hành động Admin -->
            <div class="col-md-5 col-sm-12">
                <!-- Box Trạng thái & Các bước phòng ban -->
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Tiến Độ Thẩm Định Các Phòng Ban</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th>Phòng ban</th>
                                    <th>Trạng thái</th>
                                    <th>Ghi chú / Lý do</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($steps as $st): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($st['dept_name']); ?></strong>
                                            <?php if(isset($st['cpermission']) && $st['cpermission'] === 'VIEW'): ?>
                                                <span class="badge badge-secondary" style="font-size:10px; background:#64748b; margin-left:4px;">Chỉ xem</span>
                                            <?php else: ?>
                                                <span class="badge badge-primary" style="font-size:10px; background:#0284c7; margin-left:4px;">Duyệt</span>
                                            <?php endif; ?>

                                            <?php 
                                                $reviewer = !empty($st['staff_name']) ? $st['staff_name'] : (!empty($st['staff_username']) ? $st['staff_username'] : (!empty($st['nid_staff_user']) ? 'NV #' . $st['nid_staff_user'] : ''));
                                                $action_time = !empty($st['dtime_action']) ? date('d/m/Y H:i', strtotime($st['dtime_action'])) : '';
                                            ?>
                                            <?php if($st['cstep_status'] == 'APPROVED' && !empty($reviewer)): ?>
                                                <div style="font-size: 11.5px; color: #475569; margin-top: 3px;">
                                                    <i class="fa fa-user" style="color: #16a34a;"></i> Người duyệt: <strong style="color: #0f172a;"><?php echo htmlspecialchars($reviewer); ?></strong>
                                                    <?php if(!empty($action_time)): ?>
                                                        <span style="color: #94a3b8; font-size: 11px; margin-left: 3px;">• <?php echo $action_time; ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif($st['cstep_status'] == 'REJECTED' && !empty($reviewer)): ?>
                                                <div style="font-size: 11.5px; color: #dc2626; margin-top: 3px;">
                                                    <i class="fa fa-user" style="color: #dc2626;"></i> Từ chối bởi: <strong style="color: #991b1b;"><?php echo htmlspecialchars($reviewer); ?></strong>
                                                    <?php if(!empty($action_time)): ?>
                                                        <span style="color: #94a3b8; font-size: 11px; margin-left: 3px;">• <?php echo $action_time; ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if(isset($st['cpermission']) && $st['cpermission'] === 'VIEW'): ?>
                                                <span class="badge badge-secondary" style="background:#64748b;"><i class="fa fa-eye"></i> THEO DÕI</span>
                                            <?php elseif($st['cstep_status'] == 'APPROVED'): ?>
                                                <span class="badge badge-success"><i class="fa fa-check"></i> ĐÃ DUYỆT</span>
                                            <?php elseif($st['cstep_status'] == 'REJECTED'): ?>
                                                <span class="badge badge-danger"><i class="fa fa-times"></i> TỪ CHỐI</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning"><i class="fa fa-clock-o"></i> CHỜ DUYỆT</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small><?php echo htmlspecialchars($st['creason_note']); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>



                <!-- Box Cơ chế Quản trị & Can thiệp đặc biệt (Admin Override) -->
                <div class="x_panel" style="border: 1.5px dashed #dc2626; background: #fffaf0; border-radius: 4px;">
                    <div class="x_title">
                        <h2 style="color: #dc2626; font-weight:700; font-size: 15px;"><i class="fa fa-bolt"></i> Quyền Can Thiệp Đặc Biệt (Admin Override)</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <div class="alert alert-danger" style="font-size:12px; padding:6px 10px; margin-bottom:12px; line-height: 1.4;">
                            <i class="fa fa-shield"></i> <strong>Ràng buộc an toàn:</strong> Cho phép can thiệp khẩn cấp bỏ qua bước xét duyệt hoặc hủy xử lý ngay lập tức. Bắt buộc nhập <strong>Admin Note</strong> lý do can thiệp.
                        </div>

                        <form action="<?php echo base_url('index.php/do_doc_submission/admin_override'); ?>" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="nid_submission" value="<?php echo $submission['nid']; ?>">

                            <div class="form-group" style="margin-bottom: 10px;">
                                <label style="font-weight:600; font-size:13px; color:#991b1b;">Admin Note - Lý do can thiệp <span class="text-danger">* (Bắt buộc)</span>:</label>
                                <textarea name="admin_note" class="form-control input-sm" rows="2" placeholder="Ghi rõ lý do khẩn cấp thực hiện Force Approve hoặc Force Reject..." required><?php echo htmlspecialchars($submission['cadmin_note']); ?></textarea>
                            </div>

                            <div class="form-group" style="margin-bottom: 12px;">
                                <label style="font-weight:600; font-size:13px;">Tệp văn bản đính kèm (nếu Force Approve):</label>
                                <input type="file" name="file_approved_override" class="form-control input-sm" accept=".pdf,.jpg,.png">
                            </div>

                            <div style="display:flex; gap:10px;">
                                <button type="submit" name="override_action" value="FORCE_APPROVE" class="btn btn-warning btn-sm" style="flex:1; font-weight:600; padding:7px 12px; font-size:12px; color:#fff; background:#ea580c; border-color:#ea580c;" onclick="return confirm('CẢNH BÁO: Bạn đang thực hiện FORCE APPROVE (Phê duyệt khẩn cấp bỏ qua các phòng ban còn lại). Tiếp tục?');">
                                    <i class="fa fa-bolt"></i> FORCE APPROVE
                                </button>
                                <button type="submit" name="override_action" value="FORCE_REJECT" class="btn btn-danger btn-sm" style="flex:1; font-weight:600; padding:7px 12px; font-size:12px;" onclick="return confirm('CẢNH BÁO: Bạn đang thực hiện FORCE REJECT (Hủy dừng xử lý hồ sơ ngay lập tức). Tiếp tục?');">
                                    <i class="fa fa-ban"></i> FORCE REJECT
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Box Chi tiết người nộp -->
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Thông Tin Khách Hàng</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <p><strong>Khách hàng:</strong> <?php echo htmlspecialchars($submission['ccustomer_name']); ?></p>
                        <p><strong>Điện thoại:</strong> <?php echo htmlspecialchars($submission['ccustomer_phone']); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($submission['ccustomer_email']); ?></p>
                        <p><strong>Tiêu đề:</strong> <?php echo htmlspecialchars($submission['ctitle']); ?></p>
                        <p><strong>Thời gian nộp:</strong> <?php echo date('d/m/Y H:i', strtotime($submission['ddate_submit'])); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
	$this->load->view('modules/mod_footer');
	$this->load->view('footer');
?>
