-- 1. Tạo bảng lưu đơn xin nghỉ phép / đi trễ / off
CREATE TABLE IF NOT EXISTS `picoplaza_tleave_request` (
  `nid` int(11) NOT NULL AUTO_INCREMENT,
  `ccode` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `nid_user` int(11) NOT NULL DEFAULT '0',
  `cstaff_userid` varchar(100) COLLATE utf8_unicode_ci DEFAULT '',
  `cstaff_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT '',
  `nid_dept` int(11) NOT NULL DEFAULT '0',
  `cleave_type` varchar(50) COLLATE utf8_unicode_ci DEFAULT 'Nghỉ phép',
  `ddate_text` varchar(255) COLLATE utf8_unicode_ci DEFAULT '',
  `creason` text COLLATE utf8_unicode_ci,
  `cstatus` enum('PENDING','APPROVED','REJECTED') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'PENDING',
  `nid_approver` int(11) NOT NULL DEFAULT '0',
  `capprover_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT '',
  `capprove_note` text COLLATE utf8_unicode_ci,
  `ctele_user_id` varchar(50) COLLATE utf8_unicode_ci DEFAULT '',
  `ctele_chat_id` varchar(50) COLLATE utf8_unicode_ci DEFAULT '',
  `ctele_message_id` int(11) NOT NULL DEFAULT '0',
  `ddate_created` datetime DEFAULT NULL,
  `ddate_action` datetime DEFAULT NULL,
  PRIMARY KEY (`nid`),
  KEY `idx_status` (`cstatus`),
  KEY `idx_user` (`nid_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- 2. Thêm cấu hình Group ID Xin Nghỉ Phép vào bảng tconfig (dùng ccode để không trùng nid có sẵn)
INSERT INTO `picoplaza_tconfig` (`ccode`, `cname`, `cvalue`, `nstatus`)
SELECT 'tele_leave_group_id', 'Telegram Group ID Xin Nghỉ Phép', '', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `picoplaza_tconfig` WHERE `ccode` = 'tele_leave_group_id');
