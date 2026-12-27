<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Payment;
use App\Models\Skill;
use App\Models\Task;
use App\Models\Training;
use App\Models\TrainingApplication;
use App\Models\User;
use App\Notifications\TaskBridgeNotification;
use App\Services\CommissionCalculator;
use App\Services\PortfolioService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One demo company full of data, to explain the company side in a presentation.
 *
 * Company: Petra Code Studio (hello@petra-code-studio.example / Password@123)
 *
 *  - a full profile (industry, website, description)
 *  - tasks in every status: draft, open (with many applicants), in progress, under review,
 *    changes requested, awaiting admin approval, completed, cancelled
 *  - 10 paid tasks spread over the last 6 months (the dashboard charts and the payments page are full)
 *  - trainings: open with applicants, and a finished one with trainees who completed it
 *  - conversations with the admin and with a student, and notifications
 *
 * Safe to run again: it does nothing when the demo company tasks already exist.
 *   php artisan db:seed --class=DemoCompanySeeder
 */
class DemoCompanySeeder extends Seeder
{
    public const EMAIL = 'hello@petra-code-studio.example';

    /** Students the demo student seeder uses. Kept out, so her numbers stay as they are. */
    private const KEEP_OUT = [DemoStudentSeeder::EMAIL];

    public function run(): void
    {
        $company = User::companies()->where('email', self::EMAIL)->first()
            ?? User::companies()->where('status', 'active')->where('approval_status', 'approved')->orderBy('id')->skip(1)->first();
        if (! $company) {
            return;
        }
        if (Task::where('slug', 'like', 'democo-%')->exists()) {
            $this->command?->info('Demo company tasks already exist — DemoCompanySeeder skipped.');

            return;
        }

        $students = User::members()->where('status', 'active')->whereNotIn('email', self::KEEP_OUT)
            ->whereIn('major', ['Computer Science', 'Software Engineering', 'Computer Information Systems', 'Graphic Design', 'Data Science'])
            ->orderBy('id')->get();
        if ($students->count() < 5) {
            $this->command?->warn('Not enough students for the demo company.');

            return;
        }

        // A full profile
        $company->forceFill([
            'company_industry' => $company->company_industry ?: 'Software Development',
            'company_website' => $company->company_website ?: 'https://petracode.example',
            'company_description' => 'Petra Code Studio is a software studio in Amman. We build websites, mobile apps and dashboards for startups and small businesses, '
                .'and we love working with students and fresh graduates on small, well defined tasks.',
        ])->save();

        $categories = Category::pluck('id', 'slug');
        $skills = Skill::pluck('id', 'name');
        $calculator = new CommissionCalculator;

        // [slug, title, category, status, budget, skills, days ago]
        $plans = [
            ['mobile-menu', 'Build a mobile menu for a restaurant website', 'web-development', 'draft', 55, ['HTML', 'CSS'], 1],
            ['school-portal', 'Create a login page and dashboard for a school portal', 'web-development', 'open', 160, ['React', 'JavaScript'], 4],
            ['app-icons', 'Design a set of 20 icons for a banking app', 'uiux-design', 'open', 85, ['Figma', 'UI Design'], 2],
            ['orders-api', 'Develop a Laravel API for online orders', 'web-development', 'in_progress', 240, ['PHP', 'Laravel', 'MySQL'], 8],
            ['sales-report', 'Build a monthly sales report in Power BI', 'data-analysis', 'in_progress', 130, ['Power BI', 'Excel'], 6],
            ['travel-landing', 'Build a landing page for a travel agency', 'web-development', 'under_review', 120, ['HTML', 'CSS', 'JavaScript'], 10],
            ['onboarding-ui', 'Design the onboarding screens of a fitness app', 'uiux-design', 'under_review', 150, ['Figma', 'UX Design'], 12],
            ['invoice-pdf', 'Generate PDF invoices from a Laravel app', 'web-development', 'changes_requested', 110, ['PHP', 'Laravel'], 14],
            ['newsletter-form', 'Connect a newsletter form to Mailchimp', 'web-development', 'awaiting_admin_approval', 70, ['JavaScript'], 18],
            ['kpi-dashboard', 'Create a KPI dashboard for the support team', 'data-analysis', 'awaiting_admin_approval', 180, ['Data Analysis', 'Excel'], 22],
            ['old-site', 'Move an old jQuery site to Vue', 'web-development', 'cancelled', 200, ['JavaScript'], 30],
        ];
        // Ten finished and paid tasks over the last six months (for the charts).
        $paid = [
            ['booking-form', 'Build a booking form with date validation', 'web-development', 90, ['JavaScript', 'HTML'], 25],
            ['brand-kit', 'Design a brand kit for a coffee startup', 'graphic-design', 140, ['Adobe Illustrator'], 38],
            ['product-filters', 'Add product filters to an online store', 'web-development', 160, ['JavaScript', 'React'], 52],
            ['survey-analysis', 'Analyze a customer survey and summarize the results', 'data-analysis', 75, ['Excel', 'Data Analysis'], 66],
            ['auth-api', 'Add login and register to a Laravel API', 'web-development', 210, ['PHP', 'Laravel'], 80],
            ['checkout-ux', 'Review the checkout flow of a shopping app', 'uiux-design', 95, ['UX Design'], 95],
            ['admin-charts', 'Add charts to an admin dashboard', 'web-development', 125, ['JavaScript'], 112],
            ['email-templates', 'Design five email templates', 'graphic-design', 45, ['Canva'], 130],
            ['db-cleanup', 'Clean and organize a MySQL database', 'web-development', 100, ['MySQL'], 148],
            ['portfolio-site', 'Build a portfolio website for a photographer', 'web-development', 150, ['HTML', 'CSS'], 168],
        ];
        foreach ($paid as $p) {
            array_splice($p, 3, 0, ['completed']);
            $plans[] = $p;
        }

        $pick = 0; // the next student to give a task
        $next = function () use ($students, &$pick) {
            return $students[$pick++ % $students->count()];
        };

        DB::transaction(function () use ($plans, $company, $students, $categories, $skills, $calculator, $next) {
            foreach ($plans as $i => [$slug, $title, $categorySlug, $status, $budget, $skillNames, $daysAgo]) {
                $created = now()->subDays($daysAgo)->setTime(9 + $i % 8, 15);
                $works = in_array($status, ['in_progress', 'under_review', 'changes_requested', 'awaiting_admin_approval', 'completed'], true);
                $sent = in_array($status, ['under_review', 'changes_requested', 'awaiting_admin_approval', 'completed'], true);
                $assigned = $works ? $next() : null;

                $task = Task::forceCreate([
                    'company_id' => $company->id,
                    'category_id' => $categories[$categorySlug] ?? null,
                    'assigned_student_id' => $assigned?->id,
                    'title' => $title,
                    'slug' => 'democo-'.$slug,
                    'description' => 'Petra Code Studio needs a student or recent graduate to: '.lcfirst($title).".\n\n"
                        .'You will work with our developers, get feedback on each step and add a real project to your portfolio.',
                    'requirements' => '- Good knowledge of '.implode(', ', $skillNames)."\n- Clear communication and on-time delivery",
                    'expected_deliverables' => "- The final files or source code\n- A short note that explains the work\n- One round of changes",
                    'budget' => number_format($budget, 2, '.', ''),
                    'deadline' => in_array($status, ['draft', 'open', 'in_progress', 'under_review', 'changes_requested'], true)
                        ? now()->addDays(18 + $i)->toDateString()
                        : $created->copy()->addDays(12)->toDateString(),
                    'estimated_days' => 7,
                    'required_skills' => collect($skillNames)->map(fn ($n) => $skills[$n] ?? null)->filter()->values()->all(),
                    'required_tools' => ['Git', 'Google Meet'],
                    'programming_languages' => array_values(array_intersect($skillNames, ['PHP', 'JavaScript', 'React', 'MySQL'])),
                    'workflow_instructions' => "1. Read the brief and ask questions in the first day.\n2. Share a first version for feedback.\n3. Apply the feedback and send the final work.",
                    'submission_description' => $sent ? 'The work is done. I added a short README and a video that explains each part.' : null,
                    'submission_link' => $sent ? 'https://drive.example.com/'.$slug : null,
                    'revision_feedback' => $status === 'changes_requested' ? 'Nice work! Please add the company logo to the PDF and show the tax on a separate line.' : null,
                    'status' => $status,
                    'created_at' => $created,
                    'submitted_at' => $sent ? $created->copy()->addDays(6)->min(now()->subHours(5)) : null,
                    'completed_at' => $status === 'completed' ? $created->copy()->addDays(9)->min(now()->subHours(2)) : null,
                    'updated_at' => $created->copy()->addDays($sent ? 7 : 1)->min(now()->subHour()),
                ]);

                $this->applications($task, $assigned, $students, $status);

                if (in_array($status, ['awaiting_admin_approval', 'completed'], true)) {
                    $amounts = $calculator->calculate($task->budget);
                    $receivedAt = $created->copy()->addDays(8)->min(now()->subHours(20));
                    Payment::forceCreate([
                        'task_id' => $task->id,
                        'company_id' => $company->id,
                        'student_id' => $assigned->id,
                        'gross_amount' => $amounts['gross_amount'],
                        'commission_percentage' => $amounts['commission_percentage'],
                        'commission_amount' => $amounts['commission_amount'],
                        'student_amount' => $amounts['student_amount'],
                        'stripe_payment_intent_id' => null,
                        'status' => $status === 'completed' ? 'paid' : 'received',
                        'received_at' => $receivedAt,
                        'paid_at' => $status === 'completed' ? $receivedAt->copy()->addDays(2)->min(now()->subHours(2)) : null,
                        'created_at' => $receivedAt,
                        'updated_at' => $receivedAt,
                    ]);
                }
            }
        });

        $this->trainings($company, $students, $categories);
        $this->conversations($company, $students);
        $this->notifications($company);

        $this->command?->info('Demo company ready: '.$company->email.' (Password@123)');
    }

