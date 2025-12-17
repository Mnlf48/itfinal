<?php
/**
 * E-CORPORATION IT TICKETING SYSTEM
 * Email Template Functions
 * 
 * This file contains HTML email templates for various notifications
 * Place this file in the root directory (itfinal/)
 */

/**
 * Get base email template with header and footer
 * 
 * @param string $content Main email content
 * @param string $title Email title
 * @return string Complete HTML email
 */
function getEmailTemplate($content, $title = 'E-Corporation IT Support') {
    $currentYear = date('Y');
    
    return "
<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>{$title}</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
        }
        .email-header {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            padding: 30px;
            text-align: center;
        }
        .email-logo {
            color: #ffffff;
            font-size: 32px;
            font-weight: 700;
            margin: 0;
        }
        .email-subtitle {
            color: #ffffff;
            font-size: 14px;
            margin: 10px 0 0 0;
            opacity: 0.9;
        }
        .email-body {
            padding: 40px 30px;
        }
        .email-title {
            font-size: 24px;
            color: #111827;
            margin: 0 0 20px 0;
            font-weight: 600;
        }
        .email-text {
            color: #6B7280;
            line-height: 1.6;
            margin: 0 0 15px 0;
            font-size: 15px;
        }
        .info-box {
            background-color: #F9FAFB;
            border-left: 4px solid #DC2626;
            padding: 20px;
            margin: 25px 0;
            border-radius: 4px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #E5E7EB;
        }
        .info-row:last-child {
            border-bottom: none;
        }
        .info-label {
            color: #6B7280;
            font-weight: 600;
            font-size: 14px;
        }
        .info-value {
            color: #111827;
            font-weight: 500;
            font-size: 14px;
        }
        .btn {
            display: inline-block;
            padding: 14px 28px;
            background-color: #DC2626;
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 600;
            margin: 20px 0;
            font-size: 15px;
        }
        .btn:hover {
            background-color: #B91C1C;
        }
        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-critical {
            background-color: #FEE2E2;
            color: #991B1B;
        }
        .badge-high {
            background-color: #FED7AA;
            color: #9A3412;
        }
        .badge-medium {
            background-color: #FEF3C7;
            color: #92400E;
        }
        .badge-low {
            background-color: #D1FAE5;
            color: #065F46;
        }
        .badge-resolved {
            background-color: #D1FAE5;
            color: #065F46;
        }
        .email-footer {
            background-color: #F9FAFB;
            padding: 25px 30px;
            text-align: center;
            border-top: 1px solid #E5E7EB;
        }
        .footer-text {
            color: #9CA3AF;
            font-size: 13px;
            margin: 5px 0;
        }
        .divider {
            height: 1px;
            background-color: #E5E7EB;
            margin: 25px 0;
        }
        .alert-box {
            background-color: #FEF3C7;
            border: 1px solid #F59E0B;
            padding: 15px;
            border-radius: 6px;
            margin: 20px 0;
        }
        .alert-text {
            color: #92400E;
            margin: 0;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class='email-container'>
        <div class='email-header'>
            <h1 class='email-logo'>E-Corporation</h1>
            <p class='email-subtitle'>IT Support & Ticketing System</p>
        </div>
        <div class='email-body'>
            {$content}
        </div>
        <div class='email-footer'>
            <p class='footer-text'>E-Corporation IT Support Department</p>
            <p class='footer-text'>This is an automated message, please do not reply to this email.</p>
            <p class='footer-text'>&copy; {$currentYear} E-Corporation. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
    ";
}

/**
 * Email template for new account creation
 * 
 * @param string $fullName User's full name
 * @param string $username Username
 * @param string $password Temporary password
 * @param string $roleName User's role
 * @param string $loginUrl Login URL
 * @return string HTML email content
 */
function getNewAccountEmail($fullName, $username, $password, $roleName, $loginUrl) {
    $content = "
        <h2 class='email-title'>Welcome to E-Corporation IT Support!</h2>
        
        <p class='email-text'>Dear {$fullName},</p>
        
        <p class='email-text'>
            Your account has been successfully created in our IT Support Ticketing System. 
            You can now access the system to submit and track IT support tickets.
        </p>
        
        <div class='info-box'>
            <div class='info-row'>
                <span class='info-label'>Username:</span>
                <span class='info-value'>{$username}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Temporary Password:</span>
                <span class='info-value'>{$password}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Your Role:</span>
                <span class='info-value'>{$roleName}</span>
            </div>
        </div>
        
        <div class='alert-box'>
            <p class='alert-text'>
                <strong>Important:</strong> For security reasons, please change your password 
                immediately after your first login.
            </p>
        </div>
        
        <p class='email-text'>Click the button below to access the system:</p>
        
        <a href='{$loginUrl}' class='btn'>Login to Your Account</a>
        
        <div class='divider'></div>
        
        <p class='email-text'>
            <strong>What you can do:</strong>
        </p>
        <ul class='email-text'>
            <li>Submit IT support tickets for any technical issues</li>
            <li>Track the status of your tickets in real-time</li>
            <li>Communicate with IT technicians through ticket comments</li>
            <li>Attach files and screenshots to your tickets</li>
        </ul>
        
        <p class='email-text'>
            If you have any questions or need assistance, please contact the IT Support team.
        </p>
        
        <p class='email-text'>
            Best regards,<br>
            <strong>E-Corporation IT Support Team</strong>
        </p>
    ";
    
    return getEmailTemplate($content, 'Welcome to E-Corporation IT Support');
}

