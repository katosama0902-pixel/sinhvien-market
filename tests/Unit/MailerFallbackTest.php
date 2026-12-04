<?php

namespace Tests\Unit;

use Core\Mailer;
use PHPUnit\Framework\TestCase;

/**
 * Mailer without SMTP settings: dev/demo writes the readable mail (OTP included) to
 * storage/logs/mock_mail.log; production reports failure instead of pretending it was sent.
 */
class MailerFallbackTest extends TestCase
{
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (['APP_ENV', 'MAIL_USER', 'MAIL_PASS'] as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
        }
        unset($_ENV['MAIL_USER'], $_ENV['MAIL_PASS']);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    public function test_dev_without_smtp_logs_the_otp_so_registration_can_finish(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $to = 'mailer.fallback.' . bin2hex(random_bytes(3)) . '@example.test';

        self::assertTrue(Mailer::send($to, 'Xác minh tài khoản', '<p>Mã OTP của bạn là: <b>482915</b></p>'));

        $log = (string)file_get_contents(ROOT . '/storage/logs/mock_mail.log');
        $entry = substr($log, (int)strrpos($log, "To=$to"));
        self::assertStringContainsString('Mã OTP của bạn là: 482915', $entry);
        self::assertStringNotContainsString('<b>', $entry);
    }

    public function test_production_without_smtp_fails_instead_of_pretending(): void
    {
        $_ENV['APP_ENV'] = 'production';

        self::assertFalse(Mailer::send('someone@example.test', 'Xác minh tài khoản', '<p>123456</p>'));

        $this->expectException(\RuntimeException::class);
        Mailer::sendOrFail('someone@example.test', 'Xác minh tài khoản', '<p>123456</p>');
    }
}
