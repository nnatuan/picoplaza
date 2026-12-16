-- Thêm cột cho phép nhân viên Phê duyệt hồ sơ được duyệt trực tiếp qua Telegram
ALTER TABLE `picoplaza_tuser`
ADD COLUMN `nis_tele_approve` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Cho phep duyet ho so qua Telegram (1: Co, 0: Khong)' AFTER `nid_dept`;
