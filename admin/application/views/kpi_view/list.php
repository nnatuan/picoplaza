<?php 
	$this->load->view('header');
	$this->load->view('header_end');
	$this->load->view('modules/mod_header'); 
?>

<div class="right_col" role="main">
    <div class="">
        <div class="page-title">
            <div class="title_left">
                <h3>BÁO CÁO ĐÁNH GIÁ KPI CUỐI THÁNG</h3>
            </div>
        </div>
        <div class="clearfix"></div>

        <!-- Đường dẫn Cronjob nhắc nộp KPI -->
        <div class="x_panel" style="background:#f8fafc;">
            <div class="x_content" style="padding-bottom:6px;">
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                    <div>
                        <strong style="color:#0f172a;"><i class="fa fa-clock-o text-info" style="margin-right:6px;"></i> Đường dẫn Cronjob tự động gửi nhắc KPI:</strong><br>
                        <code style="font-size:12.5px; user-select:all;"><?php echo htmlspecialchars($cron_url); ?></code>
                    </div>
                    <a href="<?php echo htmlspecialchars($cron_url); ?>" target="_blank" class="btn btn-info btn-sm" style="margin-bottom:0; font-weight:700;" onclick="return confirm('Gửi tin nhắn Telegram nhắc nộp KPI tháng này tới tất cả nhân viên ngay bây giờ?');">
                        <i class="fa fa-paper-plane"></i> Chạy gửi nhắc KPI ngay
                    </a>
                </div>
            </div>
        </div>

        <div class="x_panel">
            <div class="x_content">
                <form method="GET" action="<?php echo base_url('index.php/do_kpi_listview'); ?>" class="form-inline" style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:15px;">
                    <input type="month" name="month" value="<?php echo htmlspecialchars($filter_month); ?>" class="form-control input-sm" style="width:170px;">
                    <input type="text" name="keyword" value="<?php echo htmlspecialchars($filter_keyword); ?>" class="form-control input-sm" placeholder="Tìm mã, nhân viên, nội dung..." style="width:260px;">
                    <button type="submit" class="btn btn-primary btn-sm" style="margin-bottom:0;"><i class="fa fa-search"></i> Lọc dữ liệu</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr style="background:#f1f5f9;">
                                <th style="width:50px; text-align:center;">STT</th>
                                <th style="width:130px; text-align:center;">Mã Báo Cáo</th>
                                <th style="width:90px; text-align:center;">Tháng</th>
                                <th style="width:180px;">Nhân Viên</th>
                                <th>Nội Dung Đánh Giá / Báo Cáo KPI</th>
                                <th style="width:140px; text-align:center;">File Đính Kèm</th>
                                <th style="width:130px; text-align:center;">Thời Gian Nộp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($list)): $stt = 1; foreach($list as $row): ?>
                                <tr>
                                    <td style="text-align:center;"><?php echo $stt++; ?></td>
                                    <td style="text-align:center; font-weight:700; font-family:monospace;">#<?php echo htmlspecialchars($row['ccode']); ?></td>
                                    <td style="text-align:center;"><strong><?php echo htmlspecialchars($row['cmonth']); ?></strong></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['cstaff_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($row['cstaff_userid']); ?></small>
                                    </td>
                                    <td><?php echo nl2br(htmlspecialchars($row['ccontent'])); ?></td>
                                    <td style="text-align:center;">
                                        <?php if(!empty($row['cfile_path'])): ?>
                                            <a href="<?php echo base_url('../' . $row['cfile_path']); ?>" target="_blank" download class="btn btn-default btn-xs" style="color:#2563eb; font-weight:600;">
                                                <i class="fa fa-download"></i> Tải file KPI
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">Không có</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:center;"><small><?php echo !empty($row['ddate_created']) ? date('d/m/Y H:i', strtotime($row['ddate_created'])) : ''; ?></small></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="7" style="text-align:center; color:#94a3b8; padding:24px;">Chưa có báo cáo KPI nào trong kỳ này.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
	$this->load->view('modules/mod_footer');
	$this->load->view('footer');
?>
