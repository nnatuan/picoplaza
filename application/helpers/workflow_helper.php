<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA - Multi-Department Document Workflow Engine & Helper
 * Prefix: picoplaza_
 * =================================================================
 */

if (!function_exists('Fgenerate_doc_code')) {
    function Fgenerate_doc_code()
    {
        $prefix = 'HS-' . date('Ym') . '-';
        $rand = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 5));
        return $prefix . $rand;
    }
}

if (!function_exists('get_all_active_doc_types')) {
    function get_all_active_doc_types()
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT * FROM " . Fget_ap_table('tdoc_type') . " WHERE nstatus = 1 ORDER BY cindex ASC, nid ASC";
        return $ci->db->query($query)->result_array();
    }
}

if (!function_exists('get_doc_type_by_id')) {
    function get_doc_type_by_id($nid)
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT * FROM " . Fget_ap_table('tdoc_type') . " WHERE nid = " . (int)$nid . " LIMIT 1";
        return $ci->db->query($query)->row_array();
    }
}

if (!function_exists('get_all_departments')) {
    function get_all_departments()
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT * FROM " . Fget_ap_table('tdepartment') . " WHERE nstatus = 1 ORDER BY cindex ASC, nid ASC";
        return $ci->db->query($query)->result_array();
    }
}

if (!function_exists('get_department_by_id')) {
    function get_department_by_id($nid)
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT * FROM " . Fget_ap_table('tdepartment') . " WHERE nid = " . (int)$nid . " LIMIT 1";
        return $ci->db->query($query)->row_array();
    }
}

if (!function_exists('workflow_submit_document')) {
    function workflow_submit_document($data, $send_notify = true)
    {
        $ci =& get_instance();
        $ci->load->database();

        $doc_type = get_doc_type_by_id($data['nid_doc_type']);
        if (empty($doc_type)) {
            return false;
        }

        $code = !empty($data['ccode']) ? $data['ccode'] : Fgenerate_doc_code();
        $submission_data = array(
            'ccode'           => $code,
            'nid_user'        => isset($data['nid_user']) ? (int)$data['nid_user'] : 0,
            'nid_doc_type'    => (int)$data['nid_doc_type'],
            'ccustomer_name'  => trim($data['ccustomer_name']),
            'ccustomer_phone' => trim($data['ccustomer_phone']),
            'ccustomer_email' => trim($data['ccustomer_email']),
            'ctitle'          => trim($data['ctitle']),
            'cnote'           => isset($data['cnote']) ? trim($data['cnote']) : '',
            'cfile_path'      => $data['cfile_path'],
            'cstatus'         => 'IN_REVIEW',
            'ddate_submit'    => date('Y-m-d H:i:s')
        );
        if (!empty($data['cfile_attachments'])) {
            $submission_data['cfile_attachments'] = $data['cfile_attachments'];
        }

        $ci->db->insert(Fget_ap_table('tdoc_submission'), $submission_data);
        $submission_id = $ci->db->insert_id();

        if (!$submission_id) {
            return false;
        }

        // Tự động đảm bảo schema DB hỗ trợ cdepts_view và cpermission
        if (!$ci->db->field_exists('cdepts_view', Fget_ap_table('tdoc_type'))) {
            $ci->db->query("ALTER TABLE " . Fget_ap_table('tdoc_type') . " ADD COLUMN `cdepts_view` varchar(255) DEFAULT '' AFTER `cdepts_required`");
        }
        if (!$ci->db->field_exists('cpermission', Fget_ap_table('tdoc_approval_step'))) {
            $ci->db->query("ALTER TABLE " . Fget_ap_table('tdoc_approval_step') . " ADD COLUMN `cpermission` enum('APPROVE','VIEW') NOT NULL DEFAULT 'APPROVE' AFTER `nid_staff_user`");
        }

        // 1. Phân luồng các phòng ban có quyền DUYỆT (cdepts_required)
        $dept_approve_ids = !empty($doc_type['cdepts_required']) ? explode(',', $doc_type['cdepts_required']) : array();
        foreach ($dept_approve_ids as $dept_id) {
            $dept_id = (int)trim($dept_id);
            if ($dept_id > 0) {
                $step_data = array(
                    'nid_submission' => $submission_id,
                    'nid_dept'       => $dept_id,
                    'cpermission'    => 'APPROVE',
                    'cstep_status'   => 'PENDING'
                );
                $ci->db->insert(Fget_ap_table('tdoc_approval_step'), $step_data);
            }
        }

        // 2. Phân luồng các phòng ban CHỈ XEM (cdepts_view)
        $dept_view_ids = !empty($doc_type['cdepts_view']) ? explode(',', $doc_type['cdepts_view']) : array();
        foreach ($dept_view_ids as $dept_id) {
            $dept_id = (int)trim($dept_id);
            if ($dept_id > 0 && !in_array($dept_id, $dept_approve_ids)) {
                $step_data = array(
                    'nid_submission' => $submission_id,
                    'nid_dept'       => $dept_id,
                    'cpermission'    => 'VIEW',
                    'cstep_status'   => 'PENDING'
                );
                $ci->db->insert(Fget_ap_table('tdoc_approval_step'), $step_data);
            }
        }

        // Ghi log khởi tạo
        workflow_add_log(
            $submission_id,
            isset($data['nid_user']) ? $data['nid_user'] : 0,
            'customer',
            'SUBMIT',
            'INIT',
            'IN_REVIEW',
            'Khách hàng đã nộp hồ sơ thẩm định thành công. Đang chờ các phòng ban thẩm định.'
        );

        // Tạo bản ghi notification trong DB cho các phòng ban duyệt & xem + Admin
        $all_notify_depts = array_unique(array_merge($dept_approve_ids, $dept_view_ids));
        foreach ($all_notify_depts as $d_id) {
            $d_id = (int)trim($d_id);
            if ($d_id > 0) {
                $link = 'index.php/do_dept_review/detail/' . $submission_id . '/' . $d_id;
                create_doc_notification(
                    $submission_id,
                    $d_id,
                    'NEW_SUBMISSION',
                    'Hồ sơ thẩm định mới #' . $code,
                    'Khách hàng ' . $data['ccustomer_name'] . ' vừa nộp hồ sơ ' . $doc_type['cname'] . ' cần thẩm định.',
                    $link
                );
            }
        }
        create_doc_notification(
            $submission_id,
            0,
            'NEW_SUBMISSION',
            'Hồ sơ thẩm định mới #' . $code,
            'Khách hàng ' . $data['ccustomer_name'] . ' vừa nộp hồ sơ ' . $doc_type['cname'] . ' vào hệ thống.',
            'index.php/do_doc_submission_listview'
        );

        // Bắn thông báo Telegram & Mailjet nếu bật notify đồng bộ
        if ($send_notify) {
            workflow_notify_new_submission($submission_id, $code, $data['ccustomer_name'], $doc_type['cname']);
        }

        return $code;
    }
}

