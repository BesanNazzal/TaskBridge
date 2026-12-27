<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Category;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A student removes a rejected application from their list; the company still sees it. */
class RemoveRejectedApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_application_is_hidden_for_the_student_only(): void
    {
        $student = User::factory()->create(['role' => 'member']);
        $company = User::factory()->create(['role' => 'company', 'approval_status' => 'approved', 'company_name' => 'Acme']);
        $category = Category::create(['name' => 'Web', 'slug' => 'web', 'is_active' => true]);
        $task = Task::create([
            'company_id' => $company->id, 'category_id' => $category->id, 'title' => 'Landing page', 'slug' => 'lp',
            'description' => 'Build it.', 'budget' => 100, 'status' => 'open', 'deadline' => now()->addDays(10)->toDateString(),
        ]);
        $rejected = Application::create(['task_id' => $task->id, 'student_id' => $student->id, 'cover_letter' => 'Hello there', 'status' => 'rejected']);

        Sanctum::actingAs($student);
        $this->getJson('/api/member/applications')->assertJsonPath('data.items.0.can_delete', true);
        $this->deleteJson('/api/member/applications/'.$rejected->id)->assertOk();
        $this->getJson('/api/member/applications')->assertJsonCount(0, 'data.items')->assertJsonPath('data.counts.rejected', 0);

        // The company still has it
        $this->assertDatabaseHas('applications', ['id' => $rejected->id, 'hidden_by_student' => true]);
        $this->assertSame(0, $company->fresh()->notifications()->count());

        // An accepted application cannot be removed
        $rejected->update(['status' => 'accepted', 'hidden_by_student' => false]);
        $this->deleteJson('/api/member/applications/'.$rejected->id)->assertStatus(409);
    }
}
