<?php

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = false;

    protected array $rules = [
        'email' => 'required|email|max:150',
        'password' => 'required|string|max:200',
    ];

    public function login()
    {
        $this->validate();

        $normalizedEmail = Str::lower(trim($this->email));
        $throttleKey = Str::transliterate($normalizedEmail . '|' . request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            AuditLog::create([
                'user_id' => null,
                'action' => 'auth.lockout',
                'subject_type' => null,
                'subject_id' => null,
                'description' => "Login throttled for {$normalizedEmail} from IP " . request()->ip(),
                'created_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'email' => "බොහෝ වැරදි පිවිසුම් උත්සාහයන්. කරුණාකර තත්පර {$seconds} කින් නැවත උත්සාහ කරන්න.",
            ]);
        }

        if (!Auth::attempt(['email' => $normalizedEmail, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => __('The provided credentials do not match our records.'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();
        session()->regenerateToken();

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'auth.login',
            'subject_type' => null,
            'subject_id' => null,
            'description' => 'User logged in from IP ' . request()->ip(),
            'created_at' => now(),
        ]);

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login')->layout('layouts.guest');
    }
}
