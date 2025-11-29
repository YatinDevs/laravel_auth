<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class SanctumCookieAuth
{
    public function handle(Request $request, Closure $next): Response
    {
       

        // Check if user is already authenticated
        if ($request->user()) {
            return $next($request);
        }

        $user = null;
        $tokenRefreshed = false;

        // Method 1: Check Access Token Cookie
        if ($accessToken = $request->cookie('access_token')) {
            $token = PersonalAccessToken::findToken($accessToken);
            
            if ($token) {
                if ($this->isTokenValid($token)) {
                    $user = $token->tokenable;
                    auth()->setUser($user);
                } 
            } 
        }

        // Method 2: Try to refresh using refresh token
        if (!$user && ($refreshToken = $request->cookie('refresh_token'))) {
            $user = $this->attemptTokenRefresh($refreshToken);
            if ($user) {
                auth()->setUser($user);
                $tokenRefreshed = true;
            } 
        }

        // Process the request
        $response = $next($request);

        // If token was refreshed, set the new access token cookie
        if ($tokenRefreshed && isset($user->newAccessToken)) {
            $response = $this->addTokenCookie($response, $user->newAccessToken);
        }


        return $response;
    }

    private function isTokenValid($token): bool
    {
        if (!$token) {
            return false;
        }
        
        // Check if token has expired
        if ($token->expires_at && $token->expires_at->isPast()) {
            return false;
        }
        
        return true;
    }

    private function attemptTokenRefresh($refreshToken)
    {
        try {
            $token = PersonalAccessToken::findToken($refreshToken);
            
            if (!$token) {
                return null;
            }

            if (!$token->can('refresh')) {
                return null;
            }

            $user = $token->tokenable;

            // Check if refresh token is expired
            if ($token->expires_at && $token->expires_at->isPast()) {
                $token->delete();
                return null;
            }

            // Revoke old access tokens
            $user->tokens()->where('name', 'access_token')->delete();

            // Create new access token
            $newAccessToken = $user->createToken('access_token', ['*'], now()->addMinutes(60))->plainTextToken;

            // Store the new token on the user object temporarily
            $user->newAccessToken = $newAccessToken;


            return $user;

        } catch (\Exception $e) {
            return null;
        }
    }

    private function addTokenCookie($response, $token)
    {
        $isLocal = app()->environment('local');
        
        return $response->cookie(
            'access_token',
            $token,
            60, // 60 minutes
            '/',
            null, // domain - null for localhost
            $isLocal ? false : true, // secure
            true,  // httpOnly
            false,
            $isLocal ? 'lax' : 'none' // sameSite
        );
    }
}