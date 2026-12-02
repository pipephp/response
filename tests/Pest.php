<?php

/**
 * Starts PHP's built-in server once for the HTTP tests and returns [status, headers, body].
 * Header names are lower-cased; each maps to a list of values.
 */
function http_get(string $case, string $method = 'GET'): array
{
    static $base = null;

    if ($base === null) {
        $port = random_int(20000, 40000);
        $cmd = [PHP_BINARY, '-d', 'output_buffering=0', '-S', "127.0.0.1:$port", __DIR__ . '/fixtures/server.php'];
        $proc = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        register_shutdown_function(fn () => proc_terminate($proc));
        set_error_handler(fn () => true); // connection refused while the server boots
        for ($i = 0; $i < 50 && !fsockopen('127.0.0.1', $port); $i++) {
            usleep(100_000);
        }
        restore_error_handler();
        $base = "http://127.0.0.1:$port/";
    }

    [$responseHeaders, $body] = raw_http($base, '?case=' . urlencode($case), $method);

    $status = (int) explode(' ', $responseHeaders[0])[1];
    $headers = [];
    foreach (array_slice($responseHeaders, 1) as $line) {
        [$name, $value] = array_map('trim', explode(':', $line, 2));
        $headers[strtolower($name)][] = $value;
    }

    return [$status, $headers, $body];
}

/**
 * Minimal HTTP/1.0 client over a socket (no stream wrapper, so no version-specific header variables).
 *
 * @return array{0: list<string>, 1: string} [status line + header lines, body]
 */
function raw_http(string $base, string $target, string $method = 'GET', array $headers = []): array
{
    $url = parse_url($base);
    $socket = fsockopen($url['host'], $url['port'], $errno, $errstr, 5);
    fwrite($socket, "$method /$target HTTP/1.0\r\nHost: {$url['host']}\r\n" . implode('', array_map(fn ($h) => "$h\r\n", $headers)) . "Connection: close\r\n\r\n");
    $raw = stream_get_contents($socket);
    fclose($socket);

    [$head, $body] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');

    return [explode("\r\n", $head), $body];
}
