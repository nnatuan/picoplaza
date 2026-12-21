<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * Chuyển hướng sang CMS Admin (/admin/index.php/do_kpi)
 */
class Kpi_portal extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->helper('url');
    }

    public function cron_remind()
    {
        $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
        redirect(base_url('admin/index.php/do_kpi/cron_remind' . $qs));
    }

    public function submit()
    {
        $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
        redirect(base_url('admin/index.php/do_kpi' . $qs));
    }
}
