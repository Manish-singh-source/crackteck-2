<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Customer;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Sign in with Apple for the Customer App: the identity token is verified against Apple's public keys. */
class AppleLoginController extends CustomerController
{
    public function login(Request $request)
    {
        $data = $this->check($request, [
            'identity_token' => 'required|string',
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
        ]);

        try {
            $keys = Cache::remember('apple-signin-keys', 3600, fn () => Http::timeout(10)->get('https://appleid.apple.com/auth/keys')->throw()->json());
            $claims = JWT::decode($data['identity_token'], JWK::parseKeySet($keys, 'RS256'));
        } catch (\Throwable $e) {
            report($e);
            $this->abortWith('Apple sign in could not be verified.', 401);
        }
        if (($claims->iss ?? '') !== 'https://appleid.apple.com' || ($claims->aud ?? '') !== config('services.apple.bundle_id')) {
            $this->abortWith('Apple sign in could not be verified.', 401);
        }

        $customer = Customer::where('provider', 'apple')->where('provider_id', $claims->sub)->first();
        if (! $customer) {
            // The email inside the verified token is safe to link an existing account with.
            $email = ! empty($claims->email) && filter_var($claims->email_verified ?? false, FILTER_VALIDATE_BOOLEAN) ? $claims->email : null;
            $customer = $email ? Customer::where('email', $email)->first() : null;
            if ($customer) {
                $customer->forceFill(['provider' => 'apple', 'provider_id' => $claims->sub])->save();
            } else {
                $customer = Customer::create([
                    'customer_code' => 'CUS'.now()->format('ymd').strtoupper(Str::random(5)),
                    'first_name' => $data['first_name'] ?? 'Apple',
                    'last_name' => $data['last_name'] ?? 'User',
                    'email' => $email,
                    'provider' => 'apple',
                    'provider_id' => $claims->sub,
                    'source_type' => 'app',
                    'password' => Str::random(32),
                ]);
            }
        }

        return response()->json(['status' => true, 'success' => true, 'message' => 'Login successful', 'token' => auth('customer_api')->login($customer), 'user' => $customer]);
    }
}
