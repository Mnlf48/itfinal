-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 14, 2025 at 03:52 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `itfinal`
--

DELIMITER $$
--
-- Procedures
--
CREATE PROCEDURE `sp_assign_ticket` (IN `p_ticket_id` INT, IN `p_technician_id` INT, IN `p_assigned_by` INT)   BEGIN
    DECLARE v_ticket_number VARCHAR(50);
    DECLARE v_ticket_title VARCHAR(255);
    
    START TRANSACTION;
    
    -- Get ticket details
    SELECT ticket_number, title INTO v_ticket_number, v_ticket_title
    FROM tickets
    WHERE ticket_id = p_ticket_id;
    
    -- Update ticket
    UPDATE tickets
    SET assigned_to = p_technician_id,
        status_id = 2,
        updated_at = NOW()
    WHERE ticket_id = p_ticket_id;
    
    -- Insert history
    INSERT INTO ticket_history (ticket_id, user_id, action_type, field_changed, new_value)
    VALUES (p_ticket_id, p_assigned_by, 'ASSIGNED', 'assigned_to', p_technician_id);
    
    -- Insert performance record
    INSERT INTO technician_performance (technician_id, ticket_id, assigned_at)
    VALUES (p_technician_id, p_ticket_id, NOW());
    
    -- Create notification
    INSERT INTO notifications (user_id, ticket_id, title, message, notification_type)
    VALUES (
        p_technician_id,
        p_ticket_id,
        'New Ticket Assigned',
        CONCAT('Ticket #', v_ticket_number, ' - ', v_ticket_title, ' has been assigned to you'),
        'ASSIGNMENT'
    );
    
    COMMIT;
END$$

CREATE PROCEDURE `sp_close_ticket` (IN `p_ticket_id` INT, IN `p_closed_by` INT, IN `p_close_comment` TEXT)   BEGIN
    START TRANSACTION;
    
    -- Update ticket
    UPDATE tickets
    SET status_id = 6,
        closed_at = NOW(),
        updated_at = NOW()
    WHERE ticket_id = p_ticket_id;
    
    -- Insert history
    INSERT INTO ticket_history (ticket_id, user_id, action_type, comment)
    VALUES (p_ticket_id, p_closed_by, 'CLOSED', p_close_comment);
    
    COMMIT;
END$$

CREATE PROCEDURE `sp_create_ticket` (IN `p_title` VARCHAR(255), IN `p_description` TEXT, IN `p_user_id` INT, IN `p_category_id` INT, IN `p_priority_id` INT, OUT `p_ticket_id` INT, OUT `p_ticket_number` VARCHAR(50), OUT `p_error_message` VARCHAR(255))   BEGIN
    DECLARE v_category_active TINYINT(1);
    DECLARE v_priority_exists INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SET p_error_message = 'Error creating ticket';
        SET p_ticket_id = NULL;
        SET p_ticket_number = NULL;
    END;
    
    START TRANSACTION;
    
    -- Validate category
    SELECT is_active INTO v_category_active
    FROM categories
    WHERE category_id = p_category_id;
    
    IF v_category_active IS NULL OR v_category_active = 0 THEN
        SET p_error_message = 'Invalid or inactive category';
        ROLLBACK;
    ELSE
        -- Validate priority
        SELECT COUNT(*) INTO v_priority_exists
        FROM priorities
        WHERE priority_id = p_priority_id;
        
        IF v_priority_exists = 0 THEN
            SET p_error_message = 'Invalid priority';
            ROLLBACK;
        ELSE
            -- Generate ticket number
            CALL sp_generate_ticket_number(p_ticket_number);
            
            -- Insert ticket
            INSERT INTO tickets (ticket_number, title, description, user_id, category_id, priority_id, status_id)
            VALUES (p_ticket_number, p_title, p_description, p_user_id, p_category_id, p_priority_id, 1);
            
            SET p_ticket_id = LAST_INSERT_ID();
            SET p_error_message = NULL;
            
            -- Insert history
            INSERT INTO ticket_history (ticket_id, user_id, action_type, comment)
            VALUES (p_ticket_id, p_user_id, 'CREATED', 'Ticket created');
            
            COMMIT;
        END IF;
    END IF;
END$$

CREATE PROCEDURE `sp_generate_ticket_number` (OUT `ticket_num` VARCHAR(50))   BEGIN
    DECLARE current_year INT;
    DECLARE current_month VARCHAR(2);
    DECLARE ticket_count INT;
    
    SET current_year = YEAR(NOW());
    SET current_month = LPAD(MONTH(NOW()), 2, '0');
    
    -- Count tickets created in current month
    SELECT COUNT(*) + 1 INTO ticket_count
    FROM tickets
    WHERE YEAR(created_at) = current_year
      AND MONTH(created_at) = MONTH(NOW());
    
    -- Format: TKT-YYYYMM-0001
    SET ticket_num = CONCAT('TKT-', current_year, current_month, '-', LPAD(ticket_count, 4, '0'));
END$$

