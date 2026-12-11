<?php

namespace App\Services\A2ui\Agent;

use App\Models\User;

/**
 * One callback a rendered surface may invoke.
 *
 * A handler re-resolves its subject through organization-scoped models and
 * authorizes it itself: client-supplied ids never establish scope.
 */
interface Action
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{ok: bool, patch: array<string, mixed>, invalidated_queries: array<int, string>}
     */
    public function handle(array $arguments, User $user): array;
}
