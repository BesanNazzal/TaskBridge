<?php

namespace App\Support;

use App\Models\CommissionRule;
use App\Models\Setting;

/**
 * The rules for a task's budget. The admin changes them in Settings.
 *   min      the lowest budget a company can set (default JOD 5)
 *   max      the highest budget (default JOD 2,000: tasks are small)
 *   per_day  the lowest budget for each day the task needs (default JOD 2), so a long task is not paid too little
 */
class TaskBudget
{
    public const DEFAULTS = ['min' => 5, 'max' => 2000, 'per_day' => 2];

    public static function limits(): array
    {
        return [
            'min' => (float) Setting::get('task_budget_min', self::DEFAULTS['min']),
            'max' => (float) Setting::get('task_budget_max', self::DEFAULTS['max']),
            'per_day' => (float) Setting::get('task_budget_per_day', self::DEFAULTS['per_day']),
        ];
    }

    /** The lowest budget for a task that needs this many days. */
    public static function lowestFor(int $days): float
    {
        $limits = self::limits();

        return max($limits['min'], round($days * $limits['per_day'], 2));
    }

    /** Active commission rules, for the "the student gets..." preview in the task form. */
    public static function commissionRules(): array
    {
        return CommissionRule::where('is_active', true)->orderBy('min_amount')->get()
            ->map(fn ($r) => [
                'min_amount' => (float) $r->min_amount,
                'max_amount' => $r->max_amount !== null ? (float) $r->max_amount : null,
                'percentage' => (float) $r->percentage,
            ])->values()->all();
    }
}