if (!function_exists('workflow_dept_review')) {
    function workflow_dept_review($submission_id, $dept_id, $staff_user_id, $action, $reason_note = '', $defer_completed_telegram = false)
    {
        $ci =& get_instance();
        $ci->load->database();

        $submission = get_doc_submission_by_id($submission_id);
        if (empty($submission) || $submission['cstatus'] !== 'IN_REVIEW') {
            return array('status' => false, 'message' => 'Hồ sơ không ở trạng thái chờ phòng ban thẩm định.');
        }

        // Kiểm tra quyền hạn của phòng ban: Nếu chỉ có quyền VIEW thì KHÔNG được duyệt/từ chối
        $current_step = get_dept_step_info($submission_id, $dept_id);
        if (!empty($current_step) && isset($current_step['cpermission']) && $current_step['cpermission'] === 'VIEW') {
            return array('status' => false, 'message' => 'Phòng ban của bạn chỉ được cấp quyền XEM hồ sơ, không được phép thao tác duyệt hoặc từ chối.');
        }

        $action = strtoupper($action);
        if (!in_array($action, array('APPROVED', 'REJECTED'))) {
            return array('status' => false, 'message' => 'Hành động không hợp lệ.');
        }

        if ($action === 'REJECTED' && empty(trim($reason_note))) {
            return array('status' => false, 'message' => 'Bắt buộc nhập lý do từ chối.');
        }

        // Cập nhật bước duyệt của phòng ban này
        $step_update = array(
            'nid_staff_user' => (int)$staff_user_id,
            'cstep_status'   => $action,
            'creason_note'   => $reason_note,
            'dtime_action'   => date('Y-m-d H:i:s')
        );
        $ci->db->where('nid_submission', (int)$submission_id);
        $ci->db->where('nid_dept', (int)$dept_id);
        $ci->db->update(Fget_ap_table('tdoc_approval_step'), $step_update);

        $dept_info = get_department_by_id($dept_id);
        $dept_name = !empty($dept_info) ? $dept_info['cname'] : 'Phòng ban #' . $dept_id;

        if ($action === 'REJECTED') {
            // Cơ chế song song độc lập: 1 phòng từ chối -> Toàn bộ hồ sơ bị REJECTED ngay lập tức
            $sub_update = array(
                'cstatus'        => 'REJECTED',
                'creject_reason' => '[' . $dept_name . '] ' . $reason_note
            );
            $ci->db->where('nid', (int)$submission_id);
            $ci->db->update(Fget_ap_table('tdoc_submission'), $sub_update);

            // Tự động đóng tất cả các bước còn đang PENDING của các phòng ban khác
            $ci->db->where('nid_submission', (int)$submission_id);
            $ci->db->where('cstep_status', 'PENDING');
            $ci->db->update(Fget_ap_table('tdoc_approval_step'), array(
                'cstep_status' => 'REJECTED',
                'creason_note' => 'Đã dừng thẩm định do [' . $dept_name . '] từ chối',
                'dtime_action' => date('Y-m-d H:i:s')
            ));

            workflow_add_log(
                $submission_id,
                $staff_user_id,
                'dept_staff',
                'DEPT_REJECT',
                'IN_REVIEW',
                'REJECTED',
                '[' . $dept_name . '] Từ chối thẩm định: ' . $reason_note
            );

            // Gửi thông báo cho khách hàng
            workflow_notify_customer_status($submission_id, 'REJECTED', $sub_update['creject_reason']);

            return array('status' => true, 'message' => 'Đã từ chối hồ sơ thành công.');
        } else {
            // Phòng ban Approved
            $approve_log_note = '[' . $dept_name . '] Đã phê duyệt bước thẩm định chuyên môn.';
            if (!empty(trim($reason_note))) {
                $approve_log_note .= ' Ghi chú: ' . trim($reason_note);
            }
            workflow_add_log(
                $submission_id,
                $staff_user_id,
                'dept_staff',
                'DEPT_APPROVE',
                'IN_REVIEW',
                'IN_REVIEW',
                $approve_log_note
            );

            // Kiểm tra xem tất cả phòng ban CÓ QUYỀN DUYỆT (cpermission = 'APPROVE') đã Approved hết chưa
            $query_steps = "SELECT * FROM " . Fget_ap_table('tdoc_approval_step') . " 
                            WHERE nid_submission = " . (int)$submission_id . " 
                            AND (cpermission = 'APPROVE' OR cpermission IS NULL OR cpermission = '')";
            $approve_steps = $ci->db->query($query_steps)->result_array();

            $all_approved = true;
            foreach ($approve_steps as $step) {
                if ($step['cstep_status'] !== 'APPROVED') {
                    $all_approved = false;
                    break;
                }
            }

            $completed_pending_telegram = false;

            if ($all_approved && count($approve_steps) > 0) {
                // Tự động chuyển trạng thái sang COMPLETED (Lược bỏ khâu Admin phê duyệt theo quy trình mới)
                $ci->db->where('nid', (int)$submission_id);
                $ci->db->update(Fget_ap_table('tdoc_submission'), array(
                    'cstatus'         => 'COMPLETED',
                    'ddate_completed' => date('Y-m-d H:i:s')
                ));

                workflow_add_log(
                    $submission_id,
                    0,
                    'system',
                    'TRANSITION_COMPLETED',
                    'IN_REVIEW',
                    'COMPLETED',
                    'Tất cả các phòng ban chức năng đã thẩm định thông qua. Hồ sơ đã hoàn tất phê duyệt.'
                );

                // Bắn thông báo hoàn tất cho khách hàng (kèm link văn bản xác nhận)
                workflow_notify_customer_status($submission_id, 'COMPLETED');

                if ($defer_completed_telegram) {
                    $completed_pending_telegram = true;
                } else {
                    if (function_exists('workflow_stamp_image_server')) {
                        workflow_stamp_image_server($submission_id);
                    }
                    workflow_notify_completed_telegram($submission_id);
                }
            }

            return array(
                'status'                     => true,
                'message'                    => 'Đã thẩm định thông qua.',
                'completed_pending_telegram' => $completed_pending_telegram
            );
        }
    }
}

if (!function_exists('workflow_admin_review')) {
    function workflow_admin_review($submission_id, $admin_user_id, $action, $reason_note = '', $approved_file = '')
    {
        $ci =& get_instance();
        $ci->load->database();

        $submission = get_doc_submission_by_id($submission_id);
        if (empty($submission) || $submission['cstatus'] !== 'WAITING_ADMIN') {
            return array('status' => false, 'message' => 'Hồ sơ chưa sẵn sàng cho cấp Admin phê duyệt.');
        }

        $action = strtoupper($action);
        if ($action === 'APPROVED') {
            $sub_update = array(
                'cstatus'         => 'COMPLETED',
                'cfile_approved'  => $approved_file,
                'cadmin_note'     => $reason_note,
                'ddate_completed' => date('Y-m-d H:i:s')
            );
            $ci->db->where('nid', (int)$submission_id);
            $ci->db->update(Fget_ap_table('tdoc_submission'), $sub_update);

            workflow_add_log(
                $submission_id,
                $admin_user_id,
                'admin',
                'ADMIN_APPROVE',
                'WAITING_ADMIN',
                'COMPLETED',
                'Admin đã phê duyệt hoàn tất hồ sơ và cấp văn bản chính thức.'
            );

            workflow_notify_customer_status($submission_id, 'COMPLETED');
            workflow_notify_view_depts_completed($submission_id);
            return array('status' => true, 'message' => 'Hồ sơ đã được phê duyệt COMPLETED thành công.');
        } else {
            if (empty(trim($reason_note))) {
                return array('status' => false, 'message' => 'Bắt buộc nhập lý do từ chối cấp quản trị.');
            }
            $sub_update = array(
                'cstatus'        => 'REJECTED',
                'creject_reason' => '[Admin Review] ' . $reason_note,
                'cadmin_note'    => $reason_note
            );
            $ci->db->where('nid', (int)$submission_id);
            $ci->db->update(Fget_ap_table('tdoc_submission'), $sub_update);

            workflow_add_log(
                $submission_id,
                $admin_user_id,
                'admin',
                'ADMIN_REJECT',
                'WAITING_ADMIN',
                'REJECTED',
                '[Admin Từ chối] ' . $reason_note
            );

            workflow_notify_customer_status($submission_id, 'REJECTED', $sub_update['creject_reason']);
            return array('status' => true, 'message' => 'Đã từ chối hồ sơ.');
        }
    }
}

if (!function_exists('workflow_admin_override')) {
    function workflow_admin_override($submission_id, $admin_user_id, $override_action, $admin_note, $approved_file = '')
    {
        $ci =& get_instance();
        $ci->load->database();

        $submission = get_doc_submission_by_id($submission_id);
        if (empty($submission)) {
            return array('status' => false, 'message' => 'Hồ sơ không tồn tại.');
        }

        if (empty(trim($admin_note))) {
            return array('status' => false, 'message' => 'Ràng buộc kiểm soát: Bắt buộc nhập Admin Note lý do can thiệp!');
        }

        $old_status = $submission['cstatus'];
        $override_action = strtoupper($override_action);

        if ($override_action === 'FORCE_APPROVE') {
            // Force Approve: Phê duyệt nhanh, bỏ qua các bước xét duyệt còn lại
            $sub_update = array(
                'cstatus'         => 'COMPLETED',
                'is_override'     => 1,
                'cadmin_note'     => $admin_note,
                'cfile_approved'  => $approved_file,
                'ddate_completed' => date('Y-m-d H:i:s')
            );
            $ci->db->where('nid', (int)$submission_id);
            $ci->db->update(Fget_ap_table('tdoc_submission'), $sub_update);

            // Cập nhật tất cả bước PENDING thành APPROVED với note can thiệp
            $ci->db->where('nid_submission', (int)$submission_id);
            $ci->db->where('cstep_status', 'PENDING');
            $ci->db->update(Fget_ap_table('tdoc_approval_step'), array(
                'cstep_status' => 'APPROVED',
                'creason_note' => '[Admin Force Approve] Bỏ qua duyệt khẩn cấp',
                'dtime_action' => date('Y-m-d H:i:s')
            ));

            workflow_add_log(
                $submission_id,
                $admin_user_id,
                'admin',
                'FORCE_APPROVE',
                $old_status,
                'COMPLETED',
                '[ADMIN OVERRIDE - FORCE APPROVE] Lý do: ' . $admin_note
            );

            workflow_notify_customer_status($submission_id, 'COMPLETED');
            workflow_notify_view_depts_completed($submission_id);
            return array('status' => true, 'message' => 'Đã thực hiện FORCE APPROVE thành công.');
        } elseif ($override_action === 'FORCE_REJECT') {
            // Force Reject: Hủy/Dừng xử lý hồ sơ lập tức ở bất kỳ giai đoạn nào
            $sub_update = array(
                'cstatus'        => 'REJECTED',
                'is_override'    => 1,
                'cadmin_note'    => $admin_note,
                'creject_reason' => '[Admin Force Reject] ' . $admin_note
            );
            $ci->db->where('nid', (int)$submission_id);
            $ci->db->update(Fget_ap_table('tdoc_submission'), $sub_update);

            workflow_add_log(
                $submission_id,
                $admin_user_id,
                'admin',
                'FORCE_REJECT',
                $old_status,
                'REJECTED',
                '[ADMIN OVERRIDE - FORCE REJECT] Lý do: ' . $admin_note
            );

            workflow_notify_customer_status($submission_id, 'REJECTED', $sub_update['creject_reason']);
            return array('status' => true, 'message' => 'Đã thực hiện FORCE REJECT hồ sơ.');
        } else {
            return array('status' => false, 'message' => 'Hành động override không hợp lệ.');
        }
    }
}

