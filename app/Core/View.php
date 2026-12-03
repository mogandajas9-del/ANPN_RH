<?php

namespace ANPN\Core;

use LogicException;
use Throwable;

final class View
{
    public static function render(string $name, array $data = []): string
    {
        $template = dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'views'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name)
            . '.php';

        if (!is_file($template)) {
            throw new LogicException('Vue introuvable : ' . $name);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $template;
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }
}