    /** Open tasks get several applicants; the others have the chosen student and some who were not selected. */
    private function applications(Task $task, ?User $assigned, $students, string $status): void
    {
        if ($status === 'draft') {
            return;
        }
        $letters = [
            'I built a similar project in my graduation project and I would love to do this task.',
            'This task matches my skills. I can share a first version in three days.',
            'I am a fresh graduate and I want real experience. I pay attention to details and I answer fast.',
            'I have used these tools in my courses and in two personal projects. You can see them on my GitHub.',
        ];
        $applicants = $assigned ? [$assigned->id => 'accepted'] : [];
        $extra = $status === 'open' ? 4 : ($status === 'cancelled' ? 2 : 2);
        foreach ($students->shuffle() as $student) {
            if (count($applicants) >= $extra + ($assigned ? 1 : 0)) {
                break;
            }
            $applicants[$student->id] ??= $status === 'open' ? 'pending' : 'rejected';
        }

        $k = 0;
        foreach ($applicants as $studentId => $appStatus) {
            $at = $task->created_at->copy()->addHours(3 + $k * 5)->min(now()->subMinutes(30));
            Application::forceCreate([
                'task_id' => $task->id,
                'student_id' => $studentId,
                'cover_letter' => $letters[$k % count($letters)],
                'proposed_solution' => 'I will start with a short call, then deliver the work in two steps with your feedback in between.',
                'status' => $appStatus,
                'company_feedback' => match ($appStatus) {
                    'accepted' => 'Your proposal was the clearest. Welcome to the team!',
                    'rejected' => $status === 'cancelled' ? 'Sorry, we cancelled this task.' : 'Thank you for applying. We chose another student this time.',
                    default => null,
                },
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            $k++;
        }
    }

    private function trainings(User $company, $students, $categories): void
    {
        $portfolios = app(PortfolioService::class);
        $list = [
            // [title, mode, weeks, seats, status, days ago, skills]
            ['Front-end developer training (React)', 'hybrid', 8, 4, 'open', 5, ['React', 'JavaScript', 'Git']],
            ['Git and code review training', 'remote', 6, 3, 'open', 3, ['Git', 'JavaScript']],
            ['UI design summer training', 'onsite', 4, 3, 'closed', 75, ['Figma', 'UI Design']],
        ];
        foreach ($list as $t => [$title, $mode, $weeks, $seats, $status, $daysAgo, $skillNames]) {
            $created = now()->subDays($daysAgo)->setTime(11, 0);
            $training = Training::forceCreate([
                'company_id' => $company->id,
                'category_id' => $categories[$status === 'closed' ? 'uiux-design' : 'web-development'] ?? null,
                'title' => $title,
                'slug' => Training::makeSlug($title),
                'description' => 'A '.$weeks.'-week unpaid training at Petra Code Studio. You will join our team, work on real projects and get a mentor.',
                'what_you_will_learn' => "How a real software team works\nUsing ".implode(', ', $skillNames)." on real projects\nCode reviews and teamwork with Git",
                'requirements' => "A student or a fresh graduate.\nBasic knowledge of ".$skillNames[0].'.',
                'skills' => $skillNames,
                'mode' => $mode,
                'location' => $mode === 'remote' ? null : 'Amman',
                'duration_weeks' => $weeks,
                'start_date' => $status === 'open' ? now()->addDays(21 + $t)->toDateString() : $created->copy()->addDays(20)->toDateString(),
                'deadline' => $status === 'open' ? now()->addDays(14 + $t)->toDateString() : $created->copy()->addDays(14)->toDateString(),
                'seats' => $seats,
                'status' => $status,
                'created_at' => $created,
                'updated_at' => $created,
            ]);

            $chosen = $students->shuffle()->take($status === 'open' ? 4 : $seats + 1)->values();
            foreach ($chosen as $k => $student) {
                $appStatus = $status === 'open'
                    ? ($k === 0 ? 'accepted' : 'pending')
                    : ($k < $seats ? 'completed' : 'rejected');
                TrainingApplication::forceCreate([
                    'training_id' => $training->id,
                    'student_id' => $student->id,
                    'cover_letter' => 'I want to learn how a real team works. I am free for the whole training and I learn fast.',
                    'links' => ['https://github.com/'.strtolower($student->first_name).'-'.strtolower($student->last_name)],
                    'status' => $appStatus,
                    'company_note' => match ($appStatus) {
                        'accepted' => 'Welcome! We will send you the start details by email.',
                        'completed' => 'Great work during the training!',
                        'rejected' => 'All the seats were taken this time. Thank you for applying.',
                        default => null,
                    },
                    'completed_at' => $appStatus === 'completed' ? $created->copy()->addDays(20 + $weeks * 7)->min(now()->subDays(1)) : null,
                    'created_at' => $created->copy()->addDays($k + 1)->min(now()->subHours(3)),
                    'updated_at' => $created->copy()->addDays($k + 2)->min(now()->subHours(2)),
                ]);
                if ($appStatus === 'completed') {
                    $portfolios->addTraining($student, $training);
                }
            }
        }
    }

    private function conversations(User $company, $students): void
    {
        $admin = User::where('role', 'admin')->first();
        $student = Task::where('company_id', $company->id)->where('status', 'completed')->whereNotNull('assigned_student_id')->first()?->assignedStudent;

        $threads = [];
        if ($admin) {
            $threads[] = [['user_id' => $company->id, 'with_admin' => true], 'Request: new category "Cyber Security"', null, [
                [$company, 'Hello, we want to publish small security tasks (testing login pages, checking settings). Can you add a "Cyber Security" category?'],
                [$admin, 'Hi! Good idea. We will add it this week and tell you here.'],
            ]];
        }
        if ($student) {
            $task = Task::where('company_id', $company->id)->where('assigned_student_id', $student->id)->where('status', 'completed')->first();
            $threads[] = [['user_id' => $company->id, 'other_id' => $student->id], 'Thank you for "'.$task->title.'"', $task->id, [
                [$company, 'Thank you for the great work! We will publish more tasks next month and we would love to work with you again.'],
                [$student, 'Thank you! I really enjoyed it. I will watch for your next tasks.'],
            ]];
        }

        foreach ($threads as $n => [$sides, $subject, $taskId, $lines]) {
            $conversation = Conversation::create($sides + [
                'other_id' => $sides['other_id'] ?? null,
                'with_admin' => $sides['with_admin'] ?? false,
                'started_by' => $company->id,
                'task_id' => $taskId,
                'subject' => $subject,
            ]);
            $time = Carbon::now()->subDays(3 + $n * 2)->setTime(12, 0);
            $message = null;
            foreach ($lines as [$sender, $body]) {
                $message = $conversation->messages()->create(['sender_id' => $sender->id, 'body' => $body]);
                $message->forceFill(['created_at' => $time, 'updated_at' => $time])->save();
                $time = $time->copy()->addHour();
            }
            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'last_message_id' => $message->id,
                'user_read_id' => null, // the company has an unread answer
                'other_read_id' => $message->id,
            ])->save();
        }
    }

    private function notifications(User $company): void
    {
        $items = [
            ['application', 'New applications', '4 students applied for "Create a login page and dashboard for a school portal".', '/company/applications'],
            ['review', 'Work sent for review', 'A student sent the work for "Build a landing page for a travel agency".', '/company/reviews'],
            ['training', 'New training applications', '3 students applied for "Front-end developer training (React)".', '/company/trainings'],
        ];
        foreach ($items as [$kind, $title, $message, $link]) {
            $company->notify(new TaskBridgeNotification($kind, $title, $message, $link));
        }
    }
}
