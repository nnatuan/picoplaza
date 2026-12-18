<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA - Document Approval & Customer Service Portal
 * Controller xử lý luồng Khách hàng nộp hồ sơ & theo dõi tiến độ
 * =================================================================
 */

class Doc_portal extends CI_Controller
{
    var $title       = 'Hồ Sơ Thẩm Định Của Tôi — PICO PLAZA';
    var $tags        = 'pico plaza, thẩm định hồ sơ, phê duyệt trực tuyến, biểu mẫu';
    var $description = 'Cổng dịch vụ tiếp nhận, thẩm định và phê duyệt hồ sơ dành cho thành viên Pico Plaza';

    function __construct()
    {
        parent::__construct();
        if (session_status() == PHP_SESSION_NONE) {
            @session_start();
        }
        $this->load->database();
        $this->load->helper(array('url', 'file', 'ap_function', 'ap_object', 'ap_html', 'ap_view_helper', 'ap_db', 'ap_module', 'workflow'));
    }

    private function check_auth()
    {
        if (!isset($_SESSION['session_nid_member']) || empty($_SESSION['session_nid_member'])) {
            $_SESSION['auth_redirect_url'] = current_url();
            redirect(base_url() . 'auth');
            exit();
        }
        return (int)$_SESSION['session_nid_member'];
    }

    function index()
    {
        $user_id = $this->check_auth();
        $member  = get_member_by_id($user_id);

        $data['title']        = $this->title;
        $data['tags']         = $this->tags;
        $data['description']  = $this->description;
        $data['menu_top']     = 'profile';
        $data['member']       = $member;

        // Lấy danh sách hồ sơ của member
        $my_submissions = get_my_doc_submissions($user_id);
        $data['my_submissions'] = $my_submissions;

        // Thống kê số liệu hồ sơ
        $stats = array(
            'total'       => count($my_submissions),
            'in_progress' => 0,
            'completed'   => 0,
            'rejected'    => 0,
            'waiting'     => 0
        );

        if (!empty($my_submissions)) {
            foreach ($my_submissions as $sub) {
                $st = strtoupper($sub['cstatus']);
                if ($st == 'COMPLETED' || $st == 'WAITING_ADMIN') {
                    $stats['completed']++;
                } elseif ($st == 'REJECTED') {
                    $stats['rejected']++;
                } else {
                    $stats['in_progress']++;
                }
            }
        }
        $data['stats'] = $stats;

        // Lấy danh mục loại hồ sơ & biểu mẫu
        $data['doc_types'] = get_all_active_doc_types();

        $this->load->view('doc_portal/index', $data);
    }

