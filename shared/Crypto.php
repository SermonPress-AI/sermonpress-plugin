<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Authenticated encryption helper for API credentials stored in wp_options.
 */
final class Crypto
{
    private const VERSION_PREFIX_GCM = 'gcm1:';
    private const VERSION_PREFIX_CBC = 'cbc1:';

    /**
     * Encrypt a plaintext secret. Returns empty string when plaintext is empty.
     */
    public static function encrypt(string $plaintext): string
    {
        if ('' === $plaintext) {
            return '';
        }

        if (!function_exists('openssl_encrypt')) {
            throw new \RuntimeException('OpenSSL extension is required to store encrypted credentials.');
        }

        $key = self::deriveKey();
        $ciphers = openssl_get_cipher_methods();

        if (in_array('aes-256-gcm', $ciphers, true)) {
            $iv = random_bytes(12);
            $tag = '';
            $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
            if (false === $ciphertext || '' === $tag) {
                throw new \RuntimeException('Failed to encrypt credential with AES-256-GCM.');
            }
            return self::VERSION_PREFIX_GCM . base64_encode($iv . $tag . $ciphertext);
        }

        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if (false === $ciphertext) {
            throw new \RuntimeException('Failed to encrypt credential with AES-256-CBC.');
        }
        $mac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
        return self::VERSION_PREFIX_CBC . base64_encode($iv . $mac . $ciphertext);
    }

    /**
     * Decrypt a previously encrypted secret.
     */
    public static function decrypt(string $payload): string
    {
        if ('' === $payload) {
            return '';
        }

        if (!function_exists('openssl_decrypt')) {
            return '';
        }

        $key = self::deriveKey();

        if (0 === strpos($payload, self::VERSION_PREFIX_GCM)) {
            $raw = base64_decode(substr($payload, strlen(self::VERSION_PREFIX_GCM)), true);
            if (false === $raw || strlen($raw) < 29) {
                return '';
            }
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ciphertext = substr($raw, 28);
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
            return false === $plain ? '' : $plain;
        }

        if (0 === strpos($payload, self::VERSION_PREFIX_CBC)) {
            $raw = base64_decode(substr($payload, strlen(self::VERSION_PREFIX_CBC)), true);
            if (false === $raw || strlen($raw) < 49) {
                return '';
            }
            $iv = substr($raw, 0, 16);
            $mac = substr($raw, 16, 32);
            $ciphertext = substr($raw, 48);
            $expectedMac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
            if (!hash_equals($expectedMac, $mac)) {
                return '';
            }
            $plain = openssl_decrypt($ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            return false === $plain ? '' : $plain;
        }

        return '';
    }

    /**
     * Build a non-sensitive masked display hint for UI status indicators.
     */
    public static function mask(string $secret): string
    {
        $trimmed = trim($secret);
        if ('' === $trimmed) {
            return '';
        }
        $len = strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('•', $len);
        }
        return '••••••••' . substr($trimmed, -4);
    }

    private static function deriveKey(): string
    {
        $salt = function_exists('wp_salt') ? wp_salt('auth') : (defined('AUTH_KEY') ? AUTH_KEY : __FILE__);
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha256', $salt, 32, 'spia-sermonaudio-credential-v1');
        }
        return hash('sha256', $salt . '|spia-sermonaudio-credential-v1', true);
    }
}
