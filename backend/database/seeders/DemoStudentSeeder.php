<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Portfolio;
use App\Models\Skill;
use App\Models\Task;
use App\Models\Training;
use App\Models\TrainingApplication;
use App\Models\User;
use App\Notifications\TaskBridgeNotification;
use App\Services\CommissionCalculator;
use App\Services\PortfolioService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One demo student with a task in EVERY status, to explain the website in a presentation.
 *
 * Student: Lina Haddad (lina.haddad1@student.taskbridge.test / Password@123)
 *
 *   1. Applied, waiting for the company        task open,          application pending
 *   2. Not applied yet (shows in "Find tasks")  task open,          no application
 *   3. Not selected                             someone else works on it, application rejected
 *   4. In progress                              accepted, working on it
 *   5. Under review                             work sent, the company checks it
 *   6. Changes requested                        the company asked for changes
 *   7. Awaiting admin approval                  the company paid, the admin will send the money
 *   8. Completed and paid                       the student got the money (also added to the portfolio)
 *   9. Cancelled                                the company cancelled the task
 * + trainings: waiting, accepted, not selected, completed
 *
 * Safe to run again: it does nothing when the demo tasks already exist.
 *   php artisan db:seed --class=DemoStudentSeeder
 */
class DemoStudentSeeder extends Seeder
{
    public const EMAIL = 'lina.haddad1@student.taskbridge.test';

