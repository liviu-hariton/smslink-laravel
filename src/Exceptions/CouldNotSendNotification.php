<?php

namespace LHDev\Smslink\Exceptions;

use Exception;

class CouldNotSendNotification extends Exception
{
    private const int INVALID_PASSWORD = 7;

    /**
     * Create the exception from a parsed SmsLink response, with the SmsLink error code as the exception code
     *
     * @param array $response
     * @return self
     */
    public static function fromResponse(array $response): self
    {
        $code = (int) ($response['id'] ?? 0);

        // SmsLink repeats the password in this error, and exception messages usually end up in the logs
        $message = $code === self::INVALID_PASSWORD
            ? 'The connection password is not approved!'
            : ($response['message'] ?? 'Unexpected response format');

        return new self("SmsLink could not send the notification: $message", $code);
    }
}
