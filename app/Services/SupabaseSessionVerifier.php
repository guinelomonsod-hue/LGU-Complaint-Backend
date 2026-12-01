<?php

namespace App\Services;

interface SupabaseSessionVerifier
{
    public function hasActiveSession(string $userId, string $sessionId): bool;
}
