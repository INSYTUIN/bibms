<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    protected function authenticated(Request $request, User $user): ?RedirectResponse
    {
        if ($user->can('access-portal')) {
            $intended = $request->session()->pull('url.intended');
            if (is_string($intended) && str_starts_with($intended, route('portal.evacuations.review').'?')) {
                return redirect()->to($intended);
            }

            return redirect()->route('portal.index');
        }
        if ($user->role === 'pending' && $user->accessRequest()->exists()) {
            $request->session()->forget('url.intended');

            return redirect()->route('resident-access.status');
        }

        return null;
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }
}
