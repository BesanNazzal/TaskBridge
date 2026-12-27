<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Training certificates: when a company marks a training as completed, the student gets
 * a certificate with a unique number. Anyone (a university, an employer) can check it at /verify/{number}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_applications', function (Blueprint $table) {
            $table->string('certificate_code', 20)->nullable()->unique()->after('completed_at');
            $table->timestamp('certificate_issued_at')->nullable()->after('certificate_code');
        });

        // Trainings finished before this change get their certificate now.
        DB::table('training_applications')->where('status', 'completed')->whereNull('certificate_code')->orderBy('id')
            ->each(function ($row) {
                do {
                    $code = 'TB-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
                } while (DB::table('training_applications')->where('certificate_code', $code)->exists());

                DB::table('training_applications')->where('id', $row->id)->update([
                    'certificate_code' => $code,
                    'certificate_issued_at' => $row->completed_at ?? now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('training_applications', function (Blueprint $table) {
            $table->dropUnique(['certificate_code']);
            $table->dropColumn(['certificate_code', 'certificate_issued_at']);
        });
    }
};
