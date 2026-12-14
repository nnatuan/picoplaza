<?php
declare(strict_types=1);

/**
 * Telegram Bot gửi tin nhắn duyệt (2 nút: Chấp nhận & Từ chối),
 * dùng ForceReply native ngay trong Telegram để nhập lý do rồi lưu event & gọi về server web.
 *
 * Cách dùng:
 * 1. Gửi tin nhắn (mặc định):
 *    - GET:  send_telegram.php?doc_code=HS-202612-1EBD8&doc_type=Phiếu+đăng+ký&customer=CÔNG+TY+PITC&title=Đăng+ký+làm+việc&file_url=https://...&login_url=https://...
 *    - POST: {"doc_code": "HS-202612-1EBD8", "doc_type": "...", "customer": "...", "title": "...", "file_url": "https://...", "login_url": "https://..."}
 *    - CLI:  php send_telegram.php
 *
 * 2. Nhận sự kiện bấm nút & nhập lý do qua Webhook (khi có domain HTTPS):
 *    - Đăng ký 1 lần: send_telegram.php?mode=set_webhook&url=https://your-domain.com/send_telegram.php
 *
 * 3. Test trên localhost không cần HTTPS (Polling):
 *    - Tắt webhook (nếu từng bật): send_telegram.php?mode=delete_webhook
 *    - Chạy lắng nghe liên tục:    php send_telegram.php listen
 *    - Hoặc kéo 1 lần:             send_telegram.php?mode=poll
 *
 * 4. Xem lịch sử sự kiện đã ghi nhận:
 *    - GET: send_telegram.php?mode=events
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ============================================================
// CẤU HÌNH TELEGRAM BOT
// ============================================================
$config = [
    'bot_token' => getenv('TELEGRAM_BOT_TOKEN') ?: '9152891058:AAEZjG7tB6YmjUtnGwTffcD70yXMrszdzsM',
    'chat_id'   => getenv('TELEGRAM_GROUP_ID')  ?: '-5192835438', // ID group thường bắt đầu bằng dấu - hoặc -100

    // URL server web của bạn sẽ nhận POST JSON sau khi người dùng nhập lý do
    // Ví dụ: 'https://your-web-server.com/api/telegram-approval-callback'
    'forward_callback_url' => getenv('TELEGRAM_FORWARD_CALLBACK_URL') ?: '',

    // Bắt buộc nhập lý do khi Từ chối / Chấp nhận
    'require_note_on_reject'  => true,
    'require_note_on_approve' => false,

    // Danh sách ID Telegram được phép bấm duyệt/từ chối (để rỗng [] = ai trong group cũng bấm được)
    // Ví dụ: [123456789, 987654321]
    'allowed_approver_ids' => [],

    // Tùy chọn mạng (tránh lỗi DNS / chặn api.telegram.org)
    'api_base_url' => rtrim(getenv('TELEGRAM_API_BASE_URL') ?: 'https://api.telegram.org', '/'),
    'proxy'        => getenv('TELEGRAM_PROXY') ?: '', // Ví dụ: 'http://127.0.0.1:7890' hoặc 'socks5h://127.0.0.1:1080'
    'doh_url'      => getenv('TELEGRAM_DOH_URL') !== false ? (string) getenv('TELEGRAM_DOH_URL') : 'https://1.1.1.1/dns-query',

    // Các file lưu dữ liệu cục bộ
    'event_log_file'        => __DIR__ . '/callback_events.jsonl',
    'pending_requests_file' => __DIR__ . '/pending_requests.json',
    'pending_notes_file'    => __DIR__ . '/pending_notes.json',
    'offset_file'           => __DIR__ . '/telegram_offset.txt',

    // Tùy chọn: Secret token bảo vệ Webhook (chỉ gồm chữ, số, _, -)
    'webhook_secret' => getenv('TELEGRAM_WEBHOOK_SECRET') ?: '',
];

// ============================================================
// HÀM XỬ LÝ TÙY CHỈNH KHI NGƯỜI DÙNG ĐÃ NHẬP LÝ DO XONG
// ============================================================
/**
 * Viết thêm code lưu Database (MySQL/PDO) hoặc xử lý nghiệp vụ tại đây.
 *
 * Mảng $event gồm:
 * [
 *     'event_type'       => 'approval_submitted',
 *     'action'           => 'approve' | 'reject',
 *     'action_label'     => 'Chấp nhận' | 'Từ chối',
 *     'request_id'       => 'tx_...',
 *     'note'             => 'Lý do người dùng nhập',
 *     'telegram_user_id' => 123456789,
 *     'username'         => 'kenz',
 *     'full_name'        => 'Kenz _',
 *     'chat_id'          => -5192835438,
 *     'message_id'       => 42,
 *     'submitted_at'     => '2026-12-09 16:30:00',
 * ]
 */
function onApprovalEvent(array $event): void
{
    // Ví dụ: cập nhật trạng thái trong DB theo $event['request_id'], $event['action'], $event['note'], $event['telegram_user_id']
}

