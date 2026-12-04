<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every workspace needs an admin so billing is reachable. Workspaces
     * created before founder-promotion existed have none.
     */
    public function up(): void
    {
        $organizationIds = DB::table('organizations')->pluck('id');

        foreach ($organizationIds as $organizationId) {
            $hasAdmin = DB::table('users')
                ->where('organization_id', $organizationId)
                ->where('role', 'admin')
                ->exists();

            if ($hasAdmin) {
                continue;
            }

            $founder = DB::table('users')
                ->where('organization_id', $organizationId)
                ->orderBy('id')
                ->first();

            if ($founder === null) {
                continue;
            }

            DB::table('users')
                ->where('id', $founder->id)
                ->update(['role' => 'admin']);
        }
    }

    public function down(): void
    {
        // Promotion is not safely reversible: we cannot distinguish a
        // backfilled founder from one promoted deliberately.
    }
};
