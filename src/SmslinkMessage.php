<?php

namespace LHDev\Smslink;

use DateTimeInterface;

class SmslinkMessage
{
    public function __construct(public string $content = '', public array $options = [])
    {
    }

    /**
     * Set the text of the message
     *
     * @param string $content
     * @return $this
     */
    public function content(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Set the sender ID, which must be activated in the SMSLink account
     *
     * @param string $sender
     * @return $this
     */
    public function sender(string $sender): static
    {
        return $this->options(['sender' => $sender]);
    }

    /**
     * Set the time at which SMSLink sends the message, at least one minute in the future
     *
     * @param DateTimeInterface|int $time
     * @return $this
     */
    public function schedule(DateTimeInterface|int $time): static
    {
        return $this->options(['timestamp' => $time instanceof DateTimeInterface ? $time->getTimestamp() : $time]);
    }

    /**
     * Simulate the request, without sending the message or using credit
     *
     * @param bool $test
     * @return $this
     */
    public function test(bool $test = true): static
    {
        return $this->options(['test' => $test ? 1 : 0]);
    }

    /**
     * Add any other options accepted by the SmsLink API
     *
     * @param array $options
     * @return $this
     */
    public function options(array $options): static
    {
        $this->options = array_merge($this->options, $options);

        return $this;
    }
}