// ============================================================
// HÀM TIỆN ÍCH & LƯU TRỮ
// ============================================================
function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitizeRequestId(string $rawId): string
{
    $clean = preg_replace('/[^A-Za-z0-9_-]/', '_', $rawId);
    $clean = is_string($clean) ? trim($clean, '_') : '';
    if ($clean === '') {
        $clean = 'tx_' . bin2hex(random_bytes(6));
    }
    return substr($clean, 0, 48);
}

function sendJsonResponse(array $data, int $statusCode = 200): void
{
    if (PHP_SAPI !== 'cli') {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

function readJsonStore(string $filePath): array
{
    if (!is_file($filePath)) {
        return [];
    }
    $content = @file_get_contents($filePath);
    if (!is_string($content) || trim($content) === '') {
        return [];
    }
    $decoded = json_decode($content, true);
    return is_array($decoded) ? $decoded : [];
}

function writeJsonStore(string $filePath, array $data): bool
{
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($encoded === false) {
        return false;
    }
    return @file_put_contents($filePath, $encoded, LOCK_EX) !== false;
}

function logCallbackEvent(string $logFile, array $event): bool
{
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode($event, JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        return false;
    }
    return @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
}

function telegramApiRequest(string $method, array $payload, array $config, int $timeout = 20): array
{
    $botToken = (string) ($config['bot_token'] ?? '');
    if ($botToken === '' || $botToken === 'YOUR_TELEGRAM_BOT_TOKEN') {
        return ['ok' => false, 'error' => 'Chưa cấu hình TELEGRAM_BOT_TOKEN.'];
    }

    $apiBaseUrl = rtrim((string) ($config['api_base_url'] ?? 'https://api.telegram.org'), '/');
    $proxy      = (string) ($config['proxy'] ?? '');
    $dohUrl     = (string) ($config['doh_url'] ?? '');
    $url        = "{$apiBaseUrl}/bot{$botToken}/{$method}";

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($jsonPayload === false) {
        return ['ok' => false, 'error' => 'Không thể mã hóa JSON payload.'];
    }

    if (function_exists('curl_init')) {
        $curlOptions = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
        ];

        if ($proxy !== '') {
            $curlOptions[CURLOPT_PROXY] = $proxy;
        } elseif ($dohUrl !== '' && defined('CURLOPT_DOH_URL')) {
            $curlOptions[CURLOPT_DOH_URL] = $dohUrl;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, $curlOptions);

        $response  = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'http_code' => $httpCode, 'error' => 'Lỗi cURL: ' . $curlError];
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\n",
                'content'       => $jsonPayload,
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        $httpCode = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
            $httpCode = (int) $matches[1];
        }

        if ($response === false) {
            return ['ok' => false, 'http_code' => $httpCode, 'error' => 'Không thể gửi request tới Telegram API.'];
        }
    }

    $decoded = json_decode($response, true);

    return [
        'ok'                => is_array($decoded) && !empty($decoded['ok']),
        'http_code'         => $httpCode,
        'telegram_response' => $decoded ?? $response,
    ];
}

function forwardEventToUrl(string $url, array $event): array
{
    $jsonPayload = json_encode($event, JSON_UNESCAPED_UNICODE);
    if ($jsonPayload === false) {
        return ['ok' => false, 'error' => 'Không thể mã hóa JSON sự kiện.'];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response  = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'http_code' => $httpCode, 'error' => $curlError];
        }

        return ['ok' => $httpCode >= 200 && $httpCode < 300, 'http_code' => $httpCode, 'response' => $response];
    }

    $context = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $jsonPayload,
            'timeout'       => 15,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents($url, false, $context);
    return ['ok' => $response !== false, 'response' => $response === false ? null : $response];
}

