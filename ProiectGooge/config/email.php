<?php
/**
 * Email Configuration and Utility Class
 * Handles email notifications for the booking application
 */

class EmailNotification {
    private $from_email;
    private $from_name;
    private $smtp_enabled;
    private $app_name;
    private $app_url;
    
    public function __construct() {
        $this->from_email = 'noreply@bookingapp.com';
        $this->from_name = 'BookingApp';
        $this->smtp_enabled = false; // Set to true for production with SMTP
        $this->app_name = 'BookingApp';
        $this->app_url = 'http://localhost/facultate/ProiectGooge';
    }
    
    /**
     * Send booking confirmation email to guest
     */
    public function sendBookingConfirmation($booking_data) {
        $to = $booking_data['guest_email'];
        $subject = 'Booking Confirmed - ' . $this->app_name;
        
        $message = $this->getBookingConfirmationTemplate($booking_data);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Send booking cancellation email to guest
     */
    public function sendBookingCancellation($booking_data) {
        $to = $booking_data['guest_email'];
        $subject = 'Booking Cancelled - ' . $this->app_name;
        
        $message = $this->getBookingCancellationTemplate($booking_data);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Send new booking notification to host
     */
    public function sendNewBookingNotification($booking_data) {
        $to = $booking_data['host_email'];
        $subject = 'New Booking Received - ' . $this->app_name;
        
        $message = $this->getNewBookingTemplate($booking_data);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Send booking status update to guest
     */
    public function sendBookingStatusUpdate($booking_data) {
        $to = $booking_data['guest_email'];
        $status = ucfirst($booking_data['status']);
        $subject = "Booking {$status} - " . $this->app_name;
        
        $message = $this->getBookingStatusTemplate($booking_data);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Send welcome email to new users
     */
    public function sendWelcomeEmail($user_data) {
        $to = $user_data['email'];
        $subject = 'Welcome to ' . $this->app_name;
        
        $message = $this->getWelcomeTemplate($user_data);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Send password reset email
     */
    public function sendPasswordReset($user_data, $reset_token) {
        $to = $user_data['email'];
        $subject = 'Password Reset - ' . $this->app_name;
        
        $message = $this->getPasswordResetTemplate($user_data, $reset_token);
        
        return $this->sendEmail($to, $subject, $message);
    }
    
    /**
     * Core email sending function
     */
    private function sendEmail($to, $subject, $message) {
        try {
            if ($this->smtp_enabled) {
                // For production: use PHPMailer or similar SMTP library
                return $this->sendSMTP($to, $subject, $message);
            } else {
                // For development: use PHP's mail() function
                return $this->sendPHPMail($to, $subject, $message);
            }
        } catch (Exception $e) {
            error_log("Email sending failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send email using PHP's mail() function (for development)
     */
    private function sendPHPMail($to, $subject, $message) {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $this->from_name . ' <' . $this->from_email . '>',
            'Reply-To: ' . $this->from_email,
            'X-Mailer: PHP/' . phpversion()
        ];
        
        return mail($to, $subject, $message, implode("\r\n", $headers));
    }
    
    /**
     * Send email using SMTP (for production)
     */
    private function sendSMTP($to, $subject, $message) {
        // Implement PHPMailer or similar SMTP sending here
        // This is a placeholder for production implementation
        
        // For now, log the email to a file
        $log_entry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'to' => $to,
            'subject' => $subject,
            'message' => $message
        ];
        
        file_put_contents(
            __DIR__ . '/../logs/emails.log', 
            json_encode($log_entry) . "\n", 
            FILE_APPEND | LOCK_EX
        );
        
        return true;
    }
    
    /**
     * Booking confirmation email template
     */
    private function getBookingConfirmationTemplate($data) {
        $checkin_date = date('d.m.Y', strtotime($data['checkin']));
        $checkout_date = date('d.m.Y', strtotime($data['checkout']));
        $booking_url = $this->app_url . '/bookings.php';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #007bff; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .booking-details { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
                .btn { background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎉 Booking Confirmed!</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['guest_name']},</h2>
                    <p>Great news! Your booking has been confirmed. Here are your booking details:</p>
                    
                    <div class='booking-details'>
                        <h3>📍 {$data['property_type']}</h3>
                        <p><strong>Location:</strong> {$data['address']}, {$data['city']}, {$data['country']}</p>
                        <p><strong>Check-in:</strong> {$checkin_date}</p>
                        <p><strong>Check-out:</strong> {$checkout_date}</p>
                        <p><strong>Guests:</strong> {$data['guests']}</p>
                        <p><strong>Total Price:</strong> {$data['total_price']} RON</p>
                        <p><strong>Booking ID:</strong> #{$data['booking_id']}</p>
                    </div>
                    
                    " . (!empty($data['special_requests']) ? "<p><strong>Special Requests:</strong> {$data['special_requests']}</p>" : "") . "
                    
                    <p>We hope you have a wonderful stay!</p>
                    
                    <p style='text-align: center;'>
                        <a href='{$booking_url}' class='btn'>View Your Bookings</a>
                    </p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                    <p>If you have any questions, please contact us.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Booking cancellation email template
     */
    private function getBookingCancellationTemplate($data) {
        $checkin_date = date('d.m.Y', strtotime($data['checkin']));
        $checkout_date = date('d.m.Y', strtotime($data['checkout']));
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #dc3545; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .booking-details { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>❌ Booking Cancelled</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['guest_name']},</h2>
                    <p>We're sorry to inform you that your booking has been cancelled. Here are the details:</p>
                    
                    <div class='booking-details'>
                        <h3>📍 {$data['property_type']}</h3>
                        <p><strong>Location:</strong> {$data['address']}, {$data['city']}, {$data['country']}</p>
                        <p><strong>Check-in:</strong> {$checkin_date}</p>
                        <p><strong>Check-out:</strong> {$checkout_date}</p>
                        <p><strong>Booking ID:</strong> #{$data['booking_id']}</p>
                    </div>
                    
                    <p>If you have any questions about this cancellation, please contact us.</p>
                    <p>We hope to serve you again in the future!</p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * New booking notification for hosts
     */
    private function getNewBookingTemplate($data) {
        $checkin_date = date('d.m.Y', strtotime($data['checkin']));
        $checkout_date = date('d.m.Y', strtotime($data['checkout']));
        $manage_url = $this->app_url . '/property_bookings.php';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #007bff; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .booking-details { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
                .btn { background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔔 New Booking Received!</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['host_name']},</h2>
                    <p>You have received a new booking for your property! Please review and confirm:</p>
                    
                    <div class='booking-details'>
                        <h3>📍 {$data['property_type']}</h3>
                        <p><strong>Guest:</strong> {$data['guest_name']} ({$data['guest_email']})</p>
                        <p><strong>Check-in:</strong> {$checkin_date}</p>
                        <p><strong>Check-out:</strong> {$checkout_date}</p>
                        <p><strong>Guests:</strong> {$data['guests']}</p>
                        <p><strong>Total Price:</strong> {$data['total_price']} RON</p>
                        <p><strong>Booking ID:</strong> #{$data['booking_id']}</p>
                        <p><strong>Status:</strong> <span style='color: #ffc107;'>Pending Confirmation</span></p>
                    </div>
                    
                    " . (!empty($data['special_requests']) ? "<p><strong>Special Requests:</strong> {$data['special_requests']}</p>" : "") . "
                    
                    <p style='text-align: center;'>
                        <a href='{$manage_url}' class='btn'>Manage Bookings</a>
                    </p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Booking status update template
     */
    private function getBookingStatusTemplate($data) {
        $status_color = $data['status'] === 'confirmed' ? '#28a745' : '#dc3545';
        $status_text = ucfirst($data['status']);
        $checkin_date = date('d.m.Y', strtotime($data['checkin']));
        $checkout_date = date('d.m.Y', strtotime($data['checkout']));
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: {$status_color}; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .booking-details { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>📋 Booking Status Update</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['guest_name']},</h2>
                    <p>Your booking status has been updated to: <strong style='color: {$status_color};'>{$status_text}</strong></p>
                    
                    <div class='booking-details'>
                        <h3>📍 {$data['property_type']}</h3>
                        <p><strong>Location:</strong> {$data['address']}, {$data['city']}, {$data['country']}</p>
                        <p><strong>Check-in:</strong> {$checkin_date}</p>
                        <p><strong>Check-out:</strong> {$checkout_date}</p>
                        <p><strong>Booking ID:</strong> #{$data['booking_id']}</p>
                    </div>
                    
                    <p>Thank you for choosing {$this->app_name}!</p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Welcome email template
     */
    private function getWelcomeTemplate($data) {
        $login_url = $this->app_url . '/login.php';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #007bff; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
                .btn { background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎉 Welcome to {$this->app_name}!</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['name']},</h2>
                    <p>Thank you for joining {$this->app_name}! Your account has been created successfully.</p>
                    
                    <p><strong>Account Details:</strong></p>
                    <ul>
                        <li><strong>Email:</strong> {$data['email']}</li>
                        <li><strong>Role:</strong> " . ucfirst($data['role']) . "</li>
                    </ul>
                    
                    <p>You can now:</p>
                    <ul>
                        <li>Browse and book amazing properties</li>
                        " . ($data['role'] === 'host' ? "<li>List your own properties</li>" : "") . "
                        <li>Manage your bookings and profile</li>
                        <li>Leave reviews and ratings</li>
                    </ul>
                    
                    <p style='text-align: center;'>
                        <a href='{$login_url}' class='btn'>Login to Your Account</a>
                    </p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Password reset email template
     */
    private function getPasswordResetTemplate($data, $reset_token) {
        $reset_url = $this->app_url . '/reset_password.php?token=' . $reset_token;
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #ffc107; color: #333; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .footer { padding: 20px; text-align: center; font-size: 12px; color: #666; }
                .btn { background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; padding: 10px; border-radius: 5px; margin: 15px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Password Reset Request</h1>
                </div>
                <div class='content'>
                    <h2>Hello {$data['name']},</h2>
                    <p>You have requested to reset your password for your {$this->app_name} account.</p>
                    
                    <div class='warning'>
                        <strong>⚠️ Security Notice:</strong> If you didn't request this password reset, please ignore this email. Your account is safe.
                    </div>
                    
                    <p>To reset your password, click the button below:</p>
                    
                    <p style='text-align: center;'>
                        <a href='{$reset_url}' class='btn'>Reset Password</a>
                    </p>
                    
                    <p><small>This link will expire in 24 hours for security reasons.</small></p>
                    
                    <p>If the button doesn't work, copy and paste this link into your browser:</p>
                    <p style='word-break: break-all; font-size: 12px; color: #666;'>{$reset_url}</p>
                </div>
                <div class='footer'>
                    <p>© 2025 {$this->app_name}. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }
}

/**
 * Helper function to send emails easily
 */
function sendEmailNotification($type, $data, $extra_data = null) {
    $emailNotification = new EmailNotification();
    
    switch ($type) {
        case 'booking_confirmation':
            return $emailNotification->sendBookingConfirmation($data);
        case 'booking_cancellation':
            return $emailNotification->sendBookingCancellation($data);
        case 'new_booking':
            return $emailNotification->sendNewBookingNotification($data);
        case 'booking_status_update':
            return $emailNotification->sendBookingStatusUpdate($data);
        case 'welcome':
            return $emailNotification->sendWelcomeEmail($data);
        case 'password_reset':
            return $emailNotification->sendPasswordReset($data, $extra_data);
        default:
            return false;
    }
}

/**
 * Create email logs directory if it doesn't exist
 */
if (!is_dir(__DIR__ . '/../logs')) {
    mkdir(__DIR__ . '/../logs', 0755, true);
}
?>
