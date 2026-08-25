-- Adăugare tabel pentru istoric de activitate
CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `role` varchar(50) NOT NULL,
  `operation` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `timestamp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sql_query` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `uid` (`uid`),
  FOREIGN KEY (`uid`) REFERENCES `user_acc` (`uid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
