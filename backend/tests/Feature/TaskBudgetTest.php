<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The budget checks when a company adds a task, and the admin settings for them. */
class TaskBudgetTest extends TestCase
{
    use RefreshDatabase;

    private User $company;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::factory()->create(['role' => 'company', 'approval_status' => 'approved', 'company_name' => 'Acme']);
        $this->category = Category::create(['name' => 'Web', 'slug' => 'web', 'is_active' => true]);
    }

    private function task(array $changes = []): array
    {
        return array_merge([
            'title' => 'Build a landing page', 'category_id' => $this->category->id,
            'description' => 'Build a responsive landing page for our new product launch.',
            'requirements' => 'HTML, CSS and JavaScript.', 'expected_deliverables' => 'Source code and a README.',
            'budget' => 100, 'deadline' => now()->addDays(20)->toDateString(),
        ], $changes);
    }

    public function test_budget_limits_and_decimals_are_checked(): void
    {
        Sanctum::actingAs($this->company);

        $this->postJson('/api/company/tasks', $this->task(['budget' => 3]))->assertStatus(422)->assertJsonValidationErrors('budget');
        $this->postJson('/api/company/tasks', $this->task(['budget' => 5000]))->assertStatus(422)->assertJsonValidationErrors('budget');
        $this->postJson('/api/company/tasks', $this->task(['budget' => 10.123]))->assertStatus(422)->assertJsonValidationErrors('budget');
        $this->postJson('/api/company/tasks', $this->task(['budget' => 99.50]))->assertCreated();
    }

    public function test_budget_must_cover_the_estimated_days(): void
    {
        Sanctum::actingAs($this->company);

        // 30 days × JOD 2 = JOD 60 at least
        $this->postJson('/api/company/tasks', $this->task(['budget' => 40, 'estimated_days' => 30]))
            ->assertStatus(422)->assertJsonPath('errors.budget.0', fn ($m) => str_contains($m, 'at least JOD 60.00'));
        $this->postJson('/api/company/tasks', $this->task(['budget' => 60, 'estimated_days' => 30]))->assertCreated();
    }

    public function test_admin_changes_the_rules(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson('/api/admin/settings/task-budget', ['min' => 10, 'max' => 5, 'per_day' => 2])->assertStatus(422)->assertJsonValidationErrors('max');
        $this->putJson('/api/admin/settings/task-budget', ['min' => 10, 'max' => 500, 'per_day' => 0])->assertOk();
        $this->assertSame('500.00', Setting::get('task_budget_max'));

        Sanctum::actingAs($this->company);
        $this->getJson('/api/company/tasks/options')->assertJsonPath('data.budget.max', 500);
        $this->postJson('/api/company/tasks', $this->task(['budget' => 600]))->assertStatus(422);
    }
}
