<?php
declare(strict_types=1);

// Everything the page "Online payments" reads and changes. Signed-in staff only; a change also needs the page's own token,
// so that another website cannot send it with a staff member's browser.

require_once dirname(__DIR__, 2) . '/auth.php';

jg_admin_require_auth_json();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'POST') {
    jg_admin_require_csrf_json();
}

require_once dirname(__DIR__, 2) . '/zero-payments-bootstrap.php';

function jg_zero_payments_answer(array $payload, int $status = 200): never
{
    if (jg_zero_has_work_left()) {
        // The page gets its answer first. Couriers and questions to DOKU can take a while.
        jg_zero_answer_and_continue($payload, $status);
        jg_zero_do_work_left(analyticsDb());
        exit;
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    $pdo = analyticsDb();
    jg_zero_payments_prepare($pdo);
    $action = (string) ($_GET['action'] ?? 'overview');

    if ($method === 'GET') {
        if ($action === 'overview') {
            jg_zero_doku_look_for_work($pdo);
            jg_zero_payments_answer(['ok' => true, 'data' => jg_zero_payments_overview($pdo)]);
        }
        if ($action === 'payments') {
            $filter = (string) ($_GET['show'] ?? 'held');
            if (!in_array($filter, ['held', 'transferred', 'waiting', 'refunded', 'test'], true)) {
                throw new JGZeroPaymentsRefused('Choose which payments to show.');
            }
            jg_zero_payments_answer(['ok' => true, 'data' => jg_zero_payments_list($pdo, $filter, (string) ($_GET['search'] ?? ''), (int) ($_GET['page'] ?? 1))]);
        }
        if ($action === 'transfer_choices') {
            jg_zero_payments_answer(['ok' => true, 'data' => jg_zero_payments_transfer_choices($pdo, jg_accounting_text($_GET['held_by'] ?? '', 80))]);
        }
    }

    if ($method === 'POST') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        $body = is_array($body) ? $body : [];
        if ($action === 'record_transfer') {
            $transfer = jg_zero_payments_record_transfer($pdo, $body);
            jg_zero_payments_answer(['ok' => true, 'data' => $transfer], $transfer['already_saved'] ? 200 : 201);
        }
        if ($action === 'void_transfer') {
            $transfer = jg_zero_payments_void_transfer($pdo, (int) ($body['transfer_id'] ?? 0), (string) ($body['reason'] ?? ''));
            jg_zero_payments_answer(['ok' => true, 'data' => $transfer]);
        }
        if ($action === 'done') {
            jg_zero_payments_resolve($pdo, (int) ($body['id'] ?? 0), (string) ($body['note'] ?? ''));
            jg_zero_payments_answer(['ok' => true]);
        }
        if ($action === 'book_courier') {
            try {
                $order = jg_zero_create_biteship_shipment($pdo, jg_accounting_text($body['order_id'] ?? '', 80));
            } catch (PDOException $error) {
                throw $error;
            } catch (RuntimeException $error) {
                throw new JGZeroPaymentsRefused($error->getMessage());
            }
            jg_zero_payments_answer(['ok' => true, 'data' => ['message' => trim($order['courier_name'] . ' ' . $order['courier_service_name']) . ' picks up ' . $body['order_id'] . '.']]);
        }
        if ($action === 'sent_another_way') {
            jg_zero_payments_sent_another_way($pdo, jg_accounting_text($body['order_id'] ?? '', 80), (string) ($body['note'] ?? ''));
            jg_zero_payments_answer(['ok' => true]);
        }
        if ($action === 'check') {
            $answer = jg_zero_doku_check($pdo, (string) ($body['invoice_number'] ?? ''));
            jg_zero_payments_answer(['ok' => true, 'data' => ['message' => $answer['message'], 'state' => $answer['state'], 'needs_attention' => $answer['needs_attention']]]);
        }
    }
    jg_zero_payments_answer(['ok' => false, 'error' => 'This is not available here.'], 404);
} catch (JGZeroPaymentsRefused $error) {
    jg_zero_payments_answer(['ok' => false, 'error' => $error->getMessage(), 'field' => $error->field, 'details' => $error->details ?: null], 422);
} catch (JGZeroSettingException | InvalidArgumentException $error) {
    jg_zero_payments_answer(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    error_log('Online payments failed: ' . $error->getMessage());
    jg_zero_payments_answer(['ok' => false, 'error' => 'Online payments are not available right now. Please try again in a moment.'], 500);
}