CREATE PROCEDURE `sp_reopen_ticket` (IN `p_ticket_id` INT, IN `p_reopened_by` INT, IN `p_reason` TEXT)   BEGIN
    DECLARE v_previous_status INT;
    DECLARE v_assigned_tech INT;
    DECLARE v_ticket_number VARCHAR(50);
    DECLARE v_current_reopen_count INT;
    
    START TRANSACTION;
    
    -- Get current status, assigned technician, and reopen count
    SELECT status_id, assigned_to, ticket_number, reopen_count
    INTO v_previous_status, v_assigned_tech, v_ticket_number, v_current_reopen_count
    FROM tickets
    WHERE ticket_id = p_ticket_id;
    
    -- Update ticket to reopened status (status_id = 8)
    UPDATE tickets
    SET status_id = 8,
        is_reopened = 1,
        reopen_count = v_current_reopen_count + 1,
        resolved_at = NULL,
        closed_at = NULL,
        updated_at = NOW()
    WHERE ticket_id = p_ticket_id;
    
    -- Insert reopen record
    INSERT INTO reopen_tickets (ticket_id, reopened_by, reopen_reason, previous_status_id)
    VALUES (p_ticket_id, p_reopened_by, p_reason, v_previous_status);
    
    -- Insert history
    INSERT INTO ticket_history (ticket_id, user_id, action_type, comment)
    VALUES (p_ticket_id, p_reopened_by, 'REOPENED', p_reason);
    
    -- Create new performance record for technician
    IF v_assigned_tech IS NOT NULL THEN
        INSERT INTO technician_performance (technician_id, ticket_id, assigned_at, is_reopened_resolution)
        VALUES (v_assigned_tech, p_ticket_id, NOW(), 1);
        
        -- Notify technician
        INSERT INTO notifications (user_id, ticket_id, title, message, notification_type)
        VALUES (
            v_assigned_tech,
            p_ticket_id,
            'Ticket Reopened',
            CONCAT('Ticket #', v_ticket_number, ' has been reopened'),
            'REOPEN'
        );
    END IF;
    
    COMMIT;
END$$

CREATE PROCEDURE `sp_resolve_ticket` (IN `p_ticket_id` INT, IN `p_resolved_by` INT, IN `p_resolution_comment` TEXT)   BEGIN
    DECLARE v_ticket_number VARCHAR(50);
    DECLARE v_ticket_user INT;
    
    START TRANSACTION;
    
    -- Get ticket details
    SELECT ticket_number, user_id INTO v_ticket_number, v_ticket_user
    FROM tickets
    WHERE ticket_id = p_ticket_id;
    
    -- Update ticket
    UPDATE tickets
    SET status_id = 5,
        resolved_at = NOW(),
        updated_at = NOW()
    WHERE ticket_id = p_ticket_id;
    
    -- Insert history
    INSERT INTO ticket_history (ticket_id, user_id, action_type, comment)
    VALUES (p_ticket_id, p_resolved_by, 'RESOLVED', p_resolution_comment);
    
    -- Notify ticket owner
    INSERT INTO notifications (user_id, ticket_id, title, message, notification_type)
    VALUES (
        v_ticket_user,
        p_ticket_id,
        'Ticket Resolved',
        CONCAT('Your ticket #', v_ticket_number, ' has been resolved'),
        'RESOLUTION'
    );
    
    COMMIT;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`category_id`, `category_name`, `description`, `is_active`, `created_at`) VALUES
(1, 'Hardware', 'Computer hardware and peripheral issues', 1, '2025-11-29 10:16:08'),
(2, 'Software', 'Software applications and system issues', 1, '2025-11-29 10:16:08'),
(3, 'Network', 'Network connectivity and infrastructure', 1, '2025-11-29 10:16:08'),
(4, 'Access Request', 'Account access and permissions', 1, '2025-11-29 10:16:08'),
(5, 'Email', 'Email related issues', 1, '2025-11-29 10:16:08'),
(6, 'Printer', 'Printer and scanner issues', 1, '2025-11-29 10:16:08'),
(7, 'Phone System', 'VoIP and phone system issues', 1, '2025-11-29 10:16:08'),
(8, 'Other', 'General IT support requests', 1, '2025-11-29 10:16:08');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`department_id`, `department_name`, `description`, `is_active`, `created_at`) VALUES
(1, 'IT Support', 'Information Technology Support Department', 1, '2025-11-29 10:16:08'),
(2, 'Administration', 'Administrative Department', 1, '2025-11-29 10:16:08'),
(3, 'Human Resources', 'HR Department', 1, '2025-11-29 10:16:08'),
(4, 'Finance', 'Finance and Accounting', 1, '2025-11-29 10:16:08'),
(5, 'Operations', 'Operations Department', 1, '2025-11-29 10:16:08'),
(6, 'Sales', 'Sales Department', 1, '2025-11-29 10:16:08'),
(7, 'Marketing', 'Marketing Department', 1, '2025-11-29 10:16:08');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `ticket_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `notification_type` varchar(50) NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--


-- --------------------------------------------------------

--
-- Table structure for table `priorities`
--

CREATE TABLE `priorities` (
  `priority_id` int(11) NOT NULL,
  `priority_name` varchar(50) NOT NULL,
  `priority_level` int(11) NOT NULL,
  `response_time_hours` int(11) DEFAULT NULL,
  `resolution_time_hours` int(11) DEFAULT NULL,
  `color_code` varchar(7) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `priorities`
--

INSERT INTO `priorities` (`priority_id`, `priority_name`, `priority_level`, `response_time_hours`, `resolution_time_hours`, `color_code`, `created_at`) VALUES
(1, 'Low', 1, 48, 168, '#28a745', '2025-11-29 10:16:08'),
(2, 'Medium', 2, 24, 72, '#ffc107', '2025-11-29 10:16:08'),
(3, 'High', 3, 8, 24, '#fd7e14', '2025-11-29 10:16:08'),
(4, 'Critical', 4, 1, 4, '#dc3545', '2025-11-29 10:16:08');

-- --------------------------------------------------------

--
-- Table structure for table `reopen_tickets`
--

CREATE TABLE `reopen_tickets` (
  `reopen_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `reopened_by` int(11) NOT NULL,
  `reopen_reason` text DEFAULT NULL,
  `reopened_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `previous_status_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `reopen_tickets`
