<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSupabaseSessionVerifier implements SupabaseSessionVerifier
{
    public function hasActiveSession(string $userId, string $sessionId): bool
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Supabase session verification requires PostgreSQL.');
        }

        return $connection->table('auth.sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->where(function ($query) {
                $query->whereNull('not_after')
                    ->orWhere('not_after', '>', now());
            })
            ->exists();
    }
}
