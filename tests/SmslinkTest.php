<?php

namespace LHDev\Smslink\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LHDev\Smslink\Exceptions\InvalidConfigException;
use LHDev\Smslink\Smslink;
use LHDev\Smslink\SmslinkServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SmslinkTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [SmslinkServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function smslink(): Smslink
    {
        return new Smslink(['connection_id' => 'CID', 'connection_password' => 'SECRET']);
    }

    private function fakeResponse(string $body = 'MESSAGE;1;Message sent;10,0712345678,numeric', int $status = 200): void
    {
        Http::fake(['*' => Http::response($body, $status)]);
    }

    private function sentRequest(): Request
    {
        Http::assertSentCount(1);

        return Http::recorded()->first()[0];
    }

    /** The multipart fields of the request, keyed by name */
    private function multipart(Request $request): array
    {
        return array_column($request->data(), null, 'name');
    }

    public function test_the_config_is_available_without_publishing_it(): void
    {
        $this->assertSame(['connection_id', 'connection_password'], array_keys(config('smslink')));
    }

    public function test_the_container_uses_the_configured_credentials(): void
    {
        config(['smslink.connection_id' => 'FROM_CONFIG', 'smslink.connection_password' => 'PASS']);
        $this->fakeResponse();

        app(Smslink::class)->send('0712345678', 'Hi');

        $this->assertSame('FROM_CONFIG', $this->sentRequest()['connection_id']);
    }

    public function test_missing_credentials_are_rejected(): void
    {
        $this->expectException(InvalidConfigException::class);

        new Smslink(['connection_id' => 'CID', 'connection_password' => '']);
    }

    public function test_send_posts_the_parameters_and_keeps_them_out_of_the_url(): void
    {
        $this->fakeResponse();

        $result = $this->smslink()->send('+40 712-345-678', 'Hi', ['test' => 1]);

        $request = $this->sentRequest();
        $this->assertSame('POST', $request->method());
        $this->assertSame(Smslink::_ENDPOINT_SINGLE, $request->url());
        $this->assertEquals([
            'connection_id' => 'CID',
            'password' => 'SECRET',
            'to' => '0040712345678',
            'message' => 'Hi',
            'test' => 1,
        ], $request->data());
        $this->assertSame([
            'type' => 'MESSAGE',
            'id' => '1',
            'message' => 'Message sent',
            'variables' => ['10', '0712345678', 'numeric'],
        ], json_decode($result, true));
    }

    public function test_send_encodes_the_message_only_once(): void
    {
        $this->fakeResponse();

        $this->smslink()->send('0712345678', " a;b\r\nc\td 100% ăș ");

        parse_str($this->sentRequest()->body(), $received);
        $this->assertSame("a;b\ncd 100% ăș", $received['message']);
    }

    public function test_send_passes_the_schedule_timestamp(): void
    {
        $this->fakeResponse();

        $this->smslink()->send('0712345678', 'Hi', ['timestamp' => 1900000000]);

        $this->assertEquals(1900000000, $this->sentRequest()['timestamp']);
    }

    public function test_credit_requests_the_account_balance(): void
    {
        $this->fakeResponse('MESSAGE;4;Account balance;150,0,1740878151');

        $result = json_decode($this->smslink()->credit(), true);

        $this->assertSame('account-balance', $this->sentRequest()['mode']);
        $this->assertSame(['150', '0', '1740878151'], $result['variables']);
    }

    public function test_bulk_uploads_the_package_in_the_documented_format(): void
    {
        $this->fakeResponse();

        $this->smslink()->bulk([
            ['id' => 1, 'to' => '+40712345678', 'message' => "a;b\r\nc"],
            ['id' => 2, 'to' => '0723456789', 'message' => 'Hi', 'sender' => 'ACME', 'schedule' => 1900000000],
        ], ['test' => 1]);

        $contents = "1;0040712345678;numeric;a%3Bb%0Ac;0\r\n2;0723456789;ACME;Hi;1900000000";
        $request = $this->sentRequest();
        $fields = $this->multipart($request);

        $this->assertStringStartsWith(Smslink::_ENDPOINT_BULK.'?timestamp=', $request->url());
        $this->assertCount(1, array_keys(array_column($request->data(), 'name'), 'Package'));
        $this->assertArrayNotHasKey('attachment', $fields);
        $this->assertSame($contents, $fields['Package']['contents']);
        $this->assertNotEmpty($fields['Package']['filename']);
        $this->assertSame(md5($contents), $fields['MD5Plain']['contents']);
        $this->assertSame(md5($contents), $fields['MD5Compressed']['contents']);
        $this->assertEquals(strlen($contents), $fields['SizePlain']['contents']);
        $this->assertEquals(strlen($contents), $fields['SizeCompressed']['contents']);
        $this->assertEquals(2, $fields['Receivers']['contents']);
        $this->assertEquals(1, $fields['test']['contents']);
        $this->assertSame('CID', $fields['connection_id']['contents']);
    }

    public function test_bulk_works_without_options_and_leaves_no_files(): void
    {
        Storage::fake(config('filesystems.default'));
        $this->fakeResponse();

        $this->smslink()->bulk([['id' => 1, 'to' => '0712345678', 'message' => 'Hi']]);

        $this->assertSame([], Storage::allFiles());
    }

    public function test_bulk_returns_the_status_of_each_message(): void
    {
        $this->fakeResponse('MESSAGE;1;Package received;77;1:1001:3,2:0:2');

        $result = json_decode($this->smslink()->bulk([['id' => 1, 'to' => '0712345678', 'message' => 'Hi']]), true);

        $this->assertSame(['77'], $result['variables']);
        $this->assertSame([
            ['id' => '1', 'remote_id' => '1001', 'status' => '3'],
            ['id' => '2', 'remote_id' => '0', 'status' => '2'],
        ], $result['messages']);
    }

    #[DataProvider('errorResponses')]
    public function test_errors_have_a_consistent_structure(string $body, int $status, string $id, string $message): void
    {
        $this->fakeResponse($body, $status);

        $this->assertSame([
            'type' => 'ERROR',
            'id' => $id,
            'message' => $message,
            'variables' => [''],
        ], json_decode($this->smslink()->send('0712345678', 'Hi'), true));
    }

    public static function errorResponses(): array
    {
        return [
            'gateway error' => ['ERROR;8;Credit is not available!', 200, '8', 'Credit is not available!'],
            'gateway error with an HTTP error status' => ['ERROR;2;Not approved!', 403, '2', 'Not approved!'],
            'HTML error page' => ['<html>a;b;c</html>', 502, '0', 'Unexpected HTTP code 502'],
            'HTML page with a success status' => ['<html>a;b;c</html>', 200, '0', 'Unexpected response format'],
            'empty body' => ['', 200, '0', 'Unexpected response format'],
        ];
    }
}
