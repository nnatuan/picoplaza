<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * =================================================================
 * PICO PLAZA Admin CMS - Quản Lý & Tổng Hợp Báo Cáo KPI Cuối Tháng
 * =================================================================
 */

class Do_kpi_listview extends CI_Controller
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
        $filter_month   = trim((string)$this->input->get('month'));
        $filter_keyword = trim((string)$this->input->get('keyword'));

        if ($filter_month === '' && !isset($_GET['month'])) {
            $filter_month = date('Y-m');
        }

        $this->db->from(Fget_ap_table('tkpi_report'));
        if (!empty($filter_month)) {
            $this->db->where('cmonth', $filter_month);
        }
        if (!empty($filter_keyword)) {
            $kw = $this->db->escape_like_str($filter_keyword);
            $this->db->where("(ccode LIKE '%{$kw}%' OR cstaff_name LIKE '%{$kw}%' OR cstaff_userid LIKE '%{$kw}%' OR ccontent LIKE '%{$kw}%')", null, false);
        }
        $this->db->order_by('nid', 'DESC');
        $list = $this->db->get()->result_array();

        $cfg_row = $this->db->where('ccode', 'kpi_cron_key')->get(Fget_ap_table('tconfig'))->row_array();
        $cron_key = !empty($cfg_row['cvalue']) ? trim((string)$cfg_row['cvalue']) : 'picokpi2026';

        $data['list']           = $list;
        $data['filter_month']   = $filter_month;
        $data['filter_keyword'] = $filter_keyword;
        $data['cron_url']       = base_url('index.php/do_kpi/cron_remind?key=' . urlencode($cron_key));
        $data['menu_active']    = 'kpi_list';

        $this->load->view('kpi_view/list', $data);
    }
}
