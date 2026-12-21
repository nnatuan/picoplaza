<?php 
	$this->load->view('header');
	$this->load->view('header_end');
	$this->load->view('modules/mod_header'); 
?>

<div class="right_col" role="main">
    <div class="">
        <div class="page-title">
            <div class="title_left">
                <h3>XIN NGHỈ PHÉP / ĐI TRỄ / OFF</h3>
            </div>
        </div>
        <div class="clearfix"></div>

        <?php if(isset($_SESSION['flash_msg'])): ?>
            <div class="alert alert-success"><i class="fa fa-check-circle"></i> <?php echo $_SESSION['flash_msg']; unset($_SESSION['flash_msg']); ?></div>
        <?php endif; ?>
        <?php if(isset($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> <?php echo $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Cột trái: Form gửi đơn -->
            <div class="col-md-5 col-sm-12">
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Gửi Đơn Mới</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <form action="<?php echo base_url('index.php/do_leave/submit'); ?>" method="POST">
                            <div class="form-group">
                                <label style="font-weight:700;">Nhân sự nộp đơn:</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars(!empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid']); ?> (<?php echo htmlspecialchars($staff['cuserid']); ?>)" readonly style="background:#f1f5f9;">
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">Loại đơn <span class="text-danger">*</span></label>
                                <select name="cleave_type" class="form-control" required>
                                    <option value="Nghỉ phép">Nghỉ phép</option>
                                    <option value="Đi trễ">Đi trễ</option>
                                    <option value="Off">Off</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">Ngày / Thời gian xin nghỉ <span class="text-danger">*</span></label>
                                <input type="text" name="ddate_text" class="form-control" placeholder="VD: 19/12/2026 (cả ngày) hoặc Sáng 19/12 (8h-10h)" required>
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">Nội dung / Lý do <span class="text-danger">*</span></label>
                                <textarea name="creason" class="form-control" rows="3" placeholder="Nhập lý do xin nghỉ phép / đi trễ..." required></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary btn-block" style="font-weight:700; padding:9px;">
                                <i class="fa fa-paper-plane"></i> Gửi Đơn Xin Phép
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Cột phải: Lịch sử đơn của tôi -->
            <div class="col-md-7 col-sm-12">
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Lịch Sử Đơn Của Tôi</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered">
                                <thead>
                                    <tr style="background:#f1f5f9;">
                                        <th style="width:115px;">Mã Đơn</th>
                                        <th style="width:90px;">Loại</th>
                                        <th>Thời Gian & Nội Dung</th>
                                        <th style="width:110px; text-align:center;">Trạng Thái</th>
                                        <th>Phản Hồi Của Sếp</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(!empty($my_leaves)): foreach($my_leaves as $row): ?>
                                        <tr>
                                            <td style="font-weight:700; font-family:monospace;">#<?php echo htmlspecialchars($row['ccode']); ?><br><small class="text-muted"><?php echo !empty($row['ddate_created']) ? date('d/m/Y H:i', strtotime($row['ddate_created'])) : ''; ?></small></td>
                                            <td><span class="badge badge-info"><?php echo htmlspecialchars($row['cleave_type']); ?></span></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($row['ddate_text']); ?></strong><br>
                                                <small><?php echo nl2br(htmlspecialchars($row['creason'])); ?></small>
                                            </td>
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
                                                    <?php if(!empty($row['capprove_note'])): ?>
                                                        <div style="font-size:12px; font-style:italic; color:#334155;">"<?php echo htmlspecialchars($row['capprove_note']); ?>"</div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">--</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; else: ?>
                                        <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:20px;">Bạn chưa gửi đơn xin nghỉ nào.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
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
