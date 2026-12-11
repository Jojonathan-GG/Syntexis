<?php

namespace App\Http\Controllers;

use App\Http\Requests\AiChatRequest;
use App\Http\Requests\UpdateAiSettingsRequest;
use App\Models\AiChatMessage;
use App\Models\AiDigest;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProviderResolver;
use App\Services\Ai\AiService;
use App\Services\Ai\ResolvedAiProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiController extends Controller
{
    public function index(): Response
    {
        $digest = AiDigest::current();
        $resolver = new AiProviderResolver;
        $organizationId = (int) auth()->user()->organization_id;
        $available = $resolver->managedAvailable() && ! $resolver->managedDisabled($organizationId);
        $resolved = $resolver->resolveWithReason($organizationId);

        $chatMessages = auth()->id() !== null
            ? AiChatMessage::historyFor($organizationId, (int) auth()->id())
                ->map(fn (AiChatMessage $message): array => [
                    'role' => $message->role,
                    'content' => $message->content,
                ])->all()
            : [];

        return Inertia::render('Ai/Index', [
            'configured' => $resolved->service !== null,
            'chat_messages' => $chatMessages,
            'managed' => [
                'available' => $available,
                'disabled' => $resolver->managedDisabled($organizationId),
                'remaining_today' => $available ? $resolver->remainingToday($organizationId) : 0,
                'cap' => max(0, (int) config('ai.managed.daily_request_cap', 25)),
            ],
            'digest' => $digest === null ? null : [
                'summary' => $digest->summary,
                'generated_at' => $digest->generated_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(UpdateAiSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (blank($validated['api_key'] ?? null)) {
            unset($validated['api_key']);
        }

        $settings = AiSetting::current() ?? new AiSetting([
            'organization_id' => Organization::currentId(),
        ]);

        $settings->fill($validated)->save();

        $this->audit($request, 'ai.settings.updated', 'AI settings updated');

        return back()->with('success', 'AI settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $resolved = $this->resolved();
        $service = $resolved->service;
        $started = hrtime(true);

        if ($service === null) {
            return back()->with('error', self::reasonMessage($resolved->reason));
        }

        try {
            $service->testConnection();
        } catch (AiException $exception) {
            $this->logUsage('test', 'error', $started, $exception->getMessage(), $service);
            $this->audit($request, 'ai.connection.failed', 'AI provider connection failed');

            return back()->with('error', $exception->getMessage());
        }

        $this->logUsage('test', 'ok', $started, null, $service);
        $this->audit($request, 'ai.connection.tested', 'AI provider connection verified');

        return back()->with('success', 'AI provider connected successfully.');
    }

    public function chat(AiChatRequest $request): StreamedResponse|JsonResponse
    {
        $this->ensureWithinRateLimit();

        $resolved = $this->resolved();

        if ($resolved->service === null) {
            return response()->json(['message' => self::reasonMessage($resolved->reason)], $resolved->reason === 'cap_reached' ? 429 : 422);
        }

        $service = $resolved->service;
        $organizationId = (int) auth()->user()->organization_id;
        $userId = auth()->id();

        $messages = [
            ['role' => 'system', 'content' => AiService::SYSTEM_PROMPT],
            ...$request->validated('messages'),
        ];
        $started = hrtime(true);

        return response()->stream(function () use ($service, $messages, $started, $organizationId, $userId): void {
            try {
                $answer = $service->run($messages, true, function (string $delta): void {
                    // SSE framing must not depend on the host OS (PHP_EOL is CRLF on Windows).
                    echo "event: token\n";
                    echo 'data: '.json_encode(['delta' => $delta])."\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                }, function (array $surface): void {
                    echo "event: surface\n";
                    echo 'data: '.json_encode(['surface' => $surface])."\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                });

                if ($answer === '') {
                    $this->logUsage('chat', 'error', $started, 'empty provider response', $service);

                    echo "event: error\n";
                    echo 'data: '.json_encode(['message' => 'The AI provider returned an empty response. Check the model name and try again.'])."\n\n";

                    return;
                }

                if ($organizationId !== null && $userId !== null) {
                    $lastUserMessage = null;

                    foreach (array_reverse($messages) as $message) {
                        if (is_array($message) && ($message['role'] ?? null) === 'user') {
                            $lastUserMessage = (string) ($message['content'] ?? '');

                            break;
                        }
                    }

                    if ($lastUserMessage !== null) {
                        AiChatMessage::create([
                            'organization_id' => $organizationId,
                            'user_id' => $userId,
                            'role' => 'user',
                            'content' => $lastUserMessage,
                        ]);
                    }

                    AiChatMessage::create([
                        'organization_id' => $organizationId,
                        'user_id' => $userId,
                        'role' => 'assistant',
                        'content' => $answer,
                    ]);

                    AiChatMessage::pruneFor($organizationId, (int) $userId);
                }

                $this->logUsage('chat', 'ok', $started, null, $service);

                echo "event: done\n";
                echo "data: {}\n\n";
            } catch (AiException $exception) {
                $this->logUsage('chat', 'error', $started, $exception->getMessage(), $service);

                echo "event: error\n";
                echo 'data: '.json_encode(['message' => $exception->getMessage()])."\n\n";
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function clearChat(): RedirectResponse
    {
        $organizationId = (int) auth()->user()->organization_id;
        $userId = auth()->id();

        if ($userId !== null) {
            AiChatMessage::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('user_id', $userId)
                ->delete();
        }

        return back();
    }

    public function analyze(Request $request): JsonResponse
    {
        $this->ensureWithinRateLimit();

        $resolved = $this->resolved();

        if ($resolved->service === null) {
            return response()->json(['error' => self::reasonMessage($resolved->reason)], $resolved->reason === 'cap_reached' ? 429 : 422);
        }

        $service = $resolved->service;
        $started = hrtime(true);

        try {
            $result = $service->analyze();
        } catch (AiException $exception) {
            $this->logUsage('analyze', 'error', $started, $exception->getMessage(), $service);

            return response()->json(['error' => $exception->getMessage()], 422);
        }

        $this->logUsage('analyze', 'ok', $started, null, $service);

        return response()->json($result);
    }

    public function usage(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $logs = AiUsageLog::query();
        $total = (clone $logs)->count();
        $errors = (clone $logs)->where('status', 'error')->count();

        return response()->json([
            'requests' => $total,
            'errors' => $errors,
            'success_rate' => $total === 0 ? null : (int) round((($total - $errors) / $total) * 100),
            'last_request_at' => (clone $logs)->latest('created_at')->value('created_at'),
            'by_source' => [
                'managed' => (clone $logs)->where('source', 'managed')->count(),
                'byok' => (clone $logs)->where('source', 'byok')->count(),
            ],
        ]);
    }

    public function digest(Request $request): JsonResponse
    {
        $digest = AiDigest::current();

        return response()->json([
            'summary' => $digest?->summary,
            'generated_at' => $digest?->generated_at?->toIso8601String(),
        ]);
    }

    private function logUsage(string $kind, string $status, int $started, ?string $error, AiService $service): void
    {
        AiUsageLog::record(
            $kind,
            $status,
            (int) round((hrtime(true) - $started) / 1_000_000),
            $error,
            $service->model(),
            $service->source(),
        );
    }

    private function resolved(): ResolvedAiProvider
    {
        return (new AiProviderResolver)->resolveWithReason();
    }

    /**
     * User-facing message for each non-resolved reason.
     */
    private static function reasonMessage(?string $reason): string
    {
        return (new ResolvedAiProvider(null, $reason))->message();
    }

    private function ensureWithinRateLimit(): void
    {
        $key = 'ai:'.(Organization::currentId() ?? auth()->id() ?? 'guest');
        $max = max(1, (int) config('ai.rate_limit_per_minute', 20));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            abort(429, 'Too many AI requests. Please wait a minute and try again.');
        }

        RateLimiter::hit($key, 60);
    }

    private function audit(Request $request, string $action, string $description): void
    {
        AuditLog::create([
            'organization_id' => Organization::currentId(),
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
