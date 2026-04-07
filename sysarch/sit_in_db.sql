-- phpMyAdmin SQL Dump
-- version 5.2.1

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- 1. CREATE THE DATABASE IF IT DOESN'T EXIST
CREATE DATABASE IF NOT EXISTS `sit_in_db`;

-- 2. TELL MYSQL TO USE THIS DATABASE FOR THE FOLLOWING COMMANDS
USE `sit_in_db`;

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------

-- Table structure for table `admins`
CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `admins` (`id`, `username`, `password`, `full_name`, `created_at`) VALUES
(3, 'admin', 'admin123', 'CCS Administrator', '2026-03-25 14:12:26');

-- --------------------------------------------------------

-- Table structure for table `announcements`
CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `content` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `sit_in_records`
CREATE TABLE `sit_in_records` (
  `id` int(11) NOT NULL,
  `id_number` varchar(50) NOT NULL,
  `purpose` varchar(100) DEFAULT NULL,
  `lab_number` varchar(10) DEFAULT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `logout_time` timestamp NULL DEFAULT NULL,
  `status` enum('active','completed') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

-- Table structure for table `users`
CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `id_number` varchar(50) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `course` varchar(50) NOT NULL,
  `course_level` int(2) NOT NULL,
  `email` varchar(150) NOT NULL,
  `address` text NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `profile_picture` varchar(255) DEFAULT 'Studentlogo.png'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`, `id_number`, `last_name`, `first_name`, `middle_name`, `course`, `course_level`, `email`, `address`, `password`, `created_at`, `profile_picture`) VALUES
(1, '1234', 'licardo', 'Gian', 'jared', 'BS Crim', 4, 'gianlicardo@gmail.com', 'Lapu-Lapu City', '$2y$10$fgb0hSpVgy6Bs8x7NaFp..f2RDyMRMtF287QyT782sCQ5.pR4V1C6', '2026-03-18 13:52:00', 'profile_1_1774307927.jpg'),
(2, '2005', 'Sermonia', 'John Carlo', 'Dominguez', 'BSIT', 3, 'Sermonia@gmail.com', 'Lapu-Lapu City', '$2y$10$.KKclluA4QlJ96Tw7d0fwu4q1f464t3oexWd2ibFcsMgZtN6VVUtG', '2026-03-25 14:44:51', 'profile_2_1774450635.png');

-- Indexes
ALTER TABLE `admins` ADD PRIMARY KEY (`id`), ADD UNIQUE KEY `username` (`username`);
ALTER TABLE `announcements` ADD PRIMARY KEY (`id`);
ALTER TABLE `sit_in_records` ADD PRIMARY KEY (`id`);
ALTER TABLE `users` ADD PRIMARY KEY (`id`), ADD UNIQUE KEY `id_number` (`id_number`), ADD UNIQUE KEY `email` (`email`);

-- Auto Increments
ALTER TABLE `admins` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;
ALTER TABLE `announcements` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `sit_in_records` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `users` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

COMMIT;