if (!function_exists('workflow_add_log')) {
    function workflow_add_log($submission_id, $user_id, $role, $action, $old_status, $new_status, $note)
    {
        $ci =& get_instance();
        $ci->load->database();

        $log_data = array(
            'nid_submission' => (int)$submission_id,
            'nid_user'       => (int)$user_id,
            'cuser_role'     => $role,
            'caction'        => $action,
            'cold_status'    => $old_status,
            'cnew_status'    => $new_status,
            'cnote'          => $note,
            'cip_address'    => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',
            'ddate_log'      => date('Y-m-d H:i:s')
        );

        $ci->db->insert(Fget_ap_table('tdoc_log'), $log_data);
    }
}

if (!function_exists('ensure_workflow_legacy_cleanup')) {
    function ensure_workflow_legacy_cleanup()
    {
        $ci =& get_instance();
        $ci->load->database();
        // 1. Tự động chuyển các hồ sơ cũ đang chờ admin duyệt sang trạng thái hoàn tất (COMPLETED)
        $waiting_rows = $ci->db->where('cstatus', 'WAITING_ADMIN')->get(Fget_ap_table('tdoc_submission'))->result_array();
        if (!empty($waiting_rows)) {
            $ci->db->query("UPDATE " . Fget_ap_table('tdoc_submission') . " SET cstatus = 'COMPLETED', ddate_completed = NOW() WHERE cstatus = 'WAITING_ADMIN'");
            foreach ($waiting_rows as $w_sub) {
                workflow_add_log(
                    $w_sub['nid'],
                    0,
                    'system',
                    'TRANSITION_COMPLETED',
                    'WAITING_ADMIN',
                    'COMPLETED',
                    'Hồ sơ đã được thông qua hoàn tất theo quy trình mới (lược bỏ khâu Admin duyệt).'
                );
                if (function_exists('workflow_notify_view_depts_completed')) {
                    workflow_notify_view_depts_completed($w_sub['nid']);
                }
            }
        }

        // 2. Tự động chuyển các hồ sơ IN_REVIEW mà tất cả các phòng ban có quyền duyệt đã phê duyệt hết
        $in_review_rows = $ci->db->where('cstatus', 'IN_REVIEW')->get(Fget_ap_table('tdoc_submission'))->result_array();
        if (!empty($in_review_rows)) {
            foreach ($in_review_rows as $sub) {
                $steps = $ci->db->where('nid_submission', (int)$sub['nid'])->get(Fget_ap_table('tdoc_approval_step'))->result_array();
                if (empty($steps)) continue;

                $need_count = 0;
                $approved_count = 0;
                $has_reject = false;

                foreach ($steps as $st) {
                    if ($st['cstep_status'] === 'REJECTED') {
                        $has_reject = true;
                        break;
                    }
                    if (!isset($st['cpermission']) || $st['cpermission'] !== 'VIEW') {
                        $need_count++;
                        if ($st['cstep_status'] === 'APPROVED') {
                            $approved_count++;
                        }
                    }
                }

                if (!$has_reject && $need_count > 0 && $approved_count === $need_count) {
                    $ci->db->where('nid', (int)$sub['nid'])->update(Fget_ap_table('tdoc_submission'), array(
                        'cstatus'         => 'COMPLETED',
                        'ddate_completed' => !empty($sub['ddate_completed']) ? $sub['ddate_completed'] : date('Y-m-d H:i:s')
                    ));

                    workflow_add_log(
                        $sub['nid'],
                        0,
                        'system',
                        'TRANSITION_COMPLETED',
                        'IN_REVIEW',
                        'COMPLETED',
                        'Hồ sơ đã được phê duyệt thông qua hoàn tất bởi các phòng ban chuyên môn.'
                    );

                    if (function_exists('workflow_notify_view_depts_completed')) {
                        workflow_notify_view_depts_completed($sub['nid']);
                    }
                }
            }
        }
    }
}

if (!function_exists('get_doc_submission_by_id')) {
    function get_doc_submission_by_id($nid)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_workflow_legacy_cleanup();
        $query = "SELECT s.*, t.cname as doc_type_name, t.ccode as doc_type_code 
                  FROM " . Fget_ap_table('tdoc_submission') . " s
                  LEFT JOIN " . Fget_ap_table('tdoc_type') . " t ON s.nid_doc_type = t.nid
                  WHERE s.nid = " . (int)$nid . " LIMIT 1";
        return $ci->db->query($query)->row_array();
    }
}

if (!function_exists('get_doc_submission_by_code')) {
    function get_doc_submission_by_code($code)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_workflow_legacy_cleanup();
        $query = "SELECT s.*, t.cname as doc_type_name, t.ccode as doc_type_code 
                  FROM " . Fget_ap_table('tdoc_submission') . " s
                  LEFT JOIN " . Fget_ap_table('tdoc_type') . " t ON s.nid_doc_type = t.nid
                  WHERE s.ccode = " . $ci->db->escape(trim($code)) . " LIMIT 1";
        return $ci->db->query($query)->row_array();
    }
}

if (!function_exists('get_doc_approval_steps')) {
    function get_doc_approval_steps($submission_id)
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT step.*, d.cname as dept_name, d.ccode as dept_code, d.ctelegram_group_id, u.cfullname as staff_name, u.cuserid as staff_username
                  FROM " . Fget_ap_table('tdoc_approval_step') . " step
                  LEFT JOIN " . Fget_ap_table('tdepartment') . " d ON step.nid_dept = d.nid
                  LEFT JOIN " . Fget_ap_table('tuser') . " u ON step.nid_staff_user = u.nid
                  WHERE step.nid_submission = " . (int)$submission_id . "
                  ORDER BY d.cindex ASC, step.nid ASC";
        return $ci->db->query($query)->result_array();
    }
}

if (!function_exists('get_doc_logs')) {
    function get_doc_logs($submission_id)
    {
        $ci =& get_instance();
        $ci->load->database();
        $query = "SELECT * FROM " . Fget_ap_table('tdoc_log') . " WHERE nid_submission = " . (int)$submission_id . " ORDER BY nid ASC";
        return $ci->db->query($query)->result_array();
    }
}

