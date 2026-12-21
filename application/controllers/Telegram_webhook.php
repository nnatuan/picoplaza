<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA - Telegram Webhook Controller
 * Xử lý bấm nút "✅ Chấp nhận" / "❌ Từ chối" trực tiếp trên Telegram
 * URL Webhook: https://domain/telegram_webhook
 * =================================================================
 */

class Telegram_webhook extends CI_Controller
{
    private $bot_token = '8829107476:AAEJlU-4xdYDBffuMmNM5LDTyXN6L9VUD5A';

    function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->helper(array('url', 'ap_db', 'ap_function', 'ap_module', 'workflow'));
    }

    public function index()
    {
        $raw_input = file_get_contents('php://input');
        if (empty($raw_input)) {
            $this->json_out(array('ok' => true, 'message' => 'Telegram Webhook Ready'));
            return;
        }

        $update = json_decode($raw_input, true);
        if (!is_array($update)) {
            $this->json_out(array('ok' => true));
            return;
        }

        // Trường hợp 1: Người dùng reply tin nhắn ForceReply để nhập ghi chú duyệt / lý do từ chối
        if (!empty($update['message']['reply_to_message'])) {
            $this->handle_action_reply($update['message']);
            $this->json_out(array('ok' => true));
            return;
        }

        // Trường hợp 1b: Nhân viên nhắn cú pháp xin nghỉ phép "xin_nghi: ..."
        if (!empty($update['message']['text']) && preg_match('/^\s*xin_nghi\s*:/iu', $update['message']['text'])) {
            $this->handle_leave_command($update['message']);
            $this->json_out(array('ok' => true));
            return;
        }

        // Trường hợp 2: Người dùng bấm nút Inline Keyboard
        if (empty($update['callback_query'])) {
            $this->json_out(array('ok' => true));
            return;
        }

        $cb            = $update['callback_query'];
        $cb_id         = isset($cb['id']) ? $cb['id'] : '';
        $cb_data       = isset($cb['data']) ? trim($cb['data']) : '';
        $tele_user_id  = isset($cb['from']['id']) ? trim((string)$cb['from']['id']) : '';
        $chat_id       = isset($cb['message']['chat']['id']) ? $cb['message']['chat']['id'] : '';
        $message_id    = isset($cb['message']['message_id']) ? (int)$cb['message']['message_id'] : 0;
        $orig_text     = isset($cb['message']['text']) ? $cb['message']['text'] : '';

        // Trường hợp 2a: Duyệt / Từ chối đơn xin nghỉ phép (leave_approve:{id} | leave_reject:{id})
        if (preg_match('/^(leave_approve|leave_reject):(\d+)$/', $cb_data, $l_matches)) {
            $this->handle_leave_callback($cb, $l_matches[1], (int)$l_matches[2]);
            $this->json_out(array('ok' => true));
            return;
        }

        // Trường hợp 2b: Duyệt / Từ chối hồ sơ thẩm định (doc_approve:{submission_id}:{dept_id} | doc_reject:{submission_id}:{dept_id})
        if (!preg_match('/^(doc_approve|doc_reject):(\d+):(\d+)$/', $cb_data, $matches)) {
            $this->answer_callback($cb_id, 'Dữ liệu nút không hợp lệ (' . $cb_data . ').', true);
            $this->json_out(array('ok' => true));
            return;
        }

        $action        = $matches[1];
        $submission_id = (int)$matches[2];
        $dept_id       = (int)$matches[3];

        if (empty($tele_user_id)) {
            $this->answer_callback($cb_id, 'Không xác định được ID Telegram của bạn.', true);
            $this->json_out(array('ok' => true));
            return;
        }

        // 1. Kiểm tra nhân sự theo Telegram Chat ID
        $staff = $this->db->where('ctelegram_chat_id', $tele_user_id)
                          ->where('cstatus', '1')
                          ->where('cdel', '0')
                          ->get(Fget_ap_table('tuser'))
                          ->row_array();

        if (empty($staff)) {
            $this->answer_callback($cb_id, 'Tài khoản Telegram của bạn chưa được liên kết với nhân sự nào trên hệ thống!', true);
            $this->json_out(array('ok' => true));
            return;
        }

        // 2. Kiểm tra quyền duyệt qua Telegram (doc_reviewer + nis_tele_approve = 1, hoặc admin)
        $roles = !empty($staff['crole']) ? array_map('trim', explode(',', $staff['crole'])) : array();
        $is_admin = in_array('admin', $roles) || (!empty($staff['cisadmin']) && (int)$staff['cisadmin'] === 1);
        $is_reviewer = in_array('doc_reviewer', $roles);
        $allow_tele = !empty($staff['nis_tele_approve']) && (int)$staff['nis_tele_approve'] === 1;

        if (!$is_admin && (!$is_reviewer || !$allow_tele)) {
            $this->answer_callback($cb_id, 'Bạn chưa được cấp quyền duyệt hồ sơ trực tiếp qua Telegram!', true);
            $this->json_out(array('ok' => true));
            return;
        }

        if (!$is_admin && (int)$staff['nid_dept'] !== $dept_id) {
            $this->answer_callback($cb_id, 'Bạn không thuộc phòng ban phụ trách bước thẩm định này!', true);
            $this->json_out(array('ok' => true));
            return;
        }

        // 3. Kiểm tra trạng thái hồ sơ & bước duyệt
        $submission = get_doc_submission_by_id($submission_id);
        $step       = get_dept_step_info($submission_id, $dept_id);

        if (empty($submission) || empty($step)) {
            $this->answer_callback($cb_id, 'Không tìm thấy hồ sơ hoặc bước thẩm định.', true);
            $this->json_out(array('ok' => true));
            return;
        }

        if ($submission['cstatus'] !== 'IN_REVIEW' || $step['cstep_status'] !== 'PENDING') {
            $this->answer_callback($cb_id, 'Hồ sơ/bước này đã được xử lý trước đó, không thể duyệt lại!', true);
            if ($chat_id !== '' && $message_id > 0) {
                $this->clear_inline_keyboard($chat_id, $message_id);
            }
            $this->json_out(array('ok' => true));
            return;
        }

        // 4. Bật ForceReply yêu cầu nhập ghi chú (khi Chấp nhận) hoặc lý do (khi Từ chối)
        $staff_name = !empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid'];
        $mention_html = !empty($cb['from']['username'])
            ? '@' . htmlspecialchars($cb['from']['username'], ENT_QUOTES, 'UTF-8')
            : '<a href="tg://user?id=' . htmlspecialchars($tele_user_id, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8') . '</a>';

        $is_approve = ($action === 'doc_approve');
        $prompt_text = $is_approve
            ? "✅ <b>Chấp nhận hồ sơ #" . htmlspecialchars($submission['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n" . $mention_html . " vui lòng <b>nhập ghi chú duyệt</b> (vd: <i>ok</i>) bằng cách trả lời tin nhắn này:"
            : "❌ <b>Từ chối hồ sơ #" . htmlspecialchars($submission['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n" . $mention_html . " vui lòng <b>nhập lý do từ chối</b> bằng cách trả lời tin nhắn này:";

        $prompt_res = $this->call_telegram_api('sendMessage', array(
            'chat_id'             => $chat_id,
            'text'                => $prompt_text,
            'parse_mode'          => 'HTML',
            'reply_to_message_id' => $message_id,
            'reply_markup'        => json_encode(array(
                'force_reply' => true,
                'selective'   => true
            ))
        ));

        $prompt_arr = !empty($prompt_res) ? json_decode($prompt_res, true) : null;
        if (!empty($prompt_arr['ok']) && !empty($prompt_arr['result']['message_id'])) {
            $prompt_msg_id = (int)$prompt_arr['result']['message_id'];
            $this->save_pending_action($prompt_msg_id, array(
                'action'          => $is_approve ? 'APPROVED' : 'REJECTED',
                'submission_id'   => $submission_id,
                'dept_id'         => $dept_id,
                'staff_id'        => (int)$staff['nid'],
                'staff_name'      => $staff_name,
                'tele_user_id'    => $tele_user_id,
                'orig_chat_id'    => $chat_id,
                'orig_message_id' => $message_id,
                'orig_text'       => $orig_text
            ));
            $this->answer_callback($cb_id, $is_approve ? 'Vui lòng nhập ghi chú duyệt vào khung trả lời.' : 'Vui lòng nhập lý do từ chối vào khung trả lời.', false);
        } else {
            $this->answer_callback($cb_id, 'Không thể mở khung nhập nội dung. Vui lòng thử lại.', true);
        }

        $this->json_out(array('ok' => true));
    }

    /**
     * Xử lý tin nhắn nộp đơn xin nghỉ phép:
     * Cú pháp 1: xin_nghi: ma_nv MK, nội dung, ngày nghỉ
     * Cú pháp 2 (khi đã có Telegram Chat ID): xin_nghi: nội dung, ngày nghỉ
     */
    private function handle_leave_command($msg)
    {
        $chat_id      = isset($msg['chat']['id']) ? (string)$msg['chat']['id'] : '';
        $message_id   = isset($msg['message_id']) ? (int)$msg['message_id'] : 0;
        $tele_user_id = isset($msg['from']['id']) ? trim((string)$msg['from']['id']) : '';
        $raw_text     = trim((string)$msg['text']);
        $is_group     = isset($msg['chat']['type']) && in_array($msg['chat']['type'], array('group', 'supergroup'));

        $body = preg_replace('/^\s*xin_nghi\s*:\s*/iu', '', $raw_text);
        $parts = array_map('trim', explode(',', $body));

        $staff = null;
        $content = '';
        $date_text = '';

        // Kiểm tra phần đầu có phải "ma_nv MK" (2 từ cách nhau khoảng trắng) không
        if (count($parts) >= 3 && preg_match('/^([^\s]+)\s+([^\s]+)$/', $parts[0], $cred)) {
            $userid_input = trim($cred[1]);
            $pass_input   = trim($cred[2]);

            // Xóa ngay tin nhắn chứa mật khẩu trong group để bảo mật
            if ($is_group && $message_id > 0) {
                $this->call_telegram_api('deleteMessage', array(
                    'chat_id'    => $chat_id,
                    'message_id' => $message_id
                ));
            }

            $user_row = $this->db->where('cuserid', $userid_input)
                                 ->where('cpassword', md5($pass_input))
                                 ->where('cstatus', '1')
                                 ->where('cdel', '0')
                                 ->get(Fget_ap_table('tuser'))
                                 ->row_array();
            if (empty($user_row)) {
                $this->call_telegram_api('sendMessage', array(
                    'chat_id' => $chat_id,
                    'text'    => '⚠️ Sai mã nhân viên hoặc mật khẩu! Cú pháp đúng: <code>xin_nghi: ma_nv mat_khau, nội dung, ngày nghỉ</code>',
                    'parse_mode' => 'HTML'
                ));
                return;
            }
            $staff = $user_row;
            $date_text = array_pop($parts);
            array_shift($parts);
            $content = implode(', ', $parts);
        } elseif (!empty($tele_user_id)) {
            // Fallback nhận diện theo Telegram Chat ID cá nhân nếu không nhập ma_nv MK
            $user_row = $this->db->where('ctelegram_chat_id', $tele_user_id)
                                 ->where('cstatus', '1')
                                 ->where('cdel', '0')
                                 ->get(Fget_ap_table('tuser'))
                                 ->row_array();
            if (!empty($user_row) && count($parts) >= 2) {
                $staff = $user_row;
                $date_text = array_pop($parts);
                $content = implode(', ', $parts);
            }
        }

        if (empty($staff) || $content === '' || $date_text === '') {
            $this->call_telegram_api('sendMessage', array(
                'chat_id'    => $chat_id,
                'text'       => "⚠️ Cú pháp chưa đúng.\nVui lòng nhập: <code>xin_nghi: ma_nv mat_khau, nội dung xin nghỉ, ngày nghỉ</code>\nVí dụ: <code>xin_nghi: tuan123 123456, Xin đi trễ 1 tiếng vì kẹt xe, 19/12/2026</code>",
                'parse_mode' => 'HTML'
            ));
            return;
        }

        // Cập nhật ctelegram_chat_id nếu nhân sự chưa có
        if (empty($staff['ctelegram_chat_id']) && $tele_user_id !== '') {
            $this->db->where('nid', (int)$staff['nid'])->update(Fget_ap_table('tuser'), array('ctelegram_chat_id' => $tele_user_id));
            $staff['ctelegram_chat_id'] = $tele_user_id;
        }

        $lower_content = function_exists('mb_strtolower') ? mb_strtolower($content, 'UTF-8') : strtolower($content);
        $leave_type = 'Nghỉ phép';
        if (strpos($lower_content, 'trễ') !== false || strpos($lower_content, 'muộn') !== false) {
            $leave_type = 'Đi trễ';
        } elseif (strpos($lower_content, 'off') !== false) {
            $leave_type = 'Off';
        }

        $code = 'NP-' . date('Ym') . '-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 4));
        $staff_name = !empty($staff['cfullname']) ? $staff['cfullname'] : $staff['cuserid'];

        // Xác định Group nhận đơn xin nghỉ phép (tconfig ccode = tele_leave_group_id, fallback về chat hiện tại)
        $cfg_leave = $this->db->where('ccode', 'tele_leave_group_id')->get(Fget_ap_table('tconfig'))->row_array();
        $leave_group_id = !empty($cfg_leave['cvalue']) ? trim((string)$cfg_leave['cvalue']) : '';
        $target_chat_id = !empty($leave_group_id) ? $leave_group_id : $chat_id;

        $insert_data = array(
            'ccode'         => $code,
            'nid_user'      => (int)$staff['nid'],
            'cstaff_userid' => $staff['cuserid'],
            'cstaff_name'   => $staff_name,
            'nid_dept'      => isset($staff['nid_dept']) ? (int)$staff['nid_dept'] : 0,
            'cleave_type'   => $leave_type,
            'ddate_text'    => $date_text,
            'creason'       => $content,
            'cstatus'       => 'PENDING',
            'ctele_user_id' => !empty($staff['ctelegram_chat_id']) ? $staff['ctelegram_chat_id'] : $tele_user_id,
            'ctele_chat_id' => $target_chat_id,
            'ddate_created' => date('Y-m-d H:i:s')
        );
        $this->db->insert(Fget_ap_table('tleave_request'), $insert_data);
        $leave_id = (int)$this->db->insert_id();

        if ($leave_id <= 0) return;

        $card_text = "<b>PICOSAIGON THÔNG BÁO</b>\n"
                   . "<b>ĐƠN XIN " . strtoupper($leave_type) . "</b>\n\n"
                   . "👤 <b>Nhân sự:</b> " . htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($staff['cuserid'], ENT_QUOTES, 'UTF-8') . "</code>)\n"
                   . "🏷️ <b>Mã đơn:</b> #" . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . "\n"
                   . "📅 <b>Thời gian / Ngày:</b> " . htmlspecialchars($date_text, ENT_QUOTES, 'UTF-8') . "\n"
                   . "📝 <b>Nội dung:</b> " . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . "\n"
                   . "----------------------------------------\n"
                   . "📋 <b>Trạng thái:</b> <u>Chờ Sếp phê duyệt</u>\n"
                   . "⏰ <b>Gửi lúc:</b> " . date('d/m/Y H:i');

        $reply_markup = array(
            'inline_keyboard' => array(
                array(
                    array('text' => '✅ Duyệt',   'callback_data' => 'leave_approve:' . $leave_id),
                    array('text' => '❌ Từ chối', 'callback_data' => 'leave_reject:' . $leave_id)
                )
            )
        );

        $send_res = $this->call_telegram_api('sendMessage', array(
            'chat_id'      => $target_chat_id,
            'text'         => $card_text,
            'parse_mode'   => 'HTML',
            'reply_markup' => json_encode($reply_markup, JSON_UNESCAPED_UNICODE)
        ));
        $send_arr = !empty($send_res) ? json_decode($send_res, true) : null;
        if (!empty($send_arr['ok']) && !empty($send_arr['result']['message_id'])) {
            $this->db->where('nid', $leave_id)->update(Fget_ap_table('tleave_request'), array(
                'ctele_message_id' => (int)$send_arr['result']['message_id']
            ));
        }

        // Nếu nhân viên nhắn riêng cho Bot thì báo đã chuyển đơn vào nhóm Sếp duyệt
        if (!$is_group && $target_chat_id !== $chat_id) {
            $this->call_telegram_api('sendMessage', array(
                'chat_id'    => $chat_id,
                'text'       => "✅ Đã gửi đơn #" . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . " tới nhóm phê duyệt. Bạn sẽ nhận được thông báo khi Sếp xử lý.",
                'parse_mode' => 'HTML'
            ));
        }
    }

    /**
     * Xử lý bấm nút Duyệt / Từ chối đơn xin nghỉ phép
     */
    private function handle_leave_callback($cb, $action, $leave_id)
    {
        $cb_id        = isset($cb['id']) ? $cb['id'] : '';
        $tele_user_id = isset($cb['from']['id']) ? trim((string)$cb['from']['id']) : '';
        $chat_id      = isset($cb['message']['chat']['id']) ? $cb['message']['chat']['id'] : '';
        $message_id   = isset($cb['message']['message_id']) ? (int)$cb['message']['message_id'] : 0;
        $orig_text    = isset($cb['message']['text']) ? $cb['message']['text'] : '';

        if (empty($tele_user_id)) {
            $this->answer_callback($cb_id, 'Không xác định được ID Telegram của bạn.', true);
            return;
        }

        // Chỉ tài khoản có vai trò Quản trị viên (admin) mới được duyệt đơn xin nghỉ phép
        $approver = $this->db->where('ctelegram_chat_id', $tele_user_id)
                             ->where('cstatus', '1')
                             ->where('cdel', '0')
                             ->get(Fget_ap_table('tuser'))
                             ->row_array();

        $roles = (!empty($approver) && !empty($approver['crole'])) ? array_map('trim', explode(',', $approver['crole'])) : array();
        $is_admin = !empty($approver) && (in_array('admin', $roles) || (!empty($approver['cisadmin']) && (int)$approver['cisadmin'] === 1));

        if (!$is_admin) {
            $this->answer_callback($cb_id, 'Chỉ Quản trị viên (Sếp) mới có quyền duyệt đơn xin nghỉ phép!', true);
            return;
        }

        $leave = $this->db->where('nid', $leave_id)->get(Fget_ap_table('tleave_request'))->row_array();
        if (empty($leave) || $leave['cstatus'] !== 'PENDING') {
            $this->answer_callback($cb_id, 'Đơn xin nghỉ này đã được xử lý trước đó!', true);
            if ($chat_id !== '' && $message_id > 0) {
                $this->clear_inline_keyboard($chat_id, $message_id);
            }
            return;
        }

        $approver_name = !empty($approver['cfullname']) ? $approver['cfullname'] : $approver['cuserid'];
        $mention_html = !empty($cb['from']['username'])
            ? '@' . htmlspecialchars($cb['from']['username'], ENT_QUOTES, 'UTF-8')
            : '<a href="tg://user?id=' . htmlspecialchars($tele_user_id, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($approver_name, ENT_QUOTES, 'UTF-8') . '</a>';

        $is_approve = ($action === 'leave_approve');
        $prompt_text = $is_approve
            ? "✅ <b>Duyệt đơn #" . htmlspecialchars($leave['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n" . $mention_html . " vui lòng <b>nhập ghi chú</b> (vd: <i>ok</i>) bằng cách trả lời tin nhắn này:"
            : "❌ <b>Từ chối đơn #" . htmlspecialchars($leave['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n" . $mention_html . " vui lòng <b>nhập lý do từ chối</b> bằng cách trả lời tin nhắn này:";

        $prompt_res = $this->call_telegram_api('sendMessage', array(
            'chat_id'             => $chat_id,
            'text'                => $prompt_text,
            'parse_mode'          => 'HTML',
            'reply_to_message_id' => $message_id,
            'reply_markup'        => json_encode(array('force_reply' => true, 'selective' => true))
        ));

        $prompt_arr = !empty($prompt_res) ? json_decode($prompt_res, true) : null;
        if (!empty($prompt_arr['ok']) && !empty($prompt_arr['result']['message_id'])) {
            $this->save_pending_action((int)$prompt_arr['result']['message_id'], array(
                'kind'            => 'leave',
                'action'          => $is_approve ? 'APPROVED' : 'REJECTED',
                'leave_id'        => $leave_id,
                'staff_id'        => (int)$approver['nid'],
                'staff_name'      => $approver_name,
                'tele_user_id'    => $tele_user_id,
                'orig_chat_id'    => $chat_id,
                'orig_message_id' => $message_id,
                'orig_text'       => $orig_text
            ));
            $this->answer_callback($cb_id, $is_approve ? 'Vui lòng nhập ghi chú duyệt.' : 'Vui lòng nhập lý do từ chối.', false);
        } else {
            $this->answer_callback($cb_id, 'Không thể mở khung nhập nội dung. Vui lòng thử lại.', true);
        }
    }

    /**
     * Hoàn tất cập nhật trạng thái đơn xin nghỉ phép và thông báo lại cho người xin nghỉ
     */
    private function complete_leave_action($pending, $wf_action, $note)
    {
        $leave_id = (int)$pending['leave_id'];
        $leave = $this->db->where('nid', $leave_id)->get(Fget_ap_table('tleave_request'))->row_array();
        if (empty($leave) || $leave['cstatus'] !== 'PENDING') return;

        $this->db->where('nid', $leave_id)->update(Fget_ap_table('tleave_request'), array(
            'cstatus'        => $wf_action,
            'nid_approver'   => (int)$pending['staff_id'],
            'capprover_name' => $pending['staff_name'],
            'capprove_note'  => $note,
            'ddate_action'   => date('Y-m-d H:i:s')
        ));

        $this->clear_inline_keyboard($pending['orig_chat_id'], (int)$pending['orig_message_id']);
        $status_label = ($wf_action === 'APPROVED') ? '✅ ĐÃ DUYỆT' : '❌ ĐÃ TỪ CHỐI';
        $note_label   = ($wf_action === 'APPROVED') ? 'Ghi chú' : 'Lý do từ chối';

        if (!empty($pending['orig_text'])) {
            $new_text = htmlspecialchars($pending['orig_text'], ENT_QUOTES, 'UTF-8')
                      . "\n\n<b>" . $status_label . "</b> bởi: <b>" . htmlspecialchars($pending['staff_name'], ENT_QUOTES, 'UTF-8') . "</b> (" . date('d/m/Y H:i') . ")";
            if ($note !== '') {
                $new_text .= "\n📝 <b>" . $note_label . ":</b> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8');
            }
            $this->edit_message_text($pending['orig_chat_id'], (int)$pending['orig_message_id'], $new_text);
        }

        // Gửi thông báo kết quả tới người xin nghỉ phép
        $notify_text = "📢 <b>KẾT QUẢ ĐƠN XIN " . strtoupper($leave['cleave_type']) . " #" . htmlspecialchars($leave['ccode'], ENT_QUOTES, 'UTF-8') . "</b>\n"
                     . "• <b>Trạng thái:</b> " . $status_label . "\n"
                     . "• <b>Người xử lý:</b> " . htmlspecialchars($pending['staff_name'], ENT_QUOTES, 'UTF-8') . "\n"
                     . "• <b>Ngày/Thời gian xin:</b> " . htmlspecialchars($leave['ddate_text'], ENT_QUOTES, 'UTF-8') . "\n";
        if ($note !== '') {
            $notify_text .= "• <b>" . $note_label . ":</b> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . "\n";
        }

        $sent_private = false;
        if (!empty($leave['ctele_user_id'])) {
            $priv_res = $this->call_telegram_api('sendMessage', array(
                'chat_id'    => $leave['ctele_user_id'],
                'text'       => $notify_text,
                'parse_mode' => 'HTML'
            ));
            $priv_arr = !empty($priv_res) ? json_decode($priv_res, true) : null;
            if (!empty($priv_arr['ok'])) {
                $sent_private = true;
            }
        }

        // Nếu chưa gửi riêng được (nhân viên chưa từng /start bot), báo ngay trong nhóm kèm tag tên
        if (!$sent_private && !empty($pending['orig_chat_id'])) {
            $mention_emp = !empty($leave['ctele_user_id'])
                ? '<a href="tg://user?id=' . htmlspecialchars($leave['ctele_user_id'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($leave['cstaff_name'], ENT_QUOTES, 'UTF-8') . '</a>'
                : '<b>' . htmlspecialchars($leave['cstaff_name'], ENT_QUOTES, 'UTF-8') . '</b>';
            $this->call_telegram_api('sendMessage', array(
                'chat_id'             => $pending['orig_chat_id'],
                'text'                => $mention_emp . "\n" . $notify_text,
                'parse_mode'          => 'HTML',
                'reply_to_message_id' => (int)$pending['orig_message_id']
            ));
        }
    }

    private function handle_action_reply($msg)
    {
        $reply_to_id  = isset($msg['reply_to_message']['message_id']) ? (int)$msg['reply_to_message']['message_id'] : 0;
        $tele_user_id = isset($msg['from']['id']) ? trim((string)$msg['from']['id']) : '';
        $note         = isset($msg['text']) ? trim($msg['text']) : '';

        if ($reply_to_id <= 0 || $tele_user_id === '') return;

        $pending = $this->pop_pending_action($reply_to_id, $tele_user_id);
        if (empty($pending)) return;

        $wf_action = !empty($pending['action']) ? $pending['action'] : 'APPROVED';
        if ($wf_action === 'REJECTED' && $note === '') {
            $this->call_telegram_api('sendMessage', array(
                'chat_id'             => $pending['orig_chat_id'],
                'text'                => '⚠️ Lý do từ chối không được để trống.',
                'reply_to_message_id' => isset($msg['message_id']) ? (int)$msg['message_id'] : $pending['orig_message_id']
            ));
            return;
        }

        // Xóa tin nhắn prompt ForceReply cho gọn nhóm
        $this->call_telegram_api('deleteMessage', array(
            'chat_id'    => $pending['orig_chat_id'],
            'message_id' => $reply_to_id
        ));

        // Nếu là phản hồi duyệt/từ chối ĐƠN XIN NGHỈ PHÉP
        if (!empty($pending['kind']) && $pending['kind'] === 'leave') {
            $this->complete_leave_action($pending, $wf_action, $note);
            return;
        }

        // Gọi workflow duyệt hoặc từ chối y hệt trong CMS Admin
        $res = workflow_dept_review(
            (int)$pending['submission_id'],
            (int)$pending['dept_id'],
            (int)$pending['staff_id'],
            $wf_action,
            $note
        );

        if (!empty($res['status'])) {
            $this->clear_inline_keyboard($pending['orig_chat_id'], (int)$pending['orig_message_id']);
            if (!empty($pending['orig_text'])) {
                $status_line = ($wf_action === 'APPROVED')
                    ? "\n\n✅ <b>Đã chấp nhận bởi:</b> " . htmlspecialchars($pending['staff_name'], ENT_QUOTES, 'UTF-8') . " (qua Telegram lúc " . date('d/m/Y H:i') . ")"
                    : "\n\n❌ <b>Đã từ chối bởi:</b> " . htmlspecialchars($pending['staff_name'], ENT_QUOTES, 'UTF-8') . " (qua Telegram lúc " . date('d/m/Y H:i') . ")";
                $note_line = ($note !== '')
                    ? "\n📝 <b>" . ($wf_action === 'APPROVED' ? 'Ghi chú' : 'Lý do từ chối') . ":</b> " . htmlspecialchars($note, ENT_QUOTES, 'UTF-8')
                    : '';
                $new_text = htmlspecialchars($pending['orig_text'], ENT_QUOTES, 'UTF-8') . $status_line . $note_line;
                $this->edit_message_text($pending['orig_chat_id'], (int)$pending['orig_message_id'], $new_text);
            }
        }
    }

    private function get_pending_action_file()
    {
        return APPPATH . 'cache/tele_action_pending.json';
    }

    private function save_pending_action($prompt_msg_id, $data)
    {
        $file = $this->get_pending_action_file();
        $store = is_file($file) ? json_decode((string)@file_get_contents($file), true) : array();
        if (!is_array($store)) $store = array();
        $store[(string)$prompt_msg_id] = $data;
        if (count($store) > 200) {
            $store = array_slice($store, -100, null, true);
        }
        @file_put_contents($file, json_encode($store, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function pop_pending_action($prompt_msg_id, $tele_user_id)
    {
        $file = $this->get_pending_action_file();
        if (!is_file($file)) return null;
        $store = json_decode((string)@file_get_contents($file), true);
        if (!is_array($store) || empty($store[(string)$prompt_msg_id])) return null;

        $item = $store[(string)$prompt_msg_id];
        if ((string)$item['tele_user_id'] !== (string)$tele_user_id) return null;

        unset($store[(string)$prompt_msg_id]);
        @file_put_contents($file, json_encode($store, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $item;
    }

    private function answer_callback($callback_query_id, $text, $show_alert = false)
    {
        if (empty($callback_query_id)) return;
        $this->call_telegram_api('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text'              => $text,
            'show_alert'        => (bool)$show_alert
        ));
    }

    private function clear_inline_keyboard($chat_id, $message_id)
    {
        $this->call_telegram_api('editMessageReplyMarkup', array(
            'chat_id'      => $chat_id,
            'message_id'   => $message_id,
            'reply_markup' => json_encode(array('inline_keyboard' => array()))
        ));
    }

    private function edit_message_text($chat_id, $message_id, $html_text)
    {
        $this->call_telegram_api('editMessageText', array(
            'chat_id'                  => $chat_id,
            'message_id'               => $message_id,
            'text'                     => $html_text,
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true
        ));
    }

    private function call_telegram_api($method, $data)
    {
        $url = 'https://api.telegram.org/bot' . $this->bot_token . '/' . $method;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, TRUE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, FALSE);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        $res = @curl_exec($ch);
        @curl_close($ch);
        return $res;
    }

    private function json_out($data)
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
