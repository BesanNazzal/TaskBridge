<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A student's application to a training.
 * pending -> accepted -> completed (added to the portfolio), or pending -> rejected.
 * A completed training gets a certificate with a unique number (certificate_code).
 */
class TrainingApplication extends Model
{
    public const STATUSES = ['pending', 'accepted', 'rejected', 'completed'];

    public const STATUS_LABELS = [
        'pending' => 'Waiting for answer',
        'accepted' => 'Accepted',
        'rejected' => 'Not selected',
        'completed' => 'Completed',
    ];

    protected $fillable = ['hidden_by_student', 'training_id', 'student_id', 'cover_letter', 'links', 'status', 'company_note', 'completed_at', 'certificate_code', 'certificate_issued_at'];

    protected function casts(): array
    {
        return [
            'links' => 'array',
            'completed_at' => 'datetime',
            'certificate_issued_at' => 'datetime',
        ];
    }

    /** Every completed training gets its certificate number automatically. */
    protected static function booted(): void
    {
        static::saving(function (TrainingApplication $application) {
            if ($application->status === 'completed' && ! $application->certificate_code) {
                $application->certificate_code = static::newCertificateCode();
                $application->certificate_issued_at = $application->completed_at ?? now();
            }
        });
    }

    /** For example TB-7KQ2-M9XA. Letters and numbers that are easy to read and type. */
    public static function newCertificateCode(): string
    {
        do {
            $code = 'TB-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        } while (static::where('certificate_code', $code)->exists());

        return $code;
    }

    /** The public page where anyone can check the certificate. */
    public function certificateUrl(): ?string
    {
        return $this->certificate_code
            ? rtrim(config('taskbridge.frontend_url'), '/').'/verify/'.$this->certificate_code
            : null;
    }

    /** Everything printed on the certificate and shown on the check page. */
    public function certificateData(): array
    {
        $training = $this->training;
        $student = $this->student;

        return [
            'code' => $this->certificate_code,
            'verify_url' => $this->certificateUrl(),
            'issued_at' => $this->certificate_issued_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'student' => [
                'name' => $student?->fullName(),
                'university' => $student?->university,
                'major' => $student?->major,
            ],
            'training' => [
                'title' => $training?->title,
                'mode' => $training?->modeLabel(),
                'location' => $training?->location,
                'duration_weeks' => $training?->duration_weeks,
                'start_date' => $training?->start_date?->toDateString(),
                'skills' => $training?->skills ?? [],
            ],
            'company' => [
                'name' => $training?->company?->company_name,
                'website' => $training?->company?->company_website,
                'logo_url' => $training?->company?->logoUrl(),
            ],
            'company_note' => $this->company_note,
        ];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }
}
