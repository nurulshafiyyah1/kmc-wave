-- Migration: persist the date the user signed the eSign form.
--
-- ems_sign.php already collects a sign_date input, but the value was
-- never written to the database because the column did not exist.
-- This migration adds the column so the signed date is stored.

ALTER TABLE `employees`
    ADD COLUMN `sign_date` DATE NULL DEFAULT NULL AFTER `terms_agreed_at`;
