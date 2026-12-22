<?php

namespace LHDev\Smslink;

use Illuminate\Contracts\Container\Container;
use Illuminate\Notifications\Notification;
use LHDev\Smslink\Exceptions\CouldNotSendNotification;

class SmslinkChannel
{
    public function __construct(private Container $container)
    {
    }

    /**
     * Send the notification as a single SMS message
     *
     * @param mixed $notifiable
     * @param Notification $notification
     * @return array|null The parsed SmsLink response, or null when the notifiable has no phone number
     * @throws CouldNotSendNotification
     */
    public function send(mixed $notifiable, Notification $notification): ?array
    {
        $to = $notifiable->routeNotificationFor('smslink', $notification);

        if(empty($to)) {
            return null;
        }

        $message = $notification->toSmslink($notifiable);

        if(is_string($message)) {
            $message = new SmslinkMessage($message);
        }

        // Laravel keeps the channel instance, so the client is resolved for each message to use the current config
        $response = json_decode(
            $this->container->make(Smslink::class)->send($to, $message->content, $message->options),
            true
        );

        if(($response['type'] ?? null) !== 'MESSAGE') {
            throw CouldNotSendNotification::fromResponse($response ?? []);
        }

        return $response;
    }
}
