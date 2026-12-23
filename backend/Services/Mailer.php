<?php

namespace App\Services;

/**
 * Minimal mail sender built on PHP's mail().
 * Never throws: a mail problem must not break the request that triggered it.
 */
class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('Mailer: invalid recipient address');
            return false;
        }

        // Line breaks in a subject would allow extra mail headers.
        $subject = trim(str_replace(["\r", "\n"], ' ', $subject));

        // Keep mail() warnings (e.g. no SMTP server locally) out of the response.
        set_error_handler(function (int $code, string $message): bool {
            error_log('Mailer: ' . $message);
            return true;
        });

        try {
            return mail($to, $subject, $body, 'Content-Type: text/plain; charset=UTF-8');
        } catch (\Throwable $e) {
            error_log('Mailer: ' . $e->getMessage());
            return false;
        } finally {
            restore_error_handler();
        }
    }
}