if (!function_exists('workflow_notify_new_submission')) {
    function workflow_notify_new_submission($submission_id, $code = '', $customer_name = '', $type_name = '')
    {
        $ci =& get_instance();
        $ci->load->database();

        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub)) return;

        // Đảm bảo helper gửi Telegram & Email được nạp
        if (!function_exists('send_telegram_core') || !function_exists('send_mail_mailjet')) {
            $ci->load->helper('ap_module');
        }
        if (!function_exists('send_telegram_core') || !function_exists('send_mail_mailjet')) {
            $ci->load->helper('ap_object');
        }

        $admin_url = (strpos(base_url(), '/admin') !== false) ? rtrim(base_url(), '/') : rtrim(base_url(), '/') . '/admin';
        
        // Kiểm tra cấu hình bật gửi Telegram (Config nid = 25)
        // Hỗ trợ: Nếu config = 1 (hoặc theo cấu hình nếu = 0 theo yêu cầu bật gửi)
        $tele_config = function_exists('get_value_by_config') ? get_value_by_config(25) : (function_exists('get_config_value') ? get_config_value(25) : '1');
        $tele_config = trim((string)$tele_config);
        
        // Cho phép gửi Telegram khi config nid=25 được thiết lập (hỗ trợ cả 0 và 1)
        $is_telegram_enabled = ($tele_config === '1' || $tele_config === '0' || $tele_config === '');

        // 1. GỬI THÔNG BÁO TỚI NHÓM TELEGRAM CỦA CÁC PHÒNG BAN CÓ QUYỀN DUYỆT (APPROVE)
        // Những phòng ban CHỈ XEM (VIEW) sẽ KHÔNG gửi thông báo ở bước khách nộp hồ sơ
        $steps = get_doc_approval_steps($submission_id);
        if (!empty($steps)) {
            $sent_groups = array();
            foreach ($steps as $step) {
                // Chỉ gửi cho phòng ban có quyền Duyệt (APPROVE), bỏ qua phòng ban chỉ xem (VIEW)
                $perm = !empty($step['cpermission']) ? strtoupper(trim($step['cpermission'])) : 'APPROVE';
                if ($perm === 'VIEW') {
                    continue;
                }

                $group_id = !empty($step['ctelegram_group_id']) ? trim($step['ctelegram_group_id']) : '';
                if (empty($group_id) || in_array($group_id, $sent_groups)) continue;
                $sent_groups[] = $group_id;

                $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
                $frontend_base = rtrim($frontend_base, '/') . '/';
                $file_url = '';
                if (!empty($sub['cfile_path'])) {
                    $file_url = (strpos($sub['cfile_path'], 'http://') === 0 || strpos($sub['cfile_path'], 'https://') === 0) 
                        ? $sub['cfile_path'] 
                        : $frontend_base . ltrim($sub['cfile_path'], '/');
                }

                $dept_msg = "<b>PICOSAIGON THÔNG BÁO</b>\n";
                $dept_msg .= "<b>HỒ SƠ MỚI CẦN THẨM ĐỊNH</b>\n\n";
                $dept_msg .= "📄 <b>Loại hồ sơ:</b> " . htmlspecialchars($sub['doc_type_name'], ENT_QUOTES, 'UTF-8') . "\n";
                $dept_msg .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($sub['ccustomer_name'], ENT_QUOTES, 'UTF-8') . (!empty($sub['ccustomer_phone']) ? " (" . htmlspecialchars($sub['ccustomer_phone'], ENT_QUOTES, 'UTF-8') . ")" : "") . "\n";
                $dept_msg .= "----------------------------------------\n";
                $dept_msg .= "🏷️ <b>Mã hồ sơ:</b> #" . htmlspecialchars($sub['ccode'], ENT_QUOTES, 'UTF-8') . "\n";
                $dept_msg .= "📌 <b>Tiêu đề:</b> " . htmlspecialchars($sub['ctitle'], ENT_QUOTES, 'UTF-8') . "\n";
                $dept_msg .= build_telegram_files_line($sub, $frontend_base, false);
                $dept_msg .= "----------------------------------------\n";
                $dept_msg .= "📋 <b>Trạng thái:</b> <u>Chờ thẩm định</u>\n";
                $dept_msg .= "⏰ <b>Thời gian nộp:</b> " . date('d/m/Y H:i', strtotime($sub['ddate_submit'])) . "\n";
                $dept_msg .= "👉 <i>Vui lòng đăng nhập <a href=\"" . htmlspecialchars($admin_url, ENT_QUOTES, 'UTF-8') . "\">tại đây</a> để theo dõi hồ sơ.</i>";

                $reply_markup = array(
                    'inline_keyboard' => array(
                        array(
                            array('text' => '✅ Chấp nhận', 'callback_data' => 'doc_approve:' . (int)$submission_id . ':' . (int)$step['nid_dept']),
                            array('text' => '❌ Từ chối',   'callback_data' => 'doc_reject:' . (int)$submission_id . ':' . (int)$step['nid_dept'])
                        )
                    )
                );

                if ($is_telegram_enabled && function_exists('send_telegram_core')) {
                    send_telegram_core($group_id, $dept_msg, $reply_markup);
                }
            }
        }

        // 2. GỬI THÔNG BÁO VÀO NHÓM BAN QUẢN TRỊ / ADMIN
        if ($is_telegram_enabled && function_exists('send_telegram_core')) {
            $admin_group_raw = function_exists('get_value_by_config') ? get_value_by_config(24) : (function_exists('get_config_value') ? get_config_value(24) : '');
            if (!empty($admin_group_raw)) {
                $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
                $frontend_base = rtrim($frontend_base, '/') . '/';
                $file_url = '';
                if (!empty($sub['cfile_path'])) {
                    $file_url = (strpos($sub['cfile_path'], 'http://') === 0 || strpos($sub['cfile_path'], 'https://') === 0) 
                        ? $sub['cfile_path'] 
                        : $frontend_base . ltrim($sub['cfile_path'], '/');
                }

                $admin_msg = "<b>PICOSAIGON THÔNG BÁO</b>\n";
                $admin_msg .= "<b>HỒ SƠ MỚI CẦN THẨM ĐỊNH</b>\n\n";
                $admin_msg .= "📄 <b>Loại hồ sơ:</b> " . htmlspecialchars($sub['doc_type_name'], ENT_QUOTES, 'UTF-8') . "\n";
                $admin_msg .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($sub['ccustomer_name'], ENT_QUOTES, 'UTF-8') . (!empty($sub['ccustomer_phone']) ? " (" . htmlspecialchars($sub['ccustomer_phone'], ENT_QUOTES, 'UTF-8') . ")" : "") . "\n";
                $admin_msg .= "----------------------------------------\n";
                $admin_msg .= "🏷️ <b>Mã hồ sơ:</b> #" . htmlspecialchars($sub['ccode'], ENT_QUOTES, 'UTF-8') . "\n";
                $admin_msg .= "📌 <b>Tiêu đề:</b> " . htmlspecialchars($sub['ctitle'], ENT_QUOTES, 'UTF-8') . "\n";
                $admin_msg .= build_telegram_files_line($sub, $frontend_base, false);
                $admin_msg .= "----------------------------------------\n";
                $admin_msg .= "📋 <b>Trạng thái:</b> <u>Chờ thẩm định</u>\n";
                $admin_msg .= "⏰ <b>Thời gian nộp:</b> " . date('d/m/Y H:i', strtotime($sub['ddate_submit'])) . "\n";
                $admin_msg .= "👉 <i>Vui lòng đăng nhập <a href=\"" . htmlspecialchars($admin_url, ENT_QUOTES, 'UTF-8') . "\">tại đây</a> để theo dõi hồ sơ.</i>";

                $admin_groups = explode(';', $admin_group_raw);
                $sent_admin_groups = array();
                foreach ($admin_groups as $ag_id) {
                    $ag_id = trim($ag_id);
                    if (!empty($ag_id) && !in_array($ag_id, $sent_admin_groups)) {
                        $sent_admin_groups[] = $ag_id;
                        send_telegram_core($ag_id, $admin_msg);
                    }
                }
            }
        }

        // 3. GỬI EMAIL XÁC NHẬN TIẾP NHẬN HỒ SƠ CHO KHÁCH HÀNG (TIMEOUT NHANH 2s - KHÔNG NGHẼN)
        if (!empty($sub['ccustomer_email']) && function_exists('send_mail_mailjet')) {
            $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
            $frontend_base = rtrim($frontend_base, '/') . '/';
            $portal_track_url = $frontend_base . 'doc_portal/track/' . $sub['ccode'];

            $subject = '[PICO PLAZA] Tiếp nhận hồ sơ #' . $sub['ccode'] . ' thành công';

            $content = "Kính gửi Quý khách <strong>" . htmlspecialchars($sub['ccustomer_name']) . "</strong>,<br><br>";
            $content .= "Hệ thống PICO PLAZA xin thông báo: Hồ sơ thẩm định của Quý khách đã được tiếp nhận thành công vào hệ thống và đang được các phòng ban chức năng tiến hành thẩm định.<br><br>";
            $content .= "📋 <strong>THÔNG TIN HỒ SƠ:</strong><br>";
            $content .= "• <strong>Mã hồ sơ:</strong> <strong style='color:#ea580c;'>#" . htmlspecialchars($sub['ccode']) . "</strong><br>";
            $content .= "• <strong>Loại hồ sơ:</strong> " . htmlspecialchars($sub['doc_type_name']) . "<br>";
            $content .= "• <strong>Tiêu đề:</strong> " . htmlspecialchars($sub['ctitle']) . "<br>";
            $content .= "• <strong>Thời gian tiếp nhận:</strong> " . date('d/m/Y H:i', strtotime($sub['ddate_submit'])) . "<br>";
            $content .= "• <strong>Trạng thái:</strong> <span style='color:#0284c7; font-weight:bold;'>Đang thẩm định song song</span><br><br>";
            $content .= "Để theo dõi vui lòng <a href='" . $portal_track_url . "' style='color:#ea580c; font-weight:bold; text-decoration:underline;'>truy cập portal tại đây</a> để biết thông tin chi tiết.<br><br>";
            $content .= "Trân trọng,<br><strong>Ban Quản Lý PICO PLAZA</strong>";

            $receiver = array(array('cemail' => $sub['ccustomer_email'], 'cfullname' => $sub['ccustomer_name']));
            @send_mail_mailjet($receiver, $subject, $content);
        }
    }
}

