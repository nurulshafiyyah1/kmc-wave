-- Migration: store employee information directly on the attendance record.
--
-- A user can clock in/out without having completed their employee profile
-- (ems_personal_action.php), which means the employees row does not exist and
-- the admin attendance page cannot display the name, staff ID, department or
-- position via a JOIN. Storing a snapshot of these values on the attendance row
-- at clock-in time guarantees the information is always persisted and displayed.
--
-- full_name and staff_id are taken from the users table (always populated).
-- department and position are taken from the employees table where available.

ALTER TABLE `attendance`
    ADD COLUMN `full_name` VARCHAR(255) NULL DEFAULT NULL AFTER `user_id`,
    ADD COLUMN `staff_id` VARCHAR(50) NULL DEFAULT NULL AFTER `full_name`,
    ADD COLUMN `department` VARCHAR(100) NULL DEFAULT NULL AFTER `staff_id`,
    ADD COLUMN `position` VARCHAR(100) NULL DEFAULT NULL AFTER `department`;

-- Backfill existing attendance records from the users table (full_name and
-- staff_id are always present on every account) so historical rows also show
-- the employee name and staff ID.
UPDATE `attendance` a
    INNER JOIN `users` u ON u.id = a.user_id
SET a.full_name = u.full_name,
    a.staff_id  = u.staff_id
WHERE a.full_name IS NULL;

-- Backfill department and position from the employees table where a profile
-- row already exists. Rows without an employee profile remain NULL and the
-- admin queries will fall back to the users table via COALESCE.
UPDATE `attendance` a
    INNER JOIN `employees` e ON e.user_id = a.user_id
SET a.department = e.department,
    a.position   = e.position
WHERE (a.department IS NULL OR a.position IS NULL);
