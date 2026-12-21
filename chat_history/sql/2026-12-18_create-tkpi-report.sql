-- 1. Tạo bảng lưu báo cáo KPI cuối tháng của nhân viên
CREATE TABLE IF NOT EXISTS `picoplaza_tkpi_report` (
  `nid` int(11) NOT NULL AUTO_INCREMENT,
  `ccode` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `cmonth` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `nid_user` int(11) NOT NULL DEFAULT '0',
  `cstaff_userid` varchar(100) COLLATE utf8_unicode_ci DEFAULT '',
  `cstaff_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT '',
  `nid_dept` int(11) NOT NULL DEFAULT '0',
  `ccontent` text COLLATE utf8_unicode_ci,
  `cfile_path` varchar(500) COLLATE utf8_unicode_ci DEFAULT '',
  `cstatus` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'SUBMITTED',
  `ddate_created` datetime DEFAULT NULL,
  PRIMARY KEY (`nid`),
  KEY `idx_month` (`cmonth`),
  KEY `idx_user` (`nid_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- 2. Thêm cấu hình Key bảo mật chạy Cronjob nhắc KPI cuối tháng
INSERT INTO `picoplaza_tconfig` (`ccode`, `cname`, `cvalue`, `nstatus`)
SELECT 'kpi_cron_key', 'Secret Key chạy Cron nhắc nộp KPI cuối tháng', 'picokpi2026', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `picoplaza_tconfig` WHERE `ccode` = 'kpi_cron_key');