if (!function_exists('workflow_stamp_image_server')) {
    /**
     * Đóng dấu mộc đỏ "★ ĐÃ DUYỆT ★" bằng PHP GD cho tệp ảnh (JPG/PNG) ngay trên server
     * (Hữu ích khi duyệt qua Telegram Webhook mà không có trình duyệt)
     */
    function workflow_stamp_image_server($submission_id)
    {
        $ci =& get_instance();
        $ci->load->database();

        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub) || !empty($sub['cfile_approved']) || empty($sub['cfile_path'])) {
            return false;
        }
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }

        $rel_path = ltrim($sub['cfile_path'], '/');
        $abs_path = FCPATH . $rel_path;
        if (!is_file($abs_path)) {
            $abs_path = FCPATH . '../' . $rel_path;
        }
        if (!is_file($abs_path)) {
            return false;
        }

        $ext = strtolower(pathinfo($abs_path, PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png'))) {
            return false;
        }

        $img = ($ext === 'png') ? @imagecreatefrompng($abs_path) : @imagecreatefromjpeg($abs_path);
        if (!$img) return false;

        $w = imagesx($img);
        $h = imagesy($img);
        $stampW = (int)max(200, min($w * 0.24, 380));
        $stampH = (int)round($stampW * (110 / 260));
        $marginX = (int)round($w * 0.02);
        $marginY = (int)round($h * 0.015);
        $x1 = max(5, $w - $stampW - $marginX);
        $y1 = max(5, $marginY);
        $x2 = $x1 + $stampW;
        $y2 = $y1 + $stampH;

        $bg   = imagecolorallocatealpha($img, 254, 242, 242, 45);
        $red  = imagecolorallocate($img, 197, 34, 31);
        imagefilledrectangle($img, $x1, $y1, $x2, $y2, $bg);
        imagesetthickness($img, 3);
        imagerectangle($img, $x1, $y1, $x2, $y2, $red);
        imagesetthickness($img, 1);
        imagerectangle($img, $x1 + 5, $y1 + 5, $x2 - 5, $y2 - 5, $red);

        $approved_date = !empty($sub['ddate_completed']) ? date('d/m/Y', strtotime($sub['ddate_completed'])) : date('d/m/Y');
        $line1 = 'BAN QUAN LY PICO PLAZA';
        $line2 = '* DA DUYET *';
        $line3 = '#' . $sub['ccode'] . ' - ' . $approved_date;

        imagestring($img, 3, $x1 + (int)(($stampW - strlen($line1) * 7) / 2), $y1 + (int)($stampH * 0.16), $line1, $red);
        imagestring($img, 5, $x1 + (int)(($stampW - strlen($line2) * 9) / 2), $y1 + (int)($stampH * 0.42), $line2, $red);
        imagestring($img, 2, $x1 + (int)(($stampW - strlen($line3) * 6) / 2), $y1 + (int)($stampH * 0.72), $line3, $red);

        $save_dir_rel = 'upload/documents/' . date('Ym') . '/';
        $save_dir_abs = is_dir(FCPATH . 'upload') ? (FCPATH . $save_dir_rel) : (FCPATH . '../' . $save_dir_rel);
        if (!is_dir($save_dir_abs)) {
            @mkdir($save_dir_abs, 0777, true);
        }

        $new_name = 'approved_' . time() . '_' . rand(1000, 9999) . '.jpg';
        if (@imagejpeg($img, $save_dir_abs . $new_name, 95)) {
            @imagedestroy($img);
            $saved_rel = $save_dir_rel . $new_name;
            $ci->db->where('nid', (int)$submission_id)->update(Fget_ap_table('tdoc_submission'), array(
                'cfile_approved' => $saved_rel
            ));
            return $saved_rel;
        }
        @imagedestroy($img);
        return false;
    }
}

if (!function_exists('get_doc_submission_files')) {
    /**
     * Lấy toàn bộ danh sách tệp đính kèm của hồ sơ (tối đa 3 tệp: tệp chính + tệp bổ sung)
     */
    function get_doc_submission_files($submission, $prefer_approved_primary = false)
    {
        $files = array();
        if (empty($submission)) return $files;

        $primary = ($prefer_approved_primary && !empty($submission['cfile_approved']))
            ? $submission['cfile_approved']
            : (!empty($submission['cfile_path']) ? $submission['cfile_path'] : '');
        if (!empty($primary)) {
            $files[] = $primary;
        }

        if (!empty($submission['cfile_attachments'])) {
            $decoded = json_decode($submission['cfile_attachments'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $fp) {
                    $fp = trim((string)$fp);
                    if (!empty($fp) && !in_array($fp, $files)) {
                        $files[] = $fp;
                    }
                }
            }
        }
        return $files;
    }
}

if (!function_exists('build_telegram_files_line')) {
    function build_telegram_files_line($submission, $frontend_base, $prefer_approved_primary = false)
    {
        $files = get_doc_submission_files($submission, $prefer_approved_primary);
        if (empty($files)) return '';

        $links = array();
        foreach ($files as $idx => $fp) {
            if ($idx === 0 && $prefer_approved_primary && empty($submission['cfile_approved']) && !empty($submission['ccode'])) {
                $p_ext = strtolower(pathinfo($fp, PATHINFO_EXTENSION));
                if ($p_ext === 'pdf') {
                    $url = $frontend_base . 'doc_portal/view_approved/' . rawurlencode($submission['ccode']);
                } else {
                    $url = (strpos($fp, 'http://') === 0 || strpos($fp, 'https://') === 0)
                        ? $fp
                        : $frontend_base . ltrim($fp, '/');
                }
            } else {
                $url = (strpos($fp, 'http://') === 0 || strpos($fp, 'https://') === 0)
                    ? $fp
                    : $frontend_base . ltrim($fp, '/');
            }
            $label = (count($files) === 1) ? 'Xem tệp hồ sơ' : ('Tệp ' . ($idx + 1));
            $links[] = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
        }

        if (count($files) === 1) {
            return "📎 <b>Tệp hồ sơ:</b> " . $links[0] . "\n";
        }
        return "📎 <b>Tệp hồ sơ (" . count($files) . " tệp):</b> " . implode(' | ', $links) . "\n";
    }
}

if (!function_exists('get_doc_approval_notes')) {
    /**
     * Lấy danh sách ghi chú của các người duyệt đã phê duyệt hồ sơ (chỉ trả về các bước có ghi chú)
     */
    function get_doc_approval_notes($submission_id)
    {
        $steps = get_doc_approval_steps($submission_id);
        $notes = array();
        if (!empty($steps)) {
            foreach ($steps as $st) {
                if (isset($st['cpermission']) && $st['cpermission'] === 'VIEW') {
                    continue;
                }
                if ($st['cstep_status'] === 'APPROVED' && !empty($st['creason_note'])) {
                    $note_text = trim($st['creason_note']);
                    if ($note_text === '') continue;
                    $reviewer = !empty($st['staff_name']) ? trim($st['staff_name'])
                        : (!empty($st['staff_username']) ? trim($st['staff_username'])
                        : (!empty($st['dept_name']) ? trim($st['dept_name']) : 'Người duyệt'));
                    $notes[] = array(
                        'reviewer' => $reviewer,
                        'dept'     => !empty($st['dept_name']) ? trim($st['dept_name']) : '',
                        'note'     => $note_text
                    );
                }
            }
        }
        return $notes;
    }
}

