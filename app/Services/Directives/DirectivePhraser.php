<?php

namespace App\Services\Directives;

use App\Models\AiUsageLog;
use App\Services\Ai\AiProviderResolver;
use Throwable;

/**
 * Lets the model rewrite a directive's words while the analyzer keeps its
 * numbers. Anything that fails the guard is dropped, so the worst outcome is
 * the template copy the rules already produced.
 */
final class DirectivePhraser
{
    public const SYSTEM_PROMPT = 'You rewrite business directives for an analytics dashboard. '
        .'Keep every number exactly as given — copy it from the evidence, never estimate, round or invent one. '
        .'Respond with ONLY a JSON object of the shape {"items": [{"key": string, "title": string, "summary": string}]}. '
        .'One item per directive key you were given. Titles are short actions; summaries are one sentence naming the segment and the numbers.';

    public function __construct(private readonly AiProviderResolver $resolver = new AiProviderResolver) {}

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<string, array{title: string, summary: string}>
     */
    public function phrase(int $organizationId, array $candidates): array
    {
        $candidates = array_slice($candidates, 0, max(1, (int) config('directives.ai.max_items', 5)));

        if ($candidates === []) {
            return [];
        }

        $service = $this->resolver->resolve($organizationId);

        if ($service === null) {
            return [];
        }

        $started = hrtime(true);

        try {
            $response = $service->runForJson([
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => (string) json_encode([
                    'directives' => array_map(fn (array $candidate): array => [
                        'key' => $candidate['key'],
                        'action' => $candidate['action'],
                        'segment' => $candidate['segment'],
                        'title' => $candidate['title'],
                        'summary' => $candidate['summary'],
                        'evidence' => $candidate['evidence'],
                    ], $candidates),
                    'limits' => [
                        'title_chars' => (int) config('directives.ai.title_chars', 90),
                        'summary_chars' => (int) config('directives.ai.summary_chars', 220),
                    ],
                ], JSON_THROW_ON_ERROR)],
            ]);
        } catch (Throwable $exception) {
            AiUsageLog::recordFor(
                $organizationId,
                'directives',
                'error',
                $this->elapsedMs($started),
                $exception->getMessage(),
                $service->model(),
                $service->source(),
            );

            return [];
        }

        AiUsageLog::recordFor(
            $organizationId,
            'directives',
            'ok',
            $this->elapsedMs($started),
            null,
            $service->model(),
            $service->source(),
        );

        return $this->accept($response, $candidates);
    }

    /**
     * The fingerprint of one directive's rule copy, so a regenerated row knows
     * whether the words it holds came from these rules.
     *
     * @param  array<string, mixed>  $candidate
     */
    public static function fingerprintFor(array $candidate): string
    {
        return sha1(implode('|', [(string) $candidate['key'], (string) $candidate['title'], (string) $candidate['summary']]));
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    public function fingerprint(array $candidates): string
    {
        $lines = array_map(
            fn (array $candidate): string => $candidate['key'].'|'.$candidate['title'].'|'.$candidate['summary'],
            $candidates,
        );
        sort($lines);

        return sha1(implode("\n", $lines));
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<string, array{title: string, summary: string}>
     */
    private function accept(string $response, array $candidates): array
    {
        $decoded = json_decode($response, true);
        $items = is_array($decoded) && is_array($decoded['items'] ?? null) ? $decoded['items'] : [];

        $byKey = [];

        foreach ($candidates as $candidate) {
            $byKey[(string) $candidate['key']] = $candidate;
        }

        $titleChars = (int) config('directives.ai.title_chars', 90);
        $summaryChars = (int) config('directives.ai.summary_chars', 220);
        $accepted = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $key = $item['key'] ?? null;
            $title = $item['title'] ?? null;
            $summary = $item['summary'] ?? null;

            if (! is_string($key) || ! is_string($title) || ! is_string($summary)) {
                continue;
            }

            $candidate = $byKey[$key] ?? null;

            if ($candidate === null) {
                continue;
            }

            if (mb_strlen($title) > $titleChars || mb_strlen($summary) > $summaryChars) {
                continue;
            }

            if (! DirectiveNumber::appearsIn($title.' '.$summary, (array) $candidate['evidence'])) {
                continue;
            }

            $accepted[$key] = ['title' => $title, 'summary' => $summary];
        }

        return $accepted;
    }

    private function elapsedMs(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