// ============================================================
// BƯỚC 1: KHI BẤM NÚT CHẤP NHẬN / TỪ CHỐI -> MỞ Ô NHẬP LÝ DO (FORCEREPLY)
// ============================================================
function handleButtonClick(array $callbackQuery, array $config): array
{
    $callbackId = (string) ($callbackQuery['id'] ?? '');
    $data       = (string) ($callbackQuery['data'] ?? '');
    $from       = is_array($callbackQuery['from'] ?? null) ? $callbackQuery['from'] : [];
    $message    = is_array($callbackQuery['message'] ?? null) ? $callbackQuery['message'] : [];

    $telegramUserId = isset($from['id']) ? (int) $from['id'] : 0;
    $username       = (string) ($from['username'] ?? '');
    $fullName       = trim(((string) ($from['first_name'] ?? '')) . ' ' . ((string) ($from['last_name'] ?? '')));
    if ($fullName === '') {
        $fullName = $username !== '' ? '@' . $username : 'ID ' . $telegramUserId;
    }

    // Tách action và request_id (hỗ trợ cả approve:<id> và approve__<id>)
    $sep       = strpos($data, '__') !== false ? '__' : ':';
    $parts     = explode($sep, $data, 2);
    $action    = $parts[0] ?? '';
    $requestId = $parts[1] ?? '';

    if ($action !== 'approve' && $action !== 'reject') {
        if ($callbackId !== '') {
            telegramApiRequest('answerCallbackQuery', [
                'callback_query_id' => $callbackId,
                'text'              => 'Dữ liệu nút không hợp lệ.',
            ], $config);
        }
        return ['ok' => false, 'error' => 'callback_data không hợp lệ.'];
    }

    // Kiểm tra quyền duyệt
    $allowedIds = array_map('intval', (array) ($config['allowed_approver_ids'] ?? []));
    if (!empty($allowedIds) && !in_array($telegramUserId, $allowedIds, true)) {
        if ($callbackId !== '') {
            telegramApiRequest('answerCallbackQuery', [
                'callback_query_id' => $callbackId,
                'text'              => "⛔ Bạn (ID: {$telegramUserId}) không có quyền duyệt yêu cầu này.",
                'show_alert'        => true,
            ], $config);
        }
        return ['ok' => false, 'authorized' => false, 'telegram_user_id' => $telegramUserId];
    }

    // Kiểm tra chống duyệt trùng
    $pendingRequests = readJsonStore((string) $config['pending_requests_file']);
    if ($requestId !== '' && isset($pendingRequests[$requestId]) && ($pendingRequests[$requestId]['status'] ?? 'pending') !== 'pending') {
        $doneBy = (string) ($pendingRequests[$requestId]['handled_by_name'] ?? 'người khác');
        if ($callbackId !== '') {
            telegramApiRequest('answerCallbackQuery', [
                'callback_query_id' => $callbackId,
                'text'              => "Yêu cầu này đã được xử lý trước đó bởi {$doneBy}.",
                'show_alert'        => true,
            ], $config);
        }
        return ['ok' => false, 'already_processed' => true, 'request_id' => $requestId];
    }

    $chatId    = $message['chat']['id'] ?? null;
    $messageId = isset($message['message_id']) ? (int) $message['message_id'] : null;
    $origText  = (string) ($message['text'] ?? '');

    if ($chatId === null) {
        return ['ok' => false, 'error' => 'Không lấy được chat_id của tin nhắn gốc.'];
    }

    $isApproved  = ($action === 'approve');
    $actionLabel = $isApproved ? 'Chấp nhận' : 'Từ chối';
    $needNote    = $isApproved ? !empty($config['require_note_on_approve']) : !empty($config['require_note_on_reject']);

    // Tắt loading trên nút bấm
    if ($callbackId !== '') {
        telegramApiRequest('answerCallbackQuery', [
            'callback_query_id' => $callbackId,
            'text'              => "Nhập lý do {$actionLabel} vào ô bên dưới nhé.",
            'show_alert'        => false,
        ], $config);
    }

    // Gửi tin nhắn kèm ForceReply để Telegram tự mở ô nhập lý do cho đúng người bấm
    $userMention = '<a href="tg://user?id=' . $telegramUserId . '">' . escapeHtml($fullName) . '</a>';
    $actionLower = $isApproved ? 'chấp nhận' : 'từ chối';
    $hintNote    = $needNote
        ? "📝 Vui lòng <b>nhập lý do {$actionLower}</b> vào ô trả lời bên dưới (bắt buộc)."
        : '📝 Vui lòng <b>nhập ghi chú</b> vào ô trả lời bên dưới (gõ <code>-</code> nếu bỏ qua ghi chú).';

    $promptText = implode("\n", [
        ($isApproved ? '✅' : '❌') . " {$userMention} đang chọn <b>{$actionLabel}</b> (Mã: <code>" . escapeHtml($requestId) . "</code>)",
        $hintNote,
        "<i>Gõ /huy để hủy thao tác.</i>",
    ]);

    $promptRes = telegramApiRequest('sendMessage', [
        'chat_id'             => $chatId,
        'text'                => $promptText,
        'parse_mode'          => 'HTML',
        'reply_to_message_id' => $messageId,
        'reply_markup'        => [
            'force_reply'             => true,
            'selective'               => true,
            'input_field_placeholder' => $isApproved ? 'Nhập ghi chú chấp nhận...' : 'Nhập lý do từ chối...',
        ],
    ], $config);

    $promptMsgId = $promptRes['telegram_response']['result']['message_id'] ?? null;
    if ($promptMsgId !== null) {
        $notesFile    = (string) $config['pending_notes_file'];
        $pendingNotes = readJsonStore($notesFile);

        // Nếu cùng người này vừa bấm trước đó trên cùng yêu cầu thì xóa prompt cũ cho gọn chat
        foreach ($pendingNotes as $oldKey => $oldItem) {
            if (
                ($oldItem['request_id'] ?? '') === $requestId
                && (int) ($oldItem['telegram_user_id'] ?? 0) === $telegramUserId
            ) {
                if (!empty($oldItem['prompt_message_id'])) {
                    telegramApiRequest('deleteMessage', [
                        'chat_id'    => $oldItem['orig_chat_id'] ?? $chatId,
                        'message_id' => (int) $oldItem['prompt_message_id'],
                    ], $config);
                }
                unset($pendingNotes[$oldKey]);
            }
        }

        $key = $chatId . ':' . $promptMsgId;
        $pendingNotes[$key] = [
            'action'            => $action,
            'request_id'        => $requestId,
            'telegram_user_id'  => $telegramUserId,
            'orig_chat_id'      => $chatId,
            'orig_message_id'   => $messageId,
            'orig_text'         => $origText,
            'prompt_message_id' => (int) $promptMsgId,
            'created_at'        => time(),
        ];
        writeJsonStore($notesFile, $pendingNotes);
    }

    return [
        'ok'           => !empty($promptRes['ok']),
        'waiting_note' => true,
        'action'       => $action,
        'request_id'   => $requestId,
        'user_id'      => $telegramUserId,
    ];
}

