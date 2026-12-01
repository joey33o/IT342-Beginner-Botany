<?php
// Copy to /var/www/private/mail.php. Never commit real credentials.
return [
    // 'mail' requires a configured sendmail-compatible mail service on the backend.
    // 'smtp' uses the optional PHPMailer dependency and an authenticated provider.
    'transport' => 'mail',
    'from_email' => '', // Authorized sender address, not the registering user's email.
    'from_name' => 'Beginner Botany',
    // Only required with transport='smtp':
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 587,
    'smtp_encryption' => 'tls',
    'smtp_user' => '',
    'smtp_password' => '',
];
