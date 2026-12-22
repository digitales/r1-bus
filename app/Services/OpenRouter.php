<?php

namespace App\Services;

use App\Exceptions\ExtractionFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
                ->timeout(45)
                ->post('/chat/completions', [
                    'model' => config('services.openrouter.model'),
                    // Newer models think before they answer, and that counts towards the limit.
                    'max_tokens' => 16000,
                    'reasoning' => ['effort' => 'low'],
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
        $data = is_string($content) ? $this->decode($content) : null;
        $finish = $response->json('choices.0.finish_reason');

        if ($finish === 'length' || $data === null) {
            // Never the answer itself: it can quote a school email.
            Log::warning('OpenRouter sent an unusable answer.', [
                'finish_reason' => $finish,
                'provider' => $response->json('provider'),
                'model' => $response->json('model'),
                'usage' => $response->json('usage'),
                'characters' => is_string($content) ? strlen($content) : null,
            ]);

            throw new ExtractionFailed(match (true) {
                $finish === 'length' => 'The model ran out of room before it finished its answer. Try again.',
                $content === null || $content === '' => 'The model sent back an empty answer. Try again.',
                default => 'The model did not answer in the format asked for. Try again.',
            });
        }

        return $data;
    }

    /**
     * Some providers do not enforce the schema, and wrap the JSON in a code
     * block or a sentence.
     */
    private function decode(string $content): ?array
    {
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        $data = $start === false || $end === false ? null : json_decode(substr($content, $start, $end - $start + 1), true);

        return is_array($data) ? $data : null;
    }
}
