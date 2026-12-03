<?php

namespace App\Providers;

use App\Models\UserCredential;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Support\Facades\Hash;

class CredentialUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials)
    {
        if (empty($credentials['email'])) {
            return null;
        }

        return UserCredential::with('user')
            ->where('email', $credentials['email'])
            ->first()
            ?->user;
    }

    public function retrieveByToken($identifier, $token)
    {
        $credential = UserCredential::with('user')
            ->where('user_id', $identifier)
            ->first();

        if (!$credential || !$credential->remember_token) {
            return null;
        }

        return hash_equals($credential->remember_token, $token)
            ? $credential->user
            : null;
    }

    public function updateRememberToken(UserContract $user, $token)
    {
        if ($user->credential) {
            $user->credential->forceFill(['remember_token' => $token])->save();
        }
    }

    public function validateCredentials(UserContract $user, array $credentials)
    {
        $plain = $credentials['password'] ?? '';
        $hashed = $user->credential?->password;

        return $hashed && Hash::check($plain, $hashed);
    }
}