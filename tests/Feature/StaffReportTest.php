<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Services\SupabaseStorageService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class StaffReportTest extends TestCase
{
    private string $staffId = '33333333-3333-4333-8333-333333333333';

    private string $citizenId = '11111111-1111-4111-8111-111111111111';

    private string $categoryOne = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private string $categoryTwo = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private string $adminId = '44444444-4444-4444-8444-444444444444';

    private string $departmentHeadId = '55555555-5555-4555-8555-555555555555';

    private string $personnelId = '66666666-6666-4666-8666-666666666666';

    private string $barangayHeadId = '77777777-7777-4777-8777-777777777777';

    private string $otherStaffId = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-13 12:00:00');

        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('full_name');
            $table->string('email');
            $table->string('role');
            $table->uuid('barangay_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('complaint_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('citizen_id');
            $table->uuid('category_id');
            $table->uuid('barangay_id');
            $table->string('title');
            $table->text('description');
            $table->boolean('is_anonymous')->default(false);
            $table->string('priority')->default('medium');
            $table->string('status')->default('submitted');
            $table->string('resolution_level')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('complaint_resolutions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('complaint_id');
            $table->uuid('submitted_by');
            $table->text('resolution_description');
            $table->string('review_status')->default('pending_review');
            $table->uuid('reviewed_by')->nullable();
            $table->text('review_comment')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_number', 20)->nullable()->unique();
            $table->uuid('generated_by');
            $table->date('date_from');
            $table->date('date_to');
            $table->text('file_path')->nullable();
            $table->timestamps();
        });

        Schema::create('report_summaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id');
            $table->string('summary_type', 20);
            $table->string('label', 150);
            $table->uuid('category_id')->nullable();
            $table->unsignedInteger('total')->nullable();
            $table->unsignedInteger('received')->nullable();
            $table->unsignedInteger('resolved')->nullable();
            $table->date('month')->nullable();
            $table->timestamps();
        });

        Profile::create([
            'id' => $this->staffId,
            'full_name' => 'Test LGU Staff',
            'email' => 'staff@example.com',
            'role' => 'LGU-Staff',
            'is_active' => true,
        ]);

        Profile::create([
            'id' => $this->citizenId,
            'full_name' => 'Test Citizen',
            'email' => 'citizen@example.com',
            'role' => 'citizen',
            'is_active' => true,
        ]);

        foreach ([
            [$this->adminId, 'System Administrator'],
            [$this->departmentHeadId, 'Department_Head'],
            [$this->personnelId, 'Department_Personnel'],
            [$this->barangayHeadId, 'Barangay_Head'],
            [$this->otherStaffId, 'LGU-Staff'],
        ] as [$id, $role]) {
            Profile::create([
                'id' => $id,
                'full_name' => $role,
                'email' => "{$id}@example.com",
                'role' => $role,
                'department_id' => in_array($role, ['Department_Head', 'Department_Personnel'], true)
                    ? 'dddddddd-dddd-4ddd-8ddd-dddddddddddd'
                    : null,
                'barangay_id' => $role === 'Barangay_Head'
                    ? 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee'
                    : null,
                'is_active' => true,
            ]);
        }

        DB::table('complaint_categories')->insert([
            [
                'id' => $this->categoryOne,
                'name' => 'Infrastructure',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->categoryTwo,
                'name' => 'Health',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function authenticateAs(string $id, string $email): void
    {
        Http::fake([
            '*' => Http::response([
                'id' => $id,
                'email' => $email,
                'app_metadata' => ['bantayserbisyo_password_setup_completed' => true],
            ], 200),
        ]);
    }

    private function createComplaint(
        string $id,
        string $categoryId,
        string $status,
        ?string $createdAt,
        bool $anonymous = false
    ): void {
        DB::table('complaints')->insert([
            'id' => $id,
            'citizen_id' => $this->citizenId,
            'category_id' => $categoryId,
            'barangay_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'title' => 'Test Complaint',
            'description' => 'Test complaint description',
            'is_anonymous' => $anonymous,
            'priority' => 'medium',
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function createReport(string $generatedBy, string $filePath = 'reports/R000001/report.pdf'): int
    {
        return (int) DB::table('reports')->insertGetId([
            'report_number' => 'R000001',
            'generated_by' => $generatedBy,
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
            'file_path' => $filePath,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_staff_report_requires_authentication(): void
    {
        $response = $this->getJson('/api/staff/reports/summary');

        $response->assertUnauthorized();
    }

    public function test_citizen_cannot_access_staff_reports(): void
    {
        $this->authenticateAs($this->citizenId, 'citizen@example.com');

        $response = $this->withToken($this->syntheticSupabaseToken($this->citizenId, ['password']))
            ->getJson('/api/staff/reports/summary');

        $response->assertForbidden();
    }

    public function test_non_staff_roles_cannot_access_system_wide_report_pdfs_or_change_scope_with_ids_or_filters(): void
    {
        $reportId = $this->createReport($this->staffId);

        $roles = [
            [$this->adminId, 'System Administrator'],
            [$this->departmentHeadId, 'Department_Head'],
            [$this->personnelId, 'Department_Personnel'],
            [$this->barangayHeadId, 'Barangay_Head'],
            [$this->citizenId, 'citizen'],
        ];

        foreach ($roles as [$userId, $role]) {
            $email = $role === 'citizen' ? 'citizen@example.com' : "{$userId}@example.com";
            $this->authenticateAs($userId, $email);
            $token = $this->syntheticSupabaseToken($userId, ['password']);

            $this->withToken($token)
                ->getJson("/api/staff/reports/{$reportId}/pdf/signed-url?department_id=dddddddd-dddd-4ddd-8ddd-dddddddddddd&barangay_id=eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee")
                ->assertForbidden();

            $this->withToken($token)
                ->postJson("/api/staff/reports/{$reportId}/pdf", [
                    'file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
                ])
                ->assertForbidden();
        }
    }

    public function test_lgu_staff_can_read_system_wide_report_but_cannot_replace_another_staff_members_pdf(): void
    {
        $reportId = $this->createReport($this->staffId);
        $storage = Mockery::mock(SupabaseStorageService::class);
        $storage->shouldNotReceive('upload');
        $storage->shouldReceive('createSignedUrl')
            ->once()
            ->with('reports/R000001/report.pdf', 300, 'reports')
            ->andReturn('https://storage.example/signed-report');
        $this->app->instance(SupabaseStorageService::class, $storage);

        $this->authenticateAs($this->otherStaffId, "{$this->otherStaffId}@example.com");
        $token = $this->syntheticSupabaseToken($this->otherStaffId, ['password']);

        $this->withToken($token)
            ->getJson("/api/staff/reports/{$reportId}/pdf/signed-url")
            ->assertOk()
            ->assertJsonPath('signed_url', 'https://storage.example/signed-report');

        $this->withToken($token)
            ->postJson("/api/staff/reports/{$reportId}/pdf", [
                'file' => UploadedFile::fake()->create('replacement.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();
    }

    public function test_report_generator_can_upload_pdf_without_receiving_internal_storage_path(): void
    {
        $reportId = $this->createReport($this->staffId, '');
        $storage = Mockery::mock(SupabaseStorageService::class);
        $storage->shouldReceive('upload')->once();
        $this->app->instance(SupabaseStorageService::class, $storage);
        $this->authenticateAs($this->staffId, 'staff@example.com');

        $this->withToken($this->syntheticSupabaseToken($this->staffId, ['password']))
            ->postJson("/api/staff/reports/{$reportId}/pdf", [
                'file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('report.id', $reportId)
            ->assertJsonMissingPath('report.file_path');
    }

    public function test_lgu_staff_can_view_complaint_reports(): void
    {
        $this->authenticateAs($this->staffId, 'staff@example.com');

        $this->createComplaint(
            '10000000-0000-4000-8000-000000000001',
            $this->categoryOne,
            'submitted',
            '2026-07-10 10:00:00',
            true
        );

        $this->createComplaint(
            '10000000-0000-4000-8000-000000000002',
            $this->categoryOne,
            'assigned',
            '2026-08-10 10:00:00'
        );

        $this->createComplaint(
            '10000000-0000-4000-8000-000000000003',
            $this->categoryTwo,
            'resolved',
            '2026-09-10 10:00:00'
        );

        $this->createComplaint(
            '10000000-0000-4000-8000-000000000004',
            $this->categoryTwo,
            'under_review',
            '2026-10-10 10:00:00'
        );

        // One approved resolution in October.
        DB::table('complaint_resolutions')->insert([
            'id' => '20000000-0000-4000-8000-000000000001',
            'complaint_id' => '10000000-0000-4000-8000-000000000003',
            'submitted_by' => $this->citizenId,
            'resolution_description' => 'Issue resolved.',
            'review_status' => 'approved',
            'reviewed_by' => $this->staffId,
            'submitted_at' => '2026-10-10 10:00:00',
            'reviewed_at' => '2026-10-15 10:00:00',
            'created_at' => '2026-10-10 10:00:00',
            'updated_at' => '2026-10-15 10:00:00',
        ]);

        // A returned resolution must not count as resolved.
        DB::table('complaint_resolutions')->insert([
            'id' => '20000000-0000-4000-8000-000000000002',
            'complaint_id' => '10000000-0000-4000-8000-000000000004',
            'submitted_by' => $this->citizenId,
            'resolution_description' => 'Needs further work.',
            'review_status' => 'returned',
            'reviewed_by' => $this->staffId,
            'submitted_at' => '2026-10-20 10:00:00',
            'reviewed_at' => '2026-10-21 10:00:00',
            'created_at' => '2026-10-20 10:00:00',
            'updated_at' => '2026-10-21 10:00:00',
        ]);

        $response = $this->withToken($this->syntheticSupabaseToken($this->staffId, ['password']))
            ->getJson('/api/staff/reports/summary');

        $response->assertOk()
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.pending', 2)
            ->assertJsonPath('summary.in_progress', 1)
            ->assertJsonPath('summary.resolved', 1)
            ->assertJsonCount(4, 'by_status')
            ->assertJsonCount(2, 'by_category')
            ->assertJsonCount(6, 'monthly');

        $response->assertJsonFragment([
            'category' => 'Infrastructure',
            'total' => 2,
        ]);

        $response->assertJsonFragment([
            'category' => 'Health',
            'total' => 2,
        ]);

        $response->assertJsonFragment([
            'month' => '2026-10',
            'received' => 1,
            'resolved' => 1,
        ]);

        $response->assertJsonFragment([
            'month' => '2026-07',
            'received' => 1,
            'resolved' => 0,
        ]);
    }

    public function test_monthly_summary_aggregates_window_boundaries_and_qualifying_resolutions_once_per_complaint(): void
    {
        $this->authenticateAs($this->staffId, 'staff@example.com');

        $complaints = [
            '10000000-0000-4000-8000-000000000011' => '2026-06-01 00:00:00',
            '10000000-0000-4000-8000-000000000012' => '2026-06-15 10:00:00',
            '10000000-0000-4000-8000-000000000013' => '2026-07-10 10:00:00',
            '10000000-0000-4000-8000-000000000014' => '2026-09-30 23:59:59',
            '10000000-0000-4000-8000-000000000015' => '2026-11-13 12:00:00',
            '10000000-0000-4000-8000-000000000016' => '2026-05-31 23:59:59',
            '10000000-0000-4000-8000-000000000017' => '2026-11-13 12:00:01',
            '10000000-0000-4000-8000-000000000018' => null,
            '10000000-0000-4000-8000-000000000019' => null,
            '10000000-0000-4000-8000-000000000020' => null,
            '10000000-0000-4000-8000-000000000021' => null,
            '10000000-0000-4000-8000-000000000022' => null,
            '10000000-0000-4000-8000-000000000023' => null,
        ];

        foreach ($complaints as $id => $createdAt) {
            $this->createComplaint($id, $this->categoryOne, 'resolved', $createdAt);
        }

        $addApprovedResolution = function (string $resolutionId, string $complaintId, ?string $reviewedAt): void {
            DB::table('complaint_resolutions')->insert([
                'id' => $resolutionId,
                'complaint_id' => $complaintId,
                'submitted_by' => $this->citizenId,
                'resolution_description' => 'Test approved resolution.',
                'review_status' => 'approved',
                'reviewed_by' => $this->staffId,
                'submitted_at' => '2026-06-01 00:00:00',
                'reviewed_at' => $reviewedAt,
                'created_at' => '2026-06-01 00:00:00',
                'updated_at' => '2026-06-01 00:00:00',
            ]);
        };

        // The first qualifying review wins, even with another approved review in July.
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000011',
            '10000000-0000-4000-8000-000000000019',
            '2026-06-01 00:00:00'
        );
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000012',
            '10000000-0000-4000-8000-000000000019',
            '2026-07-01 00:00:00'
        );

        // An earlier approval outside the window does not hide a later qualifying one.
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000013',
            '10000000-0000-4000-8000-000000000020',
            '2026-05-31 23:59:59'
        );
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000014',
            '10000000-0000-4000-8000-000000000020',
            '2026-08-15 10:00:00'
        );

        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000015',
            '10000000-0000-4000-8000-000000000021',
            '2026-11-13 12:00:00'
        );
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000016',
            '10000000-0000-4000-8000-000000000022',
            null
        );
        $addApprovedResolution(
            '20000000-0000-4000-8000-000000000017',
            '10000000-0000-4000-8000-000000000023',
            '2026-11-13 12:00:01'
        );

        $response = $this->withToken($this->syntheticSupabaseToken($this->staffId, ['password']))
            ->getJson('/api/staff/reports/summary');

        $response->assertOk()->assertJsonPath('monthly', [
            ['month' => '2026-06', 'received' => 2, 'resolved' => 1],
            ['month' => '2026-07', 'received' => 1, 'resolved' => 0],
            ['month' => '2026-08', 'received' => 0, 'resolved' => 1],
            ['month' => '2026-09', 'received' => 1, 'resolved' => 0],
            ['month' => '2026-10', 'received' => 0, 'resolved' => 0],
            ['month' => '2026-11', 'received' => 1, 'resolved' => 1],
        ]);
    }

    public function test_lgu_staff_can_generate_a_consolidated_report(): void
    {
        // Authenticate as LGU Staff.
        $this->authenticateAs($this->staffId, 'staff@example.com');

        // Create three complaints within the selected date range.
        $this->createComplaint(
            '30000000-0000-4000-8000-000000000001',
            $this->categoryOne,
            'submitted',
            '2026-07-10 10:00:00'
        );

        $this->createComplaint(
            '30000000-0000-4000-8000-000000000002',
            $this->categoryOne,
            'assigned',
            '2026-08-10 10:00:00'
        );

        $this->createComplaint(
            '30000000-0000-4000-8000-000000000003',
            $this->categoryTwo,
            'resolved',
            '2026-09-10 10:00:00'
        );

        // Generate the report.
        $response = $this->withToken($this->syntheticSupabaseToken($this->staffId, ['password']))
            ->postJson('/api/staff/reports', [
                'date_from' => '2026-07-01',
                'date_to' => '2026-10-31'
            ]);

        // Check the response.
        $response->assertCreated()
            ->assertJsonPath('message', 'Report generated successfully.')
            ->assertJsonPath('report.report_number', 'R000001')
            ->assertJsonPath('report.total_complaints', 3)
            ->assertJsonPath('report.pending', 1)
            ->assertJsonPath('report.in_progress', 1)
            ->assertJsonPath('report.resolved', 1);
        $response->assertJsonMissingPath('report.citizen_id')
            ->assertJsonMissingPath('report.citizen')
            ->assertJsonMissingPath('report.email');

        // Check that the report was saved.s
        $this->assertDatabaseCount('reports', 1);

        // Four status summaries and two category summaries.
        $this->assertDatabaseCount('report_summaries', 10);
    }

}
