<?php
/**
 * E-CORPORATION IT TICKETING SYSTEM
 * Email Configuration File
 * 
 * This file contains PHPMailer configuration and email sending functions
 * Place this file in the root directory (itfinal/)
 */

// Import PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Load Composer's autoloader
require 'vendor/autoload.php';

/**
 * Email Configuration Settings
 * IMPORTANT: Update these with your actual SMTP credentials
 */
define('SMTP_HOST', 'smtp.gmail.com');          // Gmail SMTP server
define('SMTP_PORT', 587);                        // Port for TLS
define('SMTP_USERNAME', 'andie07entong@gmail.com'); // Your Gmail address
define('SMTP_PASSWORD', 'nkotlosdqbolpxsz');    // Your Gmail App Password (NOT regular password)
define('SMTP_FROM_EMAIL', 'andie07entong@gmail.com');
define('SMTP_FROM_NAME', 'E-Corporation IT Support');

/**
 * Create and configure PHPMailer instance
 * 
 * @return PHPMailer Configured PHPMailer object
 */
function getMailer() {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        
        // Set charset
        $mail->CharSet = 'UTF-8';
        
        // Sender info
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Disable debug output in production
        $mail->SMTPDebug = SMTP::DEBUG_OFF;
        
        return $mail;
    } catch (Exception $e) {
        error_log("PHPMailer configuration error: " . $e->getMessage());
        return null;
    }
}

/**
 * Send email using configured PHPMailer
 * 
 * @param string $to Recipient email address
 * @param string $toName Recipient name
 * @param string $subject Email subject
 * @param string $htmlBody HTML email body
 * @param string $textBody Plain text email body (optional)
 * @return bool True if email sent successfully, false otherwise
 */
function sendEmail($to, $toName, $subject, $htmlBody, $textBody = '') {
    $mail = getMailer();
    
    if ($mail === null) {
        return false;
    }
    
    try {
        // Recipients
        $mail->addAddress($to, $toName);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        
        // Add plain text version if provided
        if (!empty($textBody)) {
            $mail->AltBody = $textBody;
        } else {
            // Create simple text version from HTML
            $mail->AltBody = strip_tags($htmlBody);
        }
        
        // Send email
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed: " . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Send email to multiple recipients
 * 
 * @param array $recipients Array of arrays with 'email' and 'name' keys
 * @param string $subject Email subject
 * @param string $htmlBody HTML email body
 * @param string $textBody Plain text email body (optional)
 * @return bool True if all emails sent successfully
 */
function sendBulkEmail($recipients, $subject, $htmlBody, $textBody = '') {
    $allSuccess = true;
    
    foreach ($recipients as $recipient) {
        $success = sendEmail(
            $recipient['email'],
            $recipient['name'],
            $subject,
            $htmlBody,
            $textBody
        );
        
        if (!$success) {
            $allSuccess = false;
        }
    }
    
    return $allSuccess;
}

/**
 * Validate email address
 * 
 * @param string $email Email address to validate
 * @return bool True if valid, false otherwise
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
?>