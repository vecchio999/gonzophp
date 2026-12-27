<?php

/**
 * Router tests: php tests/run.php
 *
 * Starts the test application on a free local port, sends real HTTP requests,
 * and exits with status 1 if any check fails. Apache rules are not covered.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

/** Send a raw HTTP request, so that paths and HEAD bodies are not altered. */
function request(string $address, string $method, string $path): array
{
    $socket = stream_socket_client('tcp://' . $address, $code, $error, 5);
    if ($socket === false) {
        throw new RuntimeException('Cannot connect to the test server: ' . $error);
    }

    stream_set_timeout($socket, 5);
    fwrite($socket, "$method $path HTTP/1.0\r\nHost: $address\r\nContent-Length: 0\r\n\r\n");
    $response = (string) stream_get_contents($socket);
    fclose($socket);

    [$head, $body] = explode("\r\n\r\n", $response, 2) + ['', ''];
    $lines = explode("\r\n", $head);
    $status = (int) (explode(' ', array_shift($lines))[1] ?? 0);

    $headers = [];
    foreach ($lines as $line) {
        [$name, $value] = explode(':', $line, 2) + ['', ''];
        $headers[strtolower($name)] = trim($value);
    }

    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

/** Compare a response with the expected status, body, and optional headers. */
function check(string $method, string $path, int $status, string $body, array $headers = []): void
{
    global $address, $passed, $failed;

    $response = request($address, $method, $path);
    $errors = [];

    if ($response['status'] !== $status) {
        $errors[] = "status: expected $status, got {$response['status']}";
    }
    if ($response['body'] !== $body) {
        $errors[] = 'body: expected ' . var_export($body, true)
            . ', got ' . var_export($response['body'], true);
    }
    foreach ($headers as $name => $value) {
        $actual = $response['headers'][strtolower($name)] ?? null;
        if ($actual !== $value) {
            $errors[] = "$name: expected $value, got " . ($actual ?? 'none');
        }
    }

    if ($errors === []) {
        $passed++;
        return;
    }

    $failed++;
    echo "FAIL $method $path\n     " . implode("\n     ", $errors) . "\n";
}

function checkNotFound(string $path): void
{
    check('GET', $path, 404, 'Not Found');
}

function checkNotAllowed(string $method, string $path, string $allow): void
{
    check($method, $path, 405, 'Method Not Allowed', ['Allow' => $allow]);
}

/** Run HEAD on the command line: web SAPIs drop its body even without Gonzo's buffer. */
function checkHeadBuffer(string $path): void
{
    global $passed, $failed;

    $process = proc_open(
        [PHP_BINARY, __DIR__ . '/app.php'],
        [1 => ['pipe', 'w']],
        $pipes,
        null,
        ['REQUEST_METHOD' => 'HEAD', 'REQUEST_URI' => $path] + getenv()
    );
    $output = $process === false ? null : stream_get_contents($pipes[1]);
    $exitCode = $process === false ? 1 : proc_close($process);

    if ($output === '' && $exitCode === 0) {
        $passed++;
        return;
    }

    $failed++;
    echo "FAIL HEAD $path (command line)\n     expected no output, got "
        . var_export($output, true) . ", exit code $exitCode\n";
}

// Ask the system for a free port, then release it for the test server.
$probe = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($probe, false);
fclose($probe);

$null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
$server = proc_open(
    [PHP_BINARY, '-S', $address, __DIR__ . '/app.php'],
    [1 => $null, 2 => $null],
    $pipes
);
if ($server === false) {
    echo "Cannot start the test server.\n";
    exit(1);
}
register_shutdown_function(static function () use ($server): void {
    proc_terminate($server);
});

// Wait up to five seconds for the server to accept connections.
$deadline = microtime(true) + 5;
while (($socket = @stream_socket_client('tcp://' . $address, $code, $error, 1)) === false) {
    if (microtime(true) > $deadline || !proc_get_status($server)['running']) {
        echo "The test server did not start.\n";
        exit(1);
    }
    usleep(50000);
}
fclose($socket);

$passed = 0;
$failed = 0;

// Static routes: files, directory indexes, slashes, and query strings.
check('GET', '/', 200, 'home []');
check('GET', '/section', 200, 'section []');
check('GET', '/section/', 200, 'section []');
check('GET', '/section/nested', 200, 'nested []');
check('GET', '/section/nested?page=2', 200, 'nested []');
check('GET', '/%73ection', 200, 'section []');
checkNotFound('/missing');
checkNotFound('/section/missing');

// Precedence: file, then static directory, then __ITEM__.
check('GET', '/page', 200, 'page-file []');
check('GET', '/users/list', 200, 'users-list []');
check('GET', '/users/admin/settings', 200, 'admin-settings []');

// No backtracking to __ITEM__ after choosing a static directory.
checkNotFound('/users/admin');
checkNotFound('/users/admin/posts/42/edit');

// Dynamic values follow traversal order and remain strings.
check('GET', '/users/mario', 200, 'user ["mario"]');
check('GET', '/users/42', 200, 'user ["42"]');
check('GET', '/users/mario/posts/42/edit', 200, 'post-edit ["mario","42"]');
checkNotFound('/users/mario/posts/42');

// Reserved and invalid segments.
checkNotFound('/users/__item__');
checkNotFound('/users/%5f%5fitem%5f%5f');
checkNotFound('/users/__item__/posts/42/edit');
checkNotFound('/users/__ITEM__');
checkNotFound('/users/Mario');
checkNotFound('/users/mario.rossi');
checkNotFound('/users//list');
checkNotFound('/users/a%2fb');
checkNotFound('/users/%2e%2e');
checkNotFound('/users/%256d');
checkNotFound('/users/mario%0a');
checkNotFound('/page.php');
checkNotFound('/__post__form');

// Method selection and Allow.
check('POST', '/users', 200, 'users-post []');
check('DELETE', '/users/mario', 200, 'user-delete ["mario"]');
check('GET', '/methods', 200, 'methods-get []');
check('PUT', '/methods', 200, 'methods-put []');
check('PATCH', '/methods', 200, 'methods-patch []');
check('DELETE', '/methods', 200, 'methods-delete []');
check('OPTIONS', '/methods', 200, 'methods-options []');
checkNotAllowed('POST', '/methods', 'DELETE, GET, HEAD, OPTIONS, PATCH, PUT');
checkNotAllowed('POST', '/section', 'GET, HEAD');
checkNotAllowed('OPTIONS', '/section', 'GET, HEAD');
checkNotAllowed('PUT', '/users/mario', 'DELETE, GET, HEAD');

// A POST-only file reserves its route before the directory index.
check('POST', '/form', 200, 'form-post []');
checkNotAllowed('GET', '/form', 'POST');

// Unsupported prefixes, including __GET__, are ignored.
check('GET', '/typo', 200, 'typo []');
checkNotAllowed('POST', '/typo', 'GET, HEAD');
checkNotFound('/broken');

// HEAD uses its own handler or GET, always without a body.
check('HEAD', '/section', 200, '');
check('HEAD', '/methods', 200, '', ['X-Handler' => 'methods-head']);
check('HEAD', '/exits', 200, '', ['X-Handler' => 'exits']);
check('HEAD', '/missing', 404, '');
check('HEAD', '/form', 405, '', ['Allow' => 'POST']);

checkHeadBuffer('/section');
checkHeadBuffer('/exits');
checkHeadBuffer('/missing');

// Symlinks must not leave the handler root.
foreach (['escape-file.php', 'escape-directory'] as $link) {
    if (!is_link(__DIR__ . '/handlers/' . $link)) {
        $failed++;
        echo "FAIL tests/handlers/$link is not a symbolic link\n";
    }
}
checkNotFound('/escape-file');
checkNotFound('/escape-directory');

echo "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
