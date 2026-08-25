-- ============================================================
-- Schema updates: aliniaza baza de date cu codul aplicatiei.
-- Ruleaza acest script O SINGURA DATA, dupa bookingapp.sql si
-- activity_log.sql:  mysql -u root bookingapp < schema_updates.sql
-- ============================================================

USE `bookingapp`;

-- 1. Booking: status (pending/confirmed/cancelled) + data crearii
ALTER TABLE `booking`
  ADD COLUMN `status` ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
  ADD COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Rezervarile existente sunt considerate confirmate
UPDATE `booking` SET `status` = 'confirmed';

-- 2. Property: status (active/inactive) + data crearii
ALTER TABLE `property`
  ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  ADD COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 3. User accounts: telefon, status, token resetare parola, data crearii
ALTER TABLE `user_acc`
  ADD COLUMN `phone` VARCHAR(20) DEFAULT NULL,
  ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  ADD COLUMN `reset_token` VARCHAR(64) DEFAULT NULL,
  ADD COLUMN `reset_expires` DATETIME DEFAULT NULL,
  ADD COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 4. Wishlist (lista de dorinte) - tabel nou folosit de wishlist.php
CREATE TABLE IF NOT EXISTS `wishlist` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `property_id` INT(11) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_property` (`user_id`,`property_id`),
  CONSTRAINT `wishlist_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user_acc` (`uid`) ON DELETE CASCADE,
  CONSTRAINT `wishlist_ibfk_2` FOREIGN KEY (`property_id`) REFERENCES `property` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Activity log: permite inregistrari anonime + coloane de audit
--    folosite de ActivityLogger (entity, ip, severitate, status).
ALTER TABLE `activity_log` DROP FOREIGN KEY `activity_log_ibfk_1`;

ALTER TABLE `activity_log`
  MODIFY `uid` INT(11) DEFAULT NULL,
  MODIFY `role` VARCHAR(50) DEFAULT NULL,
  ADD COLUMN `entity_type` VARCHAR(50) DEFAULT NULL,
  ADD COLUMN `entity_id` INT(11) DEFAULT NULL,
  ADD COLUMN `ip_address` VARCHAR(45) DEFAULT NULL,
  ADD COLUMN `user_agent` TEXT DEFAULT NULL,
  ADD COLUMN `session_id` VARCHAR(255) DEFAULT NULL,
  ADD COLUMN `severity` ENUM('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'LOW',
  ADD COLUMN `status` ENUM('SUCCESS','FAILED','PENDING') NOT NULL DEFAULT 'SUCCESS',
  ADD CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`uid`) REFERENCES `user_acc` (`uid`) ON DELETE SET NULL;

-- Nota: parolele existente in user_acc sunt in clar. Codul nou le
-- accepta in continuare la login si le convertteste automat in hash
-- bcrypt la prima autentificare reusita.
