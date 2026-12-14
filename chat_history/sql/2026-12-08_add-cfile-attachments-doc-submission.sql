-- Thêm cột lưu danh sách tệp đính kèm bổ sung (JSON, tối đa 3 tệp/hồ sơ: tệp 1 lưu ở cfile_path, tệp 2-3 lưu ở cfile_attachments)
ALTER TABLE `picoplaza_tdoc_submission`
ADD COLUMN `cfile_attachments` TEXT NULL DEFAULT NULL COMMENT 'Danh sach tep dinh kem bo sung (JSON)' AFTER `cfile_path`;
