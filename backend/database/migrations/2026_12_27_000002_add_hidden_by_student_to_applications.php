<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student can remove a rejected application from their list.
 * It is only hidden for the student: the company still sees it in its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('hidden_by_student')->default(false)->after('status');
        });
        Schema::table('training_applications', function (Blueprint $table) {
            $table->boolean('hidden_by_student')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn('hidden_by_student'));
        Schema::table('training_applications', fn (Blueprint $table) => $table->dropColumn('hidden_by_student'));
    }
};
