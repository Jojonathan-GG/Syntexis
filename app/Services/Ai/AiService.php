<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AiService
{
    private ?AiSetting $settings;

    public function __construct(?AiSetting $settings = null)
    {
        $this->settings = $settings ?? AiSetting::current();
    }

    public function isConfigured(): bool
    {
        return $this->settings !== null
            && $this->settings->is_enabled
            && filled($this->settings->api_key)
            && filled($this->settings->base_url)
            && filled($this->settings->model);
    }

    public function endpoint(): string
    {
        return rtrim((string) $this->settings?->base_url, '/').'/chat/completions';
    }

    public function testConnection(): void
    {
        if (! $this->isConfigured()) {
            throw new AiException('AI is not configured yet. Add a provider, base URL, model and API key first.');
        }

        try {
            $response = Http::withToken((string) $this->settings->api_key)
                ->post($this->endpoint(), [
                    'model' => $this->settings->model,
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                    'max_tokens' => 1,
                ]);
        } catch (ConnectionException $exception) {
            throw new AiException('Could not reach the AI provider. Check the base URL and your network connection.', 0, $exception);
        }

        if ($response->failed()) {
            throw new AiException($this->providerMessage($response));
        }
    }

    private function providerMessage(Response $response): string
    {
        $message = $response->json('error.message');

        if (is_string($message) && $message !== '') {
            return $message;
        }

        return 'The AI provider rejected the request. Check the model, base URL and API key.';
    }
}
