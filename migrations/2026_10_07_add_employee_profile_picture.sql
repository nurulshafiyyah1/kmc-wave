-- Migration: let employees attach a profile picture in the EMS.
--
-- The path is stored relative to the web root (uploads/profile_pictures/...).
-- Files are stored outside the database so the row stays small and the
-- image can be served directly by Apache. The handler validates the file
-- type with finfo + getimagesize before anything is written.

ALTER TABLE `employees`
    ADD COLUMN `profile_picture` VARCHAR(255) NULL DEFAULT NULL AFTER `initials_font`;