// ============================================================
// BƯỚC 2: KHI NGƯỜI DÙNG GỬI LÝ DO -> LƯU EVENT, SỬA TIN GỐC & GỌI SERVER WEB
// ============================================================
function handleNoteReply(array $message, array $config): ?array
{
    $replyTo = $message['reply_to_message'] ?? null;
    if (!is_array($replyTo) || empty($replyTo['message_id'])) {
        return null;
    }

    $chatId       = $message['chat']['id'] ?? null;
    $promptMsgId  = (int) $replyTo['message_id'];
    $notesFile    = (string) $config['pending_notes_file'];
    $pendingNotes = readJsonStore($notesFile);
    $key          = $chatId . ':' . $promptMsgId;

    if (!isset($pendingNotes[$key]) || !is_array($pendingNotes[$key])) {
        return null;
    }

    $pending = $pendingNotes[$key];
    $from    = is_array($message['from'] ?? null) ? $message['from'] : [];
    $fromId  = isset($from['id']) ? (int) $from['id'] : 0;

    // Chỉ nhận lý do từ đúng người đã bấm nút
    if ($fromId !== (int) ($pending['telegram_user_id'] ?? 0)) {
        return null;
    }

    $rawText   = trim((string) ($message['text'] ?? ''));
    $action    = (string) ($pending['action'] ?? '');
    $requestId = (string) ($pending['request_id'] ?? '');
    $isApprove = ($action === 'approve');

    // Hủy thao tác nếu gõ /huy
    if (strtolower($rawText) === '/huy' || strtolower($rawText) === 'huy') {
        unset($pendingNotes[$key]);
        writeJsonStore($notesFile, $pendingNotes);

        telegramApiRequest('deleteMessage', [
            'chat_id'    => $chatId,
            'message_id' => $promptMsgId,
        ], $config);

        telegramApiRequest('sendMessage', [
            'chat_id'             => $chatId,
            'text'                => 'Đã hủy thao tác duyệt.',
            'reply_to_message_id' => $message['message_id'] ?? null,
        ], $config);

        return ['ok' => true, 'canceled' => true, 'request_id' => $requestId];
    }

    $note     = ($isApprove && $rawText === '-') ? '' : $rawText;
    $needNote = $isApprove ? !empty($config['require_note_on_approve']) : !empty($config['require_note_on_reject']);

    if ($needNote && $note === '') {
        telegramApiRequest('sendMessage', [
            'chat_id'             => $chatId,
            'text'                => '⚠️ Vui lòng trả lời tin nhắn phía trên và nhập lý do hợp lệ (hoặc gõ /huy để hủy).',
            'reply_to_message_id' => $promptMsgId,
        ], $config);
        return ['ok' => false, 'error' => 'Chưa nhập lý do bắt buộc.'];
    }

    // Xóa trạng thái chờ nhập và xóa tin nhắn prompt tạm
    unset($pendingNotes[$key]);
    writeJsonStore($notesFile, $pendingNotes);

    telegramApiRequest('deleteMessage', [
        'chat_id'    => $chatId,
        'message_id' => $promptMsgId,
    ], $config);

    // Kiểm tra chống duyệt trùng
    $pendingFile     = (string) $config['pending_requests_file'];
    $pendingRequests = readJsonStore($pendingFile);
    $record          = ($requestId !== '' && isset($pendingRequests[$requestId]) && is_array($pendingRequests[$requestId]))
        ? $pendingRequests[$requestId]
        : null;

    if ($record !== null && ($record['status'] ?? 'pending') !== 'pending') {
        $doneBy = (string) ($record['handled_by_name'] ?? 'người khác');
        telegramApiRequest('sendMessage', [
            'chat_id'             => $chatId,
            'text'                => "⚠️ Yêu cầu này đã được xử lý trước đó bởi {$doneBy}.",
            'reply_to_message_id' => $message['message_id'] ?? null,
        ], $config);
        return ['ok' => false, 'already_processed' => true, 'request_id' => $requestId];
    }

    $username = (string) ($from['username'] ?? '');
    $fullName = trim(((string) ($from['first_name'] ?? '')) . ' ' . ((string) ($from['last_name'] ?? '')));
    if ($fullName === '') {
        $fullName = $username !== '' ? '@' . $username : 'ID ' . $fromId;
    }

    $actionLabel = $isApprove ? 'Chấp nhận' : 'Từ chối';
    $submittedAt = date('Y-m-d H:i:s');
    $displayTime = date('d/m/Y H:i');
    $origChatId  = $pending['orig_chat_id'] ?? $chatId;
    $origMsgId   = isset($pending['orig_message_id']) ? (int) $pending['orig_message_id'] : null;
    $origText    = (string) ($pending['orig_text'] ?? ($record['plain_text'] ?? ''));

    $event = [
        'event_type'       => 'approval_submitted',
        'action'           => $action,
        'action_label'     => $actionLabel,
        'request_id'       => $requestId,
        'note'             => $note,
        'telegram_user_id' => $fromId,
        'username'         => $username,
        'full_name'        => $fullName,
        'chat_id'          => $origChatId,
        'message_id'       => $origMsgId,
        'submitted_at'     => $submittedAt,
    ];

    // 1. Đánh dấu đã xử lý
    if ($requestId !== '') {
        if ($record === null) {
            $record = ['request_id' => $requestId];
        }
        $record['status']          = $isApprove ? 'approved' : 'rejected';
        $record['note']            = $note;
        $record['handled_by_id']   = $fromId;
        $record['handled_by_name'] = $fullName;
        $record['handled_at']      = $submittedAt;
        $pendingRequests[$requestId] = $record;
        writeJsonStore($pendingFile, $pendingRequests);
    }

    // 2. Lưu sự kiện vào file log JSONL
    $logged = logCallbackEvent((string) $config['event_log_file'], $event);

    // 3. Gọi hàm xử lý tùy chỉnh
    onApprovalEvent($event);

    // 4. Cập nhật lại tin nhắn gốc trong group kèm lý do & ID người bấm, gỡ 2 nút
    $editResult = null;
    if ($origChatId !== null && $origMsgId !== null) {
        $userMention = '<a href="tg://user?id=' . $fromId . '">' . escapeHtml($fullName) . '</a>';
        if ($username !== '') {
            $userMention .= ' (@' . escapeHtml($username) . ')';
        }

        $statusLine = $isApprove
            ? "📋 <b>Trạng thái:</b> ✅ <b>Đã chấp nhận</b> · bởi {$userMention} (<code>ID: {$fromId}</code>) · {$displayTime}"
            : "📋 <b>Trạng thái:</b> ❌ <b>Đã từ chối</b> · bởi {$userMention} (<code>ID: {$fromId}</code>) · {$displayTime}";

        if ($note !== '') {
            $noteLabel   = $isApprove ? 'Ghi chú' : 'Lý do từ chối';
            $statusLine .= "\n📝 <b>{$noteLabel}:</b> " . escapeHtml($note);
        }

        $savedHtmlText = is_array($record) ? (string) ($record['html_text'] ?? '') : '';

        if ($savedHtmlText !== '') {
            $replaced = preg_replace_callback(
                '/📋 <b>Trạng thái:<\/b> <u>.*?<\/u>/u',
                static function () use ($statusLine): string {
                    return $statusLine;
                },
                $savedHtmlText,
                1,
                $count
            );
            if ($count > 0 && is_string($replaced)) {
                $updatedText = $replaced;
            } else {
                $updatedText = $savedHtmlText . "\n\n" . $statusLine;
            }
        } elseif ($origText !== '') {
            $escapedText = escapeHtml($origText);
            $replaced    = preg_replace_callback(
                '/📋 Trạng thái: [^\n]+/u',
                static function () use ($statusLine): string {
                    return $statusLine;
                },
                $escapedText,
                1,
                $count
            );
            if ($count > 0 && is_string($replaced)) {
                $updatedText = $replaced;
            } else {
                $updatedText = $escapedText . "\n\n" . $statusLine;
            }
        } else {
            $updatedText = "Mã hồ sơ: <code>" . escapeHtml($requestId) . "</code>\n" . $statusLine;
        }

        $editResult = telegramApiRequest('editMessageText', [
            'chat_id'                  => $origChatId,
            'message_id'               => $origMsgId,
            'text'                     => $updatedText,
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true,
            'reply_markup'             => ['inline_keyboard' => []],
        ], $config);
    }

    // 5. Gọi POST JSON về server web của bạn
    $forwardResult = null;
    $forwardUrl    = trim((string) ($config['forward_callback_url'] ?? ''));
    if ($forwardUrl !== '') {
        $forwardResult = forwardEventToUrl($forwardUrl, $event);
    }

    return [
        'ok'             => true,
        'event'          => $event,
        'logged'         => $logged,
        'edit_result'    => $editResult,
        'forward_result' => $forwardResult,
    ];
}

