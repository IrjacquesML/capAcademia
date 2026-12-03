<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\AcademicChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register', AcademicChoices::forCascade());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'faculty_id' => ['required', 'exists:faculties,id'],
            'option_id' => [
                'required',
                Rule::exists('options', 'id')->where('faculty_id', $request->input('faculty_id')),
            ],
            'promotion_id' => ['required', 'exists:promotions,id'],
        ]);

        $hasPublishedCourse = AcademicChoices::hasPublishedCourse(
            (int) $data['faculty_id'], (int) $data['option_id'], (int) $data['promotion_id'],
        );

        if (! $hasPublishedCourse) {
            return back()
                ->withInput()
                ->withErrors(['promotion_id' => 'Aucun cours publié ne correspond à cette faculté, cette option et ce niveau.']);
        }

        $user = User::query()->create([
            ...$data,
            'role' => UserRole::Student,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
