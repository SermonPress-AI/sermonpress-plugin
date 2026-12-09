<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Domain exception for SermonAudio browsing, transcript retrieval, and import workflows.
 */
final class ImporterException extends \RuntimeException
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
