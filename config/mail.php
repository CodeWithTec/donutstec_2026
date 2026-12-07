<?php

// ... rest of config
/**
 * DonutsTecLiberia — Mail Configuration
 *
 * Set MAIL_ENABLED = true once you fill in real SMTP credentials.
 * While it's false, emails are logged to /logs/mail.log instead of being sent.
 */
return [
    'enabled'   => true,        // ← set true when SMTP is configured
    'host'      => 'smtp.gmail.com',
    'port'      => 587,
    'username'  => 'donutstec@gmail.com',
    'password'  => 'sjlw pfjq viqx hzph',
    'encryption'=> 'tls',        // 'tls' or 'ssl'
    'from'      => 'donutstec@gmail.com',
    'from_name' => 'DonutsTecLiberia',
    'reply_to'  => 'donutstec@gmail.com',
];