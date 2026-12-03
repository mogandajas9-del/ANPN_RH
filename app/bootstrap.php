<?php

spl_autoload_register(static function (string $class): void {
    $prefix = 'ANPN\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relativePath = substr($class, strlen($prefix));
    $filePath = __DIR__ . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, $relativePath)
        . '.php';

    if (is_file($filePath)) {
        require $filePath;
    }
});