--
DELIMITER $$
CREATE TRIGGER `tr_update_reopen_count` AFTER INSERT ON `reopen_tickets` FOR EACH ROW BEGIN
    UPDATE tickets
    SET reopen_count = reopen_count + 1,
        is_reopened = 1
    WHERE ticket_id = NEW.ticket_id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `role_id` int(11) NOT NULL,
  `role_name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`role_id`, `role_name`, `description`, `created_at`) VALUES
(1, 'Admin', 'System administrator with full access', '2025-11-29 10:16:08'),
(2, 'Technician', 'IT staff member who handles tickets', '2025-11-29 10:16:08'),
(3, 'Employee', 'End user who submits tickets', '2025-11-29 10:16:08');

-- --------------------------------------------------------

--
-- Table structure for table `statuses`
--

CREATE TABLE `statuses` (
  `status_id` int(11) NOT NULL,
  `status_name` varchar(50) NOT NULL,
  `status_order` int(11) NOT NULL,
  `is_closed` tinyint(1) DEFAULT 0,
  `is_resolved` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `statuses`
--

INSERT INTO `statuses` (`status_id`, `status_name`, `status_order`, `is_closed`, `is_resolved`, `created_at`) VALUES
(1, 'Open', 1, 0, 0, '2025-11-29 10:16:08'),
(2, 'Assigned', 2, 0, 0, '2025-11-29 10:16:08'),
(3, 'In Progress', 3, 0, 0, '2025-11-29 10:16:08'),
(4, 'Pending User', 4, 0, 0, '2025-11-29 10:16:08'),
(5, 'Resolved', 5, 0, 1, '2025-11-29 10:16:08'),
(6, 'Closed', 6, 1, 1, '2025-11-29 10:16:08'),
(7, 'Cancelled', 7, 1, 0, '2025-11-29 10:16:08'),
(8, 'Reopened', 8, 0, 0, '2025-11-29 10:16:08');

-- --------------------------------------------------------

--
-- Table structure for table `technician_performance`
--

CREATE TABLE `technician_performance` (
  `performance_id` int(11) NOT NULL,
  `technician_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolution_time_minutes` int(11) DEFAULT NULL,
  `is_reopened_resolution` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `technician_performance`
--


-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `ticket_id` int(11) NOT NULL,
  `ticket_number` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `priority_id` int(11) NOT NULL,
  `status_id` int(11) NOT NULL DEFAULT 1,
  `assigned_to` int(11) DEFAULT NULL,
  `is_reopened` tinyint(1) DEFAULT 0,
  `reopen_count` int(11) DEFAULT 0,
  `due_date` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `resolved_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tickets`
--


--
-- Triggers `tickets`
--
DELIMITER $$
CREATE TRIGGER `tr_track_priority_change` AFTER UPDATE ON `tickets` FOR EACH ROW BEGIN
    IF NEW.priority_id != OLD.priority_id THEN
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `tr_track_status_change` AFTER UPDATE ON `tickets` FOR EACH ROW BEGIN
    IF NEW.status_id != OLD.status_id THEN
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `tr_update_resolution_time` AFTER UPDATE ON `tickets` FOR EACH ROW BEGIN
    IF NEW.status_id = 5 AND OLD.status_id != 5 THEN
        UPDATE technician_performance
        SET resolved_at = NOW(),
            resolution_time_minutes = TIMESTAMPDIFF(MINUTE, assigned_at, NOW())
        WHERE ticket_id = NEW.ticket_id
          AND resolved_at IS NULL
        ORDER BY assigned_at DESC
        LIMIT 1;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `ticket_attachments`
--

CREATE TABLE `ticket_attachments` (
  `attachment_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` varchar(50) DEFAULT NULL,
  `file_size` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ticket_attachments`
--


-- --------------------------------------------------------

--
-- Table structure for table `ticket_comments`
--

