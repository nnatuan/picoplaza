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
    private $bot_token = '9152891058:AAEZjG7tB6YmjUtnGwTffcD70yXMrszdzsM';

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

        // Chỉ xử lý callback có định dạng doc_approve:{submission_id}:{dept_id} hoặc doc_reject:{submission_id}:{dept_id}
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