// ============================================================
// ĐỌC DỮ LIỆU ĐẦU VÀO (GET, POST FORM, POST JSON, CLI)
// ============================================================
$rawJson = [];
$input   = [];

if (PHP_SAPI !== 'cli') {
    $rawBody = file_get_contents('php://input');
    if (is_string($rawBody) && trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            $rawJson = $decoded;
        }
    }
    $input = array_merge($_GET, $_POST, $rawJson);
} else {
    if (!empty($argv[1])) {
        $input['mode'] = (string) $argv[1];
    }
}

// ============================================================
// 1) TỰ ĐỘNG XỬ LÝ NẾU ĐÂY LÀ WEBHOOK TỪ TELEGRAM
// ============================================================
if (isset($rawJson['update_id'])) {
    $expectedSecret = (string) ($config['webhook_secret'] ?? '');
    if ($expectedSecret !== '') {
        $receivedSecret = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
        if (!hash_equals($expectedSecret, $receivedSecret)) {
            sendJsonResponse(['ok' => false, 'error' => 'Sai webhook secret token.'], 403);
            exit;
        }
    }

    if (isset($rawJson['callback_query']) && is_array($rawJson['callback_query'])) {
        sendJsonResponse(handleButtonClick($rawJson['callback_query'], $config), 200);
        exit;
    }

    if (isset($rawJson['message']) && is_array($rawJson['message'])) {
        $replyRes = handleNoteReply($rawJson['message'], $config);
        if ($replyRes !== null) {
            sendJsonResponse($replyRes, 200);
            exit;
        }
    }

    sendJsonResponse(['ok' => true, 'ignored' => true], 200);
    exit;
}

