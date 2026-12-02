-- Migration: add postcode to employees (form field existed but was never stored)
ALTER TABLE `employees`
  ADD COLUMN `postcode` varchar(10) DEFAULT NULL AFTER `daerah`;
