<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA Admin CMS - Quản Lý & Duyệt Đơn Xin Nghỉ Phép / Đi Trễ
 * =================================================================
 */

class Do_leave_listview extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        if (session_status() == PHP_SESSION_NONE) {
            @session_start();
        }
        $this->load->database();
        $this->load->helper(array('url', 'ap_db', 'ap_function', 'ap_html', 'ap_view', 'ap_object', 'workflow'));
        $this->config->check_system_login = '1';

        if (!check_staff_permission('admin')) {
            echo "<script>alert('Bạn không có quyền truy cập chức năng này!'); window.location.href='" . base_url() . "index.php/do_home';</script>";
            exit();
        }
    }

    function index()
    {
        $filter_status  = trim((string)$this->input->get('status'));
        $filter_keyword = trim((string)$this->input->get('keyword'));

        $this->db->from(Fget_ap_table('tleave_request'));
        if (!empty($filter_status)) {
            $this->db->where('cstatus', $filter_status);
        }
        if (!empty($filter_keyword)) {
            $kw = $this->db->escape_like_str($filter_keyword);
            $this->db->where("(ccode LIKE '%{$kw}%' OR cstaff_name LIKE '%{$kw}%' OR cstaff_userid LIKE '%{$kw}%' OR creason LIKE '%{$kw}%')", null, false);
        }
        $this->db->order_by("CASE WHEN cstatus = 'PENDING' THEN 1 ELSE 2 END ASC, nid DESC", '', false);
        $list = $this->db->get()->result_array();

        $cfg_row = $this->db->where('ccode', 'tele_leave_group_id')->get(Fget_ap_table('tconfig'))->row_array();
        $data['leave_group_id'] = !empty($cfg_row['cvalue']) ? $cfg_row['cvalue'] : '';
        $data['list']           = $list;
        $data['filter_status']  = $filter_status;
        $data['filter_keyword'] = $filter_keyword;
        $data['menu_active']    = 'leave_list';

        $this->load->view('leave_view/list', $data);
    }

    function save_group_config()
    {
        $group_id = trim((string)$this->input->post('leave_group_id'));
        $exists = $this->db->where('ccode', 'tele_leave_group_id')->get(Fget_ap_table('tconfig'))->row_array();
        if (!empty($exists)) {
            $this->db->where('ccode', 'tele_leave_group_id')->update(Fget_ap_table('tconfig'), array('cvalue' => $group_id));
        } else {
            $this->db->insert(Fget_ap_table('tconfig'), array(
                'ccode'   => 'tele_leave_group_id',
                'cname'   => 'Telegram Group ID Xin Nghỉ Phép',
                'cvalue'  => $group_id,
                'nstatus' => 1
            ));
        }
        $_SESSION['flash_msg'] = 'Đã cập nhật Group ID Telegram Xin Nghỉ Phép thành công!';
        redirect(base_url('index.php/do_leave_listview'));
    }

    function process_action()
    {
        $leave_id = (int)$this->input->post('nid_leave');
        $action   = strtoupper(trim((string)$this->input->post('action')));
        $note     = trim((string)$this->input->post('capprove_note'));

        if ($leave_id <= 0 || !in_array($action, array('APPROVED', 'REJECTED'))) {
            $_SESSION['flash_error'] = 'Dữ liệu không hợp lệ!';
            redirect(base_url('index.php/do_leave_listview'));
            return;
        }

        if ($action === 'REJECTED' && $note === '') {
            $_SESSION['flash_error'] = 'Vui lòng nhập lý do từ chối!';
            redirect(base_url('index.php/do_leave_listview'));
            return;
        }

        $leave = $this->db->where('nid', $leave_id)->get(Fget_ap_table('tleave_request'))->row_array();
        if (empty($leave) || $leave['cstatus'] !== 'PENDING') {
            $_SESSION['flash_error'] = 'Đơn này không tồn tại hoặc đã được xử lý trước đó!';
            redirect(base_url('index.php/do_leave_listview'));
            return;
        }

        $staff_id = (int)Fget_userdata('session_nid_user');
        if ($staff_id <= 0 && isset($_SESSION['session_nid_user'])) {
            $staff_id = (int)$_SESSION['session_nid_user'];
        }
        $staff_row = ($staff_id > 0) ? $this->db->where('nid', $staff_id)->get(Fget_ap_table('tuser'))->row_array() : null;
        $approver_name = !empty($staff_row['cfullname']) ? $staff_row['cfullname'] : (!empty($staff_row['cuserid']) ? $staff_row['cuserid'] : 'Quản trị viên');

        $this->db->where('nid', $leave_id)->update(Fget_ap_table('tleave_request'), array(
            'cstatus'        => $action,
            'nid_approver'   => $staff_id,
            'capprover_name' => $approver_name,
            'capprove_note'  => $note,
            'ddate_action'   => date('Y-m-d H:i:s')
        ));

        // Thông báo qua Telegram nếu đơn có lưu thông tin Telegram
        if (function_exists('send_telegram_core')) {
            $status_label = ($action === 'APPROVED') ? '✅ ĐÃ DUYỆT' : '❌ ĐÃ TỪ CHỐI';
            $note_label   = ($action === 'APPROVED') ? 'Ghi chú' : 'Lý do từ chối';
            $msg = "📢 <b>KẾT QUẢ ĐƠN XIN " . strtoupper($leave['cleave_type']) . " #" . htmlspecialchars($leave['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n"
                 . "• <b>Nhân sự:</b> " . htmlspecialchars($leave['cstaff_name'], ENT_QUOTES, 'UTF-8') . "\n"
                 . "• <b>Trạng thái:</b> " . $status_label . "\n"
                 . "• <b>Người xử lý:</b> " . htmlspecialchars($approver_name, ENT_QUOTES, 'UTF-8') . " (trên CMS)\n"
                 . "• <b>Ngày/Thời gian xin:</b> " . htmlspecialchars($leave['ddate_text'], ENT_QUOTES, 'UTF-8') . "\n";
            if ($note !== '') {
                $msg .= "• <b>" . $note_label . ":</b> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . "\n";
            }
            if (!empty($leave['ctele_user_id'])) {
                @send_telegram_core($leave['ctele_user_id'], $msg);
            }
            if (!empty($leave['ctele_chat_id']) && $leave['ctele_chat_id'] !== $leave['ctele_user_id']) {
                @send_telegram_core($leave['ctele_chat_id'], $msg);
            }
        }

        $_SESSION['flash_msg'] = ($action === 'APPROVED') ? 'Đã duyệt đơn #' . $leave['ccode'] . ' thành công!' : 'Đã từ chối đơn #' . $leave['ccode'] . '.';
        redirect(base_url('index.php/do_leave_listview'));
    }
}
