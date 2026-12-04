<?php

namespace App\Rules;

use App\Http\Controllers\ConnectionUploadController;
use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WorkspaceOwnedPath implements ValidationRule
{
    /**
     * @param  string|null  $grandfathered  A value acceptable because it is unchanged.
     */
    public function __construct(private readonly ?string $grandfathered = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('That file does not belong to this workspace.');

            return;
        }

        if ($this->grandfathered !== null && $value === $this->grandfathered) {
            return;
        }

        $prefix = ConnectionUploadController::directoryFor(Organization::currentId()).'/';

        if (! str_starts_with($value, $prefix)) {
            $fail('That file does not belong to this workspace.');
        }
    }
}
