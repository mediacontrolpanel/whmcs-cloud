<?php
// Run separately so the clock and cURL doubles only affect this process.
namespace WHMCS\Service {
    class Status
    {
        public const ACTIVE = 'Active';
        public const SUSPENDED = 'Suspended';
    }
}

namespace WHMCS\Module\Server\Mediacpcloud {
    $standalone = PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__;
    if ($standalone) {
        function hrtime($asNumber) { return $GLOBALS['nowMs'] * 1000000; }
        function curl_init() { return new \stdClass(); }
        function curl_setopt_array($ch, $options)
        {
            $GLOBALS['calls'][] = $options;
            return true;
        }
        function curl_exec($ch)
        {
            if (!$GLOBALS['replies']) {
                throw new \Error('Unexpected API call or retry');
            }
            [$ch->status, $body, $delay] = array_shift($GLOBALS['replies']);
            $GLOBALS['nowMs'] += $delay;
            return $body;
        }
        function curl_errno($ch) { return CURLE_OPERATION_TIMEDOUT; }
        function curl_getinfo($ch, $key) { return $ch->status; }
    }
}

namespace {
    if ($standalone) {
        function localAPI($action, $data)
        {
            $GLOBALS['updates']++;
            return ['result' => 'success'];
        }
        function full_query($sql) { $GLOBALS['updates']++; }
    } else {
        return;
    }

    require __DIR__ . '/_bootstrap.php';

    $params = [
        'serverhttpprefix' => 'https', 'serverhostname' => 'cloud.invalid', 'serverport' => 443,
        'serveraccesshash' => 'test', 'serviceid' => 1, 'accountid' => 1, 'password' => 'test',
        'clientsdetails' => ['fullname' => 'Demo User', 'email' => 'user@example.invalid'],
        'configoption1' => 'Basic', 'configoption2' => 'on', 'configoption3' => 'on',
    ];
    $check = static function ($ok, $description) {
        if (!$ok) {
            throw new RuntimeException($description);
        }
    };
    $nowMs = $updates = 0;
    $calls = [];
    $customer = [201, '{"id":"customer","email":"user@example.invalid"}', 10000];
    $plans = [200, '[{"name":"Basic","bitrate":2048}]', 8000];
    $replies = [$customer, $plans, [201, '{"id":"live"}', 5000], [0, false, 2000]];
    $result = mediacpcloud_CreateAccount($params);
    $check(strpos($result, 'TV') !== false && strpos($result, 'timed out') !== false, 'TV timeout');
    $check(array_column($calls, CURLOPT_TIMEOUT_MS) === [20000, 15000, 7000, 2000], 'Shared deadline');
    $check(array_column($calls, CURLOPT_CONNECTTIMEOUT_MS) === [5000, 5000, 5000, 2000], 'Connect limits');

    $replies = [$customer, $plans, [201, '{"id":"live"}', 2000], [201, '{"id":"tv"}', 1000]];
    $check(mediacpcloud_CreateAccount($params) === 'success' && !$replies, 'Fresh order after timeout');

    $quota = 'You have reached the max number of channels in your plan';
    $validation = [422, json_encode(['message' => 'Summary', 'errors' => ['name' => [$quota]]]), 0];
    $replies = [$customer, $plans, $validation];
    $result = mediacpcloud_CreateAccount($params);
    $check(strpos($result, 'Live') !== false && strpos($result, $quota) !== false, 'Relay Live validation');
    $check(strpos($result, 'Summary') === false, 'Prefer field errors');

    $replies = [$customer, $plans, [201, '{"id":"live"}', 1000], $validation];
    $result = mediacpcloud_CreateAccount($params);
    $check(strpos($result, 'Live channel was created') !== false && strpos($result, 'TV') !== false, 'Partial success');
    $check(strpos($result, $quota) !== false && !$replies, 'Relay TV validation');

    foreach ([
        [422, '{"errors":{"email":["Address taken.","Address taken."],"plan":["Unknown plan."]}}', 'Address taken. Unknown plan.'],
        [409, '{"message":"Customer already exists."}', 'Customer already exists.'],
        [403, '{"error":"Access denied."}', 'Access denied.'],
        [200, '{"message":"Plan unavailable."}', 'Plan unavailable.'],
        [422, '{"message":"Credential test rejected."}', 'Credential [redacted] rejected.'],
        [422, '{"message":"<b>private</b>"}', 'Check the submitted values.'],
        [422, 'invalid JSON', 'Check the submitted values.'],
        [500, '{"message":"private"}', 'HTTP 500'],
    ] as [$status, $body, $expected]) {
        $replies = [[$status, $body, 0]];
        $result = mediacpcloud_CreateAccount($params);
        $check(substr_count($result, $expected) === 1 && strpos($result, 'private') === false, $expected);
    }

    $updates = 0;
    foreach ([[504, 'gateway error', 0], [200, 'invalid', 0],
              [200, '{"email":"user@example.invalid"}', 0], [200, '{"id":"customer"}', 0]] as $failure) {
        $replies = [$failure];
        $result = mediacpcloud_CreateAccount($params);
        $check($result !== 'success' && strpos($result, 'private') === false, 'Customer failure');
        $check($updates === 0, 'Invalid customer must not update WHMCS');
    }

    $replies = [$customer, [200, '[{"name":"Other","bitrate":2048}]', 0]];
    $check(strpos(mediacpcloud_CreateAccount($params), 'plan') !== false, 'Missing plan');

    $replies = [$customer, $plans, [201, '{"id":"live"}', 7000]];
    $check(strpos(mediacpcloud_CreateAccount($params), 'time limit') !== false, 'Expired deadline');

    $replies = [[200, '{}', 0], [503, 'unavailable', 0], [200, '[]', 0]];
    $check(mediacpcloud_ListAccounts($params)['success'] === false, 'Malformed list');
    $check(mediacpcloud_ListAccounts($params)['success'] === false, 'HTTP failure');
    $check(mediacpcloud_ListAccounts($params) === ['success' => true, 'accounts' => []], 'Empty list');
    $account = ['id' => 'A', 'email' => 'a@example.invalid', 'plan' => 'Basic',
        'created_at' => '2026-01-01 00:00:00', 'suspended_at' => null];
    $suspended = array_replace($account, ['id' => 'B', 'suspended_at' => '2026-01-02 00:00:00']);
    $replies = [[200, json_encode([$account, $suspended]), 0]];
    $sync = mediacpcloud_ListAccounts($params);
    $check($sync['success'] && array_column($sync['accounts'], 'status', 'domain') === [
        'A' => 'Active', 'B' => 'Suspended',
    ], 'Server Sync status mapping');
    echo "Cloud API timeout and failure checks passed.\n";
}
