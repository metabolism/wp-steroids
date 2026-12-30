<?php

declare(strict_types=1);

namespace WPS\Support;

final class Stream
{
    private const CHUNK_SIZE = 1048576;

    public static function send(string $file): bool
    {
        if (!is_file($file) || !is_readable($file) || headers_sent()) {
            return false;
        }

        $input = fopen($file, 'rb');
        if ($input === false) {
            return false;
        }

        $stat = fstat($input);
        $size = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;

        while (ob_get_level() > 0) {
            if (!@ob_end_clean()) {
                fclose($input);
                return false;
            }
        }

        $safeFilename = str_replace(['"', "\r", "\n"], '', basename($file));

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: private, no-store, no-transform');
        header('Pragma: no-cache');
        header('Content-Length: ' . $size);

        ignore_user_abort(true);

        $sent = 0;

        try {
            while (!feof($input)) {
                $chunk = fread($input, self::CHUNK_SIZE);

                if ($chunk === false || ($chunk === '' && !feof($input))) {
                    return false;
                }

                $sent += strlen($chunk);
                echo $chunk;
                flush();
            }

            return $sent === $size;
        } finally {
            fclose($input);
        }
    }
}
