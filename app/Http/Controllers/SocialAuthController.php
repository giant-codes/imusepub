<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminSignupNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SocialAuthController extends Controller
{
    private const PROVIDERS = ['google', 'github', 'telegram'];

    public function redirect(Request $request, string $provider, string $mode)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true) && in_array($mode, ['login', 'signup'], true), 404);

        $clientId = (string) config("services.{$provider}.client_id");
        $clientSecret = (string) config("services.{$provider}.client_secret");
        if ($clientId === '' || $clientSecret === '') {
            return redirect(app_url($mode))->with('error', ucfirst($provider).' sign-in needs its OAuth client ID and secret configured first.');
        }

        $state = Str::random(64);
        $verifier = Str::random(96);
        $nonce = Str::random(64);
        $redirectUri = $this->redirectUri($provider);
        $request->session()->put('social_oauth', [
            'provider' => $provider,
            'mode' => $mode,
            'state' => $state,
            'verifier' => $verifier,
            'nonce' => $nonce,
            'redirect_uri' => $redirectUri,
            'started_at' => now()->timestamp,
        ]);

        $query = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'state' => $state,
            'code_challenge' => $this->base64Url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ];

        if ($provider === 'google') {
            $authorizationUrl = 'https://accounts.google.com/o/oauth2/v2/auth';
            $query['scope'] = 'openid email profile';
            $query['nonce'] = $nonce;
            $query['prompt'] = 'select_account';
        } elseif ($provider === 'github') {
            $authorizationUrl = 'https://github.com/login/oauth/authorize';
            $query['scope'] = 'read:user user:email';
        } else {
            $authorizationUrl = 'https://oauth.telegram.org/auth';
            $query['scope'] = 'openid profile';
            $query['nonce'] = $nonce;
        }

        return redirect()->away($authorizationUrl.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request, string $provider)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);
        $flow = $request->session()->pull('social_oauth');
        $mode = is_array($flow) && in_array($flow['mode'] ?? null, ['login', 'signup'], true) ? $flow['mode'] : 'login';

        if (!is_array($flow)
            || ($flow['provider'] ?? null) !== $provider
            || !is_string($flow['state'] ?? null)
            || !is_string($request->query('state'))
            || !hash_equals($flow['state'], $request->query('state'))
            || now()->timestamp - (int) ($flow['started_at'] ?? 0) > 600) {
            return redirect(app_url($mode))->with('error', 'The sign-in session expired. Please try again.');
        }

        if ($request->filled('error') || !$request->filled('code')) {
            return redirect(app_url($mode))->with('error', 'Sign-in was cancelled or declined. You can try again.');
        }

        try {
            $tokens = $this->exchangeCode($provider, (string) $request->query('code'), $flow);
            $identity = $this->identity($provider, $tokens, $flow);
            $result = $this->resolveAccount($provider, $identity, $mode);
        } catch (Throwable $exception) {
            report($exception);

            return redirect(app_url($mode))->with('error', 'We could not verify your '.ucfirst($provider).' account. Please try again.');
        }

        if (!empty($result['needs_signup'])) {
            return redirect(app_url('signup'))->with('status', 'No Dark Quora account is linked to that '.ucfirst($provider).' account yet. Choose '.$provider.' on this page to create one.');
        }
        if (!empty($result['conflict'])) {
            return redirect(app_url($mode))->with('error', 'This email is already connected to a different '.ucfirst($provider).' account. Sign in with your existing method or contact support.');
        }

        /** @var User $user */
        $user = $result['user'];
        if (! empty($result['created']) && $user->email_verified_at) {
            app(AdminSignupNotifier::class)->notifyVerifiedSignup($user);
        }
        Auth::login($user, true);
        $request->session()->regenerate();
        $this->trackSession($request, $user);
        $request->session()->forget('url.intended');

        $status = !empty($result['created']) && $provider === 'telegram'
            ? 'Your Telegram account is ready. Add an email address in Settings if you want email recovery.'
            : (!empty($result['created']) ? 'Your account was created with '.ucfirst($provider).'.' : null);

        return redirect(app_url('dashboard'))->with('status', $status);
    }

    private function exchangeCode(string $provider, string $code, array $flow): array
    {
        $clientId = (string) config("services.{$provider}.client_id");
        $clientSecret = (string) config("services.{$provider}.client_secret");
        $redirectUri = (string) ($flow['redirect_uri'] ?? $this->redirectUri($provider));
        $data = [
            'client_id' => $clientId,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code_verifier' => (string) ($flow['verifier'] ?? ''),
        ];

        if ($provider === 'google') {
            $response = Http::asForm()->acceptJson()->timeout(15)->post('https://oauth2.googleapis.com/token', $data + ['client_secret' => $clientSecret]);
        } elseif ($provider === 'github') {
            $response = Http::asForm()->acceptJson()->timeout(15)->post('https://github.com/login/oauth/access_token', $data + ['client_secret' => $clientSecret]);
        } else {
            $response = Http::asForm()->acceptJson()->withBasicAuth($clientId, $clientSecret)->timeout(15)->post('https://oauth.telegram.org/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'client_id' => $clientId,
                'code_verifier' => (string) ($flow['verifier'] ?? ''),
            ]);
        }

        abort_unless($response->successful() && is_array($response->json()) && !empty($response->json('access_token')), 502, 'Identity provider token exchange failed.');

        return $response->json();
    }

    private function identity(string $provider, array $tokens, array $flow): array
    {
        if ($provider === 'google') {
            $response = Http::withToken((string) $tokens['access_token'])->acceptJson()->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo');
            abort_unless($response->successful(), 502, 'Google profile request failed.');
            $profile = $response->json();
            abort_unless(is_array($profile) && !empty($profile['sub']) && filter_var($profile['email'] ?? null, FILTER_VALIDATE_EMAIL) && filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Google did not return a verified email address.');

            return [
                'id' => (string) $profile['sub'],
                'email' => Str::lower((string) $profile['email']),
                'email_verified' => true,
                'name' => (string) ($profile['name'] ?? $profile['given_name'] ?? ''),
            ];
        }

        if ($provider === 'github') {
            $headers = ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'];
            $userResponse = Http::withToken((string) $tokens['access_token'])->withHeaders($headers)->timeout(15)->get('https://api.github.com/user');
            $emailResponse = Http::withToken((string) $tokens['access_token'])->withHeaders($headers)->timeout(15)->get('https://api.github.com/user/emails');
            abort_unless($userResponse->successful() && $emailResponse->successful(), 502, 'GitHub profile request failed.');
            $profile = $userResponse->json();
            $email = collect($emailResponse->json())->first(fn ($item) => is_array($item) && !empty($item['primary']) && !empty($item['verified']));
            abort_unless(is_array($profile) && !empty($profile['id']) && is_array($email) && filter_var($email['email'] ?? null, FILTER_VALIDATE_EMAIL), 422, 'GitHub did not return a verified primary email address.');

            return [
                'id' => (string) $profile['id'],
                'email' => Str::lower((string) $email['email']),
                'email_verified' => true,
                'name' => (string) ($profile['name'] ?? $profile['login'] ?? ''),
            ];
        }

        $claims = $this->verifyTelegramIdToken((string) ($tokens['id_token'] ?? ''), (string) config('services.telegram.client_id'), (string) ($flow['nonce'] ?? ''));

        return [
            'id' => (string) $claims['sub'],
            'email' => null,
            'email_verified' => false,
            'name' => (string) ($claims['name'] ?? $claims['preferred_username'] ?? ''),
        ];
    }

    private function resolveAccount(string $provider, array $identity, string $mode): array
    {
        $subject = trim((string) ($identity['id'] ?? ''));
        $email = $identity['email'] ?? null;
        abort_unless($subject !== '' && ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL)), 422, 'The identity provider returned incomplete account information.');

        return DB::transaction(function () use ($provider, $subject, $email, $identity, $mode): array {
            $linked = DB::table('social_accounts')->where('provider', $provider)->where('provider_user_id', $subject)->lockForUpdate()->first();
            if ($linked) {
                $user = User::find($linked->user_id);
                abort_unless($user, 404, 'The linked member account no longer exists.');

                return ['user' => $user, 'created' => false];
            }

            $user = $email ? User::where('email', $email)->lockForUpdate()->first() : null;
            if ($user) {
                $otherLink = DB::table('social_accounts')->where('user_id', $user->id)->where('provider', $provider)->lockForUpdate()->exists();
                if ($otherLink) {
                    return ['conflict' => true];
                }
                if (!empty($identity['email_verified']) && (!$user->email_verified_at || $user->signup_source === 'imported')) {
                    $updates = ['email_verified_at' => now()];
                    if ($user->signup_source === 'imported') {
                        $updates['signup_source'] = $provider;
                    }
                    $user->forceFill($updates)->save();
                }
            } else {
                if ($mode === 'login') {
                    return ['needs_signup' => true];
                }
                $attributes = [
                    'username' => $this->uniqueUsername((string) ($identity['name'] ?? ''), $email),
                    'email' => $email,
                    'password' => Str::random(64),
                    'email_verified_at' => !empty($identity['email_verified']) ? now() : null,
                ];
                if (Schema::hasColumn('users', 'signup_source')) {
                    $attributes['signup_source'] = $provider;
                }
                $user = User::create($attributes);
                DB::table('user_profile_details')->insert([
                    'user_id' => $user->id,
                    'country_code' => null,
                    'account_status' => 'active',
                    'country_locked' => false,
                    'updated_at' => now(),
                ]);
            }

            DB::table('social_accounts')->insert([
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_user_id' => $subject,
                'email' => $email,
                'created_at' => now(),
            ]);

            return ['user' => $user, 'created' => !$user->wasRecentlyCreated ? false : true];
        });
    }

    private function uniqueUsername(string $name, ?string $email): string
    {
        $seed = $name !== '' ? $name : (string) Str::before((string) $email, '@');
        $base = Str::ascii($seed);
        $base = preg_replace('/[^A-Za-z0-9_. -]+/', '', $base) ?? '';
        $base = preg_replace('/[ .-]+/', '_', trim($base)) ?? '';
        $base = trim(substr($base, 0, 48), '._-');
        if (strlen($base) < 2) {
            $base = 'member';
        }

        $candidate = $base;
        for ($suffix = 2; User::where('username', $candidate)->exists(); $suffix++) {
            $tail = '_'.$suffix;
            $candidate = substr($base, 0, 50 - strlen($tail)).$tail;
        }

        return $candidate;
    }

    private function verifyTelegramIdToken(string $jwt, string $clientId, string $nonce): array
    {
        $parts = explode('.', $jwt);
        abort_unless(count($parts) === 3 && $clientId !== '', 422, 'Telegram returned an invalid identity token.');
        $header = json_decode($this->base64UrlDecode($parts[0]), true);
        $claims = json_decode($this->base64UrlDecode($parts[1]), true);
        $signature = $this->base64UrlDecode($parts[2]);
        abort_unless(is_array($header) && ($header['alg'] ?? null) === 'RS256' && !empty($header['kid']) && is_array($claims), 422, 'Telegram identity token is not supported.');

        $jwks = Cache::remember('telegram-login-jwks', now()->addHours(6), function (): array {
            $response = Http::acceptJson()->timeout(15)->get('https://oauth.telegram.org/.well-known/jwks.json');
            abort_unless($response->successful() && is_array($response->json('keys')), 502, 'Telegram signing keys could not be loaded.');

            return $response->json('keys');
        });
        $key = collect($jwks)->first(fn ($candidate) => is_array($candidate) && ($candidate['kid'] ?? null) === $header['kid'] && ($candidate['kty'] ?? null) === 'RSA');
        abort_unless(is_array($key) && !empty($key['n']) && !empty($key['e']), 422, 'Telegram signing key was not found.');
        $publicKey = openssl_pkey_get_public($this->rsaJwkPem($key['n'], $key['e']));
        abort_unless($publicKey && openssl_verify($parts[0].'.'.$parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1, 422, 'Telegram identity token signature is invalid.');

        $audiences = (array) ($claims['aud'] ?? []);
        abort_unless(($claims['iss'] ?? null) === 'https://oauth.telegram.org'
            && in_array($clientId, $audiences, true)
            && (int) ($claims['exp'] ?? 0) > now()->timestamp
            && (int) ($claims['iat'] ?? 0) <= now()->addMinute()->timestamp
            && is_string($claims['sub'] ?? null)
            && $nonce !== ''
            && is_string($claims['nonce'] ?? null)
            && hash_equals($nonce, $claims['nonce']), 422, 'Telegram identity token claims are invalid.');

        return $claims;
    }

    private function rsaJwkPem(string $modulus, string $exponent): string
    {
        $modulus = $this->base64UrlDecode($modulus);
        $exponent = $this->base64UrlDecode($exponent);
        if ($modulus !== '' && (ord($modulus[0]) & 0x80)) {
            $modulus = "\0".$modulus;
        }
        if ($exponent !== '' && (ord($exponent[0]) & 0x80)) {
            $exponent = "\0".$exponent;
        }
        $rsaBody = "\x02".$this->derLength(strlen($modulus)).$modulus
            ."\x02".$this->derLength(strlen($exponent)).$exponent;
        $rsaKey = "\x30".$this->derLength(strlen($rsaBody)).$rsaBody;
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        $bitString = "\x03".$this->derLength(strlen($rsaKey) + 1)."\0".$rsaKey;
        $subjectPublicKey = "\x30".$this->derLength(strlen((string) $algorithm) + strlen($bitString)).$algorithm.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($subjectPublicKey), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $encoded = '';
        while ($length > 0) {
            $encoded = chr($length & 0xff).$encoded;
            $length >>= 8;
        }

        return chr(0x80 | strlen($encoded)).$encoded;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        abort_unless($decoded !== false, 422, 'Identity provider returned malformed encoded data.');

        return $decoded;
    }

    private function redirectUri(string $provider): string
    {
        return (string) config("services.{$provider}.redirect_uri") ?: app_url('auth/'.$provider.'/callback');
    }

    private function trackSession(Request $request, User $user): void
    {
        DB::table('user_sessions')->insert([
            'user_id' => $user->id,
            'session_id' => $request->session()->getId(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit($request->userAgent() ?? '', 255, ''),
            'last_active' => now(),
            'expires_at' => now()->addMinutes((int) config('session.lifetime')),
            'created_at' => now(),
        ]);
    }
}
