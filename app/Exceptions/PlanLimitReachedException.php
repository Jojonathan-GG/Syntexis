<?php

namespace App\Exceptions;

use RuntimeException;

class PlanLimitReachedException extends RuntimeException
{
    public static function forResource(string $resource, string $plan, int $limit): self
    {
        $label = str_replace('_', ' ', $resource);

        return new self(
            "Your {$plan} plan allows {$limit} {$label}. Upgrade to add more."
        );
    }
}
