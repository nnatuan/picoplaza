<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA Admin CMS - Nhân viên nộp & theo dõi Báo Cáo KPI Cuối Tháng
 * + Cronjob gửi nhắc nộp KPI: /admin/index.php/do_kpi/cron_remind?key=...
 * =================================================================
 */

class Do_kpi extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        if (session_status() == PHP_SESSION_NONE) {
            @session_start();
        }
        $this->load->database();
        $this->load->helper(array('url', 'ap_db', 'ap_function', 'ap_html', 'ap_view', 'ap_object', 'workflow'));
        $this->config->check_system_login = '0';
    }

    private function make_kpi_token($uid, $userid, $month)
    {
        return substr(md5($uid . '|' . $userid . '|' . $month . '|PICO_KPI_SECRET_2026'), 0, 16);
    }

    private function get_cron_key()
    {
        $row = $this->db->where('ccode', 'kpi_cron_key')->get(Fget_ap_table('tconfig'))->row_array();
        return !empty($row['cvalue']) ? trim((string)$row['cvalue']) : 'picokpi2026';
    }

    private function resolve_staff($month)
    {
        // 1. Ưu tiên session nhân viên đang đăng nhập CMS Admin
        $staff_id = (int)Fget_userdata('session_nid_user');
        if ($staff_id <= 0 && isset($_SESSION['session_nid_user'])) {
            $staff_id = (int)$_SESSION['session_nid_user'];
        }
        if ($staff_id > 0) {
            $row = $this->db->where('nid', $staff_id)->where('cstatus', '1')->where('cdel', '0')->get(Fget_ap_table('tuser'))->row_array();
            if (!empty($row)) return $row;
        }

        // 2. Hỗ trợ mở thẳng từ link Telegram cá nhân hóa (?uid=...&m=...&token=...)
        $uid   = (int)$this->input->get_post('uid');
        $token = trim((string)$this->input->get_post('token'));
        if ($uid > 0 && $token !== '') {
            $row = $this->db->where('nid', $uid)->where('cstatus', '1')->where('cdel', '0')->get(Fget_ap_table('tuser'))->row_array();
            if (!empty($row) && hash_equals($this->make_kpi_token($uid, $row['cuserid'], $month), $token)) {
                $_SESSION['session_nid_user']  = (int)$row['nid'];
                $_SESSION['session_user_id']   = (int)$row['nid'];
                $_SESSION['session_user_name'] = !empty($row['cfullname']) ? $row['cfullname'] : $row['cuserid'];
                $_SESSION['session_user_role'] = !empty($row['crole']) ? $row['crole'] : '';
                return $row;
            }
        }

        redirect(base_url('index.php/do_login'));
        exit();
    }

    /**
     * Đường dẫn Cronjob chạy cuối tháng (không yêu cầu session login, xác thực qua ?key=...)
     * URL: https://picoplaza.vn/admin/index.php/do_kpi/cron_remind?key=picokpi2026
     */
    public function cron_remind()
    {
        $key = trim((string)$this->input->get('key'));
        $expected = $this->get_cron_key();
        if ($key === '' || $key !== $expected) {
            header('HTTP/1.1 403 Forbidden');
            echo json_encode(array('ok' => false, 'message' => 'Invalid cron key'), JSON_UNESCAPED_UNICODE);
            return;
        }

        $month = trim((string)$this->input->get('month'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $month_display = date('m/Y', strtotime($month . '-01'));

        $staffs = $this->db->where('cstatus', '1')
                           ->where('cdel', '0')
                           ->where("ctelegram_chat_id != ''", null, false)
                           ->where('ctelegram_chat_id IS NOT NULL', null, false)
                           ->get(Fget_ap_table('tuser'))
                           ->result_array();

        $sent_count = 0;
        $sent_users = array();

        if (!empty($staffs)) {
            foreach ($staffs as $st) {
                $chat_id = trim((string)$st['ctelegram_chat_id']);
                if ($chat_id === '') continue;

                $token = $this->make_kpi_token((int)$st['nid'], $st['cuserid'], $month);
                $form_url = base_url('index.php/do_kpi?uid=' . (int)$st['nid'] . '&m=' . urlencode($month) . '&token=' . $token);
                $name = !empty($st['cfullname']) ? $st['cfullname'] : $st['cuserid'];

                $msg = "📊 <b>NHẮC BÁO CÁO ĐÁNH GIÁ KPI THÁNG " . htmlspecialchars($month_display, ENT_QUOTES, 'UTF-8') . "</b>\n\n"
                     . "Xin chào <b>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</b>,\n"
                     . "Đã đến kỳ tổng kết cuối tháng. Vui lòng truy cập đường link bên dưới để gửi <b>Bảng tự đánh giá & Báo cáo KPI</b> gửi về Ban Giám Đốc:\n\n"
                     . "👉 <a href=\"" . htmlspecialchars($form_url, ENT_QUOTES, 'UTF-8') . "\">MỞ FORM BÁO CÁO KPI THÁNG " . htmlspecialchars($month_display, ENT_QUOTES, 'UTF-8') . "</a>\n\n"
                     . "⏰ <i>Vui lòng hoàn thành trong ngày hôm nay. Trân trọng!</i>";

                if (function_exists('send_telegram_core')) {
                    @send_telegram_core($chat_id, $msg);
                    $sent_count++;
                    $sent_users[] = $name;
                }
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array(
            'ok'         => true,
            'month'      => $month,
            'sent_count' => $sent_count,
            'sent_users' => $sent_users
        ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function index()
    {
        $month = trim((string)$this->input->get('m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $staff = $this->resolve_staff($month);
        $staff_id = (int)$staff['nid'];

        $my_kpis = $this->db->where('nid_user', $staff_id)
                            ->order_by('nid', 'DESC')
                            ->get(Fget_ap_table('tkpi_report'))
                            ->result_array();

        $data['staff']       = $staff;
        $data['month']       = $month;
        $data['my_kpis']     = $my_kpis;
        $data['menu_active'] = 'my_kpi';

        $this->load->view('kpi_view/submit', $data);
    }

    public function submit()
    {
        $month = trim((string)$this->input->post('cmonth'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $staff = $this->resolve_staff($month);
        $content = trim((string)$this->input->post('ccontent'));

        if ($content === '') {
            $_SESSION['flash_error'] = 'Vui lòng nhập nội dung đánh giá / báo cáo KPI!';
            redirect(base_url('index.php/do_kpi'));
            return;
        }

        $file_rel_path = '';
        if (isset($_FILES['file_kpi']) && !empty($_FILES['file_kpi']['name'])) {
            $upload_dir = FCPATH . '../upload/kpi/' . date('Ym') . '/';
            if (!is_dir($upload_dir)) {
                @mkdir($upload_dir, 0777, true);
            }
            $ext = strtolower(pathinfo($_FILES['file_kpi']['name'], PATHINFO_EXTENSION));
            $allowed = array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png');
            if (!in_array($ext, $allowed)) {
                $_SESSION['flash_error'] = 'Chỉ chấp nhận tệp PDF, Word, Excel, JPG, PNG!';
                redirect(base_url('index.php/do_kpi'));
                return;
            }
            if ((int)$_FILES['file_kpi']['size'] > 15 * 1024 * 1024) {
                $_SESSION['flash_error'] = 'Tệp đính kèm vượt quá 15MB!';
                redirect(base_url('index.php/do_kpi'));
                return;
            }
            $fname = 'kpi_' . $staff['cuserid'] . '_' . str_replace('-', '', $month) . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['file_kpi']['tmp_name'], $upload_dir . $fname)) {
                $file_rel_path = 'upload/kpi/' . date('Ym') . '/' . $fname;
            }
        }

        $code = 'KPI-' . str_replace('-', '', $month) . '-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 4));
        $staff_name = !empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid'];

        $this->db->insert(Fget_ap_table('tkpi_report'), array(
            'ccode'         => $code,
            'cmonth'        => $month,
            'nid_user'      => (int)$staff['nid'],
            'cstaff_userid' => $staff['cuserid'],
            'cstaff_name'   => $staff_name,
            'nid_dept'      => isset($staff['nid_dept']) ? (int)$staff['nid_dept'] : 0,
            'ccontent'      => $content,
            'cfile_path'    => $file_rel_path,
            'cstatus'       => 'SUBMITTED',
            'ddate_created' => date('Y-m-d H:i:s')
        ));

        $this->notify_boss_kpi($code, $month, $staff_name, $staff['cuserid'], $content, $file_rel_path);

        $_SESSION['flash_msg'] = 'Đã gửi báo cáo KPI tháng ' . date('m/Y', strtotime($month . '-01')) . ' thành công (Mã: #' . $code . ')!';
        redirect(base_url('index.php/do_kpi'));
    }

    private function notify_boss_kpi($code, $month, $staff_name, $userid, $content, $file_rel_path)
    {
        if (!function_exists('send_telegram_core')) return;

        $month_display = date('m/Y', strtotime($month . '-01'));
        $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
        $frontend_base = rtrim($frontend_base, '/') . '/';
        $file_url = !empty($file_rel_path) ? ($frontend_base . ltrim($file_rel_path, '/')) : '';
        $short_content = (strlen($content) > 400) ? (substr($content, 0, 400) . '...') : $content;

        $msg = "📊 <b>BÁO CÁO KPI THÁNG " . htmlspecialchars($month_display, ENT_QUOTES, 'UTF-8') . "</b>\n"
             . "👤 <b>Nhân sự:</b> " . htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($userid, ENT_QUOTES, 'UTF-8') . "</code>)\n"
             . "🏷️ <b>Mã báo cáo:</b> #" . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . "\n"
             . "📝 <b>Nội dung:</b>\n" . htmlspecialchars($short_content, ENT_QUOTES, 'UTF-8') . "\n";
        if (!empty($file_url)) {
            $msg .= "📎 <b>File đính kèm:</b> <a href=\"" . htmlspecialchars($file_url, ENT_QUOTES, 'UTF-8') . "\">Tải báo cáo KPI</a>\n";
        }
        $msg .= "⏰ <b>Nộp lúc:</b> " . date('d/m/Y H:i');

        $sent_ids = array();
        $admins = $this->db->where('cstatus', '1')
                           ->where('cdel', '0')
                           ->where("ctelegram_chat_id != ''", null, false)
                           ->get(Fget_ap_table('tuser'))
                           ->result_array();
        foreach ($admins as $adm) {
            $roles = !empty($adm['crole']) ? array_map('trim', explode(',', $adm['crole'])) : array();
            $is_adm = in_array('admin', $roles) || (!empty($adm['cisadmin']) && (int)$adm['cisadmin'] === 1);
            $cid = trim((string)$adm['ctelegram_chat_id']);
            if ($is_adm && $cid !== '' && !in_array($cid, $sent_ids)) {
                $sent_ids[] = $cid;
                @send_telegram_core($cid, $msg);
            }
        }
    }
}
