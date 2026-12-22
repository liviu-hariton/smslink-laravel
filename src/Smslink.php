<?php

namespace LHDev\Smslink;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LHDev\Smslink\Exceptions\InvalidConfigException;

class Smslink
{
    const string _ENDPOINT_SINGLE = 'https://secure.smslink.ro/sms/gateway/communicate/index.php';
    const string _ENDPOINT_BULK = 'https://secure.smslink.ro/sms/gateway/communicate/bulk-v3.php';

    private string $connection_id;
    private string $connection_password;

    protected $client_version = "2.1";

    /**
     * @throws InvalidConfigException
     */
    public function __construct(array $config_data)
    {
        $this->saveConfig($config_data);
    }

    /**
     * @throws InvalidConfigException
     */
    public function setConfig($config_data): void
    {
        $this->saveConfig($config_data);
    }

    /**
     * Save the configuration data
     *
     * @param $config_data
     * @return void
     * @throws InvalidConfigException
     */
    private function saveConfig($config_data): void
    {
        $this->validateConfig($config_data);

        $this->connection_id = $config_data['connection_id'];
        $this->connection_password = $config_data['connection_password'];
    }

    /**
     * Validate the configuration data
     *
     * @param array $config_data
     * @return void
     * @throws InvalidConfigException
     */
    private function validateConfig(array $config_data): void
    {
        $required_credentials = ['connection_id', 'connection_password'];

        foreach($required_credentials as $credential) {
            if(empty($config_data[$credential])) {
                throw new InvalidConfigException("You need to provide the SmsLink API credentials [`".implode('`, `', $required_credentials)."`]");
            }
        }
    }

    /**
     * Send a request to the single message endpoint
     *
     * The `timestamp` parameter schedules the message on this endpoint, so it is only sent when the caller asks for it.
     *
     * @param array $request_params
     * @return false|string
     */
    private function connect(array $request_params): false|string
    {
        $response = Http::asForm()->post(self::_ENDPOINT_SINGLE, $this->credentials() + $request_params);

        return $this->handleResponse($response);
    }

    /**
     * Upload a package of messages to the bulk endpoint
     *
     * @param string $contents
     * @param array $request_params
     * @return false|string
     */
    private function connectBulk(string $contents, array $request_params): false|string
    {
        $response = Http::attach('Package', $contents, 'smslink_bulk_'.Str::uuid())
            ->post(self::_ENDPOINT_BULK.'?timestamp='.date("U"), $this->credentials() + $request_params);

        return $this->handleResponse($response);
    }

    /**
     * Get the credentials, as named by the SmsLink API
     *
     * @return array
     */
    private function credentials(): array
    {
        return [
            'connection_id' => $this->connection_id,
            'password' => $this->connection_password,
        ];
    }

    /**
     * Check the HTTP status and parse the response body
     *
     * @param Response $response
     * @return false|string
     */
    private function handleResponse(Response $response): false|string
    {
        $body = $response->body();

        if(!$response->successful() && !str_starts_with(trim($body), 'ERROR;')) {
            $body = 'ERROR;0;Unexpected HTTP code '.$response->status();
        }

        return $this->parseResponse($body);
    }

    /**
     * Parse the response from the SmsLink API
     *
     * @param $response
     * @return false|string
     */
    public function parseResponse($response): false|string
    {
        $response_parts = explode(';', trim($response));

        if(count($response_parts) < 3 || !in_array($response_parts[0], ['MESSAGE', 'ERROR'], true)) {
            $response_parts = ['ERROR', '0', 'Unexpected response format'];
        }

        $parsed = [
            'type' => $response_parts[0],
            'id' => $response_parts[1],
            'message' => $response_parts[2],
            'variables' => explode(',', $response_parts[3] ?? ''),
        ];

        // Only the bulk endpoint returns a fifth field, with the status of each message
        if(!empty($response_parts[4])) {
            $parsed['messages'] = $this->parseBulkMessages($response_parts[4]);
        }

        return json_encode($parsed);
    }

    /**
     * Parse the `localId:remoteId:status` list returned by the bulk endpoint
     *
     * @param string $messages
     * @return array
     */
    private function parseBulkMessages(string $messages): array
    {
        return array_map(function(string $message) {
            $message_parts = explode(':', $message);

            return [
                'id' => $message_parts[0],
                'remote_id' => $message_parts[1] ?? '',
                'status' => $message_parts[2] ?? '',
            ];
        }, explode(',', $messages));
    }

    /**
     * Prepare the phone number
     *
     * @param string $phone_number
     * @return string
     */
    protected function preparePhoneNumber(string $phone_number): string
    {
        return preg_replace("/[^0-9]/", "", str_replace("+", "00", $phone_number));
    }

    /**
     * Prepare the message
     *
     * @param string $message
     * @return string
     */
    private function prepareMessage(string $message): string
    {
        return str_replace(
            ["\r\n", "\t", "\r"],
            ["\n", "", ""],
            trim($message)
        );
    }

    /**
     * Prepare the message for a bulk package, where `;` and new lines separate the fields and the rows
     *
     * @param string $message
     * @return string
     */
    private function prepareBulkMessage(string $message): string
    {
        return str_replace(["\n", ";"], ["%0A", "%3B"], $this->prepareMessage($message));
    }

    /**
     * Send a single SMS message
     *
     * @param string $to
     * @param string $message
     * @param array $options
     * @return false|string
     */
    public function send(string $to, string $message, array $options = []): false|string
    {
        $params = [
            'to' => $this->preparePhoneNumber($to),
            'message' => $this->prepareMessage($message),
        ] + $options;

        return $this->connect($params);
    }

    /**
     * Send a bulk SMS messages
     *
     * @param array $package
     * @param array $options
     * @return false|string
     */
    public function bulk($package, $options = []): false|string
    {
        $rows = [];

        foreach($package as $message) {
            // The API reads the fields by position, so the order matters
            $rows[] = implode(";", [
                $message['id'],
                $this->preparePhoneNumber($message['to']),
                $message['sender'] ?? 'numeric',
                $this->prepareBulkMessage($message['message']),
                $message['schedule'] ?? 0,
            ]);
        }

        $contents = implode("\r\n", $rows);

        // The package is not compressed, so the plain and the compressed values are the same
        $params = [
            'Compression' => 0,
            'MD5Plain' => md5($contents),
            'MD5Compressed' => md5($contents),
            'SizePlain' => strlen($contents),
            'SizeCompressed' => strlen($contents),
            'Timestamp' => date("U"),
            'Buffering' => 1,
            'Version' => $this->client_version,
            'Receivers' => count($package),
        ] + $options;

        return $this->connectBulk($contents, $params);
    }

    /**
     * Get the account balance
     *
     * @return false|string
     */
    public function credit(): false|string
    {
        $params = [
            'mode' => 'account-balance',
        ];

        return $this->connect($params);
    }

    /**
     * Parse the delivery report received from the SmsLink API via a POST or a GET request
     *
     * @return false|string
     */
    public function delivery_report(): false|string
    {
        return json_encode([
            'message_id' => request('message_id'),
            'status' => request('status'),
            'timestamp' => request('timestamp'),
            'network_id' => request('network_id', ''),
            'network_type' => request('network_type', ''),
            'delivery_report' => request('delivery_report', ''),
            'connection_id' => request('connection_id', ''),
            'message_count' => request('message_count', ''),
        ]);
    }
}