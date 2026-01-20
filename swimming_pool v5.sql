-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 03, 2025 at 11:37 PM
-- Server version: 8.0.39
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `swimming_pool`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `member_id` int DEFAULT NULL,
  `date` date DEFAULT NULL,
  `status` enum('present','absent') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'present'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `pool_id`, `member_id`, `date`, `status`) VALUES
(1, 1, 101, '2025-07-25', 'present');

-- --------------------------------------------------------

--
-- Table structure for table `batch_timings`
--

CREATE TABLE `batch_timings` (
  `id` int NOT NULL,
  `pool_id` int NOT NULL,
  `batch_name` varchar(100) NOT NULL,
  `time` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `batch_timings`
--

INSERT INTO `batch_timings` (`id`, `pool_id`, `batch_name`, `time`) VALUES
(8, 1, 'Early Morning In', '05:00:00'),
(9, 1, 'Morning In', '06:00:00'),
(10, 1, 'Mid-Day Out', '14:00:00'),
(11, 1, 'Afternoon In', '14:00:00'),
(12, 1, 'Evening Out', '22:00:00'),
(13, 1, 'Late Evening Out', '23:00:00'),
(14, 1, 'General Purpose Time', '12:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `branch_admins`
--

CREATE TABLE `branch_admins` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `branch_admins`
--

INSERT INTO `branch_admins` (`id`, `pool_id`, `name`, `contact`, `username`, `password`) VALUES
(1, 1, 'Swimming Pool, Akola', 'N/A', 'akola@gmail.com', '$2y$10$YourHashedPasswordHere'),
(3, 3, 'Swimming Pool, Hingoli', 'N/A', 'hingoli@gmail.com', '$2y$10$YourHashedPasswordHere'),
(4, 4, 'Swimming Pool, Nashik', 'N/A', 'nashik@gmail.com', '$2y$10$YourHashedPasswordHere'),
(10, 10, 'mumbai branch', NULL, 'mumbai@admin.com', '$2y$10$ewxUXxRTfQ7BMH74DBjVwee51KTrCdxB61DsNdqpulnNHZRagtqPe'),
(11, 11, 'amravati branch', NULL, 'amravati@admin.com', '$2y$10$0jbXJAdAER09BjeGVc8C8enrCh3m9yQVvxFO8edFj4l0nBMAAmkdK');

-- --------------------------------------------------------

--
-- Table structure for table `course_fees`
--

CREATE TABLE `course_fees` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `course_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration` int DEFAULT NULL,
  `fee` int DEFAULT NULL,
  `plan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `course_type` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `normal_fee` int NOT NULL,
  `renewal_fee` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `course_fees`
--

INSERT INTO `course_fees` (`id`, `pool_id`, `course_name`, `duration`, `fee`, `plan`, `course_type`, `normal_fee`, `renewal_fee`) VALUES
(1, 1, NULL, NULL, NULL, '1 Month', 'Swimmer', 1269, 1100),
(2, 1, NULL, NULL, NULL, '1 Month', 'Swimmer', 1100, 900),
(3, 1, NULL, NULL, NULL, '3 Month', 'Non Swimmer', 3000, 2800),
(4, 1, NULL, NULL, NULL, '3 Month', 'Swimmer', 2800, 2500),
(5, 1, NULL, NULL, NULL, '6 Month', 'Non Swimmer', 5500, 5200),
(6, 1, NULL, NULL, NULL, '6 Month', 'Swimmer', 5200, 5000),
(12, 1, NULL, NULL, NULL, '6 Month', 'Swimmer', 6000, 6000),
(13, 1, NULL, NULL, NULL, '6 Month', 'Swimmer', 6000, 6000),
(14, 1, NULL, NULL, NULL, '3 Month', 'Non Swimmer', 3000, 3000),
(15, 1, NULL, NULL, NULL, '3 Month', 'Non Swimmer', 3000, 3000),
(16, 1, NULL, NULL, NULL, '6 Month', 'Swimmer', 6000, 6000),
(17, 1, NULL, NULL, NULL, '3 Month', 'Swimmer', 3000, 3000),
(18, 1, NULL, NULL, NULL, '5 month', 'Non Swimmer', 5000, 4800),
(19, 1, NULL, NULL, NULL, '5 month', 'Non Swimmer', 5000, 4800),
(20, 1, NULL, NULL, NULL, '7 month', 'Non Swimmer', 7000, 6800);

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `staff_id` int DEFAULT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `amount` int DEFAULT NULL,
  `date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `expenses`
--

INSERT INTO `expenses` (`id`, `pool_id`, `staff_id`, `title`, `description`, `amount`, `date`) VALUES
(8, 1, 4, 'hhhh', '0', 2000, '2025-08-01'),
(9, 1, 4, 'yyyyy', '0', 0, '2025-08-01'),
(10, 1, 5, 'Chlorine supply', '2', 200, '2025-08-01');

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

CREATE TABLE `members` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profession` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `course_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `total_fee` int DEFAULT NULL,
  `paid_fee` int DEFAULT NULL,
  `payment_method` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'cash',
  `paid_cash` int DEFAULT '0',
  `paid_online` int DEFAULT '0',
  `remaining_fee` int DEFAULT NULL,
  `status` enum('active','inactive') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `photo` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `member_id` int NOT NULL,
  `shift_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `batch_time1_id` int DEFAULT NULL,
  `batch_time2_id` int DEFAULT NULL,
  `discount_applied` int DEFAULT '0',
  `barcode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `access_enabled` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`id`, `pool_id`, `name`, `contact`, `gender`, `profession`, `address`, `course_type`, `plan`, `start_date`, `end_date`, `total_fee`, `paid_fee`, `payment_method`, `paid_cash`, `paid_online`, `remaining_fee`, `status`, `photo`, `created_at`, `member_id`, `shift_type`, `batch_time1_id`, `batch_time2_id`, `discount_applied`, `barcode`, `access_enabled`) VALUES
(101, 1, 'Current Month Member 1', '1111111111', 'Male', NULL, NULL, 'Swimmer', '1 Month', '2025-09-27', '2025-10-27', 900, 900, 'cash', 900, 0, 0, 'active', NULL, '2025-07-25 04:59:29', 101, NULL, NULL, NULL, 0, NULL, 1),
(102, 1, 'Current Month Member 2', '2222222222', 'Female', NULL, NULL, 'Non Swimmer', '3 Month', '2025-07-25', '2025-10-25', 3000, 2000, 'cash', 2000, 0, 1000, 'active', NULL, '2025-07-25 04:59:29', 102, NULL, NULL, NULL, 0, NULL, 1),
(103, 1, 'Previous Month Member', '3333333333', 'Male', NULL, NULL, 'Swimmer', '1 Month', '2025-06-25', '2025-07-25', 1100, 1100, 'cash', 1100, 0, 0, 'active', NULL, '2025-06-25 04:59:29', 103, NULL, NULL, NULL, 0, NULL, 1),
(104, 1, 'Expiring Soon Member', '4444444444', 'Female', NULL, NULL, 'Swimmer', '1 Month', '2025-07-05', '2025-08-04', 1100, 1100, 'cash', 1100, 0, 0, 'active', NULL, '2025-06-25 04:59:29', 104, NULL, NULL, NULL, 0, NULL, 1),
(105, 1, 'sasx', '4444444444', 'Male', 'jhv', 'hgvhv', 'Non Swimmer', '1 Month', '2025-07-25', '2025-08-25', 1300, 200, 'cash', 200, 0, 600, 'active', 'member_1_1753400978.png', '2025-07-25 05:19:38', 105, '1 Batch', NULL, NULL, 500, 'MEMBER-1-105', 1),
(107, 1, 'rutik bisne', '1111111111', 'Male', 'student', 'amravati', 'Non Swimmer', '7 month', '2025-07-28', '2025-07-28', 7000, 6000, 'cash', 6000, 0, 900, 'active', 'member_1_1753725502.png', '2025-07-28 23:28:22', 106, '2 Batches', 2, 6, 100, 'MEMBER-1-106', 1),
(108, 1, 'athar shaikh', '444444444', 'Male', 'student', 'amravati', 'Swimmer', '1 Month', '2025-07-28', '2025-08-28', 1269, 0, 'cash', 0, 0, 1169, 'active', 'member_1_1753735844.png', '2025-07-29 02:20:44', 107, '2 Batches', 6, 7, 100, 'MEMBER-1-107', 1),
(109, 1, 'gggg', '1111111111', 'Male', 'ggg', 'ggg', 'Swimmer', '1 Month', '2025-07-28', '2025-08-28', 1269, 1069, 'cash', 1069, 0, 0, 'active', 'member_1_1753735926.png', '2025-07-29 02:22:06', 108, '2 Batches', 2, 6, 200, 'MEMBER-1-108', 1),
(110, 1, 'gggg', '0000000000', 'Male', 'sadc', 'sadc', 'Swimmer', '6 Month', '2025-07-28', '2026-01-28', 5200, 5100, 'cash', 5100, 0, 0, 'active', 'member_1_1753737004.png', '2025-07-29 02:40:04', 109, '1 Batch', 2, NULL, 100, 'MEMBER-1-109', 1),
(111, 1, 'sasdc', '11111111111', 'Male', 'asdcs', 'sacdsac', 'Non Swimmer', '3 Month', '2026-01-29', '2026-04-29', 2800, 2000, 'cash', 2000, 0, 800, 'active', 'member_111_1753739161.png', '2025-07-29 02:50:17', 110, '1 Batch', 3, NULL, 100, 'MEMBER-1-110', 1),
(112, 1, 'Kunal Anilrao Ubnare', '7798346424', 'Male', 'Unemployed', 'Amravati', 'Swimmer', '3 Month', '2025-08-05', '2025-11-05', 2800, 1585, 'cash', 1585, 0, 0, 'active', 'member_1_1753909608.png', '2025-07-31 02:36:48', 111, '2 Batches', 3, 7, 1215, 'MEMBER-1-111', 1),
(113, 1, 'Tarique Shaikh', '9955866487', 'Male', 'Engineer', 'Pune', 'Swimmer', '1 Month', '2025-08-31', '2025-10-01', 1100, 84, 'cash', 84, 0, 1016, 'active', 'member_1_1753912068.png', '2025-07-31 03:17:48', 112, '1 Batch', 3, NULL, 385, 'MEMBER-1-112', 1),
(114, 1, 'kunal ubnare', '9325204810', 'Male', 'student', 'hinjewadi,pune', 'Non Swimmer', '3 Month', '2025-07-31', '2025-10-31', 3000, 2800, 'cash', 2800, 0, 0, 'active', 'member_1_1753985552.png', '2025-07-31 23:42:32', 113, '2 Batches', 6, 4, 200, 'MEMBER-1-113', 1),
(115, 1, 'abhay', '9325204810', 'Male', 'student', 'hinjewadi, pune', 'Non Swimmer', '3 Month', '2025-07-31', '2025-10-31', 3000, 2900, 'cash', 2900, 0, 0, 'active', 'member_115_1753987156.png', '2025-07-31 23:47:32', 114, '1 Batch', 2, NULL, 100, 'MEMBER-1-114', 1),
(116, 1, 'rohan', '9325204810', 'Male', 'student', 'pune', 'Non Swimmer', '3 Month', '2026-08-02', '2026-11-02', 2800, 2800, 'cash+online', 800, 2000, 0, 'active', 'member_1_1753990407.png', '2025-08-01 01:03:27', 115, '1 Batch', 2, NULL, 100, 'MEMBER-1-115', 1),
(117, 1, 'kumar', '9325204810', 'Male', 'engineer', 'pune', 'Swimmer', '1 Month', '2025-08-01', '2025-09-01', 1269, 1069, 'cash+online', 69, 1000, 0, 'active', 'member_1_1754007997.png', '2025-08-01 05:56:37', 116, '1 Batch', 3, NULL, 200, 'MEMBER-1-116', 1),
(118, 1, 'Brad Pitt', '9568795412', 'Other', 'Freelancer', 'chandikapur', 'Swimmer', '3 Month', '2025-08-03', '2025-11-03', 2800, 2799, 'cash+online', 799, 2000, 1, 'active', 'member_1_1754232393.png', '2025-08-03 20:16:33', 117, '2 Batches', 6, 7, 0, 'MEMBER-1-117', 1);

-- --------------------------------------------------------

--
-- Table structure for table `member_batch_timings`
--

CREATE TABLE `member_batch_timings` (
  `id` int NOT NULL,
  `pool_id` int NOT NULL,
  `batch_name` varchar(100) NOT NULL,
  `time` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `member_batch_timings`
--

INSERT INTO `member_batch_timings` (`id`, `pool_id`, `batch_name`, `time`) VALUES
(2, 1, 'Early Morning Batch', '06:00:00'),
(3, 1, 'Morning Batch', '07:00:00'),
(4, 1, 'Ladies Batch', '11:00:00'),
(5, 1, 'Kids Batch', '16:00:00'),
(6, 1, 'Evening Batch', '18:00:00'),
(7, 1, 'Late Evening Batch', '19:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `renewals`
--

CREATE TABLE `renewals` (
  `id` int NOT NULL,
  `member_id` int DEFAULT NULL,
  `pool_id` int DEFAULT NULL,
  `plan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `paid_fee` int DEFAULT NULL,
  `payment_method` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'cash',
  `paid_cash` int DEFAULT '0',
  `paid_online` int DEFAULT '0',
  `receipt_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `renewals`
--

INSERT INTO `renewals` (`id`, `member_id`, `pool_id`, `plan`, `start_date`, `end_date`, `paid_fee`, `payment_method`, `paid_cash`, `paid_online`, `receipt_no`, `date`) VALUES
(5, 15, 7, '1 Month', '2025-08-02', '2025-09-02', 48, 'cash', 48, 0, 'B7-REN-1752783862', '2025-07-18 01:54:22'),
(201, 101, 1, '1 Month', '2025-07-25', '2025-08-25', 900, 'cash', 900, 0, 'REN-TEST-1', '2025-07-25 04:59:29'),
(202, 103, 1, '1 Month', '2025-06-25', '2025-07-25', 900, 'cash', 900, 0, 'REN-TEST-2', '2025-06-25 04:59:29'),
(203, 101, 1, '1 Month', '2025-08-26', '2025-09-26', 900, 'cash', 900, 0, 'REN-1-1753402457', '2025-07-25 05:44:17'),
(204, 101, 1, '1 Month', '2025-08-26', '2025-09-26', 900, 'cash', 900, 0, 'REN-1-1753402564', '2025-07-25 05:46:04'),
(205, 101, 1, '1 Month', '2025-09-27', '2025-10-27', 900, 'cash', 900, 0, 'REN-1-1753402732', '2025-07-25 05:48:52'),
(206, 111, 1, '3 Month', '2026-01-29', '2026-04-29', 2000, 'cash', 2000, 0, 'REN-1-1753743521', '2025-07-29 04:28:42'),
(207, 111, 1, '3 Month', '2026-01-29', '2026-04-29', 2000, 'cash', 2000, 0, 'REN-1-1753743626', '2025-07-29 04:30:26'),
(208, 113, 1, '1 Month', '2025-08-31', '2025-10-01', 84, 'cash', 84, 0, 'REN-1-1753912180', '2025-07-31 03:19:40'),
(213, 116, 1, '6 Month', '2026-02-01', '2026-08-01', 5200, 'cash+online', 200, 5000, 'REN-1-1753993077', '2025-08-01 01:47:57'),
(214, 116, 1, '3 Month', '2026-08-02', '2026-11-02', 2800, 'cash+online', 800, 2000, 'REN-1-1753993094', '2025-08-01 01:48:14');

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shift_time` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `salary` int DEFAULT NULL,
  `shift1_in_id` int DEFAULT NULL,
  `shift1_out_id` int DEFAULT NULL,
  `shift2_in_id` int DEFAULT NULL,
  `shift2_out_id` int DEFAULT NULL,
  `late_cut` int DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `role` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `gender` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_number` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `barcode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`id`, `pool_id`, `name`, `shift_time`, `salary`, `shift1_in_id`, `shift1_out_id`, `shift2_in_id`, `shift2_out_id`, `late_cut`, `created_at`, `role`, `photo`, `address`, `gender`, `mobile_number`, `barcode`) VALUES
(3, 1, 'tarique', NULL, 5000, NULL, NULL, NULL, NULL, 0, '2025-07-19 01:49:56', 'coach', NULL, 'akola', 'Male', '3925784517', NULL),
(4, 1, 'Prasenjit mahendra Bagade', NULL, 5000, NULL, NULL, NULL, NULL, 0, '2025-07-23 01:37:56', 'coach', NULL, 'hinjewadi, pune', 'Male', '09325204810', 'STAFF-1-1753214876'),
(5, 1, 'abahay sharnagat', NULL, 5000, NULL, NULL, NULL, NULL, 0, '2025-07-23 01:40:44', 'coach', NULL, 'hinjewadi, pune, maharastra', 'Male', '4567851232', 'STAFF-1-1753215044'),
(6, 1, 'akash', NULL, 5000, NULL, NULL, NULL, NULL, 0, '2025-07-25 02:21:33', 'coach', NULL, 'akola', 'Male', '4444444444', 'STAFF-1-1753390293'),
(8, 1, 'kunal', NULL, 5000, 1, 2, 2, 3, 0, '2025-07-28 16:21:59', 'coach', 'staff_1_1753699919.png', 'amravati', 'Male', '1111111111', 'STAFF-1-1753699919'),
(9, 1, 'rutvik', NULL, 5000, 1, 2, 3, 4, 0, '2025-07-28 17:50:35', 'coach', 'staff_1_1753705235.png', 'amravati', 'Male', '4444444444', 'STAFF-1-1753705235');

-- --------------------------------------------------------

--
-- Table structure for table `staff_attendance`
--

CREATE TABLE `staff_attendance` (
  `id` int NOT NULL,
  `pool_id` int DEFAULT NULL,
  `staff_id` int DEFAULT NULL,
  `date` date NOT NULL,
  `in_time` time DEFAULT NULL,
  `out_time` time DEFAULT NULL,
  `status` enum('present','absent','late') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `swimming_pools`
--

CREATE TABLE `swimming_pools` (
  `id` int NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `swimming_pools`
--

INSERT INTO `swimming_pools` (`id`, `name`, `address`, `email`, `password`, `created_at`) VALUES
(1, 'Swimming Pool, Akola', 'Akola', 'akola@gmail.com', '$2y$10$YourHashedPasswordHere', '2025-07-12 19:19:42'),
(3, 'Swimming Pool, Hingoli', 'Hingoli', 'hingoli@gmail.com', '$2y$10$YourHashedPasswordHere', '2025-07-12 19:20:24'),
(4, 'Swimming Pool, Nashik', 'Nashik', 'nashik@gmail.com', '$2y$10$YourHashedPasswordHere', '2025-07-13 17:13:16'),
(10, 'mumbai branch', 'mumbai', 'mumbai@admin.com', '$2y$10$ewxUXxRTfQ7BMH74DBjVwee51KTrCdxB61DsNdqpulnNHZRagtqPe', '2025-07-27 05:22:04'),
(11, 'amravati branch', 'amravati', 'amravati@admin.com', '$2y$10$0jbXJAdAER09BjeGVc8C8enrCh3m9yQVvxFO8edFj4l0nBMAAmkdK', '2025-07-27 05:54:54');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('admin','branch_admin','staff') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`) VALUES
(1, 'admin@swim.com', '$2y$10$uXHM2SzvO1NPG2SYgJ3youoQ6L7fpFCILMdoMv3liCCAqt0kexBxi', 'admin'),
(2, 'akola@gmail.com', '$2y$10$72jaI7sIdT7/MEZ/x/rv4.S.fAd3WdOhcwrEGx2OLdZ.8YqjKaudq', 'branch_admin'),
(4, 'hingoli@gmail.com', '$2y$10$YourHashedPasswordHere', 'branch_admin'),
(5, 'nashik@gmail.com', '$2y$10$YourHashedPasswordHere', 'branch_admin'),
(11, 'mumbai@admin.com', '$2y$10$ewxUXxRTfQ7BMH74DBjVwee51KTrCdxB61DsNdqpulnNHZRagtqPe', 'branch_admin'),
(12, 'amravati@admin.com', '$2y$10$0jbXJAdAER09BjeGVc8C8enrCh3m9yQVvxFO8edFj4l0nBMAAmkdK', 'branch_admin');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `batch_timings`
--
ALTER TABLE `batch_timings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `branch_admins`
--
ALTER TABLE `branch_admins`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `course_fees`
--
ALTER TABLE `course_fees`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pool_id` (`pool_id`,`member_id`);

--
-- Indexes for table `member_batch_timings`
--
ALTER TABLE `member_batch_timings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `renewals`
--
ALTER TABLE `renewals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`);

--
-- Indexes for table `staff_attendance`
--
ALTER TABLE `staff_attendance`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pool_id` (`pool_id`),
  ADD KEY `staff_id` (`staff_id`);

--
-- Indexes for table `swimming_pools`
--
ALTER TABLE `swimming_pools`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `batch_timings`
--
ALTER TABLE `batch_timings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `branch_admins`
--
ALTER TABLE `branch_admins`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `course_fees`
--
ALTER TABLE `course_fees`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `members`
--
ALTER TABLE `members`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=119;

--
-- AUTO_INCREMENT for table `member_batch_timings`
--
ALTER TABLE `member_batch_timings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `renewals`
--
ALTER TABLE `renewals`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=215;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `staff_attendance`
--
ALTER TABLE `staff_attendance`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `swimming_pools`
--
ALTER TABLE `swimming_pools`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`pool_id`) REFERENCES `swimming_pools` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `branch_admins`
--
ALTER TABLE `branch_admins`
  ADD CONSTRAINT `branch_admins_ibfk_1` FOREIGN KEY (`pool_id`) REFERENCES `swimming_pools` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `course_fees`
--
ALTER TABLE `course_fees`
  ADD CONSTRAINT `course_fees_ibfk_1` FOREIGN KEY (`pool_id`) REFERENCES `swimming_pools` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `members`
--
ALTER TABLE `members`
  ADD CONSTRAINT `members_ibfk_1` FOREIGN KEY (`pool_id`) REFERENCES `swimming_pools` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
