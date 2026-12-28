<?php
declare(strict_types=1);

// DOKU reports payments here. The address has no query, because DOKU signs the path and nothing else. There is no session and no list of
// allowed senders: the signature decides, and it is checked before the database is opened.

require_once dirname(__DIR__, 3) . '/zero-doku-bootstrap.php';

try {
    [$status, $result] = jg_zero_doku_receive(
        static fn (): PDO => analyticsDb(),
        $_SERVER,
        (string) file_get_contents('php://input', false, null, 0, 65536)
    );
    jg_zero_answer_and_continue(['ok' => $status === 200], $status);
} catch (Throwable $error) {
    // Without a good answer DOKU sends the message again later.
    error_log('DOKU notification failed: ' . $error->getMessage());
    jg_zero_answer_and_continue(['ok' => false], 500);
    $result = null;
}

// DOKU has its answer. The rest can take a while: the courier, and questions about other payments whose message never came.
if ($result !== null) {
    if ($result['ship']) {
        jg_zero_courier_queue($result['order_id']);
    }
    jg_zero_doku_look_for_work(analyticsDb());
    jg_zero_do_work_left(analyticsDb());
}
