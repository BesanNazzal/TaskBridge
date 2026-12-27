<?php

namespace App\Http\Controllers\Api;

use App\Models\TrainingApplication;
use Illuminate\Http\JsonResponse;

/**
 * Public check of a training certificate, for universities and employers.
 *   GET /api/certificates/{code}
 * Shows only what is printed on the certificate (no email or phone).
 */
class CertificateController extends ApiController
{
    public function show(string $code): JsonResponse
    {
        $code = strtoupper(trim($code));

        $application = TrainingApplication::where('certificate_code', $code)
            ->where('status', 'completed')
            ->with(['training.company', 'student'])
            ->first();

        if (! $application) {
            return $this->error('No certificate was found with this number. Check the number and try again.', 404);
        }

        return $this->success($application->certificateData() + ['valid' => true]);
    }
}
