<?php

namespace LHDev\Smslink\Testing;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Testing\Fakes\Fake;
use LHDev\Smslink\Smslink;
use PHPUnit\Framework\Assert as PHPUnit;

class SmslinkFake extends Smslink implements Fake
{
    /** Every message, including the ones sent in bulk */
    private array $messages = [];

    private array $packages = [];

    private ?string $error = null;

    public function __construct()
    {
        parent::__construct(['connection_id' => 'fake', 'connection_password' => 'fake']);
    }

    /**
     * Return an SmsLink error for the next requests, which are not recorded as sent
     *
     * @param int $code
     * @param string $message
     * @return $this
     */
    public function failWith(int $code, string $message = 'Fake error'): static
    {
        $this->error = "ERROR;$code;$message";

        return $this;
    }

    public function send(string $to, string $message, array $options = []): false|string
    {
        if($this->error !== null) {
            return $this->parseResponse($this->error);
        }

        $id = $this->record($to, $message, $options);
        $number = $this->preparePhoneNumber($to);
        $sender = $options['sender'] ?? 'numeric';

        return $this->parseResponse("MESSAGE;1;Message sent to $number from $sender with ID $id!;$id,$number,$sender");
    }

    public function bulk($package, $options = []): false|string
    {
        if($this->error !== null) {
            return $this->parseResponse($this->error);
        }

        $this->packages[] = ['package' => $package, 'options' => $options];
        $results = [];

        foreach($package as $message) {
            $id = $this->record($message['to'], $message['message'], array_filter([
                'sender' => $message['sender'] ?? null,
                'timestamp' => $message['schedule'] ?? null,
            ]) + $options);

            $results[] = "{$message['id']}:$id:3";
        }

        return $this->parseResponse('MESSAGE;1;Package received;'.count($this->packages).';'.implode(',', $results));
    }

    public function credit(): false|string
    {
        return $this->parseResponse(
            $this->error ?? 'MESSAGE;4;Account balance is 150 national SMS and 0 international SMS;150,0,'.time()
        );
    }

    /**
     * Get the messages that match a phone number or a callback, or all of them
     *
     * @param string|Closure|null $to A phone number, or a callback that receives the number, the text and the options
     * @param string|null $message The exact text, when a phone number is given
     * @return Collection
     */
    public function sent(string|Closure|null $to = null, ?string $message = null): Collection
    {
        return collect($this->messages)->filter(function(array $sent) use ($to, $message) {
            if($to instanceof Closure) {
                return $to($sent['to'], $sent['message'], $sent['options']);
            }

            return ($to === null || $this->preparePhoneNumber($to) === $this->preparePhoneNumber($sent['to']))
                && ($message === null || $message === $sent['message']);
        })->values();
    }

    public function assertSent(string|Closure $to, ?string $message = null): void
    {
        PHPUnit::assertTrue($this->sent($to, $message)->isNotEmpty(), 'The expected SMS message was not sent.');
    }

    public function assertNotSent(string|Closure $to, ?string $message = null): void
    {
        PHPUnit::assertTrue($this->sent($to, $message)->isEmpty(), 'An unexpected SMS message was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->messages, 'The number of SMS messages sent is not the expected one.');
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Assert that a package was sent with bulk()
     *
     * @param Closure|null $callback Receives the package and the options
     * @return void
     */
    public function assertBulkSent(?Closure $callback = null): void
    {
        $packages = array_filter(
            $this->packages,
            fn(array $sent) => $callback === null || $callback($sent['package'], $sent['options'])
        );

        PHPUnit::assertNotEmpty($packages, 'The expected bulk SMS package was not sent.');
    }

    private function record(string $to, string $message, array $options): int
    {
        $this->messages[] = ['to' => $to, 'message' => $message, 'options' => $options];

        return count($this->messages);
    }
}
