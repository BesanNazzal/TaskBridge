<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Portfolio;
use App\Models\Training;
use App\Models\TrainingApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A finished training gives a certificate that anyone can check by its number. */
class TrainingCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_a_training_gives_a_certificate_anyone_can_check(): void
    {
        $student = User::factory()->create(['role' => 'member', 'first_name' => 'Sara', 'last_name' => 'Ali', 'university' => 'University of Jordan']);
        $company = User::factory()->create(['role' => 'company', 'approval_status' => 'approved', 'company_name' => 'Acme']);
        $category = Category::create(['name' => 'Web', 'slug' => 'web', 'is_active' => true]);
        Portfolio::create(['student_id' => $student->id, 'skills' => [], 'completed_projects' => []]);
        $training = Training::create([
            'company_id' => $company->id, 'category_id' => $category->id, 'title' => 'Front-end Internship', 'slug' => 'fe',
            'description' => 'Eight weeks with our web team.', 'what_you_will_learn' => 'React', 'requirements' => 'JS',
            'skills' => ['React'], 'mode' => 'remote', 'duration_weeks' => 8, 'start_date' => now()->addDays(20)->toDateString(),
            'deadline' => now()->addDays(10)->toDateString(), 'seats' => 2, 'status' => 'open',
        ]);
        $application = TrainingApplication::create(['training_id' => $training->id, 'student_id' => $student->id, 'cover_letter' => 'Hello', 'status' => 'accepted']);

        // No certificate before the end
        Sanctum::actingAs($student);
        $this->getJson('/api/member/training-applications/'.$application->id.'/certificate')->assertStatus(409);

        // It cannot end before it starts
        Sanctum::actingAs($company);
        $this->postJson('/api/company/training-applications/'.$application->id.'/complete')->assertStatus(409);
        $training->update(['start_date' => now()->subWeeks(8)->toDateString()]);

        $this->postJson('/api/company/training-applications/'.$application->id.'/complete', ['note' => 'Great work!'])
            ->assertOk()->assertJsonPath('data.certificate_code', fn ($c) => (bool) preg_match('/^TB-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $c));

        $code = $application->fresh()->certificate_code;

        Sanctum::actingAs($student);
        $this->getJson('/api/member/training-applications/'.$application->id.'/certificate')->assertOk()
            ->assertJsonPath('data.code', $code)->assertJsonPath('data.company.name', 'Acme');

        // Public check (no login), also with small letters
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/certificates/'.strtolower($code))->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.student.name', 'Sara Ali')
            ->assertJsonPath('data.training.title', 'Front-end Internship')
            ->assertJsonMissingPath('data.student.email');
        $this->getJson('/api/certificates/TB-0000-0000')->assertNotFound();

        // Another student cannot get it
        Sanctum::actingAs(User::factory()->create(['role' => 'member']));
        $this->getJson('/api/member/training-applications/'.$application->id.'/certificate')->assertNotFound();
    }
}
