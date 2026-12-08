<?php

namespace App\Services\A2ui\Agent;

use App\Services\A2ui\Agent\Actions\AcknowledgeAlert;
use App\Services\A2ui\Catalog;

/**
 * The allowlist that stands between a surface and the application.
 *
 * A function that is not declared in the catalog can never resolve to a
 * handler, so the allowlist is the catalog rather than a second list here.
 */
final class ActionRegistry
{
    /**
     * @var array<string, class-string<Action>>
     */
    private const ACTIONS = [
        'acknowledge_alert' => AcknowledgeAlert::class,
    ];

    public static function resolve(string $function): ?Action
    {
        if (! Catalog::hasFunction($function)) {
            return null;
        }

        $class = self::ACTIONS[$function] ?? null;

        return $class === null ? null : new $class;
    }
}
