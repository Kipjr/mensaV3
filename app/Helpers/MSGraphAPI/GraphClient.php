<?php

namespace App\Helpers\MSGraphAPI;

use GuzzleHttp\Client as HttpClient;
use InvalidArgumentException;
use RuntimeException;

class GraphClient
{
    private HttpClient $http;

    public function __construct(private readonly string $accessToken)
    {
        if ($this->accessToken === '') {
            throw new InvalidArgumentException('A Microsoft Graph access token is required.');
        }

        $this->http = new HttpClient([
            'base_uri' => 'https://graph.microsoft.com/v1.0/',
            'connect_timeout' => 5,
            'timeout' => 20,
            'http_errors' => true,
        ]);
    }

    public function get(string $path, array $query = [], array $headers = []): array
    {
        $options = [
            'headers' => array_merge([
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->accessToken,
            ], $headers),
        ];

        if ($query !== []) {
            $options['query'] = $query;
        }

        // A leading slash makes Guzzle discard the /v1.0/ base path.
        // Keep absolute @odata.nextLink URLs unchanged.
        if (!preg_match('#^https?://#i', $path)) {
            $path = ltrim($path, '/');
        }

        $response = $this->http->get($path, $options);

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($body)) {
            throw new RuntimeException('Microsoft Graph returned an invalid response.');
        }

        return $body;
    }

    public function getCollection(
        string $path,
        array $query = [],
        array $headers = [],
        bool $allPages = true
    ): array {
        $items = [];
        $response = $this->get($path, $query, $headers);
        $pageCount = 0;

        do {
            foreach (($response['value'] ?? []) as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }

            $nextLink = $allPages ? ($response['@odata.nextLink'] ?? null) : null;

            if (!$nextLink) {
                break;
            }

            if (++$pageCount > 1000) {
                throw new RuntimeException('Microsoft Graph pagination exceeded the safety limit.');
            }

            $response = $this->get($nextLink, [], $headers);
        } while (true);

        return $items;
    }
}
