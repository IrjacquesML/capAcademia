<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\CourseCertificateService;
use App\Services\MeritCertificateService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CertificateController extends Controller
{
    public function index(Request $request, CourseCertificateService $certificates): View
    {
        $courses = $certificates->coursesForStudent($request->user());

        return view('certificates.index', compact('courses'));
    }

    public function show(
        Request $request,
        Course $course,
        CourseCertificateService $certificates,
        MeritCertificateService $merit,
    ): View {
        abort_unless($request->user()->can('view', $course), 404);
        abort_unless($certificates->coursesForStudent($request->user())
            ->contains(fn (Course $available): bool => $available->is($course) && $available->certificate_eligible), 404);

        $course->load(['faculty:id,name', 'option:id,name', 'promotion:id,name']);
        $user = $request->user();

        @set_time_limit(120);
        $certificate = $merit->forStudent($user, $course);
        $issuedAt = $certificate['issued_at'];

        return view('certificates.show', compact('course', 'user', 'issuedAt', 'certificate'));
    }
}
