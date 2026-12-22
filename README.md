# SMSLink Laravel package

[![Latest Version on Packagist](https://img.shields.io/packagist/v/liviu-hariton/smslink-laravel.svg?style=flat-square)](https://packagist.org/packages/liviu-hariton/smslink-laravel)
<a href="https://github.com/laravel"><img src="https://img.shields.io/badge/Laravel-11%2B-f4645f.svg" /></a>
[![Total Downloads](https://img.shields.io/packagist/dt/liviu-hariton/smslink-laravel.svg?style=flat-square)](https://packagist.org/packages/liviu-hariton/smslink-laravel)
<a href="https://github.com/liviu-hariton/smslink-laravel/blob/main/LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" /></a>

A Laravel PHP package that provides convenient access to the [SMSLink](https://www.smslink.ro) API.

## Overview
Integration with SMSLink offers the ability to perform the following actions:

* send a single SMS message
* send SMS messages in bulk
* send Laravel notifications by SMS
* get the balance of the account
* read the delivery reports

It also includes a facade, and a fake for testing your application without sending any messages.

## Table Of Content
* [Requirements](#requirements)
* [Installation](#installation)
* [Usage](#usage)
  * [Use the facade](#use-the-facade)
  * [Alter the default credentials after initialization](#alter-the-default-credentials-after-initialization)
  * [Send a single SMS message](#send-a-single-sms-message)
  * [Send messages in bulk](#send-messages-in-bulk)
  * [Send a notification](#send-a-notification)
  * [Check the current balance](#check-the-current-balance)
  * [Errors](#errors)
  * [Get the delivery report](#get-the-delivery-report)
* [Test your application](#test-your-application)
* [Run the tests of the package](#run-the-tests-of-the-package)
* [Uninstallation](#uninstallation)
* [License](#license)
* [SMSLink official API documentation](#smslink-official-api-documentation)
* [Disclaimer](#disclaimer)

## Requirements
* PHP >= 8.3
* [Laravel](https://github.com/laravel/laravel) >= 11.0

## Installation

You can install the SMSLink Laravel package via Composer. Run the following command in your terminal:

```bash
composer require liviu-hariton/smslink-laravel
```
Laravel will automatically register the package.

Optionally, publish the config file of this package with this command

```bash
php artisan vendor:publish --tag=smslink_config
```
The following config file will be published in `config/smslink.php`

```php
return [
    'connection_id' => env('SMSLINK_CONNECTION_ID', ''), // the SmsLink `Connection ID`
    'connection_password' => env('SMSLINK_CONNECTION_PASSWORD', ''), // the SmsLink `Connection Password`
];
```
Edit your `.env` file and add the following to it:

```text
SMSLINK_CONNECTION_ID=
SMSLINK_CONNECTION_PASSWORD=
```
You can get the `Connection ID` and `Connection Password` values from your [SMSLink connections manager section](https://www.smslink.ro/sms/gateway/setup.php)

## Usage

When the installation is done you can easily start consuming the SMSLink's API by using the available methods. All methods will return a JSON formatted data. Just inject the dependency in your controller's methods, or use the facade.

### Use the facade

You can use the `Smslink` facade instead of injecting the dependency. All the methods below are available on it, except `setConfig()`:

```php
use LHDev\Smslink\Facades\Smslink;

$sms = Smslink::send('0712345678', 'This is a SMS message');
```

The facade uses the current values from the config for each call. To use other credentials with `setConfig()`, inject `LHDev\Smslink\Smslink` as described in the next section.

### Alter the default credentials after initialization

In case you want to use different credentials for a specific request or you have them stored in a database, you can set them using the `setConfig()` method.

```php
<?php

namespace App\Http\Controllers;

use LHDev\Smslink\Smslink;

class YourController extends Controller
{
    public function yourMethod(Smslink $smslink)
    {
        $smslink->setConfig([
            'connection_id' => 'your_connection_id',
            'connection_password' => 'your_connection_password',
        ]);
        
        $sms = $smslink->send('0712345678', 'This is a SMS message');
    }
}
```

The credentials are used only by that `$smslink` instance. The facade and the notification channel always use the ones from the config.

### Send a single SMS message

```php
<?php

namespace App\Http\Controllers;

use LHDev\Smslink\Smslink;

class YourController extends Controller
{
    public function yourMethod(Smslink $smslink)
    {
        $sms = $smslink->send('0712345678', 'This is a SMS message');
    }
}
```

The `send()` method takes the following parameters:
* the phone number of the recipient, such as `0712345678`, `+40712345678` or `0040712345678`
* the message to be sent
* an optional array of options
  * all the available options are described in the [official documentation](https://www.smslink.ro/sms-gateway-parametrii-transmisi-catre-sms-gateway-http.html)
  * note that the `connection_id` and `password` parameters are already set in the config file - they are not required in the options array

The most common options are:

| Option | Description |
|---|---|
| `sender` | the sender ID, which must be activated in your SMSLink account; defaults to `numeric` |
| `timestamp` | the UNIX timestamp at which to send the message, at least one minute in the future |
| `test` | set it to `1` to simulate the request, without sending the message or using credit |

```php
$sms = $smslink->send('0712345678', 'This is a SMS message', [
    'timestamp' => now()->addHour()->timestamp,
    'test' => 1,
]);
```

The method will return a JSON formatted response with the following structure:

```json
{
  "type":"MESSAGE",
  "id":"1",
  "message":"Message sent to 0712345678 from numeric with ID 0!",
  "variables":[
    "0",
    "0712345678",
    "numeric"
  ]
}
```

### Send messages in bulk

```php
<?php

namespace App\Http\Controllers;

use LHDev\Smslink\Smslink;

class YourController extends Controller
{
    public function yourMethod(Smslink $smslink)
    {
        $package = [
            [
                'id' => '1',
                'to' => '0712345678',
                'message' => 'This is a SMS message',
            ],
            [
                'id' => '2',
                'to' => '0723456789',
                'message' => 'This is another (maybe) SMS message',
            ]
        ];
        
        $sms = $smslink->bulk($package);
    }
}
```

The `bulk()` method takes the following parameters:
* an array of messages
  * each message must contain the following keys:
    * `id` - your own numeric ID for the message, used to match its result in the response
    * `to` - the phone number of the recipient
    * `message` - the message to be sent
* an optional array of options
  * all the available options are described in the [official documentation](https://www.smslink.ro/sms-gateway-implementarea-sms-gateway-bulk.html)
  * note that the `connection_id` and `password` parameters are already set in the config file - they are not required in the options array

Each message can also contain these optional keys:
* `sender` - the sender ID; defaults to `numeric`
* `schedule` - the UNIX timestamp at which to send the message; defaults to `0` (send now)

The response has the same structure as the one for a single message, where `variables` contains the ID of the package. It also contains a `messages` list with the result of each message:

```json
{
  "messages":[
    {
      "id":"1",
      "remote_id":"1001",
      "status":"3"
    }
  ]
}
```

The `id` is the one that you provided and `remote_id` is the one assigned by SMSLink. The `status` values are:

| Status | Meaning |
|---|---|
| `1` | sender failed |
| `2` | number failed |
| `3` | success |
| `4` | internal error or blacklisted number |
| `5` | insufficient credit |

### Send a notification

The package registers a `smslink` channel for [Laravel notifications](https://laravel.com/docs/notifications). Add it to the `via()` method and return the text of the message from `toSmslink()`:

```php
<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use LHDev\Smslink\SmslinkMessage;

class OrderShipped extends Notification
{
    public function via(object $notifiable): array
    {
        return ['smslink'];
    }

    public function toSmslink(object $notifiable): SmslinkMessage|string
    {
        return (new SmslinkMessage)
            ->content('Your order is on its way')
            ->sender('YourSender') // optional
            ->schedule(now()->addHour()); // optional
    }
}
```

You can return a simple string when you don't need any options. `SmslinkMessage` also has a `test()` method, which simulates the request, and an `options()` method for any other option in the [official documentation](https://www.smslink.ro/sms-gateway-parametrii-transmisi-catre-sms-gateway-http.html).

Then tell Laravel which phone number to use, in your `User` model or any other notifiable:

```php
public function routeNotificationForSmslink($notification): ?string
{
    return $this->phone;
}
```

Nothing is sent when the phone number is empty. Send the notification as usual, or to a number that doesn't belong to a user:

```php
use Illuminate\Support\Facades\Notification;

$user->notify(new OrderShipped);

Notification::route('smslink', '0712345678')->notify(new OrderShipped);
```

When SMSLink returns an error, the channel throws a `LHDev\Smslink\Exceptions\CouldNotSendNotification` exception, with the SMSLink error code as the exception code. To store the ID of the message, for example to match it with the delivery report, listen for the `Illuminate\Notifications\Events\NotificationSent` event and read `$event->response['variables'][0]`.

If a queued notification has more than one try, Laravel sends it again after an exception. When SMSLink accepted the message but its response was lost or unreadable, the recipient can get the message twice.

### Check the current balance

```php
<?php

namespace App\Http\Controllers;

use LHDev\Smslink\Smslink;

class YourController extends Controller
{
    public function yourMethod(Smslink $smslink)
    {
        $sms = $smslink->credit();
    }
}
```

The `credit()` method takes no parameters and will return a JSON formatted response with the following structure:

```json
{
  "type":"MESSAGE",
  "id":"4",
  "message":"Account balance is 150 national SMS and 0 international SMS",
  "variables":[
    "150",
    "0",
    "1740878151"
  ]
}
```

### Errors

When SMSLink rejects a request, the `type` is `ERROR` and the `id` is the [SMSLink error code](https://www.smslink.ro/sms-gateway-raspunsurile-de-eroare-posibile-ale-sms-gateway-http.html). When the response cannot be read, such as an HTML error page, the `type` is `ERROR` and the `id` is `0`:

```json
{
  "type":"ERROR",
  "id":"0",
  "message":"Unexpected HTTP code 502",
  "variables":[
    ""
  ]
}
```

Be careful when you log these responses: the SMSLink message for error `7` can contain your connection password. The exception thrown by the notification channel doesn't include it.

### Get the delivery report

SMSLink sends the delivery reports to a URL that you set in your SMSLink account. Create a route for it in your application and, if SMSLink uses POST, exclude the route from the CSRF protection. The SMSLink documentation doesn't describe a way to verify who sent a report, so use a URL that is hard to guess.

With this method, you can parse the delivery report received from the SmsLink API via a POST or a GET request

```php
<?php

namespace App\Http\Controllers;

use LHDev\Smslink\Smslink;

class YourController extends Controller
{
    public function yourMethod(Smslink $smslink)
    {
        $sms = $smslink->delivery_report();
    }
}
```

The `delivery_report()` method takes no parameters and will return a JSON formatted response with the following structure:

```json
{
  "message_id":"1",
  "status":"1",
  "timestamp":"1740878151",
  "network_id":"2",
  "network_type":"1",
  "delivery_report":"Lorem ipsum dolor sit amet",
  "connection_id":"your_connection_id",
  "message_count":"1"
}
```
The `message_id` is the first value in the `variables` returned by `send()`, and the `status` is `1` when the message was delivered or `0` when it was not. All the available fields are described in the [official documentation](https://www.smslink.ro/sms-gateway-raportul-de-livrare-al-sms-ului-transmis-prin-sms-gateway.html)

## Test your application

Call `Smslink::fake()` in a test to record the messages instead of sending them. It doesn't need any credentials, and it also replaces the injected client and the one used by the notification channel:

```php
use LHDev\Smslink\Facades\Smslink;

public function test_the_customer_gets_a_message(): void
{
    Smslink::fake();

    $this->post('/orders/1/ship');

    Smslink::assertSent('0712345678', 'Your order is on its way');
}
```

Call it before your application creates the client, as an existing instance is not replaced.

These assertions are available:

| Assertion | Passes when |
|---|---|
| `assertSent($to, $message = null)` | a message was sent to the number, with that exact text if you provide it |
| `assertNotSent($to, $message = null)` | no such message was sent |
| `assertSentCount($count)` | that number of messages was sent |
| `assertNothingSent()` | no message was sent |
| `assertBulkSent($callback = null)` | a package was sent with `bulk()` |

The `+` and `00` prefixes match each other, but a national number doesn't match its international form: `+40712345678` is the same as `0040712345678`, but not as `0712345678`.

The messages in a bulk package are also counted and matched one by one. For more control, use a callback:

```php
Smslink::assertSent(fn($to, $message, $options) => str_contains($message, 'order'));

Smslink::assertBulkSent(fn($package, $options) => count($package) === 2);
```

To test how your application handles an error, use `failWith()` with an SMSLink error code:

```php
Smslink::fake()->failWith(8, 'Credit is not available!');
```

## Run the tests of the package

```bash
composer install
composer test
```

## Uninstallation

You can uninstall the **SMSLink Laravel package** via Composer. Run the following command in your terminal:

```bash
composer remove liviu-hariton/smslink-laravel
```
Also, if you published the config file, remove it from your Laravel root directory:
* `/config/smslink.php`

Update your `.env` file and remove the following lines:

```text
SMSLINK_CONNECTION_ID=
SMSLINK_CONNECTION_PASSWORD=
```

## License
This library is licensed under the MIT License. See the [LICENSE](LICENSE) file for details.

## SMSLink official API documentation
* The official documentation is available on [smslink.ro](https://www.smslink.ro/sms-gateway-documentatie-sms-gateway.html)

## Disclaimer
I am not affiliated with SMSLink, but I am a developer who sees the value of their SMS Gateway services. The development and maintenance of this library is solely my responsibility (and any contributors to this repository).

Feel free to explore this library here on GitHub, contribute, and make the most of SMSLink’s powerful SMS Gateway services!