    public function run(): void
    {
        $student = User::members()->where('email', self::EMAIL)->first()
            ?? User::members()->where('status', 'active')->orderBy('id')->first();

        if (! $student) {
            return;
        }
        // Older demo data could have a training finished before it started: fix it.
        $this->repairTrainingDates($student);

        if (Task::where('slug', 'like', 'demo-%')->exists()) {
            $this->command?->info('Demo tasks already exist — DemoStudentSeeder skipped.');

            return;
        }

        $companies = User::companies()->where('status', 'active')->where('approval_status', 'approved')->orderBy('id')->get();
        $other = User::members()->where('status', 'active')->where('id', '!=', $student->id)->orderBy('id')->first();
        if ($companies->count() < 2 || ! $other) {
            $this->command?->warn('Not enough companies or students for the demo student.');

            return;
        }

        $category = Category::where('slug', 'web-development')->value('id') ?? Category::value('id');
        $skills = Skill::pluck('id', 'name');
        $calculator = new CommissionCalculator;

        // [slug, title, task status, Lina's application, budget, skills, days ago]
        $plans = [
            ['pricing-page', 'Build a pricing page with monthly and yearly plans', 'open', 'pending', 90, ['HTML', 'CSS', 'JavaScript'], 3],
            ['dark-mode', 'Add a dark mode switch to a React dashboard', 'open', null, 70, ['React', 'CSS'], 1],
            ['booking-calendar', 'Create a booking calendar in JavaScript', 'in_progress', 'rejected', 110, ['JavaScript', 'HTML'], 12],
            ['gym-api', 'Develop a Laravel API for a gym membership app', 'in_progress', 'accepted', 220, ['PHP', 'Laravel', 'MySQL'], 6],
            ['clinic-landing', 'Build a responsive landing page for a dental clinic', 'under_review', 'accepted', 120, ['HTML', 'CSS', 'JavaScript'], 9],
            ['admin-table', 'Create an admin table with search and Excel export', 'changes_requested', 'accepted', 95, ['JavaScript', 'PHP'], 11],
            ['contact-form', 'Connect a contact form to email notifications', 'awaiting_admin_approval', 'accepted', 60, ['PHP', 'Laravel'], 16],
            ['layout-bugs', 'Fix layout bugs on a company website', 'completed', 'accepted', 45, ['CSS', 'HTML'], 28],
            ['laravel-migration', 'Move a small PHP website to Laravel', 'cancelled', 'pending', 150, ['PHP', 'Laravel'], 20],
        ];

        DB::transaction(function () use ($plans, $student, $other, $companies, $category, $skills, $calculator) {
            foreach ($plans as $i => [$slug, $title, $status, $application, $budget, $skillNames, $daysAgo]) {
                $company = $companies[$i % $companies->count()];
                $created = now()->subDays($daysAgo)->setTime(10, 0);
                $assigned = match (true) {
                    $application === 'accepted' => $student,
                    $application === 'rejected' => $other,
                    default => null,
                };
                $finished = in_array($status, ['awaiting_admin_approval', 'completed'], true);
                $sent = in_array($status, ['under_review', 'changes_requested', 'awaiting_admin_approval', 'completed'], true);

                $task = Task::forceCreate([
                    'company_id' => $company->id,
                    'category_id' => $category,
                    'assigned_student_id' => $assigned?->id,
                    'title' => $title,
                    'slug' => 'demo-'.$slug,
                    'description' => $company->company_name.' is looking for a student or recent graduate to: '.lcfirst($title).".\n\n"
                        .'You will work with our team, get feedback on each step and add a real project to your portfolio.',
                    'requirements' => '- Good knowledge of '.implode(', ', $skillNames)."\n- Clear communication and on-time delivery",
                    'expected_deliverables' => "- Source code in a Git repository\n- Short README with setup steps\n- Demo video or live link",
                    'budget' => number_format($budget, 2, '.', ''),
                    // Long deadlines so the demo stays ready for weeks. Finished work keeps a past date.
                    'deadline' => $finished || $status === 'cancelled'
                        ? $created->copy()->addDays(10)->toDateString()
                        : now()->addDays(20 + $i * 2)->toDateString(),
                    'estimated_days' => 7,
                    'required_skills' => collect($skillNames)->map(fn ($n) => $skills[$n] ?? null)->filter()->values()->all(),
                    'required_tools' => ['VS Code', 'Git'],
                    'programming_languages' => array_values(array_intersect($skillNames, ['PHP', 'JavaScript'])),
                    'workflow_instructions' => "1. Read the brief and ask questions in the first day.\n2. Share a first version for feedback.\n3. Apply the feedback and send the final work.",
                    'submission_description' => $sent ? 'The work is ready. The code is on GitHub and the README explains how to run it. I also recorded a short demo video.' : null,
                    'submission_link' => $sent ? 'https://github.com/lina-haddad/'.$slug : null,
                    'revision_feedback' => $status === 'changes_requested'
                        ? 'Good work! Please make the table work on mobile and add a "Clear filters" button.'
                        : null,
                    'status' => $status,
                    'created_at' => $created,
                    'submitted_at' => $sent ? $created->copy()->addDays(5) : null,
                    'completed_at' => $status === 'completed' ? $created->copy()->addDays(8) : null,
                    'updated_at' => $created->copy()->addDays($sent ? 6 : 1),
                ]);

                // Lina's application
                if ($application) {
                    Application::forceCreate([
                        'task_id' => $task->id,
                        'student_id' => $student->id,
                        'cover_letter' => 'I have built similar projects in my studies and I would love to do this task for your team. I can share a first version in three days.',
                        'proposed_solution' => 'I will start with a short call to understand the details, then deliver the work in two steps with your feedback in between.',
                        'status' => $status === 'cancelled' ? 'rejected' : $application,
                        'company_feedback' => match (true) {
                            $status === 'cancelled' => 'Sorry, we cancelled this task. Thank you for applying.',
                            $application === 'accepted' => 'Your proposal was clear and well organized. Welcome to the team!',
                            $application === 'rejected' => 'Thank you for applying. We chose a student with closer experience this time.',
                            default => null,
                        },
                        'created_at' => $created->copy()->addHours(5),
                        'updated_at' => $created->copy()->addDays(1),
                    ]);
                }

                // The other student works on the task Lina was not selected for.
                if ($application === 'rejected') {
                    Application::forceCreate([
                        'task_id' => $task->id,
                        'student_id' => $other->id,
                        'cover_letter' => 'I have used these tools in my graduation project and I can meet the deadline.',
                        'proposed_solution' => 'Two steps with a review in between.',
                        'status' => 'accepted',
                        'company_feedback' => 'Welcome aboard!',
                        'created_at' => $created->copy()->addHours(3),
                        'updated_at' => $created->copy()->addDays(1),
                    ]);
                }

                if ($finished) {
                    $amounts = $calculator->calculate($task->budget);
                    $receivedAt = $created->copy()->addDays(9);
                    Payment::forceCreate([
                        'task_id' => $task->id,
                        'company_id' => $company->id,
                        'student_id' => $student->id,
                        'gross_amount' => $amounts['gross_amount'],
                        'commission_percentage' => $amounts['commission_percentage'],
                        'commission_amount' => $amounts['commission_amount'],
                        'student_amount' => $amounts['student_amount'],
                        'stripe_payment_intent_id' => null,
                        'status' => $status === 'completed' ? 'paid' : 'received',
                        'received_at' => $receivedAt,
                        'paid_at' => $status === 'completed' ? $receivedAt->copy()->addDays(2) : null,
                        'created_at' => $receivedAt,
                        'updated_at' => $receivedAt,
                    ]);
                }

                if ($status === 'completed') {
                    $this->addToPortfolio($student, $task);
                }
            }
        });

        $this->trainings($student);
        $this->notifications($student);

        $this->command?->info('Demo student ready: '.$student->email.' (Password@123)');
    }