/**
 * Email template for ticket resolved notification
 * 
 * @param string $fullName User's full name
 * @param string $ticketNumber Ticket number
 * @param string $ticketTitle Ticket title
 * @param string $priority Ticket priority
 * @param string $category Ticket category
 * @param string $technicianName Technician who resolved
 * @param string $resolutionComment Resolution comment
 * @param string $resolvedDate Date resolved
 * @param string $ticketUrl URL to view ticket
 * @return string HTML email content
 */
function getTicketResolvedEmail($fullName, $ticketNumber, $ticketTitle, $priority, $category, $technicianName, $resolutionComment, $resolvedDate, $ticketUrl) {
    // Set priority badge class
    $priorityClass = 'badge-medium';
    switch(strtolower($priority)) {
        case 'critical':
            $priorityClass = 'badge-critical';
            break;
        case 'high':
            $priorityClass = 'badge-high';
            break;
        case 'low':
            $priorityClass = 'badge-low';
            break;
    }
    
    $content = "
        <h2 class='email-title'>Your Ticket Has Been Resolved</h2>
        
        <p class='email-text'>Dear {$fullName},</p>
        
        <p class='email-text'>
            Good news! Your IT support ticket has been successfully resolved by our technical team.
        </p>
        
        <div class='info-box'>
            <div class='info-row'>
                <span class='info-label'>Ticket Number:</span>
                <span class='info-value'>{$ticketNumber}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Title:</span>
                <span class='info-value'>{$ticketTitle}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Category:</span>
                <span class='info-value'>{$category}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Priority:</span>
                <span class='info-value'><span class='badge {$priorityClass}'>{$priority}</span></span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Resolved By:</span>
                <span class='info-value'>{$technicianName}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Resolved On:</span>
                <span class='info-value'>{$resolvedDate}</span>
            </div>
        </div>
        
        <p class='email-text'><strong>Resolution Details:</strong></p>
        <div class='info-box'>
            <p class='email-text' style='margin: 0;'>{$resolutionComment}</p>
        </div>
        
        <p class='email-text'>
            You can view the complete ticket details and resolution history by clicking the button below:
        </p>
        
        <a href='{$ticketUrl}' class='btn'>View Ticket Details</a>
        
        <div class='divider'></div>
        
        <p class='email-text'>
            <strong>Is your issue fully resolved?</strong>
        </p>
        
        <p class='email-text'>
            If the issue persists or you need further assistance, you can reopen this ticket 
            from the ticket details page. Our team will be notified immediately and will continue 
            working on your request.
        </p>
        
        <p class='email-text'>
            Thank you for using E-Corporation IT Support!
        </p>
        
        <p class='email-text'>
            Best regards,<br>
            <strong>E-Corporation IT Support Team</strong>
        </p>
    ";
    
    return getEmailTemplate($content, 'Ticket Resolved - ' . $ticketNumber);
}

/**
 * Email template for ticket creation confirmation (optional)
 * 
 * @param string $fullName User's full name
 * @param string $ticketNumber Ticket number
 * @param string $ticketTitle Ticket title
 * @param string $priority Ticket priority
 * @param string $category Ticket category
 * @param string $createdDate Date created
 * @param string $ticketUrl URL to view ticket
 * @return string HTML email content
 */
function getTicketCreatedEmail($fullName, $ticketNumber, $ticketTitle, $priority, $category, $createdDate, $ticketUrl) {
    $priorityClass = 'badge-medium';
    switch(strtolower($priority)) {
        case 'critical':
            $priorityClass = 'badge-critical';
            break;
        case 'high':
            $priorityClass = 'badge-high';
            break;
        case 'low':
            $priorityClass = 'badge-low';
            break;
    }
    
    $content = "
        <h2 class='email-title'>Ticket Created Successfully</h2>
        
        <p class='email-text'>Dear {$fullName},</p>
        
        <p class='email-text'>
            Your IT support ticket has been successfully created and submitted to our technical team. 
            We have received your request and will begin working on it shortly.
        </p>
        
        <div class='info-box'>
            <div class='info-row'>
                <span class='info-label'>Ticket Number:</span>
                <span class='info-value'>{$ticketNumber}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Title:</span>
                <span class='info-value'>{$ticketTitle}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Category:</span>
                <span class='info-value'>{$category}</span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Priority:</span>
                <span class='info-value'><span class='badge {$priorityClass}'>{$priority}</span></span>
            </div>
            <div class='info-row'>
                <span class='info-label'>Submitted On:</span>
                <span class='info-value'>{$createdDate}</span>
            </div>
        </div>
        
        <p class='email-text'>
            <strong>What happens next?</strong>
        </p>
        <ul class='email-text'>
            <li>A technician will be assigned to your ticket</li>
            <li>You will receive email updates on the ticket status</li>
            <li>You can add comments or attachments at any time</li>
            <li>Track your ticket progress through the portal</li>
        </ul>
        
        <p class='email-text'>
            You can view your ticket details and track its progress by clicking the button below:
        </p>
        
        <a href='{$ticketUrl}' class='btn'>View Ticket Status</a>
        
        <p class='email-text'>
            Please keep this ticket number for your reference: <strong>{$ticketNumber}</strong>
        </p>
        
        <p class='email-text'>
            Thank you for contacting IT Support!
        </p>
        
        <p class='email-text'>
            Best regards,<br>
            <strong>E-Corporation IT Support Team</strong>
        </p>
    ";
    
    return getEmailTemplate($content, 'Ticket Created - ' . $ticketNumber);
}
?>