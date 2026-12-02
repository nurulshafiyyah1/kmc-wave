-- Migration: Add quick_access column to users table
-- Supports the Quick Access Login workflow in quick_login.php.
-- quick_access restricts which module (attendance/ems) a user can reach
-- via the quick login page. NULL means no restriction.

ALTER TABLE `users`
    ADD COLUMN `quick_access` VARCHAR(20) NULL DEFAULT NULL AFTER `status`;