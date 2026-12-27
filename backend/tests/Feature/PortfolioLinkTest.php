<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Category;
use App\Models\Portfolio;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The company sees the student's portfolio link with an application, only when it has content. */
class PortfolioLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_portfolio_link_is_sent_only_when_the_portfolio_has_content(): void
    {
        $company = User::factory()->create(['role' => 'company', 'approval_status' => 'approved', 'company_name' => 'Acme']);
        $filled = User::factory()->create(['role' => 'member', 'first_name' => 'Sara', 'last_name' => 'Ali']);
        $empty = User::factory()->create(['role' => 'member', 'first_name' => 'Omar', 'last_name' => 'Hasan']);
        $category = Category::create(['name' => 'Web', 'slug' => 'web', 'is_active' => true]);
        $task = Task::create([
            'company_id' => $company->id, 'category_id' => $category->id, 'title' => 'Landing page', 'slug' => 'landing',
            'description' => 'Build it.', 'budget' => 100, 'status' => 'open', 'deadline' => now()->addDays(10)->toDateString(),
        ]);

        Portfolio::create(['student_id' => $filled->id, 'headline' => 'Dev', 'professional_summary' => '', 'skills' => [],
            'completed_projects' => [['title' => 'Graduation project']], 'links' => []]);
        Portfolio::create(['student_id' => $empty->id, 'headline' => 'Dev', 'professional_summary' => '', 'skills' => [],
            'completed_projects' => [], 'links' => []]);

        $a1 = Application::create(['task_id' => $task->id, 'student_id' => $filled->id, 'cover_letter' => 'Hello, I want this task.', 'status' => 'pending']);
        $a2 = Application::create(['task_id' => $task->id, 'student_id' => $empty->id, 'cover_letter' => 'Hello, I want this task.', 'status' => 'pending']);

        Sanctum::actingAs($company);
        $url = $this->getJson('/api/company/applications/'.$a1->id)->assertOk()->json('data.student.portfolio_url');
        $this->assertStringContainsString('/portfolio/sara-ali-', $url);
        $this->getJson('/api/company/applications/'.$a2->id)->assertOk()->assertJsonPath('data.student.portfolio_url', null);
    }
}