CREATE TABLE `ticket_comments` (
  `comment_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comment` text NOT NULL,
  `is_internal` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ticket_history`
--

CREATE TABLE `ticket_history` (
  `history_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `field_changed` varchar(100) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ticket_history`
--


-- --------------------------------------------------------

--
-- Table structure for table `ticket_views`
--

CREATE TABLE `ticket_views` (
  `view_id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role_id` int(11) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `email`, `password_hash`, `full_name`, `phone`, `role_id`, `department_id`, `is_active`, `created_by`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'admin@company.com', '$2y$10$vEJUqNOFNkrIyGw3OO0vke30Fc6z9vwZZy8SbZyfglplKkCQHToSu', 'System Administrator', '09171234567', 1, 2, 1, NULL, '2025-12-14 13:52:23', '2025-11-29 10:16:08', '2025-12-14 13:52:23'),
(2, 'jdoe', 'john.doe@company.com', '$2y$10$MpZPR6ZTSaRlSNg.CETUWeOgz9ukQ4/BJaHegvi62Vg.Rjr5bcA9G', 'John Doe', '09171234568', 2, 1, 1, 1, NULL, '2025-11-29 10:16:08', '2025-11-30 07:08:15'),
(3, 'msmith', 'mary.smith@company.com', '$2y$10$MpZPR6ZTSaRlSNg.CETUWeOgz9ukQ4/BJaHegvi62Vg.Rjr5bcA9G', 'Mary Smith', '09171234569', 2, 1, 1, 1, '2025-12-14 13:36:37', '2025-11-29 10:16:08', '2025-12-14 13:36:37'),
(4, 'rjohnson', 'robert.johnson@company.com', '$2y$10$MpZPR6ZTSaRlSNg.CETUWeOgz9ukQ4/BJaHegvi62Vg.Rjr5bcA9G', 'Robert Johnson', '09171234570', 2, 1, 1, 1, NULL, '2025-11-29 10:16:08', '2025-11-30 07:08:15'),
(5, 'agarcia', 'alice.garcia@company.com', '$2y$10$VI/AQqS.RC9GYlETV5TaSOAeNxGymYsw3ib/trLjw4UfzOCKwQKM2', 'Alice Garcia', '09171234571', 3, 3, 1, 1, NULL, '2025-11-29 10:16:08', '2025-11-30 07:08:15'),
(6, 'bwilliams', 'bob.williams@company.com', '$2y$10$VI/AQqS.RC9GYlETV5TaSOAeNxGymYsw3ib/trLjw4UfzOCKwQKM2', 'Bob Williams', '09171234572', 3, 4, 1, 1, NULL, '2025-11-29 10:16:08', '2025-11-30 07:08:15'),
(7, 'cmiller', 'carol.miller@company.com', '$2y$10$VI/AQqS.RC9GYlETV5TaSOAeNxGymYsw3ib/trLjw4UfzOCKwQKM2', 'Carol Miller', '09171234573', 3, 5, 1, 1, NULL, '2025-11-29 10:16:08', '2025-11-30 07:08:15'),
(8, 'ddavis', 'david.davis@company.com', '$2y$10$VI/AQqS.RC9GYlETV5TaSOAeNxGymYsw3ib/trLjw4UfzOCKwQKM2', 'David Davis', '09171234574', 3, 6, 1, 1, '2025-12-14 13:35:46', '2025-11-29 10:16:08', '2025-12-14 13:35:46');

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `tr_create_user_preferences` AFTER INSERT ON `users` FOR EACH ROW BEGIN
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `user_logins`
--

CREATE TABLE `user_logins` (
  `login_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `logout_time` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_logins`
--


-- --------------------------------------------------------

--
-- Table structure for table `user_preferences`
--

CREATE TABLE `user_preferences` (
  `preference_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `email_notifications` tinyint(1) DEFAULT 1,
  `system_notifications` tinyint(1) DEFAULT 1,
  `theme` varchar(20) DEFAULT 'light',
  `language` varchar(10) DEFAULT 'en',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_category_statistics`
-- (See below for the actual view)
--
CREATE TABLE `v_category_statistics` (
`category_id` int(11)
,`category_name` varchar(100)
,`total_tickets` bigint(21)
,`closed_tickets` bigint(21)
,`open_tickets` bigint(21)
,`avg_resolution_hours` decimal(24,4)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_daily_statistics`
-- (See below for the actual view)
--
CREATE TABLE `v_daily_statistics` (
`ticket_date` date
,`total_tickets` bigint(21)
,`closed_tickets` bigint(21)
,`open_tickets` bigint(21)
,`reopened_tickets` bigint(21)
,`critical_tickets` bigint(21)
,`high_priority_tickets` bigint(21)
,`medium_priority_tickets` bigint(21)
,`low_priority_tickets` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_open_tickets`
-- (See below for the actual view)
--
CREATE TABLE `v_open_tickets` (
`ticket_id` int(11)
,`ticket_number` varchar(50)
,`title` varchar(255)
,`description` text
,`created_by` varchar(255)
,`user_email` varchar(255)
,`user_phone` varchar(20)
,`user_department` varchar(100)
,`category_name` varchar(100)
,`priority_name` varchar(50)
,`priority_level` int(11)
,`priority_color` varchar(7)
,`status_name` varchar(50)
,`is_closed` tinyint(1)
,`is_resolved` tinyint(1)
,`assigned_to_name` varchar(255)
,`technician_email` varchar(255)
,`is_reopened` tinyint(1)
,`reopen_count` int(11)
,`due_date` timestamp
,`created_at` timestamp
,`updated_at` timestamp
,`resolved_at` timestamp
,`closed_at` timestamp
,`age_hours` bigint(21)
,`resolution_hours` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_overdue_tickets`
-- (See below for the actual view)
--
CREATE TABLE `v_overdue_tickets` (
`ticket_id` int(11)
,`ticket_number` varchar(50)
,`title` varchar(255)
,`description` text
,`created_by` varchar(255)
,`user_email` varchar(255)
,`user_phone` varchar(20)
,`user_department` varchar(100)
,`category_name` varchar(100)
,`priority_name` varchar(50)
,`priority_level` int(11)
,`priority_color` varchar(7)
,`status_name` varchar(50)
,`is_closed` tinyint(1)
,`is_resolved` tinyint(1)
,`assigned_to_name` varchar(255)
,`technician_email` varchar(255)
,`is_reopened` tinyint(1)
,`reopen_count` int(11)
,`due_date` timestamp
,`created_at` timestamp
,`updated_at` timestamp
,`resolved_at` timestamp
,`closed_at` timestamp
,`age_hours` bigint(21)
,`resolution_hours` bigint(21)
,`hours_overdue` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_reopened_tickets`
-- (See below for the actual view)
--
CREATE TABLE `v_reopened_tickets` (
`ticket_id` int(11)
,`ticket_number` varchar(50)
,`title` varchar(255)
,`description` text
,`created_by` varchar(255)
,`user_email` varchar(255)
,`user_phone` varchar(20)
,`user_department` varchar(100)
,`category_name` varchar(100)
,`priority_name` varchar(50)
,`priority_level` int(11)
,`priority_color` varchar(7)
,`status_name` varchar(50)
,`is_closed` tinyint(1)
,`is_resolved` tinyint(1)
,`assigned_to_name` varchar(255)
,`technician_email` varchar(255)
,`is_reopened` tinyint(1)
,`reopen_count` int(11)
,`due_date` timestamp
,`created_at` timestamp
,`updated_at` timestamp
,`resolved_at` timestamp
,`closed_at` timestamp
,`age_hours` bigint(21)
,`resolution_hours` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_technician_performance`
-- (See below for the actual view)
--
CREATE TABLE `v_technician_performance` (
`user_id` int(11)
,`technician_name` varchar(255)
,`email` varchar(255)
,`department_name` varchar(100)
,`total_assigned` bigint(21)
,`total_resolved` bigint(21)
,`open_tickets` bigint(21)
,`reopened_tickets` bigint(21)
,`avg_resolution_minutes` decimal(14,4)
,`total_time_minutes` decimal(32,0)
,`fastest_resolution_minutes` bigint(11)
,`slowest_resolution_minutes` bigint(11)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_ticket_details`
-- (See below for the actual view)
--
CREATE TABLE `v_ticket_details` (
`ticket_id` int(11)
,`ticket_number` varchar(50)
,`title` varchar(255)
,`description` text
,`created_by` varchar(255)
,`user_email` varchar(255)
,`user_phone` varchar(20)
,`user_department` varchar(100)
,`category_name` varchar(100)
,`priority_name` varchar(50)
,`priority_level` int(11)
,`priority_color` varchar(7)
,`status_name` varchar(50)
,`is_closed` tinyint(1)
,`is_resolved` tinyint(1)
,`assigned_to_name` varchar(255)
,`technician_email` varchar(255)
,`is_reopened` tinyint(1)
,`reopen_count` int(11)
,`due_date` timestamp
,`created_at` timestamp
,`updated_at` timestamp
,`resolved_at` timestamp
,`closed_at` timestamp
,`age_hours` bigint(21)
,`resolution_hours` bigint(21)
);

-- --------------------------------------------------------

--
-- Structure for view `v_category_statistics`
--
DROP TABLE IF EXISTS `v_category_statistics`;

CREATE VIEW `v_category_statistics`  AS SELECT `c`.`category_id` AS `category_id`, `c`.`category_name` AS `category_name`, count(`t`.`ticket_id`) AS `total_tickets`, count(case when `t`.`status_id` in (select `statuses`.`status_id` from `statuses` where `statuses`.`is_closed` = 1) then 1 end) AS `closed_tickets`, count(case when `t`.`status_id` in (select `statuses`.`status_id` from `statuses` where `statuses`.`is_closed` = 0) then 1 end) AS `open_tickets`, coalesce(avg(timestampdiff(HOUR,`t`.`created_at`,`t`.`resolved_at`)),0) AS `avg_resolution_hours` FROM (`categories` `c` left join `tickets` `t` on(`c`.`category_id` = `t`.`category_id`)) GROUP BY `c`.`category_id`, `c`.`category_name` ORDER BY count(`t`.`ticket_id`) DESC ;

-- --------------------------------------------------------

--
-- Structure for view `v_daily_statistics`
--
DROP TABLE IF EXISTS `v_daily_statistics`;

CREATE VIEW `v_daily_statistics`  AS SELECT cast(`tickets`.`created_at` as date) AS `ticket_date`, count(0) AS `total_tickets`, count(case when `tickets`.`status_id` in (select `statuses`.`status_id` from `statuses` where `statuses`.`is_closed` = 1) then 1 end) AS `closed_tickets`, count(case when `tickets`.`status_id` in (select `statuses`.`status_id` from `statuses` where `statuses`.`is_closed` = 0) then 1 end) AS `open_tickets`, count(case when `tickets`.`is_reopened` = 1 then 1 end) AS `reopened_tickets`, count(case when `tickets`.`priority_id` = 4 then 1 end) AS `critical_tickets`, count(case when `tickets`.`priority_id` = 3 then 1 end) AS `high_priority_tickets`, count(case when `tickets`.`priority_id` = 2 then 1 end) AS `medium_priority_tickets`, count(case when `tickets`.`priority_id` = 1 then 1 end) AS `low_priority_tickets` FROM `tickets` GROUP BY cast(`tickets`.`created_at` as date) ORDER BY cast(`tickets`.`created_at` as date) DESC ;

-- --------------------------------------------------------

--
-- Structure for view `v_open_tickets`
--
DROP TABLE IF EXISTS `v_open_tickets`;

CREATE VIEW `v_open_tickets`  AS SELECT `v_ticket_details`.`ticket_id` AS `ticket_id`, `v_ticket_details`.`ticket_number` AS `ticket_number`, `v_ticket_details`.`title` AS `title`, `v_ticket_details`.`description` AS `description`, `v_ticket_details`.`created_by` AS `created_by`, `v_ticket_details`.`user_email` AS `user_email`, `v_ticket_details`.`user_phone` AS `user_phone`, `v_ticket_details`.`user_department` AS `user_department`, `v_ticket_details`.`category_name` AS `category_name`, `v_ticket_details`.`priority_name` AS `priority_name`, `v_ticket_details`.`priority_level` AS `priority_level`, `v_ticket_details`.`priority_color` AS `priority_color`, `v_ticket_details`.`status_name` AS `status_name`, `v_ticket_details`.`is_closed` AS `is_closed`, `v_ticket_details`.`is_resolved` AS `is_resolved`, `v_ticket_details`.`assigned_to_name` AS `assigned_to_name`, `v_ticket_details`.`technician_email` AS `technician_email`, `v_ticket_details`.`is_reopened` AS `is_reopened`, `v_ticket_details`.`reopen_count` AS `reopen_count`, `v_ticket_details`.`due_date` AS `due_date`, `v_ticket_details`.`created_at` AS `created_at`, `v_ticket_details`.`updated_at` AS `updated_at`, `v_ticket_details`.`resolved_at` AS `resolved_at`, `v_ticket_details`.`closed_at` AS `closed_at`, `v_ticket_details`.`age_hours` AS `age_hours`, `v_ticket_details`.`resolution_hours` AS `resolution_hours` FROM `v_ticket_details` WHERE `v_ticket_details`.`is_closed` = 0 ORDER BY `v_ticket_details`.`priority_level` DESC, `v_ticket_details`.`created_at` ASC ;

-- --------------------------------------------------------

--
-- Structure for view `v_overdue_tickets`
--
DROP TABLE IF EXISTS `v_overdue_tickets`;

CREATE VIEW `v_overdue_tickets`  AS SELECT `v_ticket_details`.`ticket_id` AS `ticket_id`, `v_ticket_details`.`ticket_number` AS `ticket_number`, `v_ticket_details`.`title` AS `title`, `v_ticket_details`.`description` AS `description`, `v_ticket_details`.`created_by` AS `created_by`, `v_ticket_details`.`user_email` AS `user_email`, `v_ticket_details`.`user_phone` AS `user_phone`, `v_ticket_details`.`user_department` AS `user_department`, `v_ticket_details`.`category_name` AS `category_name`, `v_ticket_details`.`priority_name` AS `priority_name`, `v_ticket_details`.`priority_level` AS `priority_level`, `v_ticket_details`.`priority_color` AS `priority_color`, `v_ticket_details`.`status_name` AS `status_name`, `v_ticket_details`.`is_closed` AS `is_closed`, `v_ticket_details`.`is_resolved` AS `is_resolved`, `v_ticket_details`.`assigned_to_name` AS `assigned_to_name`, `v_ticket_details`.`technician_email` AS `technician_email`, `v_ticket_details`.`is_reopened` AS `is_reopened`, `v_ticket_details`.`reopen_count` AS `reopen_count`, `v_ticket_details`.`due_date` AS `due_date`, `v_ticket_details`.`created_at` AS `created_at`, `v_ticket_details`.`updated_at` AS `updated_at`, `v_ticket_details`.`resolved_at` AS `resolved_at`, `v_ticket_details`.`closed_at` AS `closed_at`, `v_ticket_details`.`age_hours` AS `age_hours`, `v_ticket_details`.`resolution_hours` AS `resolution_hours`, timestampdiff(HOUR,`v_ticket_details`.`due_date`,current_timestamp()) AS `hours_overdue` FROM `v_ticket_details` WHERE `v_ticket_details`.`due_date` < current_timestamp() AND `v_ticket_details`.`is_closed` = 0 ORDER BY timestampdiff(HOUR,`v_ticket_details`.`due_date`,current_timestamp()) DESC ;

-- --------------------------------------------------------

--
-- Structure for view `v_reopened_tickets`
--
DROP TABLE IF EXISTS `v_reopened_tickets`;

CREATE VIEW `v_reopened_tickets`  AS SELECT `v_ticket_details`.`ticket_id` AS `ticket_id`, `v_ticket_details`.`ticket_number` AS `ticket_number`, `v_ticket_details`.`title` AS `title`, `v_ticket_details`.`description` AS `description`, `v_ticket_details`.`created_by` AS `created_by`, `v_ticket_details`.`user_email` AS `user_email`, `v_ticket_details`.`user_phone` AS `user_phone`, `v_ticket_details`.`user_department` AS `user_department`, `v_ticket_details`.`category_name` AS `category_name`, `v_ticket_details`.`priority_name` AS `priority_name`, `v_ticket_details`.`priority_level` AS `priority_level`, `v_ticket_details`.`priority_color` AS `priority_color`, `v_ticket_details`.`status_name` AS `status_name`, `v_ticket_details`.`is_closed` AS `is_closed`, `v_ticket_details`.`is_resolved` AS `is_resolved`, `v_ticket_details`.`assigned_to_name` AS `assigned_to_name`, `v_ticket_details`.`technician_email` AS `technician_email`, `v_ticket_details`.`is_reopened` AS `is_reopened`, `v_ticket_details`.`reopen_count` AS `reopen_count`, `v_ticket_details`.`due_date` AS `due_date`, `v_ticket_details`.`created_at` AS `created_at`, `v_ticket_details`.`updated_at` AS `updated_at`, `v_ticket_details`.`resolved_at` AS `resolved_at`, `v_ticket_details`.`closed_at` AS `closed_at`, `v_ticket_details`.`age_hours` AS `age_hours`, `v_ticket_details`.`resolution_hours` AS `resolution_hours` FROM `v_ticket_details` WHERE `v_ticket_details`.`is_reopened` = 1 ORDER BY `v_ticket_details`.`reopen_count` DESC, `v_ticket_details`.`created_at` DESC ;

-- --------------------------------------------------------

--
-- Structure for view `v_technician_performance`
--
DROP TABLE IF EXISTS `v_technician_performance`;

CREATE VIEW `v_technician_performance`  AS SELECT `u`.`user_id` AS `user_id`, `u`.`full_name` AS `technician_name`, `u`.`email` AS `email`, `d`.`department_name` AS `department_name`, count(distinct `tp`.`ticket_id`) AS `total_assigned`, count(distinct case when `tp`.`resolved_at` is not null then `tp`.`ticket_id` end) AS `total_resolved`, count(distinct case when `t`.`status_id` in (select `statuses`.`status_id` from `statuses` where `statuses`.`is_closed` = 0) then `tp`.`ticket_id` end) AS `open_tickets`, count(distinct case when `t`.`is_reopened` = 1 then `tp`.`ticket_id` end) AS `reopened_tickets`, coalesce(avg(case when `tp`.`is_reopened_resolution` = 0 then `tp`.`resolution_time_minutes` end),0) AS `avg_resolution_minutes`, coalesce(sum(`tp`.`resolution_time_minutes`),0) AS `total_time_minutes`, coalesce(min(case when `tp`.`resolved_at` is not null then `tp`.`resolution_time_minutes` end),0) AS `fastest_resolution_minutes`, coalesce(max(case when `tp`.`resolved_at` is not null then `tp`.`resolution_time_minutes` end),0) AS `slowest_resolution_minutes` FROM (((`users` `u` left join `departments` `d` on(`u`.`department_id` = `d`.`department_id`)) left join `technician_performance` `tp` on(`u`.`user_id` = `tp`.`technician_id`)) left join `tickets` `t` on(`tp`.`ticket_id` = `t`.`ticket_id`)) WHERE `u`.`role_id` = 2 GROUP BY `u`.`user_id`, `u`.`full_name`, `u`.`email`, `d`.`department_name` ;

-- --------------------------------------------------------

--
-- Structure for view `v_ticket_details`
--
DROP TABLE IF EXISTS `v_ticket_details`;

CREATE VIEW `v_ticket_details`  AS SELECT `t`.`ticket_id` AS `ticket_id`, `t`.`ticket_number` AS `ticket_number`, `t`.`title` AS `title`, `t`.`description` AS `description`, `u`.`full_name` AS `created_by`, `u`.`email` AS `user_email`, `u`.`phone` AS `user_phone`, `d`.`department_name` AS `user_department`, `c`.`category_name` AS `category_name`, `p`.`priority_name` AS `priority_name`, `p`.`priority_level` AS `priority_level`, `p`.`color_code` AS `priority_color`, `s`.`status_name` AS `status_name`, `s`.`is_closed` AS `is_closed`, `s`.`is_resolved` AS `is_resolved`, `tech`.`full_name` AS `assigned_to_name`, `tech`.`email` AS `technician_email`, `t`.`is_reopened` AS `is_reopened`, `t`.`reopen_count` AS `reopen_count`, `t`.`due_date` AS `due_date`, `t`.`created_at` AS `created_at`, `t`.`updated_at` AS `updated_at`, `t`.`resolved_at` AS `resolved_at`, `t`.`closed_at` AS `closed_at`, timestampdiff(HOUR,`t`.`created_at`,coalesce(`t`.`closed_at`,current_timestamp())) AS `age_hours`, CASE WHEN `t`.`resolved_at` is not null THEN timestampdiff(HOUR,`t`.`created_at`,`t`.`resolved_at`) ELSE NULL END AS `resolution_hours` FROM ((((((`tickets` `t` join `users` `u` on(`t`.`user_id` = `u`.`user_id`)) left join `departments` `d` on(`u`.`department_id` = `d`.`department_id`)) join `categories` `c` on(`t`.`category_id` = `c`.`category_id`)) join `priorities` `p` on(`t`.`priority_id` = `p`.`priority_id`)) join `statuses` `s` on(`t`.`status_id` = `s`.`status_id`)) left join `users` `tech` on(`t`.`assigned_to` = `tech`.`user_id`)) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`category_id`),
  ADD UNIQUE KEY `category_name` (`category_name`),
  ADD KEY `idx_cat_name` (`category_name`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`),
  ADD KEY `idx_dept_name` (`department_name`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_user_read` (`user_id`,`is_read`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `ticket_id` (`ticket_id`);

--
-- Indexes for table `priorities`
--
ALTER TABLE `priorities`
  ADD PRIMARY KEY (`priority_id`),
  ADD UNIQUE KEY `priority_name` (`priority_name`),
  ADD UNIQUE KEY `priority_level` (`priority_level`),
  ADD KEY `idx_priority_level` (`priority_level`);

--
-- Indexes for table `reopen_tickets`
--
ALTER TABLE `reopen_tickets`
  ADD PRIMARY KEY (`reopen_id`),
  ADD KEY `idx_ticket` (`ticket_id`),
  ADD KEY `idx_reopened_by` (`reopened_by`),
  ADD KEY `idx_reopened_at` (`reopened_at`),
  ADD KEY `previous_status_id` (`previous_status_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`role_id`),
  ADD UNIQUE KEY `role_name` (`role_name`),
  ADD KEY `idx_role_name` (`role_name`);

--
-- Indexes for table `statuses`
--
ALTER TABLE `statuses`
  ADD PRIMARY KEY (`status_id`),
  ADD UNIQUE KEY `status_name` (`status_name`),
  ADD UNIQUE KEY `status_order` (`status_order`),
  ADD KEY `idx_status_order` (`status_order`);

--
-- Indexes for table `technician_performance`
--
ALTER TABLE `technician_performance`
  ADD PRIMARY KEY (`performance_id`),
  ADD KEY `idx_technician` (`technician_id`),
  ADD KEY `idx_ticket` (`ticket_id`),
  ADD KEY `idx_assigned` (`assigned_at`),
  ADD KEY `idx_resolved` (`resolved_at`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`ticket_id`),
  ADD UNIQUE KEY `ticket_number` (`ticket_number`),
  ADD KEY `idx_ticket_number` (`ticket_number`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_assigned` (`assigned_to`),
  ADD KEY `idx_status` (`status_id`),
  ADD KEY `idx_priority` (`priority_id`),
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `idx_resolved` (`resolved_at`),
  ADD KEY `idx_closed` (`closed_at`),
  ADD KEY `idx_reopened` (`is_reopened`),
  ADD KEY `idx_tickets_status_priority` (`status_id`,`priority_id`),
  ADD KEY `idx_tickets_assigned_status` (`assigned_to`,`status_id`),
  ADD KEY `idx_tickets_user_status` (`user_id`,`status_id`);

--
-- Indexes for table `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  ADD PRIMARY KEY (`attachment_id`),
  ADD KEY `idx_ticket` (`ticket_id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indexes for table `ticket_comments`
--
ALTER TABLE `ticket_comments`
  ADD PRIMARY KEY (`comment_id`),
  ADD KEY `idx_ticket` (`ticket_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `ticket_history`
--
ALTER TABLE `ticket_history`
  ADD PRIMARY KEY (`history_id`),
  ADD KEY `idx_ticket` (`ticket_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_action` (`action_type`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `ticket_views`
--
ALTER TABLE `ticket_views`
  ADD PRIMARY KEY (`view_id`),
  ADD UNIQUE KEY `unique_ticket_user` (`ticket_id`,`user_id`),
  ADD KEY `idx_ticket_user` (`ticket_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_role` (`role_id`),
  ADD KEY `idx_department` (`department_id`),
  ADD KEY `idx_active` (`is_active`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `user_logins`
--
ALTER TABLE `user_logins`
  ADD PRIMARY KEY (`login_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_login_time` (`login_time`);

--
-- Indexes for table `user_preferences`
--
ALTER TABLE `user_preferences`
  ADD PRIMARY KEY (`preference_id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `category_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `priorities`
--
ALTER TABLE `priorities`
  MODIFY `priority_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reopen_tickets`
--
ALTER TABLE `reopen_tickets`
  MODIFY `reopen_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `role_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `statuses`
--
ALTER TABLE `statuses`
  MODIFY `status_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `technician_performance`
--
ALTER TABLE `technician_performance`
  MODIFY `performance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `ticket_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  MODIFY `attachment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ticket_comments`
--
ALTER TABLE `ticket_comments`
  MODIFY `comment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ticket_history`
--
ALTER TABLE `ticket_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `ticket_views`
--
ALTER TABLE `ticket_views`
  MODIFY `view_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `user_logins`
--
ALTER TABLE `user_logins`
  MODIFY `login_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=61;

--
-- AUTO_INCREMENT for table `user_preferences`
--
ALTER TABLE `user_preferences`
  MODIFY `preference_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE;

--
-- Constraints for table `reopen_tickets`
--
ALTER TABLE `reopen_tickets`
  ADD CONSTRAINT `reopen_tickets_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reopen_tickets_ibfk_2` FOREIGN KEY (`reopened_by`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reopen_tickets_ibfk_3` FOREIGN KEY (`previous_status_id`) REFERENCES `statuses` (`status_id`);

--
-- Constraints for table `technician_performance`
--
ALTER TABLE `technician_performance`
  ADD CONSTRAINT `technician_performance_ibfk_1` FOREIGN KEY (`technician_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `technician_performance_ibfk_2` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE;

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`),
  ADD CONSTRAINT `tickets_ibfk_3` FOREIGN KEY (`priority_id`) REFERENCES `priorities` (`priority_id`),
  ADD CONSTRAINT `tickets_ibfk_4` FOREIGN KEY (`status_id`) REFERENCES `statuses` (`status_id`),
  ADD CONSTRAINT `tickets_ibfk_5` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  ADD CONSTRAINT `ticket_attachments_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_attachments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `ticket_comments`
--
ALTER TABLE `ticket_comments`
  ADD CONSTRAINT `ticket_comments_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `ticket_history`
--
ALTER TABLE `ticket_history`
  ADD CONSTRAINT `ticket_history_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_history_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `ticket_views`
--
ALTER TABLE `ticket_views`
  ADD CONSTRAINT `ticket_views_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_views_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`),
  ADD CONSTRAINT `users_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `user_logins`
--
ALTER TABLE `user_logins`
  ADD CONSTRAINT `user_logins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `user_preferences`
--
ALTER TABLE `user_preferences`
  ADD CONSTRAINT `user_preferences_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;