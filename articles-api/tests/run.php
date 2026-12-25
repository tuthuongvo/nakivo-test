<?php

declare(strict_types=1);

// End-to-end tests: starts the real server, calls it over HTTP, then stops it.
// Usage: php tests/run.php

const ADDRESS = '127.0.0.1:8099';

$failures = 0;

/** @return array{status: int, headers: string, json: mixed, raw: string} */
function send(string $method, string $path, mixed $data = null, ?string $rawBody = null): array
{
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => 'Content-Type: application/json',
        'content' => $rawBody ?? ($data === null ? '' : json_encode($data)),
        'ignore_errors' => true, // Return the body of 4xx responses too.
        'timeout' => 5,
    ]]);
    $raw = file_get_contents('http://' . ADDRESS . $path, false, $context);

    return [
        'status' => (int) explode(' ', $http_response_header[0])[1],
        'headers' => implode("\n", $http_response_header),
        'json' => json_decode((string) $raw, true),
        'raw' => (string) $raw,
    ];
}

function check(string $name, mixed $expected, mixed $actual): void
{
    global $failures;

    if ($expected === $actual) {
        echo "PASS  {$name}\n";
        return;
    }

    $failures++;
    echo "FAIL  {$name}\n      expected: " . json_encode($expected) . "\n      actual:   " . json_encode($actual) . "\n";
}

$server = proc_open([PHP_BINARY, __DIR__ . '/../server.php', ADDRESS], [1 => ['pipe', 'w']], $pipes);
if (!str_starts_with((string) fgets($pipes[1]), 'Listening')) {
    fwrite(STDERR, "The server did not start.\n");
    exit(1);
}

$input = ['title' => 'Xin chào', 'content' => 'Hello', 'author' => 'Jack'];

$r = send('GET', '/articles');
check('empty list is 200 []', [200, '[]'], [$r['status'], $r['raw']]);

$created = send('POST', '/articles', $input);
check('create returns 201', 201, $created['status']);
check('create returns Location', true, str_contains($created['headers'], 'Location: /articles/1'));
check('create returns all fields', ['id', 'title', 'content', 'author', 'created_at'], array_keys($created['json']));
check('created_at is ISO 8601', true, DateTimeImmutable::createFromFormat(DATE_ATOM, $created['json']['created_at']) !== false);

$r = send('GET', '/articles/1');
check('article survives to the next request', [200, $created['json']], [$r['status'], $r['json']]);

$r = send('POST', '/articles', ['title' => 123, 'content' => '  ']);
check('invalid fields return 422', 422, $r['status']);
check('every invalid field is reported', ['title', 'content', 'author'], array_keys($r['json']['error']['fields']));
check('malformed JSON returns 400', 400, send('POST', '/articles', rawBody: '{oops')['status']);
check('JSON list returns 400', 400, send('POST', '/articles', rawBody: '[]')['status']);
check('empty body returns 400', 400, send('POST', '/articles')['status']);

sleep(1); // created_at has 1-second precision, so a changed value must be visible.
$r = send('PUT', '/articles/1', ['title' => 'New', 'id' => 99, 'created_at' => 'x'] + $input);
check('update returns 200', 200, $r['status']);
check('update keeps id and created_at', ['title' => 'New'] + $created['json'], ['title' => $r['json']['title']] + $r['json']);
check('update needs all fields', 422, send('PUT', '/articles/1', ['title' => 'Only title'])['status']);
check('update of unknown id returns 404', 404, send('PUT', '/articles/999', $input)['status']);

check('second article gets id 2', 2, send('POST', '/articles', $input)['json']['id']);
$r = send('DELETE', '/articles/1');
check('delete returns 204 without body', [204, ''], [$r['status'], $r['raw']]);
check('deleted article returns 404', 404, send('GET', '/articles/1')['status']);
check('second delete returns 404', 404, send('DELETE', '/articles/1')['status']);

$r = send('GET', '/articles');
check('list is still a JSON list after delete', [true, [2]], [array_is_list($r['json']), array_column($r['json'], 'id')]);
send('DELETE', '/articles/2');
check('ids are not reused', 3, send('POST', '/articles', $input)['json']['id']);

$r = send('PATCH', '/articles/3');
check('wrong method returns 405 + Allow', [405, true], [$r['status'], str_contains($r['headers'], 'Allow: GET, PUT, DELETE')]);
check('non-numeric id returns 404', 404, send('GET', '/articles/abc')['status']);
check('unknown route returns 404', 404, send('GET', '/nope')['status']);
check('query string is ignored', 200, send('GET', '/articles?page=1')['status']);
check('large body returns intact', 900000, strlen(send('POST', '/articles', ['content' => str_repeat('a', 900000)] + $input)['json']['content'] ?? ''));

foreach (['/' => 'text/html', '/docs' => 'text/html', '/app.js' => 'text/javascript', '/style.css' => 'text/css'] as $path => $type) {
    $r = send('GET', $path);
    check("{$path} is served as {$type}", [200, true], [$r['status'], str_contains($r['headers'], "Content-Type: {$type}")]);
}
check('files outside the list are not served', 404, send('GET', '/../server.php')['status']);
check('static files only allow GET', 405, send('POST', '/docs')['status']);

$paths = send('GET', '/openapi.json')['json']['paths'];
check('OpenAPI describes every endpoint', ['/articles' => ['get', 'post'], '/articles/{id}' => ['get', 'put', 'delete']], array_map(
    static fn (array $path): array => array_values(array_diff(array_keys($path), ['parameters'])),
    $paths,
));

$idle = stream_socket_client('tcp://' . ADDRESS);
$start = microtime(true);
send('GET', '/articles');
check('an idle connection does not delay others', true, microtime(true) - $start < 1);
fclose($idle);

proc_terminate($server);

echo $failures === 0 ? "\nAll tests passed.\n" : "\n{$failures} test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
