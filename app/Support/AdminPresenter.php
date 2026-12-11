<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;

class AdminPresenter
{
    /**
     * Props for the admin surface (page or settings tab).
     *
     * @return array<string, mixed>
     */
    public static function props(): array
    {
        return [
            'organization' => Organization::current(),
            'users' => User::where('organization_id', Organization::currentId())
                ->latest()
                ->get(['id', 'name', 'email', 'role', 'avatar_color', 'avatar_path', 'created_at']),
            'auditLogs' => AuditLog::with('user')->latest('created_at')->limit(30)->get(),
        ];
    }
}
