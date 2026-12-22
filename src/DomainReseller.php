<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller;

/**
 * The ArabyHost domain reseller API: https://arabyhost.com/en/domain-reseller/docs/
 *
 * Every method returns the `data` part of the API's answer as an array and throws a DomainResellerException when the
 * answer is an error. Money is always a string with two decimals, in your account's currency.
 */
final class DomainReseller
{
    public const VERSION = '1.0.0';

    private const BASE = 'https://panel.arabyhost.com/api/partner/v1';

    /** Purchases wait for the registry, which can take up to a minute. */
    private const PURCHASE_TIMEOUT = 90;

    /** @var callable(string, string, array<string, string>, ?string, int): array{int, string} */
    private $http;

    /**
     * @param string        $key      the key from the Domain API page of your ArabyHost panel (`ahdp_…`)
     * @param string        $language language of the error messages: `en` or `ar`
     * @param int           $retries  how many times a call without an answer is sent again
     * @param callable|null $http     your own HTTP client, called like CurlClient
     */
    public function __construct(
        private readonly string $key,
        private readonly string $language = 'en',
        private readonly int $retries = 2,
        ?callable $http = null,
    ) {
        if (! str_starts_with($key, 'ahdp_')) {
            throw new \InvalidArgumentException('The key of the domain API starts with "ahdp_". Create one on the Domain API page of your ArabyHost panel.');
        }
        $this->http = $http ?? new CurlClient;
    }

    /** Your balance, price terms, daily limit and default pointing. */
    public function account(): array
    {
        return $this->call('GET', '/account')['data'];
    }

    /**
     * Your price for every extension, per year, or for some of them.
     *
     * @param list<string> $tlds for example ['com', 'net']
     */
    public function prices(array $tlds = []): array
    {
        return $this->call('GET', '/prices', $tlds === [] ? [] : ['tld' => implode(',', $tlds)])['data'];
    }

    /** Whether one name can be registered, and its price. */
    public function check(string $domain): array
    {
        return $this->checkMany([$domain])[0];
    }

    /**
     * Up to 50 names in one call.
     *
     * @param  list<string> $domains
     * @return list<array<string, mixed>>
     */
    public function checkMany(array $domains): array
    {
        return $this->call('POST', '/domains/check', body: ['domains' => array_values($domains)])['data'];
    }

    /**
     * Registers a name and takes its price from your balance.
     *
     * `$requestId` is your own number for this purchase, an invoice number for example. The API answers the same id with
     * the same order, so a call that is sent again never buys or charges twice.
     *
     * @param array<string, mixed> $contact the owner: name, email, phone_cc, phone, address, city, zip, country
     * @param array<string, mixed> $options years, nameservers or dns, privacy
     */
    public function register(string $domain, array $contact, string $requestId, array $options = []): array
    {
        return $this->buy('/domains', ['domain' => $domain, 'contact' => $contact] + $options, $requestId);
    }

    /**
     * Starts a transfer from another registrar. It usually takes 5 to 7 days: follow it with domain().
     *
     * @param array<string, mixed> $contact
     * @param array<string, mixed> $options nameservers or dns
     */
    public function transfer(string $domain, string $authCode, array $contact, string $requestId, array $options = []): array
    {
        return $this->buy('/domains/transfer', ['domain' => $domain, 'auth_code' => $authCode, 'contact' => $contact] + $options, $requestId);
    }

    /** Renews a name. Names are never renewed by themselves. */
    public function renew(string $domain, string $requestId, int $years = 1): array
    {
        return $this->buy($this->path($domain, 'renew'), ['years' => $years], $requestId);
    }

    /**
     * One page of your names, with `data` and `meta` (page, per_page, total, last_page).
     *
     * @param array<string, scalar> $filters status, page, per_page
     */
    public function domains(array $filters = []): array
    {
        return $this->call('GET', '/domains', $filters);
    }

    /**
     * Every name of yours, page after page.
     *
     * @param  array<string, scalar> $filters status
     * @return \Generator<int, array<string, mixed>>
     */
    public function eachDomain(array $filters = []): \Generator
    {
        return $this->each('/domains', $filters + ['per_page' => 100]);
    }

    /** One name. With `$refresh`, its dates and lock are read from the registry now. */
    public function domain(string $domain, bool $refresh = false): array
    {
        return $this->call('GET', $this->path($domain), $refresh ? ['refresh' => 1] : [])['data'];
    }

    /** @param list<string> $nameservers 2 to 13 of them */
    public function setNameservers(string $domain, array $nameservers): array
    {
        return $this->call('PUT', $this->path($domain, 'nameservers'), body: ['nameservers' => array_values($nameservers)])['data'];
    }

    /** The name's DNS records and forwarding, when it uses records. */
    public function dns(string $domain): array
    {
        return $this->call('GET', $this->path($domain, 'dns'))['data'];
    }

