<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_trail_is_restricted_to_admin_roles(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('audit-trail.index'))
            ->assertForbidden();

        $this->get(route('audit-trail.export'))
            ->assertForbidden();
    }

    public function test_super_admin_can_filter_and_export_all_audit_logs(): void
    {
        $branch = Branch::query()->create(['name' => 'Bogor', 'code' => 'BDG', 'is_active' => true]);
        $superAdmin = User::factory()->create(['name' => 'Sarah Admin', 'role' => 'super_admin']);
        ActivityLog::query()->create([
            'user_id' => $superAdmin->id,
            'branch_id' => $branch->id,
            'object_type' => 'branch',
            'object_id' => $branch->id,
            'action' => 'branch.updated',
            'description' => 'memperbarui cabang Bogor',
            'old_values' => ['name' => 'Bogor Lama'],
            'new_values' => ['name' => 'Bogor'],
            'result' => 'success',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('audit-trail.index', ['q' => 'Bogor']))
            ->assertOk()
            ->assertSee('memperbarui cabang Bogor')
            ->assertSee('<span class="audit-trail-avatar" aria-hidden="true">S</span>', false);

        $export = $this->get(route('audit-trail.export', ['q' => 'Bogor']))
            ->assertOk();
        $export->assertDownload('audit-trail.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdf = $export->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -32));
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'audit.exported',
            'user_id' => $superAdmin->id,
            'result' => 'success',
        ]);
    }

    public function test_branch_admin_cannot_request_another_branch_or_user(): void
    {
        $ownBranch = Branch::query()->create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $otherBranch = Branch::query()->create(['name' => 'Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);
        $otherUser = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
        ]);
        ActivityLog::query()->create([
            'user_id' => $branchAdmin->id,
            'branch_id' => $ownBranch->id,
            'action' => 'task.created',
            'object_type' => 'task',
            'description' => 'membuat tugas cabang sendiri',
            'result' => 'success',
        ]);
        ActivityLog::query()->create([
            'user_id' => $otherUser->id,
            'branch_id' => $otherBranch->id,
            'action' => 'task.created',
            'object_type' => 'task',
            'description' => 'membuat tugas cabang lain',
            'result' => 'success',
        ]);

        $this->actingAs($branchAdmin)
            ->get(route('audit-trail.index'))
            ->assertOk()
            ->assertSee('membuat tugas cabang sendiri')
            ->assertSee('Tugas dibuat')
            ->assertSee('Berhasil')
            ->assertDontSee('membuat tugas cabang lain');

        $this->get(route('audit-trail.index', ['branch' => $otherBranch->id]))
            ->assertForbidden();

        $this->get(route('audit-trail.index', ['user' => $otherUser->id]))
            ->assertForbidden();

        $export = $this->get(route('audit-trail.export'))
            ->assertOk();
        $export->assertDownload('audit-trail.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdf = $export->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -32));
    }
}
