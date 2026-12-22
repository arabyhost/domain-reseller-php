# ArabyHost domain reseller API for PHP and Laravel

[![Tests](https://github.com/arabyhost/domain-reseller-php/actions/workflows/tests.yml/badge.svg)](https://github.com/arabyhost/domain-reseller-php/actions/workflows/tests.yml)

Sell domain names from your own PHP system. This is the official client of the [ArabyHost domain reseller API](https://arabyhost.com/en/domain-reseller/): check names, register, transfer and renew them, point them with nameservers or DNS records, and manage the owner, the lock and WHOIS privacy.

- One small class, no dependencies besides `curl` and `json`. PHP 8.1 or newer.
- **A purchase is never made twice.** Every purchase carries your own invoice number. If the connection drops, the client sends it again and the API answers with the same order.
- Prices and balance in **Egyptian pounds or US dollars**. Prepaid balance, no monthly fee.
- Errors as one exception with a stable code, with messages in English or Arabic.
- Laravel is ready out of the box.

```bash
composer require arabyhost/domain-reseller
```

## Get a key

1. Ask for reseller access on [arabyhost.com/en/domain-reseller](https://arabyhost.com/en/domain-reseller/). Requests are reviewed within one working day.
2. Create a key on the **Domain API** page of your panel. It starts with `ahdp_` and is shown once.
3. Hold the key to your server's IP address there, and keep it in an environment variable, never in code or in a browser.

## Check and register a name

```php
use ArabyHost\DomainReseller\DomainReseller;

$domains = new DomainReseller(getenv('ARABYHOST_DOMAIN_KEY'));

$name = $domains->check('example.com');

if ($name['available']) {
    echo $name['price']['register'], ' ', $name['price']['currency'];

    $placed = $domains->register('example.com', [
        'name' => 'Omar Said',
        'email' => 'omar@example.org',
        'phone_cc' => '+20',
        'phone' => '1001234567',
        'address' => '12 Tahrir St',
        'city' => 'Cairo',
        'zip' => '11511',
        'country' => 'EG',
    ], requestId: 'invoice-10452');

    echo $placed['domain']['expires_at'];
}
```

The contact is the owner of the name: your customer, not you.

`requestId` is your own number for this purchase. Send the same number again and you get the first order back, without a second charge. An order the registry has not answered yet comes back with the status `pending`: follow it with `$domains->order($id)`, and do not buy the name again meanwhile.

## Everything else

| Call | What it does |
| --- | --- |
| `account()` | Balance, price terms, daily limit |
| `prices(['com', 'net'])` | Your prices per year |
| `check($name)`, `checkMany($names)` | Availability and price, up to 50 names in a call |
| `register($name, $contact, $requestId, $options)` | Options: `years`, `nameservers` or `dns`, `privacy` |
| `transfer($name, $authCode, $contact, $requestId, $options)` | Start a transfer in |
| `renew($name, $requestId, $years)` | Names are never renewed by themselves |
| `domains($filters)`, `eachDomain($filters)`, `domain($name)` | One page, all of them, or one |
| `setNameservers($name, $nameservers)` | 2 to 13 nameservers |
| `dns($name)`, `setDns($name, $records, $forward)` | A, AAAA, CNAME, MX and TXT records. `setDns` replaces the whole set |
| `contact($name)`, `setContact($name, $contact)` | The owner's details |
| `setPrivacy($name, $enabled)`, `lock($name)`, `authCode($name)` | WHOIS privacy, transfer lock, transfer code (asking for it unlocks the name) |
| `orders($filters)`, `eachOrder($filters)`, `order($id)` | Your purchases |
| `defaults()`, `setDefaults($pointing)` | Where new names point by themselves |

Each method returns the `data` part of the answer described in the [API documentation](https://arabyhost.com/en/domain-reseller/docs/). `domains()` and `orders()` also return `meta` with the page numbers. There is an [OpenAPI file](https://arabyhost.com/openapi/domain-reseller.json) too.

## Errors

```php
use ArabyHost\DomainReseller\DomainResellerException;

try {
    $domains->renew('example.com', requestId: 'invoice-10990');
} catch (DomainResellerException $e) {
    if ($e->reason === 'insufficient_balance') {
        // $e->details['price'], $e->details['balance']
    }
}
```

Decide by `$e->reason`, never by the message. `no_answer` means the API could not be reached: a purchase can be sent again safely with the same `requestId`.

## Laravel

Put the key in `.env` and ask for the class where you need it:

```dotenv
ARABYHOST_DOMAIN_KEY=ahdp_your_key
```

```php
use ArabyHost\DomainReseller\DomainReseller;

public function show(string $name, DomainReseller $domains)
{
    return $domains->check($name);
}
```

Error messages follow the application's language: Arabic when it is `ar`, English otherwise.

## Ready modules

If you bill with WHMCS or FOSSBilling you do not need to write code: [WHMCS registrar module](https://github.com/arabyhost/whmcs-domain-registrar), [FOSSBilling registrar module](https://github.com/arabyhost/fossbilling-domain-registrar).

## Help

Questions about the API: [support@arabyhost.com](mailto:support@arabyhost.com). A security problem: the same address with the subject "Security", please not a public issue.

MIT license.