$mode = isset($input['mode']) ? strtolower(trim((string) $input['mode'])) : 'send';

// ============================================================
// 2) ĐĂNG KÝ WEBHOOK: ?mode=set_webhook&url=https://...
// ============================================================
if ($mode === 'set_webhook') {
    $webhookUrl = trim((string) ($input['url'] ?? ''));

    if ($webhookUrl === '' && PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $isHttps    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $scheme     = $isHttps ? 'https' : 'http';
        $scriptPath = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
        $webhookUrl = "{$scheme}://{$_SERVER['HTTP_HOST']}{$scriptPath}";
    }

    if ($webhookUrl === '' || strpos($webhookUrl, 'https://') !== 0) {
        sendJsonResponse([
            'ok'    => false,
            'error' => 'Telegram yêu cầu webhook phải là URL HTTPS. Ví dụ: ?mode=set_webhook&url=https://domain.com/send_telegram.php',
        ], 400);
        exit;
    }

    $payload = [
        'url'             => $webhookUrl,
        'allowed_updates' => ['message', 'callback_query'],
    ];
    if ($config['webhook_secret'] !== '') {
        $payload['secret_token'] = $config['webhook_secret'];
    }

    $result = telegramApiRequest('setWebhook', $payload, $config);
    sendJsonResponse($result, !empty($result['ok']) ? 200 : 400);
    exit;
}

// ============================================================
// 3) XÓA WEBHOOK: ?mode=delete_webhook
// ============================================================
if ($mode === 'delete_webhook') {
    $result = telegramApiRequest('deleteWebhook', ['drop_pending_updates' => false], $config);
    sendJsonResponse($result, !empty($result['ok']) ? 200 : 400);
    exit;
}

// ============================================================
// 4) KÉO SỰ KIỆN 1 LẦN (POLLING): ?mode=poll
// ============================================================
if ($mode === 'poll') {
    $offsetFile = (string) $config['offset_file'];
    $offset     = 0;
    if (is_file($offsetFile)) {
        $saved = trim((string) @file_get_contents($offsetFile));
        if (ctype_digit($saved)) {
            $offset = (int) $saved;
        }
    }

    $payload = [
        'timeout'         => 0,
        'allowed_updates' => ['message', 'callback_query'],
    ];
    if ($offset > 0) {
        $payload['offset'] = $offset;
    }

    $updatesResponse = telegramApiRequest('getUpdates', $payload, $config);
    if (empty($updatesResponse['ok'])) {
        if (($updatesResponse['http_code'] ?? 0) === 409) {
            $updatesResponse['hint'] = 'Bot đang bật Webhook nên không dùng được poll. Hãy gọi ?mode=delete_webhook trước.';
        }
        sendJsonResponse($updatesResponse, 400);
        exit;
    }

    $updates    = $updatesResponse['telegram_response']['result'] ?? [];
    $processed  = [];
    $nextOffset = $offset;

    if (is_array($updates)) {
        foreach ($updates as $update) {
            $updateId = isset($update['update_id']) ? (int) $update['update_id'] : 0;
            if ($updateId >= $nextOffset) {
                $nextOffset = $updateId + 1;
            }

            if (isset($update['callback_query']) && is_array($update['callback_query'])) {
                $processed[] = handleButtonClick($update['callback_query'], $config);
            } elseif (isset($update['message']) && is_array($update['message'])) {
                $replyRes = handleNoteReply($update['message'], $config);
                if ($replyRes !== null) {
                    $processed[] = $replyRes;
                }
            }
        }
    }

    if ($nextOffset > $offset) {
        @file_put_contents($offsetFile, (string) $nextOffset, LOCK_EX);
    }

    sendJsonResponse([
        'ok'              => true,
        'processed_count' => count($processed),
        'next_offset'     => $nextOffset,
        'results'         => $processed,
    ], 200);
    exit;
}

