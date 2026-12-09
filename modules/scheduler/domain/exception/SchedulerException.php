<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Domain exception for auto-sync schedule validation and execution.
 */
final class SchedulerException extends \RuntimeException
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
