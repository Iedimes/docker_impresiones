<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LdapRecord\Container;
use App\Ldap\User as LdapUser;

class LoginController extends Controller
{

    use AuthenticatesUsers;

    protected $redirectTo = '/home';

    public function __construct()
    {
        //$this->middleware('guest')->except('logout');
        //var_dump('hola');
    }

    public function username()
    {
        return config('ldap_auth.usernames.eloquent', 'username');
    }

    protected function validateLogin(Request $request)
    {
        $this->validate($request, [
            $this->username() => 'required|string|max:255',
            'password' => 'required|string',
        ]);
    }

    protected function attemptLogin(Request $request)
    {
        $credentials = $request->only($this->username(), 'password');
        $username = trim($credentials[$this->username()]);
        $password = $credentials['password'];

        try {
            $connection = Container::getConnection('default');
            $ldapUser = null;

            try {
                $ldapUser = $this->findLdapUser($username);
            } catch (\Throwable $e) {
                \Log::warning('LDAP user lookup failed; using the configured bind format.');
            }

            $authUsername = $ldapUser ? $ldapUser->getDn() : $this->formatLdapUsername($username);
            if ($connection->auth()->attempt($authUsername, $password, false)) {
                $user = \App\User::where($this->username(), $username)->first();

                if (!$user) {
                    $user = new \App\User();
                    $user->{$this->username()} = $username;
                    $user->password = '';

                    $this->syncAttributes($user, $username, $ldapUser);
                    $user->save();
                }

                $this->guard()->login($user, true);
                if ($user->hasRole('admin')) { Auth::guard('backpack')->login($user, true); }
                return true;
            }

            \Log::warning('LDAP rejected the login bind.');
        } catch (\Throwable $e) {
            \Log::error("LDAP Error: " . $e->getMessage());
        }

        return false;
    }

    protected function formatLdapUsername(string $username): string
    {
        $usernameFormat = config('ldap.username_format');
        if (!is_string($usernameFormat) || $usernameFormat === '') {
            $usernameFormat = '{username}@muvh';
        }

        if (str_contains($usernameFormat, '{username}')) {
            return str_replace('{username}', $username, $usernameFormat);
        }

        if (str_contains($usernameFormat, '%s')) {
            return sprintf($usernameFormat, $username);
        }

        return $username . $usernameFormat;
    }

    protected function findLdapUser(string $username): ?LdapUser
    {
        $usernames = [$username];
        if (str_contains($username, '\\')) {
            $usernames[] = substr($username, strrpos($username, '\\') + 1);
        }

        $attributes = array_unique([
            'samaccountname',
            'userprincipalname',
            config('ldap.user_attribute', 'samaccountname'),
            'cn',
            'uid',
        ]);

        foreach (array_unique($usernames) as $candidate) {
            foreach ($attributes as $attribute) {
                if (!is_string($attribute) || $attribute === '') {
                    continue;
                }

                $ldapUser = LdapUser::query()->where($attribute, '=', $candidate)->first();
                if ($ldapUser) {
                    return $ldapUser;
                }
            }
        }

        return null;
    }

    protected function syncAttributes(\App\User $user, string $username, ?LdapUser $ldapUser = null): void
    {
        $user->name = $username;
        // The local users table requires an email even when LDAP has none.
        $user->email = filter_var($username, FILTER_VALIDATE_EMAIL)
            ? $username
            : $username . '@ldap.invalid';

        try {
            $ldapUser = $ldapUser ?: $this->findLdapUser($username);
            if ($ldapUser) {
                $user->email = $ldapUser->getFirstAttribute('mail')
                    ?: $ldapUser->getFirstAttribute('userprincipalname')
                    ?: $user->email;
                $user->name = $ldapUser->getFirstAttribute('displayname')
                    ?: $ldapUser->getFirstAttribute('cn')
                    ?: $user->name;
            }
        } catch (\Throwable $e) {
            \Log::error("LDAP Sync Error: " . $e->getMessage());
        }
    }

    // Método auxiliar accedido por AuthenticatesUsers para la respuesta
    // Lo mantenemos vacío o default por ahora ya que attemptLogin maneja el login
}