// ============================================================
// 5) CHẠY LẮNG NGHE LIÊN TỤC TRÊN CLI: php send_telegram.php listen
// ============================================================
if ($mode === 'listen') {
    if (PHP_SAPI !== 'cli') {
        sendJsonResponse([
            'ok'    => false,
            'error' => 'Chế độ listen chỉ chạy bằng CLI: php send_telegram.php listen',
        ], 400);
        exit;
    }

    set_time_limit(0);
    $offsetFile = (string) $config['offset_file'];
    $offset     = 0;
    if (is_file($offsetFile)) {
        $saved = trim((string) @file_get_contents($offsetFile));
        if (ctype_digit($saved)) {
            $offset = (int) $saved;
        }
    }

    echo "[Telegram Listener] Đang lắng nghe bấm nút & nhập lý do... (Ctrl+C để dừng)" . PHP_EOL;

    while (true) {
        $payload = [
            'timeout'         => 25,
            'allowed_updates' => ['message', 'callback_query'],
        ];
        if ($offset > 0) {
            $payload['offset'] = $offset;
        }

        $updatesResponse = telegramApiRequest('getUpdates', $payload, $config, 35);
        if (empty($updatesResponse['ok'])) {
            $errMsg = $updatesResponse['error']
                ?? ($updatesResponse['telegram_response']['description'] ?? 'Lỗi không xác định');
            echo "[" . date('H:i:s') . "] Lỗi getUpdates: {$errMsg}" . PHP_EOL;
            if (($updatesResponse['http_code'] ?? 0) === 409) {
                echo "Gợi ý: Bot đang bật Webhook. Hãy chạy 'php send_telegram.php delete_webhook' trước." . PHP_EOL;
                exit(1);
            }
            sleep(3);
            continue;
        }

        $updates = $updatesResponse['telegram_response']['result'] ?? [];
        if (!is_array($updates)) {
            continue;
        }

        foreach ($updates as $update) {
            $updateId = isset($update['update_id']) ? (int) $update['update_id'] : 0;
            if ($updateId >= $offset) {
                $offset = $updateId + 1;
                @file_put_contents($offsetFile, (string) $offset, LOCK_EX);
            }

            if (isset($update['callback_query']) && is_array($update['callback_query'])) {
                $res = handleButtonClick($update['callback_query'], $config);
                echo "[" . date('H:i:s') . "] Bấm nút: " . json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            } elseif (isset($update['message']) && is_array($update['message'])) {
                $res = handleNoteReply($update['message'], $config);
                if ($res !== null) {
                    echo "[" . date('H:i:s') . "] Ghi nhận: " . json_encode($res['event'] ?? $res, JSON_UNESCAPED_UNICODE) . PHP_EOL;
                }
            }
        }
    }
}

// ============================================================
// 6) XEM LỊCH SỬ SỰ KIỆN ĐÃ GHI NHẬN: ?mode=events
// ============================================================
if ($mode === 'events') {
    $logFile = (string) $config['event_log_file'];
    $events  = [];

    if (is_file($logFile)) {
        $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach (array_reverse($lines) as $line) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $events[] = $decoded;
                }
            }
        }
    }

    sendJsonResponse([
        'ok'     => true,
        'count'  => count($events),
        'events' => $events,
    ], 200);
    exit;
}

// ============================================================
// 7) MẶC ĐỊNH: GỬI TIN NHẮN CÓ 2 NÚT CHẤP NHẬN & TỪ CHỐI
// ============================================================
$chatId = (string) ($config['chat_id'] ?? '');
if ($chatId === '' || $chatId === '-1001234567890') {
    sendJsonResponse(['ok' => false, 'error' => 'Chưa cấu hình TELEGRAM_GROUP_ID.'], 400);
    exit;
}

$companyHeader = isset($input['company_header']) && $input['company_header'] !== ''
    ? (string) $input['company_header']
    : 'PICOSAIGON THÔNG BÁO';
$subHeader = isset($input['sub_header']) && $input['sub_header'] !== ''
    ? (string) $input['sub_header']
    : 'HỒ SƠ MỚI CẦN THẨM ĐỊNH';

$docType = isset($input['doc_type']) && $input['doc_type'] !== ''
    ? (string) $input['doc_type']
    : 'Phiếu đăng ký dịch vụ ngoài giờ (Mẫu TH-HTKH.10)';
$customer = isset($input['customer']) && $input['customer'] !== ''
    ? (string) $input['customer']
    : 'CÔNG TY PITC - TK01 (0942888738)';
$docCode = isset($input['doc_code']) && $input['doc_code'] !== ''
    ? (string) $input['doc_code']
    : 'HS-202612-1EBD8';
