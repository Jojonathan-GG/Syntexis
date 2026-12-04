<?php

namespace Tests\Support;

use Stripe\HttpClient\ClientInterface;

/**
 * Minimal Stripe HTTP client that serves canned responses, so billing tests
 * never touch the network. Register with ApiRequestor::setHttpClient().
 */
class FakeStripeHttpClient implements ClientInterface
{
    /** @var array<string, array{0: string, 1: int, 2: array<string, string>}> */
    private array $responses = [];

    public function expect(string $pathFragment, array $body, int $status = 200): self
    {
        $this->responses[$pathFragment] = [
            json_encode($body, JSON_THROW_ON_ERROR),
            $status,
            [],
        ];

        return $this;
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        foreach ($this->responses as $fragment => [$body, $status, $responseHeaders]) {
            if (str_contains($absUrl, $fragment)) {
                return [$body, $status, $responseHeaders];
            }
        }

        return [json_encode(['error' => ['message' => "Unexpected Stripe call to {$absUrl}"]], JSON_THROW_ON_ERROR), 404, []];
    }
}