    /** The finished task goes to the portfolio (no AI needed). */
    private function addToPortfolio(User $student, Task $task): void
    {
        $portfolio = Portfolio::where('student_id', $student->id)->first();
        if (! $portfolio) {
            return;
        }
        $projects = $portfolio->completed_projects ?? [];
        $projects[] = [
            'task_id' => $task->id,
            'title' => $task->title,
            'company' => $task->company?->company_name,
            'category' => $task->category?->name,
            'description' => 'Delivered for '.($task->company?->company_name ?? 'a company').' through TaskBridge: '.lcfirst($task->title).'.',
            'outcome' => 'Approved by the company and paid on time.',
            'skills' => $task->skillNames(),
            'year' => (int) now()->format('Y'),
        ];
        $portfolio->forceFill(['completed_projects' => $projects])->save();
    }

    /** One training in each status: waiting, accepted, not selected, completed. */
    private function trainings(User $student): void
    {
        $taken = TrainingApplication::where('student_id', $student->id)->pluck('training_id');
        // Waiting, accepted and not selected: open trainings. Completed: a training that already took place.
        $trainings = Training::available()->whereNotIn('id', $taken)->orderBy('id')->take(3)->get();
        $finished = Training::where('status', 'closed')->whereDate('start_date', '<', now()->subWeeks(1))
            ->whereNotIn('id', $taken)->orderBy('id')->first();
        if ($finished) {
            $trainings->push($finished);
        }
        $statuses = ['pending', 'accepted', 'rejected', 'completed'];
        $notes = [
            'accepted' => 'Welcome! We start on the first Sunday of next month. We will send you the details by email.',
            'rejected' => 'Thank you for applying. All the seats were taken this time.',
            'completed' => 'Great work during the training. We would be happy to see you in our next tasks!',
        ];

        foreach ($trainings as $i => $training) {
            $status = $statuses[$i];
            TrainingApplication::forceCreate([
                'training_id' => $training->id,
                'student_id' => $student->id,
                'cover_letter' => 'I want to learn how a real team works and improve my skills. I am available for the whole training.',
                'links' => ['https://github.com/lina-haddad'],
                'status' => $status,
                'company_note' => $notes[$status] ?? null,
                'completed_at' => $status === 'completed' ? $this->finishDate($training) : null,
                'created_at' => now()->subDays(8 - $i),
                'updated_at' => now()->subDays(3 - min($i, 2)),
            ]);
            if ($status === 'completed') {
                app(PortfolioService::class)->addTraining($student, $training);
            }
        }
    }

    /** When a finished training ended: its start plus its weeks, and never in the future. */
    private function finishDate(Training $training)
    {
        return $training->start_date->copy()->addWeeks((int) $training->duration_weeks)->setTime(15, 0)->min(now()->subDays(2));
    }

    /**
     * Moves a "completed" training application that sits on a training which has not started yet
     * to a training that already took place, and fixes the portfolio and the certificate dates.
     */
    private function repairTrainingDates(User $student): void
    {
        $wrong = TrainingApplication::where('student_id', $student->id)->where('status', 'completed')
            ->whereHas('training', fn ($q) => $q->whereDate('start_date', '>', now()->subDays(2)))
            ->with('training')->get();

        foreach ($wrong as $application) {
            $taken = TrainingApplication::where('student_id', $student->id)->pluck('training_id');
            $finished = Training::where('status', 'closed')->whereDate('start_date', '<', now()->subWeeks(1))
                ->whereNotIn('id', $taken)->orderBy('id')->first();
            if (! $finished) {
                continue;
            }

            $oldTrainingId = $application->training_id;
            $done = $this->finishDate($finished);
            $application->forceFill([
                'training_id' => $finished->id,
                'completed_at' => $done,
                'certificate_issued_at' => $done,
            ])->save();

            // The portfolio shows the right training
            $portfolio = Portfolio::where('student_id', $student->id)->first();
            if ($portfolio) {
                $projects = array_values(array_filter($portfolio->completed_projects ?? [], fn ($p) => ($p['training_id'] ?? null) !== $oldTrainingId));
                $portfolio->forceFill(['completed_projects' => $projects])->save();
                app(PortfolioService::class)->addTraining($student, $finished);
            }
        }
    }

    private function notifications(User $student): void
    {
        $items = [
            ['application', 'Application accepted', 'Your application for "Develop a Laravel API for a gym membership app" was accepted.', '/member/tasks'],
            ['review', 'Changes requested', 'The company asked for changes on "Create an admin table with search and Excel export".', '/member/tasks'],
            ['payment', 'Payment sent', 'You were paid for "Fix layout bugs on a company website".', '/member/payments'],
        ];
        foreach ($items as [$kind, $title, $message, $link]) {
            $student->notify(new TaskBridgeNotification($kind, $title, $message, $link));
        }
    }
}