    function submit($type_id = '')
    {
        $user_id = $this->check_auth();
        $member  = get_member_by_id($user_id);

        $type_id = (int)$type_id;
        $doc_type = get_doc_type_by_id($type_id);

        // Bắt lỗi nếu POST bị server drop toàn bộ do vượt quá post_max_size
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST)) {
            $err_msg = 'Dung lượng tệp tải lên vượt quá giới hạn của máy chủ (post_max_size). Vui lòng nén file PDF hoặc tải file nhỏ hơn 15MB!';
            $this->return_submit_result(false, $err_msg, '', $type_id);
            return;
        }

        // Xử lý nộp form POST
        if ($this->input->post('action_submit_doc')) {
            $this->process_submit($user_id);
            return;
        }

        $data['title']         = 'Nộp Hồ Sơ Mới — PICO PLAZA';
        $data['tags']          = $this->tags;
        $data['description']   = $this->description;
        $data['menu_top']      = 'profile';
        $data['member']        = $member;
        $data['doc_types']     = get_all_active_doc_types();
        $data['selected_type'] = $doc_type;

        $this->load->view('doc_portal/submit', $data);
    }

    private function return_submit_result($status, $message, $redirect_url = '', $doc_type_id = 0)
    {
        $is_ajax = $this->input->is_ajax_request() 
            || $this->input->post('is_ajax') 
            || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array(
                'status'      => (bool)$status,
                'message'     => $message,
                'redirect'    => $redirect_url,
                'server_info' => array(
                    'upload_max_filesize' => ini_get('upload_max_filesize'),
                    'post_max_size'       => ini_get('post_max_size'),
                    'memory_limit'        => ini_get('memory_limit')
                )
            ));
            exit;
        }

        if ($status) {
            $_SESSION['doc_flash_success'] = $message;
            redirect($redirect_url);
        } else {
            $_SESSION['doc_flash_error'] = $message;
            redirect(base_url() . 'doc_portal/submit/' . $doc_type_id);
        }
        return;
    }

    private function process_submit($user_id)
    {
        $doc_type_id = (int)$this->input->post('nid_doc_type');
        $cust_name   = trim($this->input->post('txt_name'));
        $cust_phone  = trim($this->input->post('txt_phone'));
        $cust_email  = trim($this->input->post('txt_email'));
        $doc_title   = trim($this->input->post('txt_title'));
        $doc_note    = trim($this->input->post('txt_note'));

        if (empty($doc_type_id) || empty($cust_name) || empty($cust_phone) || empty($cust_email) || empty($doc_title)) {
            $this->return_submit_result(false, 'Vui lòng điền đầy đủ các thông tin bắt buộc (*)!', '', $doc_type_id);
            return;
        }

        // 1. Upload tệp hồ sơ chính (bắt buộc 1 tệp, dùng để đóng mộc ĐÃ DUYỆT)
        $allowed_exts  = array('pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png');
        $max_file_size = 15 * 1024 * 1024;
        $upload_dir    = './upload/documents/' . date('Ym') . '/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }

        if (!isset($_FILES['file_document']) || empty($_FILES['file_document']['name'])) {
            $this->return_submit_result(false, 'Bắt buộc tải lên Tệp Hồ Sơ Scan / Ảnh chính!', '', $doc_type_id);
            return;
        }

        $primary_file = $_FILES['file_document'];
        if (isset($primary_file['error']) && $primary_file['error'] !== UPLOAD_ERR_OK) {
            $err_code = $primary_file['error'];
            if ($err_code === UPLOAD_ERR_INI_SIZE || $err_code === UPLOAD_ERR_FORM_SIZE) {
                $err_msg = 'Tệp hồ sơ chính vượt quá dung lượng cho phép của máy chủ (tối đa 15MB)!';
            } elseif ($err_code === UPLOAD_ERR_PARTIAL) {
                $err_msg = 'Quá trình tải tệp hồ sơ chính bị gián đoạn. Vui lòng thử lại!';
            } else {
                $err_msg = 'Lỗi tải tệp hồ sơ chính lên máy chủ (Mã lỗi: ' . $err_code . ')!';
            }
            $this->return_submit_result(false, $err_msg, '', $doc_type_id);
            return;
        }

        $primary_ext = strtolower(pathinfo($primary_file['name'], PATHINFO_EXTENSION));
        if (!in_array($primary_ext, $allowed_exts)) {
            $this->return_submit_result(false, 'Tệp hồ sơ chính chỉ chấp nhận PDF, Word (DOC, DOCX), JPG, PNG!', '', $doc_type_id);
            return;
        }
        if (isset($primary_file['size']) && (int)$primary_file['size'] > $max_file_size) {
            $this->return_submit_result(false, 'Tệp hồ sơ chính vượt quá giới hạn tối đa 15MB!', '', $doc_type_id);
            return;
        }

        $primary_filename = 'doc_' . time() . '_' . rand(1000, 9999) . '.' . $primary_ext;
        if (!move_uploaded_file($primary_file['tmp_name'], $upload_dir . $primary_filename)) {
            $this->return_submit_result(false, 'Không thể lưu tệp hồ sơ chính. Vui lòng kiểm tra quyền thư mục upload!', '', $doc_type_id);
            return;
        }
        $uploaded_file_path = 'upload/documents/' . date('Ym') . '/' . $primary_filename;

        // 2. Upload hồ sơ đính kèm (không bắt buộc, tối đa 5 tệp)
        $extra_files = array();
        $max_attach  = 5;
        if (isset($_FILES['file_attachments']) && is_array($_FILES['file_attachments']['name'])) {
            $raw_att = $_FILES['file_attachments'];
            $att_items = array();
            $cnt = count($raw_att['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if ($raw_att['name'][$i] === '' && isset($raw_att['error'][$i]) && $raw_att['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $att_items[] = array(
                    'name'     => $raw_att['name'][$i],
                    'tmp_name' => isset($raw_att['tmp_name'][$i]) ? $raw_att['tmp_name'][$i] : '',
                    'error'    => isset($raw_att['error'][$i]) ? $raw_att['error'][$i] : UPLOAD_ERR_NO_FILE,
                    'size'     => isset($raw_att['size'][$i]) ? $raw_att['size'][$i] : 0
                );
            }

            if (count($att_items) > $max_attach) {
                $this->return_submit_result(false, 'Hồ sơ đính kèm chỉ được tải lên tối đa ' . $max_attach . ' tệp!', '', $doc_type_id);
                return;
            }

            foreach ($att_items as $idx => $aitem) {
                if (isset($aitem['error']) && $aitem['error'] !== UPLOAD_ERR_OK) {
                    $this->return_submit_result(false, 'Lỗi tải tệp đính kèm "' . htmlspecialchars($aitem['name']) . '"!', '', $doc_type_id);
                    return;
                }
                $aext = strtolower(pathinfo($aitem['name'], PATHINFO_EXTENSION));
                if (!in_array($aext, $allowed_exts)) {
                    $this->return_submit_result(false, 'Tệp đính kèm "' . htmlspecialchars($aitem['name']) . '" không hợp lệ (chỉ nhận PDF, Word, JPG, PNG)!', '', $doc_type_id);
                    return;
                }
                if (isset($aitem['size']) && (int)$aitem['size'] > $max_file_size) {
                    $this->return_submit_result(false, 'Tệp đính kèm "' . htmlspecialchars($aitem['name']) . '" vượt quá 15MB!', '', $doc_type_id);
                    return;
                }
                $afname = 'att_' . time() . '_' . ($idx + 1) . '_' . rand(1000, 9999) . '.' . $aext;
                if (move_uploaded_file($aitem['tmp_name'], $upload_dir . $afname)) {
                    $extra_files[] = 'upload/documents/' . date('Ym') . '/' . $afname;
                }
            }
        }

        $submit_data = array(
            'nid_user'          => $user_id,
            'nid_doc_type'      => $doc_type_id,
            'ccustomer_name'    => $cust_name,
            'ccustomer_phone'   => $cust_phone,
            'ccustomer_email'   => $cust_email,
            'ctitle'            => $doc_title,
            'cnote'             => $doc_note,
            'cfile_path'        => $uploaded_file_path,
            'cfile_attachments' => !empty($extra_files) ? json_encode($extra_files) : ''
        );

        $doc_code = workflow_submit_document($submit_data, true); // Gửi thông báo Telegram & Email ngay lập tức

        if ($doc_code) {
            $this->return_submit_result(true, 'Hồ sơ mã #' . $doc_code . ' đã được gửi thành công!', base_url('doc_portal/track/' . $doc_code), $doc_type_id);
        } else {
            $this->return_submit_result(false, 'Lỗi hệ thống trong quá trình gửi hồ sơ. Vui lòng liên hệ hỗ trợ!', '', $doc_type_id);
        }
    }

    function track($code = '')
    {
        $user_id = $this->check_auth();
        $member  = get_member_by_id($user_id);

        $code = trim($code);
        if (empty($code)) {
            $code = trim($this->input->get('code'));
        }

        if (empty($code)) {
            redirect(base_url() . 'doc_portal');
            return;
        }

        $submission = get_doc_submission_by_code($code);
        if (empty($submission)) {
            $_SESSION['doc_flash_error'] = 'Không tìm thấy hồ sơ với mã #' . htmlspecialchars($code);
            redirect(base_url() . 'doc_portal');
            return;
        }

        // Kiểm tra quyền sở hữu hồ sơ nếu hồ sơ thuộc về member khác
        if (!empty($submission['nid_user']) && (int)$submission['nid_user'] !== $user_id) {
            // Cho phép nếu email hoặc phone trùng khớp
            $cust_email = isset($member['cemail']) ? strtolower(trim($member['cemail'])) : '';
            $sub_email  = strtolower(trim($submission['ccustomer_email']));
            if ($cust_email === '' || $cust_email !== $sub_email) {
                $_SESSION['doc_flash_error'] = 'Bạn không có quyền truy cập hồ sơ này!';
                redirect(base_url() . 'doc_portal');
                return;
            }
        }

        $data['title']       = 'Tiến Độ Hồ Sơ #' . $submission['ccode'] . ' — PICO PLAZA';
        $data['tags']        = $this->tags;
        $data['description'] = $this->description;
        $data['menu_top']    = 'profile';
        $data['member']      = $member;
        $data['doc']         = $submission;
        $data['steps']       = get_doc_approval_steps($submission['nid']);
        $data['logs']        = get_doc_logs($submission['nid']);

        $this->load->view('doc_portal/track', $data);
    }

    /**
     * AJAX ngầm gửi thông báo Telegram & Email khi nộp hồ sơ thành công
     */
    function ajax_send_notifications($code = '')
    {
        // Tắt session lock sớm để không block các request khác
        if (session_status() == PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        $code = trim($code);
        if (empty($code)) {
            echo json_encode(array('status' => false, 'message' => 'Mã hồ sơ trống'));
            return;
        }

        $submission = get_doc_submission_by_code($code);
        if (empty($submission)) {
            echo json_encode(array('status' => false, 'message' => 'Hồ sơ không tồn tại'));
            return;
        }

        // Thực thi gửi thông báo Telegram & Email
        if (function_exists('workflow_notify_new_submission')) {
            workflow_notify_new_submission($submission['nid'], $submission['ccode'], $submission['ccustomer_name'], $submission['doc_type_name']);
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('status' => true, 'message' => 'Đã gửi thông báo Telegram & Email thành công', 'code' => $code));
        exit();
    }

    /**
     * Xem trực tiếp văn bản đã đóng dấu mộc đỏ (tự động đóng dấu nếu chưa có cfile_approved)
     */
    function view_approved($code = '')
    {
        $code = trim($code);
        if (empty($code)) {
            show_404();
            return;
        }

        $submission = get_doc_submission_by_code($code);
        if (empty($submission) || $submission['cstatus'] !== 'COMPLETED') {
            show_404();
            return;
        }

        // Nếu đã có bản đóng dấu trên server thì chuyển thẳng sang xem/tải file đó
        if (!empty($submission['cfile_approved'])) {
            redirect(base_url($submission['cfile_approved']));
            return;
        }

        $data['doc'] = $submission;
        $this->load->view('doc_portal/view_approved', $data);
    }

    /**
     * AJAX lưu file đã đóng dấu mộc đỏ sau khi thẩm định thông qua
     */
    function ajax_save_approved_file()
    {
        if (session_status() == PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        $code = $this->input->post('code');
        $code = trim($code);
        if (empty($code) || empty($_FILES['stamped_file']['name'])) {
            echo json_encode(array('status' => false, 'message' => 'Dữ liệu không hợp lệ'));
            return;
        }

        $submission = get_doc_submission_by_code($code);
        if (empty($submission) || $submission['cstatus'] !== 'COMPLETED') {
            echo json_encode(array('status' => false, 'message' => 'Hồ sơ chưa hoàn tất thẩm định'));
            return;
        }

        $upload_dir = './upload/documents/' . date('Ym') . '/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }

        $ext = strtolower(pathinfo($_FILES['stamped_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('pdf', 'jpg', 'jpeg', 'png'))) {
            $ext = 'pdf';
        }

        $filename = 'approved_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        $target = $upload_dir . $filename;

        if (move_uploaded_file($_FILES['stamped_file']['tmp_name'], $target)) {
            $saved_rel_path = 'upload/documents/' . date('Ym') . '/' . $filename;
            $this->load->database();
            $this->db->where('nid', (int)$submission['nid']);
            $this->db->update(Fget_ap_table('tdoc_submission'), array(
                'cfile_approved' => $saved_rel_path
            ));

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array('status' => true, 'message' => 'Đã lưu file xác nhận có đóng dấu', 'file_url' => base_url($saved_rel_path)));
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('status' => false, 'message' => 'Lỗi lưu file'));
    }
}
