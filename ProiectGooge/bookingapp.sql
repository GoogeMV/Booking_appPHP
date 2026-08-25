-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Gazdă: 127.0.0.1
-- Timp de generare: iun. 06, 2025 la 08:46 AM
-- Versiune server: 10.4.32-MariaDB
-- Versiune PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Bază de date: `bookingapp`
--

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `booking`
--

CREATE TABLE `booking` (
  `bid` int(11) NOT NULL,
  `checkin` datetime NOT NULL,
  `checkout` datetime DEFAULT NULL,
  `uid` int(11) NOT NULL,
  `pid` int(11) NOT NULL,
  `total_price` float NOT NULL,
  `specreq` text DEFAULT NULL,
  `guests` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `booking`
--

INSERT INTO `booking` (`bid`, `checkin`, `checkout`, `uid`, `pid`, `total_price`, `specreq`, `guests`) VALUES
(1, '2025-02-01 14:00:00', '2025-02-05 11:00:00', 1, 1, 500, 'Cameră liniștită, fără zgomot.', 2),
(2, '2025-02-10 15:00:00', '2025-02-15 10:00:00', 2, 3, 750, 'Pat suplimentar pentru copil.', 3),
(3, '2025-03-01 14:00:00', '2025-03-03 11:00:00', 3, 2, 300, 'Acces la parcare inclus.', 1),
(4, '2025-03-10 14:00:00', '2025-03-20 11:00:00', 4, 4, 1200, 'Pătuț pentru bebeluș.', 4),
(5, '2025-04-05 16:00:00', '2025-04-10 11:00:00', 5, 5, 600, 'Fără cerințe speciale.', 2),
(6, '2025-04-15 14:00:00', '2025-04-18 11:00:00', 6, 6, 450, 'Acces la bucătărie necesar.', 2),
(7, '2025-05-01 12:00:00', '2025-05-05 10:00:00', 7, 7, 700, 'Aer condiționat obligatoriu.', 3),
(8, '2025-05-10 14:00:00', '2025-05-15 11:00:00', 8, 8, 800, 'Vedere la mare dacă este posibil.', 4),
(9, '2025-06-01 14:00:00', '2025-06-07 11:00:00', 9, 9, 900, 'Spațiu suficient pentru bagaje.', 5),
(10, '2025-06-15 14:00:00', '2025-06-20 11:00:00', 10, 10, 1100, 'Cameră lângă lift.', 3);

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `features`
--

CREATE TABLE `features` (
  `fid` int(11) NOT NULL,
  `wifi` tinyint(1) DEFAULT 0,
  `pool` tinyint(1) DEFAULT 0,
  `ciubar` tinyint(1) DEFAULT 0,
  `parking` tinyint(1) DEFAULT 0,
  `kitchen` tinyint(1) DEFAULT 0,
  `balcony` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `features`
--

INSERT INTO `features` (`fid`, `wifi`, `pool`, `ciubar`, `parking`, `kitchen`, `balcony`) VALUES
(1, 1, 0, 1, 1, 1, 0),
(2, 1, 1, 0, 1, 1, 1),
(3, 0, 0, 1, 0, 0, 0),
(4, 1, 1, 1, 1, 1, 1),
(5, 0, 1, 0, 1, 0, 0),
(6, 1, 1, 1, 0, 1, 1),
(7, 1, 0, 0, 1, 1, 0),
(8, 1, 1, 0, 0, 0, 1),
(9, 0, 1, 1, 0, 1, 1),
(10, 1, 0, 1, 1, 1, 1);

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `images`
--

CREATE TABLE `images` (
  `id` int(11) NOT NULL,
  `pid` int(11) NOT NULL,
  `url` varchar(255) NOT NULL,
  `ordine` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `images`
--

INSERT INTO `images` (`id`, `pid`, `url`, `ordine`) VALUES
(1, 1, 'https://picsum.photos/200/300', 1),
(2, 1, 'https://picsum.photos/200/301', 2),
(3, 2, 'https://picsum.photos/200/302', 1),
(4, 2, 'https://picsum.photos/200/303', 2),
(5, 3, 'https://picsum.photos/200/304', 1),
(6, 3, 'https://picsum.photos/200/305', 2),
(7, 4, 'https://picsum.photos/200/306', 1),
(8, 4, 'https://picsum.photos/200/307', 2),
(9, 5, 'https://picsum.photos/200/308', 1),
(10, 5, 'https://picsum.photos/200/309', 2),
(11, 6, 'https://picsum.photos/200/310', 1),
(12, 6, 'https://picsum.photos/200/311', 2),
(13, 7, 'https://picsum.photos/200/312', 1),
(14, 7, 'https://picsum.photos/200/313', 2),
(15, 8, 'https://picsum.photos/200/314', 1),
(16, 8, 'https://picsum.photos/200/315', 2),
(17, 9, 'https://picsum.photos/200/316', 1),
(18, 9, 'https://picsum.photos/200/317', 2),
(21, 1, 'https://picsum.photos/200/320', 3),
(22, 1, 'https://picsum.photos/200/321', 4),
(23, 2, 'https://picsum.photos/200/322', 3),
(24, 2, 'https://picsum.photos/200/323', 4),
(25, 3, 'https://picsum.photos/200/324', 3);

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `location`
--

CREATE TABLE `location` (
  `lid` int(11) NOT NULL,
  `country` varchar(255) NOT NULL,
  `region` varchar(255) NOT NULL,
  `city` varchar(255) NOT NULL,
  `address` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `location`
--

INSERT INTO `location` (`lid`, `country`, `region`, `city`, `address`) VALUES
(1, 'GALATI', 'GALATI\r\n', 'GALATI', 'GALATI'),
(2, 'Italia', 'Lazio', 'Roma', 'Via Esempio 456'),
(3, 'Franța', 'Île-de-France', 'Paris', 'Rue Exemple 789'),
(4, 'Spania', 'Catalunya', 'Barcelona', 'Carrer Exemple 101'),
(5, 'Germania', 'Bavaria', 'Munchen', 'Musterstraße 202'),
(6, 'Marea Britanie', 'Anglia', 'Londra', 'Exemplu Street 303'),
(7, 'SUA', 'California', 'Los Angeles', '123 Hollywood Blvd'),
(8, 'Australia', 'New South Wales', 'Sydney', 'Example Road 404'),
(9, 'Japonia', 'Tokyo', 'Tokyo', 'Shibuya-ku Example 505');

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `property`
--

CREATE TABLE `property` (
  `pid` int(11) NOT NULL,
  `ownerid` int(11) NOT NULL,
  `price` float NOT NULL,
  `guests` int(11) NOT NULL,
  `bathrooms` int(11) NOT NULL,
  `bedrooms` int(11) NOT NULL,
  `beds` int(11) NOT NULL,
  `favorite` tinyint(1) DEFAULT 0,
  `description` text DEFAULT NULL,
  `type` varchar(255) NOT NULL,
  `lid` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `property`
--

INSERT INTO `property` (`pid`, `ownerid`, `price`, `guests`, `bathrooms`, `bedrooms`, `beds`, `favorite`, `description`, `type`, `lid`) VALUES
(1, 1, 250.5, 4, 2, 2, 3, 1, 'Proprietate modernă aproape de centru', 'Apartament', 1),
(2, 1, 450, 6, 3, 3, 4, 0, 'Casă cu grădină mare și piscină', 'Casă', 2),
(3, 1, 120, 2, 1, 1, 2, 1, 'Apartament confortabil într-o zonă liniștită', 'Apartament', 3),
(4, 4, 800, 8, 4, 4, 5, 0, 'Vila de lux cu vedere panoramică', 'Vila', 4),
(5, 5, 200, 3, 1, 2, 2, 1, 'Cabana rustică în mijlocul naturii', 'Cabana', 5),
(6, 6, 350, 5, 2, 3, 4, 0, 'Apartament central cu facilități moderne', 'Apartament', 6),
(7, 7, 150, 2, 1, 1, 1, 1, 'Garsonieră confortabilă aproape de transportul public', 'Garsonieră', 7),
(8, 1, 500, 7, 3, 4, 6, 1, 'Casă mare cu teren de fotbal', 'Casă', 8),
(9, 9, 300, 4, 2, 3, 4, 0, 'Apartament în cartier rezidențial liniștit', 'Apartament', 9),
(10, 1, 123, 1231, 12, 12, 12, 0, 'barosaneala', 'Apartment', 1),
(18, 1, 100, 2, 1, 1, 1, 0, 'New property', 'apartment', 1);

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `property_features`
--

CREATE TABLE `property_features` (
  `id` int(11) NOT NULL,
  `fid` int(11) NOT NULL,
  `pid` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `property_features`
--

INSERT INTO `property_features` (`id`, `fid`, `pid`) VALUES
(1, 1, 1),
(2, 2, 1),
(3, 3, 2),
(4, 4, 3),
(5, 5, 4),
(6, 6, 5),
(7, 1, 6),
(8, 2, 7),
(9, 3, 8),
(10, 4, 9),
(11, 3, 6);

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `review`
--

CREATE TABLE `review` (
  `rid` int(11) NOT NULL,
  `pid` int(11) NOT NULL,
  `uid` int(11) NOT NULL,
  `rating` int(11) NOT NULL,
  `revtext` text DEFAULT NULL,
  `date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `review`
--

INSERT INTO `review` (`rid`, `pid`, `uid`, `rating`, `revtext`, `date`) VALUES
(1, 1, 2, 5, 'Locație excelentă, foarte confortabilă!', '2025-01-10'),
(2, 2, 3, 4, 'Casă frumoasă, dar piscina ar putea fi mai mare.', '2025-01-11'),
(3, 3, 4, 3, 'Apartament ok, dar nu prea liniștit.', '2025-01-12'),
(4, 4, 5, 5, 'Vila a fost superbă, am avut o vacanță minunată!', '2025-01-13'),
(5, 5, 6, 2, 'Cabana nu a fost la nivelul așteptărilor.', '2025-01-14'),
(6, 6, 7, 4, 'Apartament curat, dar puțin înghesuit pentru 4 persoane.', '2025-01-15'),
(7, 7, 8, 5, 'Garsoniera este perfectă pentru o vacanță scurtă!', '2025-01-16'),
(8, 8, 9, 3, 'Casa este frumoasă, dar destul de departe de centru.', '2025-01-17'),
(9, 9, 10, 4, 'Apartament frumos, însă ar putea fi mai spațios.', '2025-01-18');

-- --------------------------------------------------------

--
-- Structură tabel pentru tabel `user_acc`
--

CREATE TABLE `user_acc` (
  `uid` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('client','host','admin') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Eliminarea datelor din tabel `user_acc`
--

INSERT INTO `user_acc` (`uid`, `email`, `name`, `password`, `role`) VALUES
(1, 'GEORGEMARIN', 'GEORGEMARIN', 'GEORGEMARIN', 'admin'),
(2, 'jane.smith@example.com', 'Jane Smith', 'password456', 'host'),
(3, 'alice.jones@example.com', 'Alice Jones', 'password789', 'host'),
(4, 'bob.white@example.com', 'Bob White', 'password321', 'host'),
(5, 'carol.green@example.com', 'Carol Green', 'password654', 'client'),
(6, 'david.black@example.com', 'David Black', 'password987', 'client'),
(7, 'emma.williams@example.com', 'Emma Williams', 'password159', 'admin'),
(8, 'george.miller@example.com', 'George Miller', 'password753', 'client'),
(9, 'lucy.johnson@example.com', 'Lucy Johnson', 'password852', 'client'),
(10, 'michael.brown@example.com', 'Michael Brown', 'password963', 'admin'),
(28, 'ASDAS', 'ASDAS', 'ASDASDAS', 'client');

--
-- Indexuri pentru tabele eliminate
--

--
-- Indexuri pentru tabele `booking`
--
ALTER TABLE `booking`
  ADD PRIMARY KEY (`bid`),
  ADD KEY `uid` (`uid`),
  ADD KEY `pid` (`pid`);

--
-- Indexuri pentru tabele `features`
--
ALTER TABLE `features`
  ADD PRIMARY KEY (`fid`);

--
-- Indexuri pentru tabele `images`
--
ALTER TABLE `images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `images_ibfk_1` (`pid`);

--
-- Indexuri pentru tabele `location`
--
ALTER TABLE `location`
  ADD PRIMARY KEY (`lid`);

--
-- Indexuri pentru tabele `property`
--
ALTER TABLE `property`
  ADD PRIMARY KEY (`pid`),
  ADD KEY `lid` (`lid`),
  ADD KEY `ownerid` (`ownerid`);

--
-- Indexuri pentru tabele `property_features`
--
ALTER TABLE `property_features`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fid` (`fid`),
  ADD KEY `pid` (`pid`);

--
-- Indexuri pentru tabele `review`
--
ALTER TABLE `review`
  ADD PRIMARY KEY (`rid`),
  ADD KEY `pid` (`pid`),
  ADD KEY `uid` (`uid`);

--
-- Indexuri pentru tabele `user_acc`
--
ALTER TABLE `user_acc`
  ADD PRIMARY KEY (`uid`);

--
-- AUTO_INCREMENT pentru tabele eliminate
--

--
-- AUTO_INCREMENT pentru tabele `booking`
--
ALTER TABLE `booking`
  MODIFY `bid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT pentru tabele `features`
--
ALTER TABLE `features`
  MODIFY `fid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT pentru tabele `images`
--
ALTER TABLE `images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT pentru tabele `location`
--
ALTER TABLE `location`
  MODIFY `lid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT pentru tabele `property`
--
ALTER TABLE `property`
  MODIFY `pid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT pentru tabele `property_features`
--
ALTER TABLE `property_features`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT pentru tabele `review`
--
ALTER TABLE `review`
  MODIFY `rid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT pentru tabele `user_acc`
--
ALTER TABLE `user_acc`
  MODIFY `uid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- Constrângeri pentru tabele eliminate
--

--
-- Constrângeri pentru tabele `booking`
--
ALTER TABLE `booking`
  ADD CONSTRAINT `booking_ibfk_1` FOREIGN KEY (`uid`) REFERENCES `user_acc` (`uid`),
  ADD CONSTRAINT `booking_ibfk_2` FOREIGN KEY (`pid`) REFERENCES `property` (`pid`);

--
-- Constrângeri pentru tabele `images`
--
ALTER TABLE `images`
  ADD CONSTRAINT `images_ibfk_1` FOREIGN KEY (`pid`) REFERENCES `property` (`pid`) ON DELETE CASCADE;

--
-- Constrângeri pentru tabele `property`
--
ALTER TABLE `property`
  ADD CONSTRAINT `property_ibfk_1` FOREIGN KEY (`lid`) REFERENCES `location` (`lid`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `property_ibfk_2` FOREIGN KEY (`ownerid`) REFERENCES `user_acc` (`uid`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constrângeri pentru tabele `property_features`
--
ALTER TABLE `property_features`
  ADD CONSTRAINT `property_features_ibfk_1` FOREIGN KEY (`fid`) REFERENCES `features` (`fid`),
  ADD CONSTRAINT `property_features_ibfk_2` FOREIGN KEY (`pid`) REFERENCES `property` (`pid`);

--
-- Constrângeri pentru tabele `review`
--
ALTER TABLE `review`
  ADD CONSTRAINT `review_ibfk_1` FOREIGN KEY (`pid`) REFERENCES `property` (`pid`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `review_ibfk_2` FOREIGN KEY (`uid`) REFERENCES `user_acc` (`uid`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
