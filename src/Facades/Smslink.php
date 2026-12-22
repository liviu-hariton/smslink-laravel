<?php

namespace LHDev\Smslink\Facades;

use BadMethodCallException;
use Illuminate\Support\Facades\Facade;
use LHDev\Smslink\Smslink as SmslinkClient;
use LHDev\Smslink\Testing\SmslinkFake;

/**
 * @method static string|false send(string $to, string $message, array $options = [])
 * @method static string|false bulk(array $package, array $options = [])
 * @method static string|false credit()
 * @method static string|false delivery_report()
 * @method static string|false parseResponse(string $response)
 *
 * @see \LHDev\Smslink\Smslink
 */
class Smslink extends Facade
{
    /**
     * Resolve the client for each call, so that it uses the current config
     *
     * @var bool
     */
    protected static $cached = false;

    /**
     * Replace the client with a fake that records the messages instead of sending them
     *
     * @return SmslinkFake
     */
    public static function fake(): SmslinkFake
    {
        $fake = new SmslinkFake;

        static::swap($fake);

        return $fake;
    }

    /**
     * Each facade call uses a new client, so the credentials would be lost before the next call
     *
     * @throws BadMethodCallException
     */
    public static function setConfig(): never
    {
        throw new BadMethodCallException('Inject '.SmslinkClient::class.' to use setConfig(), as the facade does not keep the credentials between calls.');
    }

    protected static function getFacadeAccessor(): string
    {
        return SmslinkClient::class;
    }
}
