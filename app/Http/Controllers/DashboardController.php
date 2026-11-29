<?php

namespace App\Http\Controllers;

use App\Services\AppWorkspace;
use App\Services\TodayBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\TwoFactorAuthenticationProvider;

class DashboardController extends Controller
{
    /**
     * "Hari Ini": the person's own tasks, the coming week and their events. Open to everyone
     * who signs in; it only shows what the person may see. Phones are sent to the app.
     */
    public function index(Request $request, TodayBoard $board, AppWorkspace $workspace): View|RedirectResponse
    {
        if ($workspace->shouldOpenApp($request)) {
            return redirect()->route('app.home');
        }

        return view('dashboard', ['board' => $board->build($request->user())]);
    }

    public function mfa()
    {
        return view('mfa');
    }

    public function twoFaChallenge()
    {
        return view('auth.verify-2fa');
    }

    public function confirm2fA(Request $request, TwoFactorAuthenticationProvider $provider)
    {
        $user = Auth::user();
        $code = $request->input('code');

        if ($provider->verify(decrypt($user->two_factor_secret), $code)) {
            session(['2fa_verified_at' => now()]);

            return redirect()->intended();
        }

        return back()->withErrors(['code' => 'Wrong OTP Code']);
    }
}
