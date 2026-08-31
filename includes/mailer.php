<?php
require_once __DIR__ . '/../config/mail.php';

class JodohTaniMailer {
    private $host;
    private $port;
    private $encryption;
    private $username;
    private $password;
    private $fromEmail;
    private $fromName;
    private $timeout;
    private $lastError = '';

    public function __construct() {
        $this->host = MAIL_HOST;
        $this->port = MAIL_PORT;
        $this->encryption = strtolower(MAIL_ENCRYPTION);
        $this->username = MAIL_USERNAME;
        $this->password = MAIL_PASSWORD;
        $this->fromEmail = MAIL_FROM_ADDRESS;
        $this->fromName = MAIL_FROM_NAME;
        $this->timeout = defined('MAIL_TIMEOUT') ? MAIL_TIMEOUT : 10;
    }

    public function getLastError() {
        return $this->lastError;
    }

    /**
     * Kirim email HTML dengan fallback
     */
    public function send($toEmail, $toName, $subject, $htmlBody, $altBody = '') {
        $altBody = $altBody ?: strip_tags($htmlBody);

        // Catat ke log file terlebih dahulu
        $this->logMail($toEmail, $subject, $altBody);

        // Jika kredensial SMTP tersedia, kirim via SMTP Socket Langsung
        if (!empty($this->username) && !empty($this->password) && !empty($this->host)) {
            $smtpSuccess = $this->sendViaSmtp($toEmail, $toName, $subject, $htmlBody, $altBody);
            if ($smtpSuccess) {
                return true;
            }
        }

        // Fallback: Kirim via fungsi bawaan PHP mail()
        return $this->sendViaPhpMail($toEmail, $toName, $subject, $htmlBody);
    }

    /**
     * Kirim via Pure PHP Socket SMTP Client (Support TLS & SSL)
     */
    private function sendViaSmtp($toEmail, $toName, $subject, $htmlBody, $altBody) {
        $isSsl = ($this->encryption === 'ssl' || $this->port == 465);
        $protocol = $isSsl ? 'ssl://' : 'tcp://';
        $remoteAddress = $protocol . $this->host . ':' . $this->port;

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $socket = @stream_socket_client($remoteAddress, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);

        if (!$socket) {
            $this->lastError = "Koneksi ke server SMTP ({$this->host}:{$this->port}) gagal: $errstr ($errno)";
            return false;
        }

        stream_set_timeout($socket, $this->timeout);

        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '220') {
            $this->lastError = "Respon awal server SMTP tidak valid: $res";
            fclose($socket);
            return false;
        }

        // Kirim EHLO
        $this->sendCommand($socket, "EHLO " . (gethostname() ?: 'localhost'));
        $res = $this->getResponse($socket);

        // Upgrade ke STARTTLS jika port 587 atau encryption = tls
        if (!$isSsl && ($this->encryption === 'tls' || $this->port == 587)) {
            $this->sendCommand($socket, "STARTTLS");
            $res = $this->getResponse($socket);
            if (substr($res, 0, 3) != '220') {
                $this->lastError = "STARTTLS ditolak server: $res";
                fclose($socket);
                return false;
            }

            // Enable TLS crypto pada socket stream
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            if (!stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                $this->lastError = "Gagal mengaktifkan enkripsi TLS pada koneksi email.";
                fclose($socket);
                return false;
            }

            // Kirim EHLO ulang setelah enkripsi aktif
            $this->sendCommand($socket, "EHLO " . (gethostname() ?: 'localhost'));
            $this->getResponse($socket);
        }

