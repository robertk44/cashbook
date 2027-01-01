<?php

namespace App\Http\Controllers;

use App\Models\CashBox;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    public function home()
    {
        $cashboxes = CashBox::with(['bookings' => function ($query) {
            $query->orderBy('booking_date', 'desc')->orderBy('id', 'desc')->take(20);
        }, 'bookings.category'])->orderBy('name')->get();
        $schoolYearStart = $this->currentSchoolYearStart();
        $outgoings = CashBox::with(['bookings' => function ($query) use ($schoolYearStart) {
            $query->where('booking_date', '>=', $schoolYearStart);
        }, 'bookings.category'])
            ->get()
            ->mapWithKeys(function ($cashBox) {
                // Gruppiere alle Bookings dieser CashBox nach category_id
                $groupedByCategory = $cashBox->bookings
                    ->filter(fn($booking) => $booking->category_id !== null)
                    ->groupBy('category_id')
                    ->map(fn($bookings) => $bookings->sum('amount'));

                return [
                    $cashBox->id => $groupedByCategory->toArray()
                ];
            })
            ->toArray();
        $categories = Category::all()
            ->keyBy('id')
            ->map(fn($category) => $category->toArray())
            ->toArray();
        return view('home', [
            'cashboxes' => $cashboxes,
            'categories' => $categories,
            'outgoings' => $outgoings,
        ]);
    }

    private function currentSchoolYearStart(): \Carbon\Carbon
    {
        $now = now();
        $year = $now->month >= 9 ? $now->year : $now->year - 1;

        return \Carbon\Carbon::create($year, 9, 1)->startOfDay();
    }

    public function showRegistrationForm()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
        ]);

        $user = User::create([
            'email' => $request->email,
            'password' => bcrypt($request->password),
        ]);

        Auth::login($user);

        return redirect()->route('home');
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string',
            'password' => 'required|string',
        ]);
        $remember = $request->filled('remember');

        // max. 5 Fehlversuche pro Minute je E-Mail und IP
        $throttleKey = 'login:' . sha1(Str::lower($credentials['email']) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors([
                'email' => 'Zu viele Anmeldeversuche. Bitte in ' . RateLimiter::availableIn($throttleKey) . ' Sekunden erneut versuchen.',
            ])->onlyInput('email');
        }

        if (Auth::attempt($credentials, $remember)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            return redirect()->intended(route('home'));
        }

        RateLimiter::hit($throttleKey);

        return back()->withErrors([
            'email' => 'Die angegebenen Anmeldeinformationen sind ungültig.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }
}
