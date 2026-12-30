<?php

namespace WHMCS\Module\Server\Mediacpcloud;

use RuntimeException;

final class CloudApi
{
    private const CONNECT_MS = 5000;
    private const REQUEST_MS = 20000;
    private const PROVISIONING_MS = 25000;
    private const HTTP_HINTS = [
        401 => 'Check the API token.',
        403 => 'Check the API permissions.',
        422 => 'Check the submitted values.',
        429 => 'The API rate limit was reached.',
        504 => 'The upstream gateway timed out.',
    ];

    private $baseUrl;
    private $token;
    private $deadline;

    public function __construct(array $params)
    {
        $this->baseUrl = sprintf('%s://%s:%s', $params['serverhttpprefix'], $params['serverhostname'], $params['serverport']);
        $this->token = $params['serveraccesshash'];
        // One instance per WHMCS operation. All provisioning steps share this deadline.
        $this->deadline = hrtime(true) + self::PROVISIONING_MS * 1000000;
    }

    public function url(string $path): string
    {
        return $this->baseUrl . $path;
    }

    public function getList(string $path): array
    {
        $items = $this->send('GET', $path);
        if (!is_array($items)) {
            throw new RuntimeException('Cloud API returned an invalid list.');
        }

        foreach ($items as $item) {
            if (!is_object($item)) {
                throw new RuntimeException('Cloud API returned an invalid list entry.');
            }
        }

        return $items;
    }

    public function request(string $method, string $path, array $payload = []): array
    {
        $data = $this->send($method, $path, $payload);
        // Customer deletion returns an empty JSON array or a 204 response.
        if ($method === 'DELETE' && $data === []) {
            return [];
        }
        if (!is_object($data)) {
            throw new RuntimeException('Cloud API returned an unexpected response.');
        }
        // Customer and channel writes both return the saved resource.
        if (($method === 'POST' || $method === 'PUT')
            && (!is_string($data->id ?? null) || trim($data->id) === '')) {
            throw new RuntimeException('Cloud API returned no resource ID.');
        }

        return (array) $data;
    }

    private function errorMessage($data, array $payload): string
    {
        // Prefer specific validation errors over the platform's summary.
        $messages = [];
        foreach ((array) ($data->errors ?? []) as $errors) {
            foreach (is_array($errors) ? $errors : [$errors] as $message) {
                if (is_string($message) && trim($message) !== '') {
                    $messages[] = trim($message);
                }
            }
        }
        if (!$messages) {
            foreach ([$data->message ?? null, $data->error ?? null] as $message) {
                if (is_string($message) && trim($message) !== '') {
                    $messages[] = trim($message);
                    break;
                }
            }
        }

        $text = implode(' ', array_unique($messages));
        if (strlen($text) > 1000 || strip_tags($text) !== $text) {
            return '';
        }
        $secrets = array_filter([
            $this->token,
            $payload['password'] ?? '',
            $payload['password_confirmation'] ?? '',
        ], 'strlen');
        return str_replace($secrets, '[redacted]', $text);
    }

    private function send(string $method, string $path, array $payload = [])
    {
        $remaining = (int) floor(($this->deadline - hrtime(true)) / 1000000);
        if ($remaining <= 0) {
            throw new RuntimeException('Cloud provisioning time limit reached.');
        }

        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->token];
        $options = [
            CURLOPT_URL => $this->url($path),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT_MS => min(self::CONNECT_MS, $remaining),
            CURLOPT_TIMEOUT_MS => min(self::REQUEST_MS, $remaining),
        ];
        if ($method === 'POST' || $method === 'PUT') {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($payload);
            if ($options[CURLOPT_POSTFIELDS] === false) {
                throw new RuntimeException('Could not encode the Cloud API request.');
            }
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        $ch = curl_init();
        if (!$ch || !curl_setopt_array($ch, $options)) {
            throw new RuntimeException('Could not initialise the Cloud API request.');
        }

        // A timed-out write may already have succeeded. Never replay it automatically.
        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_errno($ch);
            if ($error === CURLE_OPERATION_TIMEDOUT) {
                throw new RuntimeException('Cloud API request timed out.');
            }
            throw new RuntimeException("Cloud API connection failed (cURL $error).");
        }

        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($method === 'DELETE' && $status === 204) {
            return [];
        }

        $data = json_decode($body);
        if ($status < 200 || $status >= 300) {
            // Gateway errors and server failures can contain internal diagnostics.
            $detail = $status >= 400 && $status < 500 ? $this->errorMessage($data, $payload) : '';
            if ($detail !== '') {
                throw new RuntimeException("$detail (HTTP $status)");
            }
            $hint = self::HTTP_HINTS[$status] ?? '';
            throw new RuntimeException(trim("Cloud API request failed (HTTP $status). $hint"));
        }
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Cloud API returned invalid JSON.');
        }
        if (isset($data->message) || isset($data->errors) || isset($data->error) || ($data->success ?? true) === false) {
            $detail = $this->errorMessage($data, $payload);
            throw new RuntimeException(trim("Cloud API returned an unexpected response. $detail"));
        }

        return $data;
    }
}
