<?php
declare(strict_types=1);

/* The other dashboards ask here who somebody is. No browser comes here, and nothing here needs a secret of its own. */

require_once dirname(__DIR__, 2) . '/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$answer = ['status' => 400, 'body' => ['staff' => 1, 'error' => 'This request cannot be read.']];
try {
    $ask = json_decode((string) file_get_contents('php://input', false, null, 0, 16384), true);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_array($ask)) $answer = jg_staff_service(array_filter($ask, 'is_string'));
} catch (Throwable $error) {
    error_log('Staff accounts could not answer: ' . $error->getMessage());
    // The dashboards take this for "no answer", so everybody stays signed in.
    $answer = ['status' => 503, 'body' => ['error' => 'The accounts cannot be read right now.']];
}
http_response_code($answer['status']);
echo json_encode($answer['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