$title = isset($input['title']) && $input['title'] !== ''
    ? (string) $input['title']
    : 'Đăng ký làm việc ngoài giờ tầng 12-Cty PITC';
$fileUrl = isset($input['file_url'])
    ? trim((string) $input['file_url'])
    : 'https://picosaigon.vn/ho-so/' . rawurlencode(ltrim($docCode, '#'));
$fileLabel = isset($input['file_label']) && $input['file_label'] !== ''
    ? (string) $input['file_label']
    : 'Xem tệp hồ sơ';
$status = isset($input['status']) && $input['status'] !== ''
    ? (string) $input['status']
    : 'Chờ thẩm định';
$submittedAt = isset($input['submitted_at']) && $input['submitted_at'] !== ''
    ? (string) $input['submitted_at']
    : (isset($input['date']) && $input['date'] !== '' ? (string) $input['date'] : date('d/m/Y H:i'));
$loginUrl = isset($input['login_url'])
    ? trim((string) $input['login_url'])
    : 'https://picosaigon.vn/login';

$rawRequestId  = isset($input['request_id']) && $input['request_id'] !== ''
    ? (string) $input['request_id']
    : ltrim($docCode, '#');
$safeRequestId = sanitizeRequestId($rawRequestId);

$replyToMessageId = isset($input['reply_to_message_id']) && is_numeric($input['reply_to_message_id'])
    ? (int) $input['reply_to_message_id']
    : null;

$displayDocCode = strpos($docCode, '#') === 0 ? $docCode : '#' . $docCode;
$filePart       = $fileUrl !== ''
    ? '<a href="' . escapeHtml($fileUrl) . '">' . escapeHtml($fileLabel) . '</a>'
    : 'Không có';
$loginPart      = $loginUrl !== ''
    ? '<a href="' . escapeHtml($loginUrl) . '">tại đây</a>'
    : 'tại đây';

if (!empty($input['message'])) {
    $messageText = (string) $input['message'];
    $plainText   = strip_tags($messageText);
} else {
    $messageText = implode("\n", [
        '<b>' . escapeHtml($companyHeader) . '</b>',
        '<b>' . escapeHtml($subHeader) . '</b>',
        '',
        '📄 <b>Loại hồ sơ:</b> ' . escapeHtml($docType),
        '👤 <b>Khách hàng:</b> ' . escapeHtml($customer),
        '-----------------------------------',
        '🏷️ <b>Mã hồ sơ:</b> ' . escapeHtml($displayDocCode),
        '📌 <b>Tiêu đề:</b> ' . escapeHtml($title),
        '📎 <b>Tệp hồ sơ:</b> ' . $filePart,
        '-----------------------------------',
        '📋 <b>Trạng thái:</b> <u>' . escapeHtml($status) . '</u>',
        '⏰ <b>Thời gian nộp:</b> ' . escapeHtml($submittedAt),
        '👉 <i>Vui lòng đăng nhập ' . $loginPart . ' để theo dõi hồ sơ.</i>',
    ]);

    $plainText = strip_tags($messageText);
}

$replyMarkup = [
    'inline_keyboard' => [
        [
            ['text' => '✅ Chấp nhận', 'callback_data' => 'approve:' . $safeRequestId],
            ['text' => '❌ Từ chối',   'callback_data' => 'reject:' . $safeRequestId],
        ],
    ],
];

$payload = [
    'chat_id'                  => $chatId,
    'text'                     => $messageText,
    'parse_mode'               => 'HTML',
    'disable_web_page_preview' => true,
    'reply_markup'             => $replyMarkup,
];

if ($replyToMessageId !== null) {
    $payload['reply_to_message_id'] = $replyToMessageId;
}

$result = telegramApiRequest('sendMessage', $payload, $config);

// Lưu thông tin yêu cầu để đối chiếu, giữ nguyên định dạng HTML khi sửa tin & chống duyệt trùng
if (!empty($result['ok'])) {
    $sentMessageId   = isset($result['telegram_response']['result']['message_id'])
        ? (int) $result['telegram_response']['result']['message_id']
        : null;
    $pendingFile     = (string) $config['pending_requests_file'];
    $pendingRequests = readJsonStore($pendingFile);

    $pendingRequests[$safeRequestId] = [
        'request_id'   => $safeRequestId,
        'doc_code'     => $displayDocCode,
        'chat_id'      => $chatId,
        'message_id'   => $sentMessageId,
        'doc_type'     => $docType,
        'customer'     => $customer,
        'title'        => $title,
        'file_url'     => $fileUrl,
        'login_url'    => $loginUrl,
        'submitted_at' => $submittedAt,
        'html_text'    => $messageText,
        'plain_text'   => $plainText,
        'status'       => 'pending',
        'created_at'   => date('Y-m-d H:i:s'),
    ];
    writeJsonStore($pendingFile, $pendingRequests);
}

$result['request_id'] = $safeRequestId;

sendJsonResponse($result, !empty($result['ok']) ? 200 : 400);
