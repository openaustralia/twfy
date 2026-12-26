<?php

/**
 * @file
 * PHP's built-in server running the site against the test database, for specs that call the API over HTTP.
 */

/**
 * The server, started once and stopped when the specs finish, and requests to it.
 */
final class ApiServer
{
    /**
     * @var resource|null
     */
    private static $process = null;

    private static int $port = 0;

    /**
     * Sends a GET request, starting the server first if it isn't running.
     *
     * @param  array<string, string>  $query
     *                                        The query string variables.
     * @param  array<string, string>  $headers
     *                                          Request headers, by name.
     * @param  string  $method
     *                          The HTTP method.
     * @return array{status: int, headers: array<string, string>, body: string}
     *                                                                          The response. Header names are lower case.
     */
    public static function get(string $path, array $query = [], array $headers = [], string $method = 'GET'): array
    {
        self::start();
        $url = 'http://127.0.0.1:'.self::$port.$path.($query === [] ? '' : '?'.http_build_query($query));
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $lines),
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 30,
            ],
        ]);
        $body = file_get_contents($url, false, $context);
        // PHP 8.4 replaces $http_response_header with this function.
        $responseHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);

        $status = 0;
        $parsed = [];
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }

        return ['status' => $status, 'headers' => $parsed, 'body' => (string) $body];
    }

    /**
     * Starts the server on a free port, unless it is already running.
     */
    private static function start(): void
    {
        if (self::$process !== null) {
            return;
        }
        $config = getTestDbConfig();
        $root = dirname(__DIR__, 3);
        self::$port = self::freePort();

        $command = ['php', '-d', 'display_errors=stderr', '-S', '127.0.0.1:'.self::$port, '-t', "$root/www/docs", __DIR__.'/api-router.php'];

        $env = [
            'DB_HOST' => $config['host'],
            'DB_USER' => $config['user'],
            'DB_PASSWORD' => $config['pass'],
            'DB_NAME' => $config['name'],
        ] + getenv();
        self::$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', getenv('API_SERVER_LOG') ?: '/dev/null', 'a']], $pipes, $root, $env);
        register_shutdown_function([self::class, 'stop']);

        // Wait for the server to take connections. Refused connections warn until then, which PHPUnit would report.
        set_error_handler(static fn (): bool => true);
        try {
            for ($i = 0; $i < 100; $i++) {
                $socket = fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);
                if ($socket) {
                    fclose($socket);

                    return;
                }
                usleep(50000);
            }
        } finally {
            restore_error_handler();
        }
        throw new RuntimeException('The built-in server did not start on port '.self::$port);
    }

    /**
     * Stops the server.
     */
    public static function stop(): void
    {
        if (self::$process === null) {
            return;
        }
        proc_terminate(self::$process);
        proc_close(self::$process);
        self::$process = null;
    }

    /**
     * A port nothing is listening on.
     */
    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr($name, ':'), 1);
    }
}