    /**
     * Replaces the whole set of records: send every record the name should have.
     *
     * @param list<array<string, mixed>>                $records type, host, value and, for MX, priority
     * @param array{url: string, permanent?: bool}|null $forward
     */
    public function setDns(string $domain, array $records, ?array $forward = null): array
    {
        return $this->call('PUT', $this->path($domain, 'dns'), body: ['records' => array_values($records), 'forward' => $forward])['data'];
    }

    /** The owner's details as you last sent them. */
    public function contact(string $domain): array
    {
        return $this->call('GET', $this->path($domain, 'contact'))['data'];
    }

    /** @param array<string, mixed> $contact */
    public function setContact(string $domain, array $contact): array
    {
        return $this->call('PUT', $this->path($domain, 'contact'), body: ['contact' => $contact])['data'];
    }

    public function setPrivacy(string $domain, bool $enabled): array
    {
        return $this->call('PUT', $this->path($domain, 'privacy'), body: ['enabled' => $enabled])['data'];
    }

    public function lock(string $domain): array
    {
        return $this->call('POST', $this->path($domain, 'lock'), body: [])['data'];
    }

    /** The code that moves a name to another registrar. Asking for it unlocks the name. */
    public function authCode(string $domain): array
    {
        return $this->call('GET', $this->path($domain, 'auth-code'))['data'];
    }

    /**
     * One page of your orders, with `data` and `meta`.
     *
     * @param array<string, scalar> $filters domain, page
     */
    public function orders(array $filters = []): array
    {
        return $this->call('GET', '/orders', $filters);
    }

    /**
     * @param  array<string, scalar> $filters domain
     * @return \Generator<int, array<string, mixed>>
     */
    public function eachOrder(array $filters = []): \Generator
    {
        return $this->each('/orders', $filters);
    }

    public function order(int $id): array
    {
        return $this->call('GET', '/orders/'.$id)['data'];
    }

    /** Where new names point when an order does not say. */
    public function defaults(): array
    {
        return $this->call('GET', '/defaults')['data'];
    }

    /** @param array<string, mixed> $pointing mode with nameservers, or with records and forward; ['mode' => null] clears it */
    public function setDefaults(array $pointing): array
    {
        return $this->call('PUT', '/defaults', body: $pointing)['data'];
    }

    /** @param array<string, mixed> $body */
    private function buy(string $path, array $body, string $requestId): array
    {
        if (trim($requestId) === '') {
            throw new \InvalidArgumentException('A purchase needs your own request id: without one, a call that is sent again could buy twice.');
        }

        return $this->call('POST', $path, body: ['request_id' => $requestId] + $body, timeout: self::PURCHASE_TIMEOUT)['data'];
    }

    /**
     * @param  array<string, scalar> $filters
     * @return \Generator<int, array<string, mixed>>
     */
    private function each(string $path, array $filters): \Generator
    {
        $page = 1;
        do {
            $answer = $this->call('GET', $path, ['page' => $page] + $filters);
            foreach ($answer['data'] as $row) {
                yield $row;
            }
        } while ($page++ < (int) ($answer['meta']['last_page'] ?? 1));
    }

    private function path(string $domain, string $action = ''): string
    {
        return '/domains/'.rawurlencode($domain).($action === '' ? '' : '/'.$action);
    }

    /**
     * Every call here may be sent again when no answer came: reads and settings by nature, purchases by their request id.
     *
     * @param  array<string, scalar>     $query
     * @param  array<string, mixed>|null $body
     * @return array{data: array<mixed>, meta?: array<string, int>}
     */
    private function call(string $method, string $path, array $query = [], ?array $body = null, int $timeout = 30): array
    {
        $url = self::BASE.$path.($query === [] ? '' : '?'.http_build_query($query));
        $headers = [
            'Authorization' => 'Bearer '.$this->key,
            'Accept' => 'application/json',
            'Accept-Language' => $this->language,
            'User-Agent' => 'ArabyHost-PHP/'.self::VERSION.' PHP/'.PHP_VERSION,
        ];
        $json = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $json = json_encode($body === [] ? new \stdClass : $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                [$status, $text] = ($this->http)($method, $url, $headers, $json, $timeout);
                break;
            } catch (NoAnswerException $e) {
                if ($attempt >= $this->retries) {
                    throw $e;
                }
            }
        }

        $answer = json_decode($text, true);
        if ($status >= 200 && $status < 300 && is_array($answer) && is_array($answer['data'] ?? null)) {
            return $answer;
        }
        $error = is_array($answer) && is_array($answer['error'] ?? null) ? $answer['error'] : [];

        throw new DomainResellerException(
            (string) ($error['code'] ?? 'http_'.$status),
            (string) ($error['message'] ?? 'The answer could not be read (HTTP '.$status.').'),
            $status,
            $error,
        );
    }
}
