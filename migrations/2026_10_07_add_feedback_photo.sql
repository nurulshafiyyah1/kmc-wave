-- Migration: allow employees to attach a photo to their feedback.
--
-- The path is stored relative to the web root (uploads/feedback/...).
-- Files are stored on disk so the database row stays small.
-- The handler validates the file type with finfo + getimagesize
-- before anything is written.

ALTER TABLE `feedback`
    ADD COLUMN `photo_path` VARCHAR(255) NULL DEFAULT NULL AFTER `comments`;
