<?php

namespace LHDev\Smslink\Tests;

use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as Notifications;
use LHDev\Smslink\Exceptions\CouldNotSendNotification;
use LHDev\Smslink\SmslinkMessage;
use LHDev\Smslink\SmslinkServiceProvider;
use Orchestra\Testbench\TestCase;

class SmslinkChannelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [SmslinkServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['smslink.connection_id' => 'CID', 'smslink.connection_password' => 'SECRET']);
        Http::preventStrayRequests();
    }

    private function fakeResponse(string $body = 'MESSAGE;1;Message sent;10,0712345678,numeric'): void
    {
        Http::fake(['*' => Http::response($body)]);
    }

    private function user(?string $phone = '0712345678'): object
    {
        return new class($phone) {
            use Notifiable;

            public function __construct(private ?string $phone)
            {
            }

            public function getKey(): int
            {
                return 1;
            }

            public function routeNotificationForSmslink(): ?string
            {
                return $this->phone;
            }
        };
    }

    private function notification(string|SmslinkMessage $message = 'Hi'): Notification
    {
        return new class($message) extends Notification {
            public function __construct(private string|SmslinkMessage $message)
            {
            }

            public function via(object $notifiable): array
            {
                return ['smslink'];
            }

            public function toSmslink(object $notifiable): string|SmslinkMessage
            {
                return $this->message;
            }
        };
    }

    public function test_a_string_is_sent_to_the_number_of_the_notifiable(): void
    {
        $this->fakeResponse();

        $this->user()->notify($this->notification('Hi'));

        Http::assertSentCount(1);
        Http::assertSent(fn($request) => $request['to'] === '0712345678' && $request['message'] === 'Hi');
    }

    public function test_a_message_object_sets_the_options(): void
    {
        $this->fakeResponse();

        $this->user()->notify($this->notification(
            (new SmslinkMessage)
                ->content('Hi')
                ->sender('ACME')
                ->schedule(Carbon::createFromTimestamp(1900000000))
                ->test()
                ->options(['message_type' => 1])
        ));

        Http::assertSent(fn($request) => $request->data() == [
            'connection_id' => 'CID',
            'password' => 'SECRET',
            'to' => '0712345678',
            'message' => 'Hi',
            'sender' => 'ACME',
            'timestamp' => 1900000000,
            'test' => 1,
            'message_type' => 1,
        ]);
    }

    public function test_on_demand_notifications_are_sent(): void
    {
        $this->fakeResponse();

        Notifications::route('smslink', '0723456789')->notify($this->notification());

        Http::assertSent(fn($request) => $request['to'] === '0723456789');
    }

    public function test_nothing_is_sent_without_a_phone_number(): void
    {
        $this->fakeResponse();

        $this->user(null)->notify($this->notification());

        Http::assertNothingSent();
    }

    public function test_the_sent_event_contains_the_response(): void
    {
        Event::fake([NotificationSent::class]);
        $this->fakeResponse();

        $this->user()->notify($this->notification());

        Event::assertDispatched(
            NotificationSent::class,
            fn($event) => $event->channel === 'smslink' && $event->response['variables'][0] === '10'
        );
    }

    public function test_the_current_credentials_are_used_for_each_message(): void
    {
        $this->fakeResponse();

        $this->user()->notify($this->notification());
        config(['smslink.connection_id' => 'OTHER']);
        $this->user()->notify($this->notification());

        $this->assertSame(
            ['CID', 'OTHER'],
            Http::recorded()->map(fn($pair) => $pair[0]['connection_id'])->all()
        );
    }

    public function test_an_error_throws_an_exception_with_the_smslink_code(): void
    {
        $this->fakeResponse('ERROR;8;Credit is not available!');

        $this->expectException(CouldNotSendNotification::class);
        $this->expectExceptionCode(8);
        $this->expectExceptionMessage('Credit is not available!');

        $this->user()->notify($this->notification());
    }

    public function test_the_exception_does_not_contain_the_password(): void
    {
        $this->fakeResponse("ERROR;7;Password 'SECRET' is not approved!");

        try {
            $this->user()->notify($this->notification());
            $this->fail('The exception was not thrown');
        } catch(CouldNotSendNotification $exception) {
            $this->assertSame(7, $exception->getCode());
            $this->assertStringNotContainsString('SECRET', $exception->getMessage());
        }
    }
}
