-- Migration: record when the employee accepted the eSign terms & conditions
ALTER TABLE `employees`
  ADD COLUMN `terms_agreed_at` datetime DEFAULT NULL AFTER `status`;
