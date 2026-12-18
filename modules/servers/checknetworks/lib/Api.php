<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use CheckNetworks\CheckNetworks;
use CheckNetworksWhmcs\Vendor\GuzzleHttp\Exception\RequestException;
use CheckNetworksWhmcs\Vendor\GuzzleHttp\RequestOptions;
use CheckNetworksWhmcs\Vendor\Psr\Http\Message\ResponseInterface;
/**
 * The Check Networks API as the module calls it: JSON in, JSON out, through
 * the PHP client's own HTTP stack, which signs in, keeps the token fresh,
 * keys every write and waits out Retry-After. The module holds no HTTP code
 * of its own beyond turning a path and a body into that call.
 *
 * Every path the module calls is a literal here or in a product class, so
 * tests/SpecPathsTest.php can check each one against the published spec.
 */
class Api
{
    /** @var list<array{method: string, path: string, body: mixed, key: ?string}> */
    public array $sent = [];
    public function __construct(private readonly CheckNetworks $client, private readonly bool $remember = \false)
    {
    }
    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, ['query' => array_filter($query, fn($v) => $v !== null && $v !== '')]);
    }
    /**
     * @param  array<string, mixed>  $body
     * @param  string|null  $idempotencyKey  a key made from the WHMCS service, so a retry never orders twice
     * @return array<string, mixed>
     */
    public function post(string $path, array $body = [], ?string $idempotencyKey = null): array
    {
        return $this->send('POST', $path, ['json' => (object) $body], $idempotencyKey);
    }
    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function patch(string $path, array $body, ?string $idempotencyKey = null): array
    {
        return $this->send('PATCH', $path, ['json' => (object) $body], $idempotencyKey);
    }
    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function delete(string $path, array $query = [], ?string $idempotencyKey = null): array
    {
        return $this->send('DELETE', $path, ['query' => array_filter($query, fn($v) => $v !== null && $v !== '')], $idempotencyKey);
    }
    /** The scopes the key was granted, for Test Connection. */
    public function grantedScopes(): array
    {
        return $this->client->tokens()->scopes();
    }
    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $options, ?string $idempotencyKey = null): array
    {
        if ($this->remember) {
            $this->sent[] = ['method' => $method, 'path' => $path, 'body' => $options['json'] ?? $options['query'] ?? null, 'key' => $idempotencyKey];
        }
        $options[RequestOptions::HTTP_ERRORS] = \false;
        $options[RequestOptions::HEADERS] = ['Accept' => 'application/json'];
        if ($idempotencyKey !== null) {
            // Kept across the client's own retries: its middleware adds one
            // only to a write that carries none.
            $options[RequestOptions::HEADERS]['Idempotency-Key'] = substr($idempotencyKey, 0, 255);
        }
        try {
            $response = $this->client->http()->request($method, rtrim($this->client->config()->getHost(), '/') . '/' . ltrim($path, '/'), $options);
        } catch (RequestException $e) {
            $response = $e->getResponse();
            if ($response === null) {
                throw new \WHMCS\Module\Server\Checknetworks\ApiError(0, 'unreachable', 'Could not reach the Check Networks API: ' . $e->getMessage());
            }
        }
        return $this->decode($response);
    }
    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $body = $raw === '' ? [] : json_decode($raw, \true);
        if (!is_array($body)) {
            $body = $raw === '' ? [] : ['detail' => substr($raw, 0, 300)];
        }
        if ($status >= 400) {
            throw \WHMCS\Module\Server\Checknetworks\ApiError::fromResponse($status, $body);
        }
        return $body;
    }
}
