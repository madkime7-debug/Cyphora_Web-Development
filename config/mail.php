<?php
/**
 * Konfigurasi Pengiriman Email (SMTP Mailer) JodohTani
 * 
 * Pengaturan ini dapat disesuaikan langsung di sini atau melalui
 * panel Admin Dashboard > Pengaturan SMTP Email.
 */

$configFile = __DIR__ . '/mail_settings.json';
$customConfig = [];
if (file_exists($configFile)) {
    $customConfig = json_decode(file_get_contents($configFile), true) ?: [];
}

// Driver: 'smtp', 'mail', atau 'log'
if (!defined('MAIL_DRIVER')) define('MAIL_DRIVER', $customConfig['driver'] ?? (getenv('MAIL_DRIVER') ?: 'smtp'));

// Konfigurasi SMTP Host & Port
// Gmail Resmi: smtp.gmail.com (Port 587 TLS / 465 SSL)
if (!defined('MAIL_HOST')) define('MAIL_HOST', $customConfig['host'] ?? (getenv('MAIL_HOST') ?: 'smtp.gmail.com'));
if (!defined('MAIL_PORT')) define('MAIL_PORT', (int)($customConfig['port'] ?? (getenv('MAIL_PORT') ?: 587)));
if (!defined('MAIL_ENCRYPTION')) define('MAIL_ENCRYPTION', $customConfig['encryption'] ?? (getenv('MAIL_ENCRYPTION') ?: 'tls')); // 'tls', 'ssl', 'none'

// Kredensial Akun Email Pengirim
// Untuk Gmail: gunakan email Gmail dan 'App Password' 16 digit (Google Account > Keamanan > Sandi Aplikasi)
if (!defined('MAIL_USERNAME')) define('MAIL_USERNAME', $customConfig['username'] ?? (getenv('MAIL_USERNAME') ?: ''));
if (!defined('MAIL_PASSWORD')) define('MAIL_PASSWORD', $customConfig['password'] ?? (getenv('MAIL_PASSWORD') ?: ''));

// Identitas Pengirim Email
if (!defined('MAIL_FROM_ADDRESS')) define('MAIL_FROM_ADDRESS', $customConfig['from_address'] ?? (getenv('MAIL_FROM_ADDRESS') ?: 'noreply@jodohtani.id'));
if (!defined('MAIL_FROM_NAME')) define('MAIL_FROM_NAME', $customConfig['from_name'] ?? (getenv('MAIL_FROM_NAME') ?: 'JodohTani Indonesia'));

// Timeout koneksi SMTP (detik)
if (!defined('MAIL_TIMEOUT')) define('MAIL_TIMEOUT', 15);
?>
