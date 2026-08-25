-- MySQL dump 10.13  Distrib 8.0.40, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: bookingapp
-- ------------------------------------------------------
-- Server version	5.5.5-10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `booking`
--

DROP TABLE IF EXISTS `booking`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `booking` (
  `bid` int(11) NOT NULL AUTO_INCREMENT,
  `checkin` datetime NOT NULL,
  `checkout` datetime DEFAULT NULL,
  `uid` int(11) NOT NULL,
  `pid` int(11) NOT NULL,
  `total_price` float NOT NULL,
  `specreq` text DEFAULT NULL,
  `guests` int(11) NOT NULL,
  PRIMARY KEY (`bid`),
  KEY `uid` (`uid`),
  KEY `pid` (`pid`),
  CONSTRAINT `booking_ibfk_1` FOREIGN KEY (`uid`) REFERENCES `user_acc` (`uid`),
  CONSTRAINT `booking_ibfk_2` FOREIGN KEY (`pid`) REFERENCES `property` (`pid`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `booking`
--

LOCK TABLES `booking` WRITE;
/*!40000 ALTER TABLE `booking` DISABLE KEYS */;
INSERT INTO `booking` VALUES (1,'2025-02-01 14:00:00','2025-02-05 11:00:00',1,1,500,'Cameră liniștită, fără zgomot.',2),(2,'2025-02-10 15:00:00','2025-02-15 10:00:00',2,3,750,'Pat suplimentar pentru copil.',3),(3,'2025-03-01 14:00:00','2025-03-03 11:00:00',3,2,300,'Acces la parcare inclus.',1),(4,'2025-03-10 14:00:00','2025-03-20 11:00:00',4,4,1200,'Pătuț pentru bebeluș.',4),(5,'2025-04-05 16:00:00','2025-04-10 11:00:00',5,5,600,'Fără cerințe speciale.',2),(6,'2025-04-15 14:00:00','2025-04-18 11:00:00',6,6,450,'Acces la bucătărie necesar.',2),(7,'2025-05-01 12:00:00','2025-05-05 10:00:00',7,7,700,'Aer condiționat obligatoriu.',3),(8,'2025-05-10 14:00:00','2025-05-15 11:00:00',8,8,800,'Vedere la mare dacă este posibil.',4),(9,'2025-06-01 14:00:00','2025-06-07 11:00:00',9,9,900,'Spațiu suficient pentru bagaje.',5),(10,'2025-06-15 14:00:00','2025-06-20 11:00:00',10,10,1100,'Cameră lângă lift.',3);
/*!40000 ALTER TABLE `booking` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-05-31 17:22:36
