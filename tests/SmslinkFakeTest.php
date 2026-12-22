<?php

namespace LHDev\Smslink\Tests;

use BadMethodCallException;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as Notifications;
use LHDev\Smslink\Exceptions\CouldNotSendNotification;
use LHDev\Smslink\Facades\Smslink;
use LHDev\Smslink\Smslink as SmslinkClient;
use LHDev\Smslink\SmslinkServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;

class SmslinkFakeTest extends TestCase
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

    private function notification(): Notification
    {
        return new class extends Notification {
            public function via(object $notifiable): array
            {
                return ['smslink'];
            }

            public function toSmslink(object $notifiable): string
            {
                return 'Hi';
            }
        };
    }

    public function test_the_facade_uses_the_current_config_for_each_call(): void
    {
        Http::fake(['*' => Http::response('MESSAGE;1;Message sent;10,0712345678,numeric')]);

        foreach(['FIRST', 'SECOND'] as $connection_id) {
            config(['smslink.connection_id' => $connection_id, 'smslink.connection_password' => 'SECRET']);
            Smslink::send('0712345678', 'Hi');
        }

        $this->assertSame(
            ['FIRST', 'SECOND'],
            Http::recorded()->map(fn($pair) => $pair[0]['connection_id'])->all()
        );
    }

    public function test_the_facade_rejects_set_config(): void
    {
        $this->expectException(BadMethodCallException::class);

        Smslink::setConfig(['connection_id' => 'CID', 'connection_password' => 'SECRET']);
    }

    public function test_the_fake_records_messages_without_credentials_or_requests(): void
    {
        Http::fake();
        Smslink::fake();

        $result = json_decode(Smslink::send('+40712345678', 'Hi', ['sender' => 'ACME']), true);

        Http::assertNothingSent();
        $this->assertSame('MESSAGE', $result['type']);
        $this->assertSame(['1', '0040712345678', 'ACME'], $result['variables']);

        Smslink::assertSentCount(1);
        Smslink::assertSent('0040712345678');
        Smslink::assertSent('+40712345678', 'Hi');
        Smslink::assertSent(fn($to, $message, $options) => $options === ['sender' => 'ACME']);
        Smslink::assertNotSent('0799999999');
        Smslink::assertNotSent('+40712345678', 'Bye');
    }

    public function test_the_fake_replaces_the_injected_client(): void
    {
        $fake = Smslink::fake();

        $this->app->call(fn(SmslinkClient $smslink) => $smslink->send('0712345678', 'Hi'));

        $fake->assertSent('0712345678', 'Hi');
    }

    public function test_the_fake_records_notifications(): void
    {
        Smslink::fake();

        Notifications::route('smslink', '0712345678')->notify($this->notification());

        Smslink::assertSent('0712345678', 'Hi');
    }

    public function test_the_fake_records_bulk_packages_and_their_messages(): void
    {
        Smslink::fake();

        $result = json_decode(Smslink::bulk([
            ['id' => 5, 'to' => '0712345678', 'message' => 'One', 'schedule' => 1900000000],
            ['id' => 6, 'to' => '0723456789', 'message' => 'Two'],
        ], ['test' => 1]), true);

        $this->assertSame([
            ['id' => '5', 'remote_id' => '1', 'status' => '3'],
            ['id' => '6', 'remote_id' => '2', 'status' => '3'],
        ], $result['messages']);

        Smslink::assertSentCount(2);
        Smslink::assertSent('0723456789', 'Two');
        Smslink::assertSent(fn($to, $message, $options) => $options === ['timestamp' => 1900000000, 'test' => 1]);
        Smslink::assertBulkSent();
        Smslink::assertBulkSent(fn($package, $options) => count($package) === 2 && $options === ['test' => 1]);
    }

    public function test_the_fake_returns_a_balance(): void
    {
        Smslink::fake();

        $this->assertSame('150', json_decode(Smslink::credit(), true)['variables'][0]);
        Smslink::assertNothingSent();
    }

    public function test_the_fake_can_return_errors(): void
    {
        Smslink::fake()->failWith(8, 'Credit is not available!');

        foreach([Smslink::send('0712345678', 'Hi'), Smslink::bulk([]), Smslink::credit()] as $result) {
            $this->assertSame(
                ['type' => 'ERROR', 'id' => '8', 'message' => 'Credit is not available!', 'variables' => ['']],
                json_decode($result, true)
            );
        }

        Smslink::assertNothingSent();

        $this->expectException(CouldNotSendNotification::class);
        $this->expectExceptionCode(8);
        Notifications::route('smslink', '0712345678')->notify($this->notification());
    }

    #[DataProvider('failingAssertions')]
    public function test_the_assertions_can_fail(string $method, array $arguments): void
    {
        $fake = Smslink::fake();
        $fake->send('0712345678', 'Hi');

        $this->expectException(ExpectationFailedException::class);

        $fake->$method(...$arguments);
    }

    public static function failingAssertions(): array
    {
        return [
            'another number' => ['assertSent', ['0799999999']],
            'another text' => ['assertSent', ['0712345678', 'Bye']],
            'callback without a match' => ['assertSent', [fn() => false]],
            'sent message' => ['assertNotSent', ['0712345678']],
            'wrong count' => ['assertSentCount', [2]],
            'something sent' => ['assertNothingSent', []],
            'no bulk package' => ['assertBulkSent', []],
        ];
    }
}
