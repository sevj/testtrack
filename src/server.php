<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Testtrack;

// The script PHP's built-in server runs for each request: see ServeCommand.
require (string) getenv('TESTTRACK_AUTOLOAD');

try {
    $reply = Testtrack::load((string) getenv('TESTTRACK_CONFIG'), (string) getenv('TESTTRACK_DIR'))->handle(Request::createFromGlobals());
} catch (Throwable $e) {
    // A mistake in testtrack.php or in a definition: errors are not displayed, so it is said here.
    error_log((string) $e);
    new Response('Testtrack failed: '.$e->getMessage().' ('.$e->getFile().':'.$e->getLine().')', 500, ['Content-Type' => 'text/plain; charset=UTF-8'])->send();

    return;
}
$response = $reply->response;

if ($reply->delay > 0) {
    sleep($reply->delay);
}

if ($reply->cut) {
    // Announces more than it sends: the client sees the connection close in the middle of the body.
    $body = (string) $response->getContent();
    $response->headers->set('Content-Length', (string) (strlen($body) + 1));
    $response->setContent(substr($body, 0, intdiv(strlen($body), 2)));
}

$response->send();