        // Autentikasi AUTH LOGIN
        $this->sendCommand($socket, "AUTH LOGIN");
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '334') {
            $this->lastError = "Perintah AUTH LOGIN ditolak: $res";
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, base64_encode($this->username));
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '334') {
            $this->lastError = "Email/Username SMTP tidak diterima: $res";
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, base64_encode(str_replace(' ', '', $this->password)));
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '235') {
            $this->lastError = "Autentikasi Sandi SMTP ditolak (Pastikan menggunakan 16-digit Google App Password): $res";
            fclose($socket);
            return false;
        }

        // MAIL FROM & RCPT TO
        $fromSender = !empty($this->username) ? $this->username : $this->fromEmail;
        $this->sendCommand($socket, "MAIL FROM:<$fromSender>");
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '250') {
            $this->lastError = "MAIL FROM ditolak: $res";
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, "RCPT TO:<$toEmail>");
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '250') {
            $this->lastError = "RCPT TO alamat tujuan ($toEmail) ditolak: $res";
            fclose($socket);
            return false;
        }

        // DATA
        $this->sendCommand($socket, "DATA");
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '354') {
            $this->lastError = "Perintah DATA ditolak: $res";
            fclose($socket);
            return false;
        }

        // Format MIME Multipart Header & Body
        $boundary = "----=_NextPart_" . md5(time() . uniqid());
        $messageId = "<" . time() . "." . uniqid() . "@" . (parse_url($this->host, PHP_URL_HOST) ?: 'jodohtani.id') . ">";

        $headers = [];
        $headers[] = "Message-ID: $messageId";
        $headers[] = "From: =?UTF-8?B?" . base64_encode($this->fromName) . "?= <" . $fromSender . ">";
        $headers[] = "Reply-To: <" . $fromSender . ">";
        $headers[] = "To: =?UTF-8?B?" . base64_encode($toName) . "?= <" . $toEmail . ">";
        $headers[] = "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=";
        $headers[] = "Date: " . date('r');
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "Content-Type: multipart/alternative; boundary=\"$boundary\"";
        $headers[] = "X-Mailer: JodohTani-SMTP-Client/2.0";

        $body = implode("\r\n", $headers) . "\r\n\r\n";
        
        // Plain Text Part
        $body .= "--$boundary\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $altBody . "\r\n\r\n";

        // HTML Part
        $body .= "--$boundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $htmlBody . "\r\n\r\n";

        $body .= "--$boundary--\r\n";
        $body .= ".\r\n";

        $this->sendCommand($socket, $body);
        $res = $this->getResponse($socket);
        if (substr($res, 0, 3) != '250') {
            $this->lastError = "Pengiriman pesan DATA gagal: $res";
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, "QUIT");
        fclose($socket);
        return true;
    }

    /**
     * Fallback standard mail()
     */
    private function sendViaPhpMail($toEmail, $toName, $subject, $htmlBody) {
        $headers = "MIME-Version: 1.0\r\n" .
                   "Content-type: text/html; charset=UTF-8\r\n" .
                   "From: " . $this->fromName . " <" . $this->fromEmail . ">\r\n" .
                   "Reply-To: " . $this->fromEmail . "\r\n" .
                   "X-Mailer: PHP/" . phpversion();

        return @mail($toEmail, $subject, $htmlBody, $headers);
    }

    private function sendCommand($socket, $cmd) {
        fputs($socket, $cmd . "\r\n");
    }

    private function getResponse($socket) {
        $response = "";
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) == " ") {
                break;
            }
        }
        return $response;
    }

    private function logMail($toEmail, $subject, $body) {
        $logDir = __DIR__ . '/../uploads/';
        if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
        $logFile = $logDir . 'mail_sent.log';
        $entry = "[" . date('Y-m-d H:i:s') . "] TO: $toEmail | SUBJECT: $subject\n" . $body . "\n" . str_repeat("-", 60) . "\n";
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

/**
 * Helper Fungsi Global: Kirim Template Email OTP Resmi JodohTani
 */
function send_jodohtani_otp_email($toEmail, $userName, $otpCode, $verificationToken = '') {
    $mailer = new JodohTaniMailer();
    $subject = "[$otpCode] Kode Verifikasi Email Pendaftaran Akun JodohTani";

    $htmlBody = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: "Segoe UI", Arial, sans-serif; background-color: #f1f5f9; margin: 0; padding: 20px; color: #1e293b; }
            .container { max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
            .header { background: linear-gradient(135deg, #10b981, #047857); padding: 32px 24px; text-align: center; color: #ffffff; }
            .content { padding: 32px 28px; }
            .otp-box { background: #f8fafc; border: 2px dashed #10b981; border-radius: 12px; padding: 20px; text-align: center; margin: 24px 0; }
            .otp-code { font-family: "Courier New", monospace; font-size: 38px; font-weight: 800; color: #065f46; letter-spacing: 8px; }
            .badge { display: inline-block; background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; margin-bottom: 8px; }
            .footer { background: #f8fafc; padding: 20px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <div class="badge">🛡️ KEAMANAN AKUN RESMI</div>
                <h1 style="margin: 0; font-size: 24px; font-weight: 800;">JodohTani Indonesia</h1>
                <p style="margin: 6px 0 0; opacity: 0.9; font-size: 14px;">Platform Lelang Pertanian Terpercaya</p>
            </div>
            <div class="content">
                <h3 style="margin-top: 0; color: #0f172a;">Halo, ' . htmlspecialchars($userName) . ' 👋</h3>
                <p style="font-size: 14px; line-height: 1.6; color: #475569;">
                    Terima kasih telah mendaftar di <strong>JodohTani</strong>. Untuk memverifikasi bahwa alamat email Anda adalah email asli dan aktif, silakan gunakan 6 digit kode verifikasi berikut:
                </p>
                
                <div class="otp-box">
                    <div style="font-size: 12px; font-weight: bold; color: #64748b; text-transform: uppercase; margin-bottom: 6px;">KODE OTP VERIFIKASI EMAIL</div>
                    <div class="otp-code">' . $otpCode . '</div>
                    <div style="font-size: 12px; color: #ef4444; margin-top: 6px; font-weight: 600;">⏳ Berlaku selama 15 menit</div>
                </div>

                <p style="font-size: 13px; line-height: 1.6; color: #64748b;">
                    Masukkan kode ini pada layar verifikasi pendaftaran di website JodohTani. Setelah email Anda terverifikasi, akun Anda akan masuk ke tahap peninjauan oleh Tim Administrator.
                </p>

                <div style="background: #ecfdf5; border-left: 4px solid #10b981; padding: 12px 16px; border-radius: 6px; font-size: 12px; color: #065f46; margin-top: 20px;">
                    <strong>🔒 Tips Keamanan:</strong> Jangan berikan kode OTP ini kepada siapa pun termasuk pihak yang mengatasnamakan JodohTani.
                </div>
            </div>
            <div class="footer">
                &copy; ' . date('Y') . ' PT Jodoh Tani Indonesia. Hak Cipta Dilindungi.<br>
                Email otomatis ini dikirim ke ' . htmlspecialchars($toEmail) . '.
            </div>
        </div>
    </body>
    </html>';

    $altBody = "Halo $userName,\n\n"
             . "Kode OTP Verifikasi Email pendaftaran JodohTani Anda adalah: $otpCode\n\n"
             . "Kode ini berlaku selama 15 menit. Masukkan kode ini pada halaman verifikasi.\n\n"
             . "Salam hangat,\nTim JodohTani Indonesia";

    return $mailer->send($toEmail, $userName, $subject, $htmlBody, $altBody);
}
?>
