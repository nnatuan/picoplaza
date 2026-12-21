<?php 
	$this->load->view('header');
	$this->load->view('header_end');
	$this->load->view('modules/mod_header'); 
?>

<div class="right_col" role="main">
    <div class="">
        <div class="page-title">
            <div class="title_left">
                <h3>QUẢN LÝ ĐƠN XIN NGHỈ PHÉP / ĐI TRỄ</h3>
            </div>
        </div>
        <div class="clearfix"></div>

        <?php if(isset($_SESSION['flash_msg'])): ?>
            <div class="alert alert-success"><i class="fa fa-check-circle"></i> <?php echo $_SESSION['flash_msg']; unset($_SESSION['flash_msg']); ?></div>
        <?php endif; ?>
        <?php if(isset($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> <?php echo $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?></div>
        <?php endif; ?>

        <!-- Cấu hình nhanh Group Telegram Xin Nghỉ Phép -->
        <div class="x_panel" style="background:#f8fafc;">
            <div class="x_content" style="padding-bottom:6px;">
                <form action="<?php echo base_url('index.php/do_leave_listview/save_group_config'); ?>" method="POST" class="form-inline" style="display:flex; align-items:center; flex-wrap:wrap; gap:10px;">
                    <label style="font-weight:700; color:#0f172a; margin-bottom:0; display:inline-flex; align-items:center; gap:6px;"><i class="fa fa-paper-plane text-info"></i> Group ID Telegram Xin Nghỉ Phép:</label>
                    <input type="text" name="leave_group_id" value="<?php echo htmlspecialchars($leave_group_id); ?>" class="form-control input-sm" placeholder="VD: -5192835438" style="width:220px;">
                    <button type="submit" class="btn btn-info btn-sm" style="margin-bottom:0; font-weight:600;"><i class="fa fa-save"></i> Lưu cấu hình</button>
                    <small class="text-muted">Cú pháp nhân viên gõ trên Telegram: <code>xin_nghi: ma_nv MK, nội dung, ngày nghỉ</code></small>
                </form>
            </div>
        </div>

        <!-- Bộ lọc -->
        <div class="x_panel">
            <div class="x_content">
                <form method="GET" action="<?php echo base_url('index.php/do_leave_listview'); ?>" class="form-inline" style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:15px;">
                    <select name="status" class="form-control input-sm">
                        <option value="">-- Tất cả trạng thái --</option>
                        <option value="PENDING" <?php echo ($filter_status === 'PENDING') ? 'selected' : ''; ?>>Chờ duyệt</option>
                        <option value="APPROVED" <?php echo ($filter_status === 'APPROVED') ? 'selected' : ''; ?>>Đã duyệt</option>
                        <option value="REJECTED" <?php echo ($filter_status === 'REJECTED') ? 'selected' : ''; ?>>Đã từ chối</option>
                    </select>
                    <input type="text" name="keyword" value="<?php echo htmlspecialchars($filter_keyword); ?>" class="form-control input-sm" placeholder="Tìm mã đơn, nhân viên, lý do..." style="width:260px;">
                    <button type="submit" class="btn btn-primary btn-sm" style="margin-bottom:0;"><i class="fa fa-search"></i> Tìm kiếm</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr style="background:#f1f5f9;">
                                <th style="width:50px; text-align:center;">STT</th>
                                <th style="width:130px; text-align:center;">Mã Đơn</th>
                                <th style="width:180px;">Nhân Viên</th>
                                <th style="width:100px; text-align:center;">Loại</th>
                                <th style="width:150px;">Ngày / Thời Gian</th>
                                <th>Nội Dung Xin Nghỉ</th>
                                <th style="width:130px; text-align:center;">Trạng Thái</th>
                                <th style="width:200px;">Người Duyệt & Ghi Chú</th>
                                <th style="width:150px; text-align:center;">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($list)): $stt = 1; foreach($list as $row): ?>
                                <tr>
                                    <td style="text-align:center;"><?php echo $stt++; ?></td>
                                    <td style="text-align:center; font-weight:700; font-family:monospace;">#<?php echo htmlspecialchars($row['ccode']); ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['cstaff_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($row['cstaff_userid']); ?></small>
                                    </td>
                                    <td style="text-align:center;">
                                        <span class="badge badge-info"><?php echo htmlspecialchars($row['cleave_type']); ?></span>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($row['ddate_text']); ?></strong></td>
                                    <td><?php echo nl2br(htmlspecialchars($row['creason'])); ?></td>
                                    <td style="text-align:center;">
                                        <?php if($row['cstatus'] === 'APPROVED'): ?>
                                            <span class="badge badge-success" style="background:#16a34a;">ĐÃ DUYỆT</span>
                                        <?php elseif($row['cstatus'] === 'REJECTED'): ?>
                                            <span class="badge badge-danger" style="background:#dc2626;">TỪ CHỐI</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning" style="background:#ea580c; color:#fff;">CHỜ DUYỆT</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($row['cstatus'] !== 'PENDING'): ?>
                                            <strong><?php echo htmlspecialchars($row['capprover_name']); ?></strong>
                                            <?php if(!empty($row['ddate_action'])): ?>
                                                <br><small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($row['ddate_action'])); ?></small>
                                            <?php endif; ?>
                                            <?php if(!empty($row['capprove_note'])): ?>
                                                <div style="font-size:12px; color:#334155; font-style:italic; margin-top:3px;">"<?php echo htmlspecialchars($row['capprove_note']); ?>"</div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">--</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:center;">
                                        <?php if($row['cstatus'] === 'PENDING'): ?>
                                            <button type="button" class="btn btn-success btn-xs" onclick="openLeaveModal(<?php echo $row['nid']; ?>, '<?php echo htmlspecialchars($row['ccode']); ?>', 'APPROVED')"><i class="fa fa-check"></i> Duyệt</button>
                                            <button type="button" class="btn btn-danger btn-xs" onclick="openLeaveModal(<?php echo $row['nid']; ?>, '<?php echo htmlspecialchars($row['ccode']); ?>', 'REJECTED')"><i class="fa fa-times"></i> Từ chối</button>
                                        <?php else: ?>
                                            <small class="text-muted">Đã xử lý</small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="9" style="text-align:center; color:#94a3b8; padding:24px;">Chưa có đơn xin nghỉ phép nào.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Duyệt / Từ chối trên CMS -->
