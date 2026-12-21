<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA Admin CMS - Nhân viên nộp & theo dõi Đơn Xin Nghỉ Phép / Đi Trễ
 * =================================================================
 */

class Do_leave extends CI_Controller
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
    }

    private function get_current_staff()
    {
        $staff_id = (int)Fget_userdata('session_nid_user');
        if ($staff_id <= 0 && isset($_SESSION['session_nid_user'])) {
            $staff_id = (int)$_SESSION['session_nid_user'];
        }
        if ($staff_id <= 0) {
            redirect(base_url('index.php/do_login'));
            exit();
        }
        return $this->db->where('nid', $staff_id)->get(Fget_ap_table('tuser'))->row_array();
    }

    function index()
    {
        $staff = $this->get_current_staff();
        $staff_id = !empty($staff['nid']) ? (int)$staff['nid'] : 0;

        $my_leaves = $this->db->where('nid_user', $staff_id)
                              ->order_by('nid', 'DESC')
                              ->get(Fget_ap_table('tleave_request'))
                              ->result_array();

        $data['staff']       = $staff;
        $data['my_leaves']   = $my_leaves;
        $data['menu_active'] = 'my_leave';

        $this->load->view('leave_view/submit', $data);
    }

    function submit()
    {
        $staff = $this->get_current_staff();
        if (empty($staff)) {
            $_SESSION['flash_error'] = 'Không xác định được tài khoản nhân viên!';
            redirect(base_url('index.php/do_leave'));
            return;
        }

        $leave_type = trim((string)$this->input->post('cleave_type'));
        $date_text  = trim((string)$this->input->post('ddate_text'));
        $reason     = trim((string)$this->input->post('creason'));

        if (!in_array($leave_type, array('Nghỉ phép', 'Đi trễ', 'Off'))) {
            $leave_type = 'Nghỉ phép';
        }

        if ($date_text === '' || $reason === '') {
            $_SESSION['flash_error'] = 'Vui lòng nhập đầy đủ Ngày/Thời gian và Nội dung xin nghỉ!';
            redirect(base_url('index.php/do_leave'));
            return;
        }

        $code = 'NP-' . date('Ym') . '-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 4));
        $staff_name = !empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid'];

        $cfg_leave = $this->db->where('ccode', 'tele_leave_group_id')->get(Fget_ap_table('tconfig'))->row_array();
        $target_chat_id = !empty($cfg_leave['cvalue']) ? trim((string)$cfg_leave['cvalue']) : '';

        $insert_data = array(
            'ccode'         => $code,
            'nid_user'      => (int)$staff['nid'],
            'cstaff_userid' => $staff['cuserid'],
            'cstaff_name'   => $staff_name,
            'nid_dept'      => isset($staff['nid_dept']) ? (int)$staff['nid_dept'] : 0,
            'cleave_type'   => $leave_type,
            'ddate_text'    => $date_text,
            'creason'       => $reason,
            'cstatus'       => 'PENDING',
            'ctele_user_id' => !empty($staff['ctelegram_chat_id']) ? $staff['ctelegram_chat_id'] : '',
            'ctele_chat_id' => $target_chat_id,
            'ddate_created' => date('Y-m-d H:i:s')
        );
        $this->db->insert(Fget_ap_table('tleave_request'), $insert_data);
        $leave_id = (int)$this->db->insert_id();

        // Bắn thông báo sang Group Telegram Xin Nghỉ Phép kèm 2 nút duyệt cho Sếp
        if ($leave_id > 0 && !empty($target_chat_id) && function_exists('send_telegram_core')) {
            $card_text = "<b>PICOSAIGON THÔNG BÁO</b>\n"
                       . "<b>ĐƠN XIN " . strtoupper($leave_type) . "</b>\n\n"
                       . "👤 <b>Nhân sự:</b> " . htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($staff['cuserid'], ENT_QUOTES, 'UTF-8') . "</code>)\n"
                       . "🏷️ <b>Mã đơn:</b> #" . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . "\n"
                       . "📅 <b>Thời gian / Ngày:</b> " . htmlspecialchars($date_text, ENT_QUOTES, 'UTF-8') . "\n"
                       . "📝 <b>Nội dung:</b> " . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . "\n"
                       . "----------------------------------------\n"
                       . "📋 <b>Trạng thái:</b> <u>Chờ Sếp phê duyệt</u>\n"
                       . "⏰ <b>Gửi lúc:</b> " . date('d/m/Y H:i') . " (qua CMS)";

            $reply_markup = array(
                'inline_keyboard' => array(
                    array(
                        array('text' => '✅ Duyệt',   'callback_data' => 'leave_approve:' . $leave_id),
                        array('text' => '❌ Từ chối', 'callback_data' => 'leave_reject:' . $leave_id)
                    )
                )
            );

            $tele_res = @send_telegram_core($target_chat_id, $card_text, $reply_markup);
            $tele_arr = !empty($tele_res) ? json_decode($tele_res, true) : null;
            if (!empty($tele_arr['ok']) && !empty($tele_arr['result']['message_id'])) {
                $this->db->where('nid', $leave_id)->update(Fget_ap_table('tleave_request'), array(
                    'ctele_message_id' => (int)$tele_arr['result']['message_id']
                ));
            }
        }

        $_SESSION['flash_msg'] = 'Đã gửi đơn #' . $code . ' thành công! Sếp sẽ xem xét và phê duyệt sớm.';
        redirect(base_url('index.php/do_leave'));
    }
}
