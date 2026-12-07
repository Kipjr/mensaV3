<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;

use App\Helpers\MSGraphAPI\User as AzureUserInfo;
use App\Helpers\MSGraphAPI\Application as AzureAppInfo;


use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
class LoginController extends Controller
{
    // /*
    // |--------------------------------------------------------------------------
    // | Login Controller
    // |--------------------------------------------------------------------------
    // |
    // | This controller handles authenticating users for the application and
    // | redirecting them to your home screen.
    // |
    // */


    public function login(Request $request){
        if($request->isMethod('get')){
            return view('login');
        }
        if($request->isMethod('post')){
            if(env('APP_ENV') == 'local' && env('APP_OFFLINE')==1 ){
                    $user = User::where('lidnummer', env('APP_DEBUG_USERNAME'))->first();

                    if (!$user) {
                        abort(403);
                    }

                    Auth::login($user, false);
                    $request->session()->regenerate();

                    return redirect(route('home'));
            } else {
            return Socialite::driver('azure')->with([
                'prompt'        => 'select_account',
                'whr'           =>config('services.azure.tenant_domain'),
                'domain_hint'   =>config('services.azure.tenant_domain')
                ])->redirect(route('home'));
            }
        }
    }


    public function callback(Request $request)
    {
        try {
            $azureUser = Socialite::driver('azure')->user();

            $azureUserInfo = new AzureUserInfo();
            $azureUserInfo->getUserInfo($azureUser->token);

            $azureAppInfo = new AzureAppInfo();
            $roles = $azureAppInfo->getAssignedRoles($azureUserInfo->id);

            // An authenticated Entra identity is not sufficient. The user must
            // have the application's isUser role, directly or through a group.
            if (!($roles['isUser'] ?? false)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('error', 'Your account does not have access to this application.');
            }

            if (empty($azureUserInfo->id) || empty($azureUserInfo->employeeNumber) || empty($azureUserInfo->displayName)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('error', 'Your Entra account is missing a required user attribute.');
            }

            User::upsert(
                [[
                    'id' => $azureUserInfo->id,
                    'lidnummer' => $azureUserInfo->employeeNumber,
                    'email' => $azureUserInfo->email,
                    'name' => $azureUserInfo->displayName,
                ]],
                ['id'],
                ['lidnummer', 'email', 'name']
            );

            $user = User::findOrFail($azureUserInfo->id);
            $user->mensa_admin = (bool) ($roles['isAdmin'] ?? false);
            $user->save();

            Auth::login($user);
            $request->session()->regenerate();
        } catch (\Throwable $exception) {
            report($exception);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('error', 'Sign-in failed. Contact the application administrator.');
        }

        return redirect(route('home'));
    }

    public function loginByToken(Request $request, $token)
    {
        $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));

        if (!in_array($request->ip(), $allowedIps, true)) {
            abort(403);
        }

        foreach (config('mensa.service_users.users', []) as $serviceUser) {
            $configuredToken = $serviceUser['token'] ?? null;

            if (!is_string($configuredToken) || $configuredToken === '' || !hash_equals($configuredToken, (string) $token)) {
                continue;
            }

            $user = User::where('lidnummer', $serviceUser['lidnummer'])->first();

            // Never convert an existing Entra user into a service account
            // merely because a configured service identifier collides.
            if ($user && !$user->service_user) {
                abort(403);
            }

            if (!$user) {
                $user = new User();
                $user->lidnummer = $serviceUser['lidnummer'];
            }

            $user->service_user = true;
            $user->mensa_admin = false;
            $user->email = $serviceUser['lidnummer'];
            $user->name = $serviceUser['name'];
            $user->save();

            Auth::login($user, false);
            $request->session()->regenerate();

            return redirect()->route('home');
        }

        abort(404);
    }

    public function logout(){
        if(Auth::check() && !Auth::user()->service_user) {
            Auth::logout();
        }
        return redirect(route('home'));
    }    
    
    public function logoutAzure(Request $request)
    {
        Auth::guard()->logout();
        $request->session()->flush();
        $azureLogoutUrl = Socialite::driver('azure')->getLogoutUrl(route('home'));
        return redirect($azureLogoutUrl);
    }

}
