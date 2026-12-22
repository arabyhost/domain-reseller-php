<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller\Tests;

use ArabyHost\DomainReseller\DomainReseller;
use ArabyHost\DomainReseller\DomainResellerException;
use ArabyHost\DomainReseller\NoAnswerException;
use PHPUnit\Framework\TestCase;

final class DomainResellerTest extends TestCase
{
    private const CONTACT = [
        'name' => 'Omar Said', 'email' => 'omar@example.org', 'phone_cc' => '+20', 'phone' => '1001234567',
        'address' => '12 Tahrir St', 'city' => 'Cairo', 'zip' => '11511', 'country' => 'EG',
    ];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: int}> */
    private array $sent = [];

    /** @param array{int, string}|\Throwable ...$answers */
    private function api(array|\Throwable ...$answers): DomainReseller
    {
        return new DomainReseller('ahdp_test', http: function (string $method, string $url, array $headers, ?string $body, int $timeout) use (&$answers): array {
            $this->sent[] = compact('method', 'url', 'headers', 'body', 'timeout');
            $answer = array_shift($answers) ?? self::fail('One call too many: '.$method.' '.$url);
            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer;
        });
    }

    /** @return array{int, string} */
    private static function ok(array $data, int $status = 200, array $more = []): array
    {
        return [$status, json_encode(['data' => $data] + $more, JSON_THROW_ON_ERROR)];
    }

    /** @return array{int, string} */
    private static function error(int $status, string $code, array $more = []): array
    {
        return [$status, json_encode(['error' => ['code' => $code, 'message' => 'Told in words.'] + $more], JSON_THROW_ON_ERROR)];
    }

    public function test_a_name_is_checked_with_the_key_in_the_header_only(): void
    {
        $row = $this->api(self::ok([['domain' => 'example.com', 'available' => true]]))->check('example.com');

        self::assertTrue($row['available']);
        self::assertSame('POST', $this->sent[0]['method']);
        self::assertSame('https://panel.arabyhost.com/api/partner/v1/domains/check', $this->sent[0]['url']);
        self::assertSame('{"domains":["example.com"]}', $this->sent[0]['body']);
        self::assertSame('Bearer ahdp_test', $this->sent[0]['headers']['Authorization']);
        self::assertSame('en', $this->sent[0]['headers']['Accept-Language']);
    }

    public function test_a_purchase_carries_its_request_id_and_waits_for_the_registry(): void
    {
        $placed = $this->api(self::ok(['order' => ['id' => 381, 'status' => 'done']], 201))
            ->register('example.com', self::CONTACT, 'invoice-10452', ['years' => 2, 'nameservers' => ['ns1.example.net', 'ns2.example.net']]);

        self::assertSame(381, $placed['order']['id']);
        self::assertSame(90, $this->sent[0]['timeout']);
        $body = json_decode((string) $this->sent[0]['body'], true);
        self::assertSame('invoice-10452', $body['request_id']);
        self::assertSame(2, $body['years']);
        self::assertSame(self::CONTACT, $body['contact']);
    }

    public function test_a_purchase_without_an_answer_is_sent_again_with_the_same_id(): void
    {
        $this->api(new NoAnswerException('timed out'), self::ok(['order' => ['id' => 1]]))->renew('example.com', 'invoice-1');

        self::assertCount(2, $this->sent);
        self::assertSame($this->sent[0]['body'], $this->sent[1]['body']);
        self::assertStringEndsWith('/domains/example.com/renew', $this->sent[1]['url']);
    }

    public function test_it_gives_up_after_the_retries(): void
    {
        $gone = new NoAnswerException('timed out');
        try {
            $this->api($gone, $gone, $gone)->account();
            self::fail('No exception.');
        } catch (DomainResellerException $e) {
            self::assertSame('no_answer', $e->reason);
        }
        self::assertCount(3, $this->sent);
    }

    public function test_a_purchase_needs_a_request_id(): void
    {
        $api = $this->api();
        $this->expectException(\InvalidArgumentException::class);
        $api->renew('example.com', ' ');
    }

    public function test_an_error_keeps_its_code_and_details_and_is_not_sent_again(): void
    {
        try {
            $this->api(self::error(402, 'insufficient_balance', ['price' => '13.37', 'balance' => '4.10']))
                ->transfer('example.com', 'secret-code', self::CONTACT, 'invoice-2');
            self::fail('No exception.');
        } catch (DomainResellerException $e) {
            self::assertSame('insufficient_balance', $e->reason);
            self::assertSame(402, $e->status);
            self::assertSame('4.10', $e->details['balance']);
            self::assertStringNotContainsString('secret-code', $e->getMessage());
        }
        self::assertCount(1, $this->sent);
    }

    public function test_an_answer_that_is_not_json_is_an_error(): void
    {
        $this->expectException(DomainResellerException::class);
        $this->expectExceptionMessage('HTTP 502');
        $this->api([502, '<html>Bad gateway</html>'])->account();
    }

    public function test_every_page_of_names_is_read(): void
    {
        $api = $this->api(
            self::ok([['domain' => 'a.com'], ['domain' => 'b.com']], more: ['meta' => ['page' => 1, 'last_page' => 2]]),
            self::ok([['domain' => 'c.com']], more: ['meta' => ['page' => 2, 'last_page' => 2]]),
        );

        self::assertSame(['a.com', 'b.com', 'c.com'], array_column(iterator_to_array($api->eachDomain(['status' => 'active']), false), 'domain'));
        self::assertStringEndsWith('/domains?page=2&status=active&per_page=100', $this->sent[1]['url']);
    }

    public function test_dns_records_and_an_empty_list_go_out_as_written(): void
    {
        $api = $this->api(self::ok(['records' => []]), self::ok(['records' => []]), self::ok(['locked' => true]));
        $api->setDns('example.com', [['type' => 'A', 'host' => '@', 'value' => '203.0.113.7']]);
        $api->setDns('example.com', []);
        $api->lock('example.com');

        self::assertSame('{"records":[{"type":"A","host":"@","value":"203.0.113.7"}],"forward":null}', $this->sent[0]['body']);
        self::assertSame('{"records":[],"forward":null}', $this->sent[1]['body']);
        self::assertSame('{}', $this->sent[2]['body']);
    }

    public function test_a_key_of_another_kind_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new DomainReseller('ah_other');
    }
}
