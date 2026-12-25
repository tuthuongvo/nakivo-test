<?php

declare(strict_types=1);

namespace App;

/**
 * Small HTTP/1.1 server for local use.
 *
 * It runs as one long-lived process and handles one request at a time, so data
 * kept in PHP variables survives between requests and needs no locking.
 */
final class HttpServer
{
    private const READ_TIMEOUT_SECONDS = 2;
    private const MAX_LINE_BYTES = 8192;
    private const MAX_HEADERS = 100;
    private const MAX_BODY_BYTES = 1_048_576;
    private const MAX_WAITING_CONNECTIONS = 100;

    private const REASONS = [
        200 => 'OK',
        201 => 'Created',
        204 => 'No Content',
        400 => 'Bad Request',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        411 => 'Length Required',
        413 => 'Content Too Large',
        422 => 'Unprocessable Content',
        431 => 'Request Header Fields Too Large',
        500 => 'Internal Server Error',
    ];

    public function __construct(private readonly App $app)
    {
    }

    public function listen(string $address): never
    {
        $server = @stream_socket_server("tcp://{$address}", $errorCode, $errorMessage);
        if ($server === false) {
            fwrite(STDERR, "Cannot listen on {$address}: {$errorMessage}" . PHP_EOL);
            exit(1);
        }

        echo "Listening on http://{$address} (Ctrl+C to stop)" . PHP_EOL;

        // Browsers often open spare connections without sending anything. Such
        // connections wait here, so they do not block clients that have sent data.
        $waiting = [];

        while (true) {
            // Sleep until a connection has data to read or a new client arrives.
            $readable = [...$waiting, $server];
            $write = $except = null;
            if (!@stream_select($readable, $write, $except, null)) {
                continue;
            }

            foreach ($readable as $stream) {
                if ($stream !== $server) {
                    unset($waiting[(int) $stream]);
                    $this->serve($stream);
                    fclose($stream);
                    continue;
                }

                $connection = @stream_socket_accept($server, 0);
                if ($connection !== false) {
                    $waiting[(int) $connection] = $connection;
                }
            }

            if (count($waiting) > self::MAX_WAITING_CONNECTIONS) {
                $oldest = array_key_first($waiting);
                fclose($waiting[$oldest]);
                unset($waiting[$oldest]);
            }
        }
    }

    /** @param resource $connection */
    private function serve($connection): void
    {
        // Without a timeout, a client that stops halfway would block everybody else.
        stream_set_timeout($connection, self::READ_TIMEOUT_SECONDS);

        try {
            $request = $this->readRequest($connection);
            if ($request === null) {
                return;
            }
            $response = $this->app->handle($request);
        } catch (HttpException $e) {
            $response = Response::error($e);
        }

        $this->send($connection, $response);
    }

    /**
     * @param resource $connection
     * @return Request|null null when the client connected but sent nothing
     */
    private function readRequest($connection): ?Request
    {
        $requestLine = $this->readLine($connection);
        if ($requestLine === null) {
            return null;
        }

        if (preg_match('#^([A-Z]+) (/\S*) HTTP/1\.[01]$#D', $requestLine, $matches) !== 1) {
            throw new HttpException(400, 'Malformed request line.');
        }
        [, $method, $target] = $matches;

        $headers = $this->readHeaders($connection);
        $body = $this->readBody($connection, $headers);

        // Drop the query string: "/articles?x=1" => "/articles"
        return new Request($method, explode('?', $target, 2)[0], $body);
    }

    /**
     * @param resource $connection
     * @return array<string, string>
     */
    private function readHeaders($connection): array
    {
        $headers = [];

        for ($i = 0; $i <= self::MAX_HEADERS; $i++) {
            $line = $this->readLine($connection) ?? throw new HttpException(400, 'Incomplete headers.');
            if ($line === '') {
                return $headers;
            }

            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $headers[strtolower($name)] = trim($value);
        }

        throw new HttpException(431, 'Too many headers.');
    }

    /**
     * @param resource $connection
     * @param array<string, string> $headers
     */
    private function readBody($connection, array $headers): string
    {
        if (isset($headers['transfer-encoding'])) {
            throw new HttpException(411, 'Chunked bodies are not supported; send Content-Length.');
        }

        $header = $headers['content-length'] ?? '0';
        if (preg_match('/^\d+$/D', $header) !== 1) {
            throw new HttpException(400, 'Invalid Content-Length.');
        }

        $length = (int) $header;
        if ($length > self::MAX_BODY_BYTES) {
            throw new HttpException(413, 'Request body is too large.');
        }
        if ($length === 0) {
            return '';
        }

        $body = (string) stream_get_contents($connection, $length);
        if (strlen($body) !== $length) {
            throw new HttpException(400, 'Incomplete request body.');
        }

        return $body;
    }

    /** @param resource $connection */
    private function readLine($connection): ?string
    {
        $line = fgets($connection, self::MAX_LINE_BYTES);
        if ($line === false) {
            return null;
        }
        if (!str_ends_with($line, "\n")) {
            throw new HttpException(400, 'Request line or header is too long or incomplete.');
        }

        return rtrim($line, "\r\n");
    }

    /** @param resource $connection */
    private function send($connection, Response $response): void
    {
        $body = $response->body();
        $headers = $response->headers + ['Connection' => 'close'];

        // A 204 response must not carry a body or a Content-Length header.
        if ($response->status !== 204) {
            $headers['Content-Type'] = $response->contentType ?? 'application/json; charset=utf-8';
            $headers['Content-Length'] = (string) strlen($body);
        }

        $message = "HTTP/1.1 {$response->status} " . self::REASONS[$response->status] . "\r\n";
        foreach ($headers as $name => $value) {
            $message .= "{$name}: {$value}\r\n";
        }
        $message .= "\r\n" . $body;

        // fwrite() may send only part of the data, so repeat until it is all out.
        while ($message !== '') {
            $written = @fwrite($connection, $message);
            if ($written === false || $written === 0) {
                return; // The client disconnected.
            }
            $message = substr($message, $written);
        }
    }
}
