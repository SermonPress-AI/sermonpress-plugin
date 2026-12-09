<?php
if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(function (string $class): void {
    $prefix = 'SermonPress\\IA\\Settings\\';
    if (0 !== strpos($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

function spia_settings(): \SermonPress\IA\Settings\infrastructure\Module
{
    return \SermonPress\IA\Settings\infrastructure\Module::instance(__FILE__);
}

spia_settings()->boot();
