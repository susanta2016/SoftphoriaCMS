<?php

namespace App\Shared\Support\Logging;

use Throwable;

/**
 * Log context for an exception whose message may carry personal data or a
 * secret — mail transport errors routinely echo the recipient address
 * ("Address blacklisted: someone@…") and a rendered URL can carry a
 * single-use token. Email addresses and long token-like strings are
 * replaced before the message reaches the log.
 */
final class SafeExceptionContext
{
    /**
     * @return array{exception: class-string, error: string}
     */
    public static function from(Throwable $exception): array
    {
        return [
            'exception' => $exception::class,
            'error' => self::redact($exception->getMessage()),
        ];
    }

    public static function redact(string $message): string
    {
        $message = (string) preg_replace('/[^\s<>"\'@]+@[^\s<>"\'@]+\.[^\s<>"\'@]+/u', '[email]', $message);

        return mb_substr((string) preg_replace('/[A-Za-z0-9_\-]{32,}/', '[redacted]', $message), 0, 500);
    }
}