if (!function_exists('workflow_notify_completed_telegram')) {
    /**
     * Gửi thông báo Telegram hoàn tất phê duyệt (ưu tiên file đã đóng dấu mộc đỏ cfile_approved)
     * tới cả nhóm Ban Quản Trị / Admin (config 24) và TẤT CẢ các phòng ban tham gia (APPROVE + VIEW), chống trùng lặp nhóm.
     */
    function workflow_notify_completed_telegram($submission_id)
    {
        $ci =& get_instance();
        $ci->load->database();

        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub)) return false;

        if (!function_exists('send_telegram_core')) {
            $ci->load->helper('ap_module');
        }
        if (!function_exists('send_telegram_core')) {
            $ci->load->helper('ap_object');
        }
        if (!function_exists('send_telegram_core')) {
            return false;
        }

        $admin_url = (strpos(base_url(), '/admin') !== false) ? rtrim(base_url(), '/') : rtrim(base_url(), '/') . '/admin';
        $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
        $frontend_base = rtrim($frontend_base, '/') . '/';

        // Ưu tiên tệp đã có con dấu mộc đỏ nếu đã được lưu
        $file_to_send = !empty($sub['cfile_approved']) ? $sub['cfile_approved'] : (!empty($sub['cfile_path']) ? $sub['cfile_path'] : '');
        $file_url = '';
        if (!empty($file_to_send)) {
            $file_url = (strpos($file_to_send, 'http://') === 0 || strpos($file_to_send, 'https://') === 0)
                ? $file_to_send
                : $frontend_base . ltrim($file_to_send, '/');
        }
        $complete_time = !empty($sub['ddate_completed']) ? date('d/m/Y H:i', strtotime($sub['ddate_completed'])) : date('d/m/Y H:i');

        $msg = "<b>PICOSAIGON THÔNG BÁO</b>\n";
        $msg .= "<b>HỒ SƠ ĐÃ ĐƯỢC DUYỆT HOÀN TẤT</b>\n\n";
        $msg .= "📄 <b>Loại hồ sơ:</b> " . htmlspecialchars($sub['doc_type_name'], ENT_QUOTES, 'UTF-8') . "\n";
        $msg .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($sub['ccustomer_name'], ENT_QUOTES, 'UTF-8') . (!empty($sub['ccustomer_phone']) ? " (" . htmlspecialchars($sub['ccustomer_phone'], ENT_QUOTES, 'UTF-8') . ")" : "") . "\n";
        $msg .= "----------------------------------------\n";
        $msg .= "🏷️ <b>Mã hồ sơ:</b> #" . htmlspecialchars($sub['ccode'], ENT_QUOTES, 'UTF-8') . "\n";
        $msg .= "📌 <b>Tiêu đề:</b> " . htmlspecialchars($sub['ctitle'], ENT_QUOTES, 'UTF-8') . "\n";
        $msg .= build_telegram_files_line($sub, $frontend_base, true);
        $msg .= "----------------------------------------\n";
        $msg .= "📋 <b>Trạng thái:</b> <u>ĐÃ HOÀN TẤT THẨM ĐỊNH</u>\n";
        $approval_notes = function_exists('get_doc_approval_notes') ? get_doc_approval_notes($submission_id) : array();
        if (!empty($approval_notes)) {
            foreach ($approval_notes as $an) {
                $msg .= "📝 <b>" . htmlspecialchars($an['reviewer'], ENT_QUOTES, 'UTF-8') . " ghi chú:</b> " . htmlspecialchars($an['note'], ENT_QUOTES, 'UTF-8') . "\n";
            }
        }
        $msg .= "⏰ <b>Thời gian hoàn tất:</b> " . $complete_time . "\n";
        $msg .= "👉 <i>Vui lòng đăng nhập <a href=\"" . htmlspecialchars($admin_url, ENT_QUOTES, 'UTF-8') . "\">tại đây</a> để theo dõi hồ sơ.</i>";

        $sent_groups = array();

        // 1. Gửi tới nhóm Ban Quản Trị / Admin (Config 24)
        $admin_group_raw = function_exists('get_value_by_config') ? get_value_by_config(24) : (function_exists('get_config_value') ? get_config_value(24) : '');
        if (!empty($admin_group_raw)) {
            $admin_groups = explode(';', $admin_group_raw);
            foreach ($admin_groups as $ag_id) {
                $ag_id = trim($ag_id);
                if (!empty($ag_id) && !in_array($ag_id, $sent_groups)) {
                    $sent_groups[] = $ag_id;
                    @send_telegram_core($ag_id, $msg);
                }
            }
        }

        // 2. Gửi tới TẤT CẢ các phòng ban tham gia hồ sơ (cả APPROVE và VIEW)
        $query = "SELECT step.*, d.cname as dept_name, d.ctelegram_group_id 
                  FROM " . Fget_ap_table('tdoc_approval_step') . " step
                  LEFT JOIN " . Fget_ap_table('tdepartment') . " d ON step.nid_dept = d.nid
                  WHERE step.nid_submission = " . (int)$submission_id;
        $all_dept_steps = $ci->db->query($query)->result_array();

        if (!empty($all_dept_steps)) {
            foreach ($all_dept_steps as $vstep) {
                $group_raw = !empty($vstep['ctelegram_group_id']) ? trim($vstep['ctelegram_group_id']) : '';
                if (empty($group_raw)) continue;

                $group_ids = explode(';', $group_raw);
                foreach ($group_ids as $gid) {
                    $gid = trim($gid);
                    if (!empty($gid) && !in_array($gid, $sent_groups)) {
                        $sent_groups[] = $gid;
                        @send_telegram_core($gid, $msg);
                    }
                }
            }
        }

        return true;
    }
}

