-- Migration: widen the stored e-signature payload.
--
-- The signature is submitted as a base64 PNG data URL. TEXT caps at 65535
-- bytes and a full-width canvas can exceed that, which made the save fail with
-- "Data too long for column 'esign_data'". MEDIUMTEXT holds 16 MB, so the
-- column no longer constrains a legitimate signature.
ALTER TABLE `employees`
  MODIFY COLUMN `esign_data` MEDIUMTEXT NULL DEFAULT NULL;

-- The reminder log stores a copy of the same payload.
ALTER TABLE `esign_reminder_log`
  MODIFY COLUMN `esign_data` MEDIUMTEXT NULL DEFAULT NULL;