<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Domain exception for settings validation and SermonAudio connection failures.
 */
final class SettingsException extends \RuntimeException
{
    private int $statusCode;

    public function __construct(string $message, int $statusCode = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $statusCode, $previous);
        $this->statusCode = $statusCode;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
