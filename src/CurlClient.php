<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller;

/** The default HTTP client. Any callable with the same arguments and answer can take its place. */
final class CurlClient
{
    /**
     * @param  array<string, string> $headers
     * @return array{int, string} the HTTP status and the body
     *
     * @throws NoAnswerException
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => array_map(static fn (string $name, string $value): string => $name.': '.$value, array_keys($headers), $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $text = curl_exec($curl);
        if ($text === false) {
            throw new NoAnswerException('No answer from the ArabyHost domain API: '.curl_error($curl));
        }

        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) $text];
    }
}
