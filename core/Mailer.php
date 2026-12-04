<?php

namespace Core;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

/**
 * Mailer - Utility to send emails via PHPMailer
 */
class Mailer
{
    /**
     * Gửi email OTP hoặc thông báo
     * Hỗ trợ 3 tham số: send($to, $subject, $body)
     * HOẶC 4 tham số: send($to, $name, $subject, $body)
     */
    public static function send(string $to, string $arg2, string $arg3, string $arg4 = null): bool
    {
        if ($arg4 !== null) {
            // 4 tham số: $to, $name, $subject, $body
            $toName = $arg2;
            $subject = $arg3;
            $body = $arg4;
        } else {
            // 3 tham số: $to, $subject, $body
            $toName = '';
            $subject = $arg2;
            $body = $arg3;
        }

        $mail = new PHPMailer(true);

        // Nạp cấu hình từ .env
        $host = $_ENV['MAIL_HOST'] ?? 'smtp.gmail.com';
        $user = $_ENV['MAIL_USER'] ?? '';
        $pass = $_ENV['MAIL_PASS'] ?? '';
        $port = $_ENV['MAIL_PORT'] ?? 587;
        
        // Chưa cấu hình SMTP (MAIL_USER/MAIL_PASS):
        // - máy dev/demo: ghi cả nội dung thư (kèm mã OTP / link) vào storage/logs/mock_mail.log
        //   để vẫn đăng ký, xác minh được. File nằm ngoài web root và đã gitignore (V6-001).
        // - production: báo thất bại thật, không giả vờ "đã gửi" khiến người dùng chờ mã không bao giờ tới.
        if (empty($user) || empty($pass)) {
            $env = $_ENV['APP_ENV'] ?? (getenv('APP_ENV') ?: 'production');
            if (!in_array($env, ['local', 'development', 'testing', 'demo'], true)) {
                error_log('Mail not sent: MAIL_USER/MAIL_PASS are not configured.');
                return false;
            }
            $logDir = ROOT . '/storage/logs';
            if (!is_dir($logDir)) {
                mkdir($logDir, 0755, true);
            }
            $text = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(
                strip_tags((string)preg_replace('/<(br|\/p|\/div|\/tr|\/h\d)\b[^>]*>/i', "\n", $body)),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            )));
            $log = date('Y-m-d H:i:s') . " [MOCK MAIL]: To=$to, Subject=$subject\n    $text\n";
            file_put_contents($logDir . '/mock_mail.log', $log, FILE_APPEND);
            return true;
        }

        try {
            //Server settings
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $user;
            $mail->Password   = $pass;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $port;
            $mail->CharSet    = 'UTF-8';
            // Giới hạn thời gian chờ SMTP để không treo request (mặc định PHPMailer là 300s)
            $mail->Timeout    = 15;

            //Recipients
            $mail->setFrom($user, 'SinhVienMarket');
            if ($toName) {
                $mail->addAddress($to, $toName);
            } else {
                $mail->addAddress($to);
            }

            //Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mail error: {$mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Như send() nhưng ném lỗi khi không gửi được, cho các luồng mà người dùng phải nhận được thư
     * (OTP, đặt lại mật khẩu): API trả lỗi rõ ràng thay vì báo "đã gửi".
     */
    public static function sendOrFail(string $to, string $subject, string $body): void
    {
        if (!self::send($to, $subject, $body)) {
            throw new \RuntimeException('Mail delivery failed');
        }
    }
}
