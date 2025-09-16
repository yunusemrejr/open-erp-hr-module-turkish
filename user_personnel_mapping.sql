-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Sep 04, 2025 at 04:03 AM
-- Server version: 10.6.22-MariaDB-cll-lve
-- PHP Version: 8.3.22

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `YUNUS_ERP_HR_CENTRAL`
--

-- --------------------------------------------------------

--
-- Table structure for table `user_personnel_mapping`
--

CREATE TABLE `user_personnel_mapping` (
  `mapping_id` int(11) NOT NULL,
  `kullanici_id` int(11) NOT NULL,
  `personelid` int(11) NOT NULL,
  `mapped_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `mapped_by` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Indexes for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  ADD PRIMARY KEY (`mapping_id`),
  ADD UNIQUE KEY `unique_user_personnel` (`kullanici_id`,`personelid`),
  ADD KEY `fk_mapping_kullanici` (`kullanici_id`),
  ADD KEY `fk_mapping_personel` (`personelid`);

--
-- AUTO_INCREMENT for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  MODIFY `mapping_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Constraints for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  ADD CONSTRAINT `fk_mapping_kullanici` FOREIGN KEY (`kullanici_id`) REFERENCES `kullanici` (`kullanici_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_mapping_personel` FOREIGN KEY (`personelid`) REFERENCES `personel` (`personelid`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
