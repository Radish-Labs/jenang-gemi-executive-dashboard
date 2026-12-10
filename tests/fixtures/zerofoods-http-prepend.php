<?php
declare(strict_types=1);

/*
 * Test-only: stands in for Duitku and Biteship in tests/zerofoods-commerce-http-test.php, so the
 * whole checkout can run without calling either company. Loaded with -d auto_prepend_file on PHP's
 * built-in test server; does nothing anywhere else.
 *
 * Every provider call is appended to the file named by JG_ZF_TEST_PROVIDER_LOG. A file named
 * "fail-orders" or "fail-duitku" next to that log makes the matching call fail, and
 * "slow-providers" makes every call take a third of a second.
 */
if (PHP_SAPI !== 'cli-server' || !is_string(getenv('JG_ZF_TEST_PROVIDER_LOG')) || getenv('JG_ZF_TEST_PROVIDER_LOG') === '') {
    return;
}

$GLOBALS['jg_zero_http_test_handler'] = static function (string $method, string $url, ?array $payload, array $headers): array {
    $log = (string) getenv('JG_ZF_TEST_PROVIDER_LOG');
    $dir = dirname($log);
    file_put_contents($log, json_encode(['method' => $method, 'url' => $url, 'payload' => $payload, 'headers' => $headers, 'pid' => getmypid()], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    if (is_file($dir . '/slow-providers')) {
        usleep(350000); // long enough for requests sent together to overlap
    }
    $path = (string) parse_url($url, PHP_URL_PATH);

    if (str_contains($url, 'duitku')) {
        if (is_file($dir . '/fail-duitku')) {
            return ['statusCode' => '01', 'statusMessage' => 'Merchant is not active'];
        }
        $id = (string) ($payload['merchantOrderId'] ?? '');
        return ['statusCode' => '00', 'statusMessage' => 'SUCCESS', 'reference' => 'DREF-' . $id, 'paymentUrl' => 'https://sandbox.duitku.example/pay/' . rawurlencode($id)];
    }
    if ($method === 'GET' && str_ends_with($path, '/v1/maps/areas')) {
        return ['success' => true, 'areas' => [[
            'id' => 'IDNP5IDNC148IDND836IDZ55284',
            'name' => 'Mlati, Sleman, DI Yogyakarta. 55284',
            'postal_code' => 55284,
            'administrative_division_level_1_name' => 'DI Yogyakarta',
            'administrative_division_level_2_name' => 'Sleman',
        ]]];
    }
    if ($method === 'POST' && str_ends_with($path, '/v1/rates/couriers')) {
        return ['success' => true, 'pricing' => [
            ['courier_code' => 'jne', 'courier_service_code' => 'reg', 'courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'duration' => '2 - 3 days', 'price' => 18000, 'available_collection_method' => ['pickup']],
            ['courier_code' => 'sicepat', 'courier_service_code' => 'reg', 'courier_name' => 'SiCepat', 'courier_service_name' => 'REG', 'duration' => '1 - 2 days', 'price' => 15000, 'available_collection_method' => ['drop_off']],
            ['courier_code' => 'broken', 'courier_service_code' => 'free', 'courier_name' => 'Broken', 'courier_service_name' => 'Zero price', 'price' => 0],
        ]];
    }
    if ($method === 'POST' && str_ends_with($path, '/v1/orders')) {
        if (is_file($dir . '/fail-orders')) {
            throw new JGZeroProviderException('Courier is not available for this route', 400, ['code' => 40002010, 'error' => 'Courier is not available for this route']);
        }
        $ref = (string) ($payload['reference_id'] ?? '');
        return ['success' => true, 'id' => 'BS-' . $ref, 'status' => 'confirmed', 'courier' => ['tracking_id' => 'TRK-' . $ref, 'waybill_id' => 'WB' . preg_replace('/\D/', '', $ref), 'routing_code' => 'YOG-55']];
    }
    if ($method === 'GET' && str_contains($path, '/v1/trackings/')) {
        return ['success' => true, 'history' => [
            ['note' => 'Parcel received at the Sleman hub', 'updated_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600), 'status' => 'picked'],
            ['note' => 'Parcel is out for delivery', 'updated_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 600), 'status' => 'dropping_off'],
        ]];
    }
    throw new JGZeroProviderException('Unexpected provider call in a test: ' . $method . ' ' . $url, 500, []);
};
