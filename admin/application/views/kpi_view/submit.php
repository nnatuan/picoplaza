<?php 
	$this->load->view('header');
	$this->load->view('header_end');
	$this->load->view('modules/mod_header'); 
?>

<div class="right_col" role="main">
    <div class="">
        <div class="page-title">
            <div class="title_left">
                <h3>NỘP BÁO CÁO ĐÁNH GIÁ KPI CUỐI THÁNG</h3>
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
            <!-- Cột trái: Form nộp KPI -->
            <div class="col-md-5 col-sm-12">
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Gửi Báo Cáo KPI</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <form action="<?php echo base_url('index.php/do_kpi/submit'); ?>" method="POST" enctype="multipart/form-data">
                            <div class="form-group">
                                <label style="font-weight:700;">Nhân sự nộp báo cáo:</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars(!empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid']); ?> (<?php echo htmlspecialchars($staff['cuserid']); ?>)" readonly style="background:#f1f5f9;">
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">Kỳ báo cáo (Tháng) <span class="text-danger">*</span></label>
                                <input type="month" name="cmonth" value="<?php echo htmlspecialchars($month); ?>" class="form-control" required>
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">Nội dung tự đánh giá / Báo cáo KPI <span class="text-danger">*</span></label>
                                <textarea name="ccontent" rows="5" class="form-control" placeholder="Nhập tóm tắt kết quả công việc, chỉ tiêu KPI đạt được trong tháng..." required></textarea>
                            </div>

                            <div class="form-group">
                                <label style="font-weight:700;">File đính kèm <span style="font-weight:normal; color:#64748b;">(PDF, Word, Excel, Ảnh — Tối đa 15MB)</span></label>
                                <input type="file" name="file_kpi" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">
                            </div>

                            <button type="submit" class="btn btn-primary btn-block" style="font-weight:700; padding:9px;">
                                <i class="fa fa-paper-plane"></i> Gửi Báo Cáo KPI Về Ban Giám Đốc
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Cột phải: Lịch sử báo cáo KPI của tôi -->
            <div class="col-md-7 col-sm-12">
                <div class="x_panel">
                    <div class="x_title">
                        <h2>Báo Cáo KPI Đã Nộp</h2>
                        <div class="clearfix"></div>
                    </div>
                    <div class="x_content">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered">
                                <thead>
                                    <tr style="background:#f1f5f9;">
                                        <th style="width:120px;">Mã Báo Cáo</th>
                                        <th style="width:85px; text-align:center;">Tháng</th>
                                        <th>Nội Dung Đánh Giá</th>
                                        <th style="width:120px; text-align:center;">File Đính Kèm</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(!empty($my_kpis)): foreach($my_kpis as $row): ?>
                                        <tr>
                                            <td style="font-weight:700; font-family:monospace;">#<?php echo htmlspecialchars($row['ccode']); ?><br><small class="text-muted"><?php echo !empty($row['ddate_created']) ? date('d/m/Y H:i', strtotime($row['ddate_created'])) : ''; ?></small></td>
                                            <td style="text-align:center;"><strong><?php echo htmlspecialchars($row['cmonth']); ?></strong></td>
                                            <td><?php echo nl2br(htmlspecialchars($row['ccontent'])); ?></td>
                                            <td style="text-align:center;">
                                                <?php if(!empty($row['cfile_path'])): ?>
                                                    <a href="<?php echo base_url('../' . $row['cfile_path']); ?>" target="_blank" download class="btn btn-default btn-xs" style="color:#2563eb; font-weight:600;">
                                                        <i class="fa fa-download"></i> Tải file
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Không có</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; else: ?>
                                        <tr><td colspan="4" style="text-align:center; color:#94a3b8; padding:20px;">Bạn chưa nộp báo cáo KPI nào.</td></tr>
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
