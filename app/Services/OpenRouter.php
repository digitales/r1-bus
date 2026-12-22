<?php

namespace App\Services;

use App\Exceptions\ExtractionFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Asks a model on OpenRouter for an answer in the shape of a JSON schema.
 */
final class OpenRouter
{
    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed> what the model sent, unchecked
     *
     * @throws ExtractionFailed
     */
    public function ask(string $instructions, string $message, string $name, array $schema): array
    {
        $key = config('services.openrouter.key');

        if (! $key) {
            throw new ExtractionFailed('OPENROUTER_API_KEY is not set.');
        }

        try {
            $response = Http::baseUrl(config('services.openrouter.base_url'))
                ->withToken($key)
                ->acceptJson()
                ->timeout(25)
                ->post('/chat/completions', [
                    'model' => config('services.openrouter.model'),
                    'max_tokens' => 4000,
                    'messages' => [
                        ['role' => 'system', 'content' => $instructions],
                        ['role' => 'user', 'content' => $message],
                    ],
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema],
                    ],
                    // Only providers that honour the schema and keep nothing afterwards.
                    'provider' => ['require_parameters' => true, 'zdr' => true, 'data_collection' => 'deny'],
                ]);
        } catch (ConnectionException) {
            throw new ExtractionFailed('Could not reach OpenRouter.');
        }

        if ($response->failed()) {
            $reason = $response->json('error.message');

            throw new ExtractionFailed("OpenRouter answered {$response->status()}".(is_string($reason) ? ': '.Str::limit($reason, 200) : '.'));
        }

        $content = $response->json('choices.0.message.content');
        $data = is_string($content) ? json_decode($content, true) : null;

        if ($response->json('choices.0.finish_reason') === 'length' || ! is_array($data)) {
            throw new ExtractionFailed('The model did not send back a complete answer.');
        }

        return $data;
    }
}