if (!function_exists('workflow_notify_all_depts_completed')) {
    /**
     * Gửi thông báo Telegram tới TẤT CẢ các phòng ban (cả phòng Duyệt và phòng Chỉ xem) khi hồ sơ đã hoàn tất phê duyệt
     */
    function workflow_notify_all_depts_completed($submission_id)
    {
        $ci =& get_instance();
        $ci->load->database();

        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub)) return;

        // Đảm bảo helper gửi Telegram được nạp
        if (!function_exists('send_telegram_core')) {
            $ci->load->helper('ap_module');
        }

        // Lấy danh sách TẤT CẢ các phòng ban tham gia hồ sơ này (cả APPROVE và VIEW)
        $query = "SELECT step.*, d.cname as dept_name, d.ctelegram_group_id 
                  FROM " . Fget_ap_table('tdoc_approval_step') . " step
                  LEFT JOIN " . Fget_ap_table('tdepartment') . " d ON step.nid_dept = d.nid
                  WHERE step.nid_submission = " . (int)$submission_id;
        $all_dept_steps = $ci->db->query($query)->result_array();

        if (empty($all_dept_steps)) return;

        $admin_url = (strpos(base_url(), '/admin') !== false) ? rtrim(base_url(), '/') : rtrim(base_url(), '/') . '/admin';
        $sent_groups = array();

        // Ưu tiên tệp đã có con dấu mộc đỏ nếu đã được lưu
        $file_to_send = !empty($sub['cfile_approved']) ? $sub['cfile_approved'] : $sub['cfile_path'];

        $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
        $frontend_base = rtrim($frontend_base, '/') . '/';
        $file_url = '';
        if (!empty($file_to_send)) {
            $file_url = (strpos($file_to_send, 'http://') === 0 || strpos($file_to_send, 'https://') === 0) 
                ? $file_to_send 
                : $frontend_base . ltrim($file_to_send, '/');
        }
        $complete_time = !empty($sub['ddate_completed']) ? date('d/m/Y H:i', strtotime($sub['ddate_completed'])) : date('d/m/Y H:i');

        foreach ($all_dept_steps as $vstep) {
            $group_raw = !empty($vstep['ctelegram_group_id']) ? trim($vstep['ctelegram_group_id']) : '';
            if (empty($group_raw)) continue;

            $msg = "<b>PICOSAIGON THÔNG BÁO</b>\n";
            $msg .= "<b>HỒ SƠ ĐÃ ĐƯỢC DUYỆT HOÀN TẤT</b>\n\n";
            $msg .= "📄 <b>Loại hồ sơ:</b> " . htmlspecialchars($sub['doc_type_name'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($sub['ccustomer_name'], ENT_QUOTES, 'UTF-8') . (!empty($sub['ccustomer_phone']) ? " (" . htmlspecialchars($sub['ccustomer_phone'], ENT_QUOTES, 'UTF-8') . ")" : "") . "\n";
            $msg .= "----------------------------------------\n";
            $msg .= "🏷️ <b>Mã hồ sơ:</b> #" . htmlspecialchars($sub['ccode'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= "📌 <b>Tiêu đề:</b> " . htmlspecialchars($sub['ctitle'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= build_telegram_files_line($sub, $frontend_base, true);
            $msg .= "----------------------------------------\n";
            $msg .= "📋 <b>Trạng thái:</b> <u>ĐÃ HOÀN TẤT THẨM ĐỊNH</u>\n";
            $approval_notes = function_exists('get_doc_approval_notes') ? get_doc_approval_notes($submission_id) : array();
            if (!empty($approval_notes)) {
                foreach ($approval_notes as $an) {
                    $msg .= "📝 <b>" . htmlspecialchars($an['reviewer'], ENT_QUOTES, 'UTF-8') . " ghi chú:</b> " . htmlspecialchars($an['note'], ENT_QUOTES, 'UTF-8') . "\n";
                }
            }
            $msg .= "⏰ <b>Thời gian hoàn tất:</b> " . $complete_time . "\n";
            $msg .= "👉 <i>Vui lòng đăng nhập <a href=\"" . htmlspecialchars($admin_url, ENT_QUOTES, 'UTF-8') . "\">tại đây</a> để theo dõi hồ sơ.</i>";

            // Phân tách dấu ; nếu có nhiều group
            $group_ids = explode(';', $group_raw);
            foreach ($group_ids as $gid) {
                $gid = trim($gid);
                if (!empty($gid) && !in_array($gid, $sent_groups)) {
                    $sent_groups[] = $gid;
                    if (function_exists('send_telegram_core')) {
                        send_telegram_core($gid, $msg);
                    }
                }
            }
        }
    }
}

if (!function_exists('workflow_notify_view_depts_completed')) {
    function workflow_notify_view_depts_completed($submission_id)
    {
        return workflow_notify_all_depts_completed($submission_id);
    }
}

if (!function_exists('workflow_notify_admin_waiting')) {
    function workflow_notify_admin_waiting($submission_id)
    {
        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub)) return;

        $admin_group_id = function_exists('get_value_by_config') ? get_value_by_config(24) : (function_exists('get_config_value') ? get_config_value(24) : '');
        if (!empty($admin_group_id) && function_exists('send_telegram_core')) {
            $admin_url = (strpos(base_url(), '/admin') !== false) ? rtrim(base_url(), '/') : rtrim(base_url(), '/') . '/admin';
            $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
            $frontend_base = rtrim($frontend_base, '/') . '/';
            $file_to_send = !empty($sub['cfile_approved']) ? $sub['cfile_approved'] : (!empty($sub['cfile_path']) ? $sub['cfile_path'] : '');
            $file_url = '';
            if (!empty($file_to_send)) {
                $file_url = (strpos($file_to_send, 'http://') === 0 || strpos($file_to_send, 'https://') === 0) 
                    ? $file_to_send 
                    : $frontend_base . ltrim($file_to_send, '/');
            }

            $msg = "<b>PICOSAIGON THÔNG BÁO</b>\n";
            $msg .= "<b>HỒ SƠ ĐỦ ĐIỀU KIỆN CHỜ DUYỆT</b>\n\n";
            $msg .= "📄 <b>Loại hồ sơ:</b> " . htmlspecialchars($sub['doc_type_name'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($sub['ccustomer_name'], ENT_QUOTES, 'UTF-8') . (!empty($sub['ccustomer_phone']) ? " (" . htmlspecialchars($sub['ccustomer_phone'], ENT_QUOTES, 'UTF-8') . ")" : "") . "\n";
            $msg .= "----------------------------------------\n";
            $msg .= "🏷️ <b>Mã hồ sơ:</b> #" . htmlspecialchars($sub['ccode'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= "📌 <b>Tiêu đề:</b> " . htmlspecialchars($sub['ctitle'], ENT_QUOTES, 'UTF-8') . "\n";
            $msg .= build_telegram_files_line($sub, $frontend_base, true);
            $msg .= "----------------------------------------\n";
            $msg .= "📋 <b>Trạng thái:</b> <u>ĐÃ QUA THẨM ĐỊNH TOÀN BỘ PHÒNG BAN</u>\n";
            $msg .= "⏰ <b>Thời gian:</b> " . date('d/m/Y H:i') . "\n";
            $msg .= "👉 <i>Vui lòng đăng nhập <a href=\"" . $admin_url . "\">tại đây</a> để theo dõi hồ sơ.</i>";
            send_telegram_core($admin_group_id, $msg);
        }
    }
}

if (!function_exists('workflow_notify_customer_status')) {
    function workflow_notify_customer_status($submission_id, $status, $reason = '')
    {
        $sub = get_doc_submission_by_id($submission_id);
        if (empty($sub) || empty($sub['ccustomer_email'])) return;

        if (function_exists('send_mail_mailjet')) {
            $status_text = ($status === 'COMPLETED') ? 'ĐÃ ĐƯỢC PHÊ DUYỆT HOÀN TẤT' : 'BỊ TỪ CHỐI';
            $subject = '[PICO PLAZA] Kết quả thẩm định hồ sơ #' . $sub['ccode'] . ' - ' . $status_text;
            
            $content = "Kính gửi Quý khách <strong>" . htmlspecialchars($sub['ccustomer_name']) . "</strong>,<br><br>";
            $content .= "Hệ thống PICO PLAZA xin thông báo về tình trạng hồ sơ <strong>#" . $sub['ccode'] . "</strong> (" . htmlspecialchars($sub['ctitle']) . "):<br><br>";
            $content .= "• <strong>Trạng thái:</strong> <strong style='color:" . ($status === 'COMPLETED' ? '#16a34a' : '#dc2626') . ";'>" . $status_text . "</strong><br>";
            if ($status === 'COMPLETED' && function_exists('get_doc_approval_notes')) {
                $approval_notes = get_doc_approval_notes($submission_id);
                if (!empty($approval_notes)) {
                    foreach ($approval_notes as $an) {
                        $content .= "• <strong>" . htmlspecialchars($an['reviewer']) . " ghi chú:</strong> " . nl2br(htmlspecialchars($an['note'])) . "<br>";
                    }
                }
            }
            if (!empty($reason)) {
                $content .= "• <strong>Lý do / Phản hồi:</strong> " . nl2br(htmlspecialchars($reason)) . "<br>";
            }
            $content .= "• <strong>Thời gian:</strong> " . date('d/m/Y H:i') . "<br><br>";

            if ($status === 'COMPLETED') {
                $frontend_base = (strpos(base_url(), '/admin') !== false) ? preg_replace('#/admin/?$#', '/', base_url()) : base_url();
                $frontend_base = rtrim($frontend_base, '/') . '/';
                $track_url = $frontend_base . 'doc_portal/track/' . $sub['ccode'];
                $content .= "Quý khách có thể truy cập đường link sau để tải về văn bản chính thức đã được xác nhận:<br>";
                $content .= "<a href='" . $track_url . "' style='padding: 10px 18px; background: #ea580c; color: #fff; text-decoration: none; border-radius: 6px; display: inline-block; font-weight: bold;'>TẢI VĂN BẢN XÁC NHẬN</a><br><br>";
            } else {
                $content .= "Quý khách vui lòng kiểm tra lý do trên và cập nhật lại hồ sơ theo quy định.<br><br>";
            }

            $content .= "Trân trọng,<br><strong>Ban Quản Lý PICO PLAZA</strong>";

            $receiver = array(array('cemail' => $sub['ccustomer_email'], 'cfullname' => $sub['ccustomer_name']));
            send_mail_mailjet($receiver, $subject, $content);
        }
    }
}

if (!function_exists('get_my_doc_submissions')) {
    function get_my_doc_submissions($user_id)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_workflow_legacy_cleanup();

        $user_id = (int)$user_id;
        if ($user_id <= 0) return array();

        // Lấy thông tin email của member để tìm hồ sơ
        $member_row = $ci->db->where('nid', $user_id)->get(Fget_ap_table('tmember'))->row_array();
        $member_email = !empty($member_row['cemail']) ? trim($member_row['cemail']) : '';

        $where_cond = " (s.nid_user = " . $user_id;
        if (!empty($member_email)) {
            $where_cond .= " OR s.ccustomer_email = " . $ci->db->escape($member_email);
        }
        $where_cond .= ") ";

        $str_query = " SELECT s.*, t.cname as doc_type_name,
                       (SELECT COUNT(*) FROM " . Fget_ap_table('tdoc_approval_step') . " WHERE nid_submission = s.nid AND (cpermission = 'APPROVE' OR cpermission IS NULL OR cpermission = '')) as total_steps,
                       (SELECT COUNT(*) FROM " . Fget_ap_table('tdoc_approval_step') . " WHERE nid_submission = s.nid AND (cpermission = 'APPROVE' OR cpermission IS NULL OR cpermission = '') AND cstep_status = 'APPROVED') as approved_steps
                       FROM " . Fget_ap_table('tdoc_submission') . " s
                       LEFT JOIN " . Fget_ap_table('tdoc_type') . " t ON s.nid_doc_type = t.nid
                       WHERE " . $where_cond . " 
                       ORDER BY s.nid DESC ";
        return $ci->db->query($str_query)->result_array();
    }
}

if (!function_exists('get_dept_review_list')) {
    function get_dept_review_list($dept_id = 0, $filter_status = '', $filter_permission = '')
    {
        $ci =& get_instance();
        $ci->load->database();

        $where_sql = " WHERE 1=1 ";
        if ((int)$dept_id > 0) {
            $where_sql .= " AND step.nid_dept = " . (int)$dept_id . " ";
        }
        if (!empty($filter_status)) {
            $where_sql .= " AND step.cstep_status = " . $ci->db->escape($filter_status) . " ";
        }
        if (!empty($filter_permission)) {
            if ($filter_permission === 'VIEW') {
                $where_sql .= " AND step.cpermission = 'VIEW' ";
            } elseif ($filter_permission === 'APPROVE') {
                $where_sql .= " AND (step.cpermission = 'APPROVE' OR step.cpermission IS NULL OR step.cpermission = '') ";
            }
        }

        $str_query = " SELECT step.*, s.ccode, s.ccustomer_name, s.ccustomer_phone, s.ctitle, s.cstatus as submission_status, 
                              s.ddate_submit, s.cfile_path, d.cname as dept_name, t.cname as doc_type_name
                       FROM " . Fget_ap_table('tdoc_approval_step') . " step
                       INNER JOIN " . Fget_ap_table('tdoc_submission') . " s ON step.nid_submission = s.nid
                       LEFT JOIN " . Fget_ap_table('tdepartment') . " d ON step.nid_dept = d.nid
                       LEFT JOIN " . Fget_ap_table('tdoc_type') . " t ON s.nid_doc_type = t.nid
                       " . $where_sql . "
                       ORDER BY (CASE WHEN step.cstep_status = 'PENDING' THEN 1 ELSE 2 END) ASC, s.nid DESC ";
        return $ci->db->query($str_query)->result_array();
    }
}

if (!function_exists('get_dept_step_info')) {
    function get_dept_step_info($submission_id, $dept_id)
    {
        $ci =& get_instance();
        $ci->load->database();

        $str_query = " SELECT step.*, d.cname as dept_name, d.ccode as dept_code
                       FROM " . Fget_ap_table('tdoc_approval_step') . " step
                       LEFT JOIN " . Fget_ap_table('tdepartment') . " d ON step.nid_dept = d.nid
                       WHERE step.nid_submission = " . (int)$submission_id . " AND step.nid_dept = " . (int)$dept_id . " 
                       LIMIT 1 ";
        return $ci->db->query($str_query)->row_array();
    }
}

if (!function_exists('get_doc_submissions_list')) {
    function get_doc_submissions_list($filter_status = '', $filter_code = '')
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_workflow_legacy_cleanup();

        $where_sql = " WHERE 1=1 ";
        if (!empty($filter_status)) {
            $where_sql .= " AND s.cstatus = " . $ci->db->escape($filter_status) . " ";
        }
        if (!empty($filter_code)) {
            $where_sql .= " AND (s.ccode LIKE '%" . $ci->db->escape_like_str($filter_code) . "%' OR s.ccustomer_name LIKE '%" . $ci->db->escape_like_str($filter_code) . "%') ";
        }

        $str_query = " SELECT s.*, t.cname as doc_type_name,
                              (SELECT COUNT(*) FROM " . Fget_ap_table('tdoc_approval_step') . " WHERE nid_submission = s.nid AND (cpermission = 'APPROVE' OR cpermission IS NULL OR cpermission = '')) as total_steps,
                              (SELECT COUNT(*) FROM " . Fget_ap_table('tdoc_approval_step') . " WHERE nid_submission = s.nid AND (cpermission = 'APPROVE' OR cpermission IS NULL OR cpermission = '') AND cstep_status = 'APPROVED') as approved_steps
                       FROM " . Fget_ap_table('tdoc_submission') . " s
                       LEFT JOIN " . Fget_ap_table('tdoc_type') . " t ON s.nid_doc_type = t.nid
                       " . $where_sql . "
                       ORDER BY s.nid DESC ";
        return $ci->db->query($str_query)->result_array();
    }
}

if (!function_exists('ensure_notification_table_exists')) {
    function ensure_notification_table_exists()
    {
        $ci =& get_instance();
        $ci->load->database();
        $table_name = Fget_ap_table('tdoc_notification');
        if (!$ci->db->table_exists($table_name)) {
            $sql = "CREATE TABLE IF NOT EXISTS `" . $table_name . "` (
                `nid` int(11) NOT NULL AUTO_INCREMENT,
                `nid_submission` int(11) NOT NULL DEFAULT '0',
                `nid_dept` int(11) NOT NULL DEFAULT '0',
                `nid_user` int(11) NOT NULL DEFAULT '0',
                `ctype` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'NEW_SUBMISSION',
                `ctitle` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
                `cmessage` text COLLATE utf8_unicode_ci,
                `clink` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
                `nis_read` tinyint(1) NOT NULL DEFAULT '0',
                `ddate_created` datetime DEFAULT NULL,
                `ddate_read` datetime DEFAULT NULL,
                PRIMARY KEY (`nid`),
                KEY `idx_dept_read` (`nid_dept`,`nis_read`),
                KEY `idx_sub` (`nid_submission`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;";
            $ci->db->query($sql);
        }

        // Tự động dọn dẹp các bản ghi trùng lặp trước đó (nếu có)
        @$ci->db->query("DELETE n1 FROM `" . $table_name . "` n1 
            INNER JOIN `" . $table_name . "` n2 
            WHERE n1.nid < n2.nid 
            AND n1.nid_submission = n2.nid_submission 
            AND n1.nid_dept = n2.nid_dept 
            AND n1.ctype = n2.ctype 
            AND n1.nid_submission > 0");
    }
}

if (!function_exists('create_doc_notification')) {
    function create_doc_notification($submission_id, $dept_id, $type, $title, $message, $link, $user_id = 0)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_notification_table_exists();

        $table = Fget_ap_table('tdoc_notification');

        // Tránh ghi trùng lặp thông báo cho cùng 1 hồ sơ, phòng ban và loại thông báo
        if ((int)$submission_id > 0) {
            $existing = $ci->db->where('nid_submission', (int)$submission_id)
                               ->where('nid_dept', (int)$dept_id)
                               ->where('ctype', $type)
                               ->get($table)->row_array();
            if (!empty($existing)) {
                return $existing['nid'];
            }
        }

        $data = array(
            'nid_submission' => (int)$submission_id,
            'nid_dept'       => (int)$dept_id,
            'nid_user'       => (int)$user_id,
            'ctype'          => $type,
            'ctitle'         => trim($title),
            'cmessage'       => trim($message),
            'clink'          => trim($link),
            'nis_read'       => 0,
            'ddate_created'  => date('Y-m-d H:i:s')
        );
        $ci->db->insert($table, $data);
        return $ci->db->insert_id();
    }
}

if (!function_exists('Fdoc_time_ago')) {
    function Fdoc_time_ago($datetime) {
        $time = strtotime($datetime);
        if (!$time) return '';
        $diff = time() - $time;
        if ($diff < 60) return 'Vừa xong';
        if ($diff < 3600) return floor($diff / 60) . ' phút trước';
        if ($diff < 86400) return floor($diff / 3600) . ' giờ trước';
        if ($diff < 259200) return floor($diff / 86400) . ' ngày trước';
        return date('d/m/Y H:i', $time);
    }
}

if (!function_exists('get_staff_notifications')) {
    function get_staff_notifications($staff_user_id = 0, $limit = 15)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_notification_table_exists();

        $user_dept = 0;
        $is_admin = false;
        if ($staff_user_id > 0) {
            $user_row = $ci->db->where('nid', $staff_user_id)->get(Fget_ap_table('tuser'))->row_array();
            if (!empty($user_row)) {
                $user_dept = isset($user_row['nid_dept']) ? (int)$user_row['nid_dept'] : 0;
                $user_type = isset($user_row['nid_user_type']) ? (int)$user_row['nid_user_type'] : 0;
                if ($user_type == 1 || (isset($user_row['crole']) && $user_row['crole'] == 'admin')) {
                    $is_admin = true;
                }
            }
        }
        if (function_exists('has_staff_role') && has_staff_role('admin')) {
            $is_admin = true;
        }

        $table = Fget_ap_table('tdoc_notification');

        $where = " WHERE 1=1 ";
        if ($is_admin) {
            // Admin chỉ nhận thông báo hệ thống / toàn cục (nid_dept = 0)
            $where .= " AND nid_dept = 0 ";
        } elseif ($user_dept > 0) {
            // Nhân viên phòng ban chỉ nhận thông báo gửi cho phòng ban mình
            $where .= " AND nid_dept = " . (int)$user_dept . " ";
        } else {
            $where .= " AND nid_dept = 0 ";
        }

        // Đếm số lượng chưa đọc
        $count_query = "SELECT COUNT(*) as unread_count FROM " . $table . " " . $where . " AND nis_read = 0";
        $count_res = $ci->db->query($count_query)->row_array();
        $unread_count = !empty($count_res['unread_count']) ? (int)$count_res['unread_count'] : 0;

        // Lấy danh sách thông báo mới nhất
        $list_query = "SELECT * FROM " . $table . " " . $where . " ORDER BY nid DESC LIMIT " . (int)$limit;
        $items = $ci->db->query($list_query)->result_array();

        if (!empty($items)) {
            foreach ($items as &$item) {
                $item['time_ago'] = Fdoc_time_ago($item['ddate_created']);
            }
        }

        return array(
            'unread_count' => $unread_count,
            'items'        => $items
        );
    }
}

if (!function_exists('mark_notification_as_read')) {
    function mark_notification_as_read($notif_id = 0, $staff_user_id = 0)
    {
        $ci =& get_instance();
        $ci->load->database();
        ensure_notification_table_exists();

        $table = Fget_ap_table('tdoc_notification');
        if ((int)$notif_id > 0) {
            $ci->db->where('nid', (int)$notif_id)->update($table, array(
                'nis_read'   => 1,
                'ddate_read' => date('Y-m-d H:i:s')
            ));
        } else {
            // Đánh dấu tất cả đã đọc
            $user_dept = 0;
            $is_admin = false;
            if ($staff_user_id > 0) {
                $user_row = $ci->db->where('nid', $staff_user_id)->get(Fget_ap_table('tuser'))->row_array();
                if (!empty($user_row)) {
                    $user_dept = isset($user_row['nid_dept']) ? (int)$user_row['nid_dept'] : 0;
                    $user_type = isset($user_row['nid_user_type']) ? (int)$user_row['nid_user_type'] : 0;
                    if ($user_type == 1 || (isset($user_row['crole']) && $user_row['crole'] == 'admin')) {
                        $is_admin = true;
                    }
                }
            }
            if (function_exists('has_staff_role') && has_staff_role('admin')) {
                $is_admin = true;
            }

            if ($is_admin) {
                $ci->db->where('nid_dept', 0);
            } elseif ($user_dept > 0) {
                $ci->db->where('nid_dept', (int)$user_dept);
            } else {
                $ci->db->where('nid_dept', 0);
            }
            $ci->db->where('nis_read', 0);
            $ci->db->update($table, array(
                'nis_read'   => 1,
                'ddate_read' => date('Y-m-d H:i:s')
            ));
        }
        return true;
    }
}

