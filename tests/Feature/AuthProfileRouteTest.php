<?php

namespace Tests\Feature;

use App\Models\Profile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthProfileRouteTest extends TestCase
{
    private const USER_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.supabase.url' => 'https://example.supabase.co',
            'services.supabase.publishable_key' => 'test-publishable-key',
        ]);

        Schema::dropIfExists('profiles');
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('full_name');
            $table->string('email');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function authenticateAsExpectedUser(): void
    {
        Http::fake([
            'https://example.supabase.co/auth/v1/user' => Http::response([
                'id' => self::USER_ID,
                'email' => 'citizen@example.com',
            ], 200),
        ]);

        $this->withToken($this->syntheticSupabaseToken(self::USER_ID, ['password']));
    }

    public function test_authenticated_user_receives_the_attached_profile(): void
    {
        $profile = [
            'id' => self::USER_ID,
            'full_name' => 'Test citizen',
            'email' => 'citizen@example.com',
            'role' => 'citizen',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('profiles')->insert($profile);
        $expectedProfile = Profile::findOrFail(self::USER_ID)->toArray();

        $profileSelects = 0;
        DB::listen(function ($query) use (&$profileSelects): void {
            if (
                str_starts_with(strtolower(ltrim($query->sql)), 'select')
                && str_contains(strtolower($query->sql), 'profiles')
            ) {
                $profileSelects++;
            }
        });

        $this->authenticateAsExpectedUser();

        $response = $this->getJson('/api/auth/profile')
            ->assertOk()
            ->assertExactJson([
                'message' => 'Profile Retrieved Successfully',
                'profile' => $expectedProfile,
            ]);

        $this->assertSame(self::USER_ID, $response->json('profile.id'));
        $this->assertSame(1, $profileSelects);
    }

    public function test_authenticated_user_without_a_profile_receives_the_existing_not_found_response(): void
    {
        $this->authenticateAsExpectedUser();

        $this->getJson('/api/auth/profile')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'User Profile Not Found',
            ]);
    }
}