<div class="modal fade" id="leaveActionModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="<?php echo base_url('index.php/do_leave_listview/process_action'); ?>" method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="leaveModalTitle" style="font-weight:700;">Xử lý đơn xin nghỉ</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="nid_leave" id="modal_nid_leave" value="">
                <input type="hidden" name="action" id="modal_leave_action" value="">
                <div class="form-group">
                    <label id="modal_note_label">Ghi chú / Lý do:</label>
                    <textarea name="capprove_note" id="modal_capprove_note" class="form-control" rows="3" placeholder="Nhập ghi chú hoặc lý do..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                <button type="submit" id="modal_leave_submit" class="btn btn-primary">Xác nhận</button>
            </div>
        </form>
    </div>
</div>

<script>
function openLeaveModal(nid, code, action) {
    document.getElementById('modal_nid_leave').value = nid;
    document.getElementById('modal_leave_action').value = action;
    var noteEl = document.getElementById('modal_capprove_note');
    var lblEl  = document.getElementById('modal_note_label');
    var titleEl = document.getElementById('leaveModalTitle');
    var btnEl  = document.getElementById('modal_leave_submit');
    noteEl.value = '';
    if (action === 'REJECTED') {
        titleEl.innerText = 'Từ chối đơn #' + code;
        lblEl.innerText = 'Lý do từ chối (* Bắt buộc):';
        noteEl.required = true;
        btnEl.className = 'btn btn-danger';
        btnEl.innerText = 'Xác nhận Từ chối';
    } else {
        titleEl.innerText = 'Duyệt đơn #' + code;
        lblEl.innerText = 'Ghi chú duyệt (không bắt buộc):';
        noteEl.required = false;
        btnEl.className = 'btn btn-success';
        btnEl.innerText = 'Xác nhận Duyệt';
    }
    $('#leaveActionModal').modal('show');
}
</script>

<?php
	$this->load->view('modules/mod_footer');
	$this->load->view('footer');
?>
