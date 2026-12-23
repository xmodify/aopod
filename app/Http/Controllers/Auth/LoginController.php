<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
      // แสดงหน้า Login
    public function showLoginForm()
    {
        return view('auth.login');
    }

    // ตรวจสอบและเข้าสู่ระบบ
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required','email'],
            'password' => ['required'],
        ]);

        // Per-email + IP rate limiting to mitigate distributed brute-force attempts
        $throttleKey = 'login:' . mb_strtolower(trim($credentials['email'])) . '|' . $request->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = \Illuminate\Support\Facades\RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'email' => "พยายามเข้าสู่ระบบผิดพลาดหลายครั้ง กรุณารออีก {$seconds} วินาที",
            ])->onlyInput('email');
        }

        if (Auth::guard('web')->attempt($credentials)) {
            \Illuminate\Support\Facades\RateLimiter::clear($throttleKey);
            $user = Auth::guard('web')->user();

            if (!$user || !$user->isActive()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'บัญชีผู้ใช้นี้ถูกระงับการใช้งาน กรุณาติดต่อผู้ดูแลระบบ',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();

            $mophAlertActive = \App\Models\MainSetting::get('moph_alert_active', config('moph.alert.active', 'N'));

            if ($mophAlertActive === 'Y') {
                session(['moph_alert_2fa_verified' => false]);
                return redirect()->route('auth.2fa.index');
            }

            session(['moph_alert_2fa_verified' => true]);
            return redirect()->intended(route('manage.index'));
        }

        \Illuminate\Support\Facades\RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง',
        ])->onlyInput('email');
    }

    // ออกจากระบบ
    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(url('/'));
    }

    // เปลี่ยนรหัสผ่าน
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'new_password' => ['required', 'min:8', 'confirmed'],
        ], [
            'current_password.current_password' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง',
            'new_password.min' => 'รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 8 ตัวอักษร',
            'new_password.confirmed' => 'การยืนยันรหัสผ่านใหม่ไม่ตรงกัน',
        ]);

        $user = Auth::guard('web')->user();
        if ($user) {
            $newHash = \Illuminate\Support\Facades\Hash::make($request->new_password);
            \App\Models\User::where('id', $user->getAuthIdentifier())->update(['password' => $newHash]);

            $currentSessionId = $request->session()->getId();
            $request->session()->regenerate();

            if (config('session.driver') === 'database') {
                try {
                    \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))
                        ->where('user_id', $user->getAuthIdentifier())
                        ->where('id', '!=', $currentSessionId)
                        ->delete();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to revoke other sessions on password change.');
                }
            }

            return back()->with('success', 'เปลี่ยนรหัสผ่านสำเร็จแล้ว');
        }

        return back()->with('error', 'ไม่สามารถเปลี่ยนรหัสผ่านได้');
    }
}
