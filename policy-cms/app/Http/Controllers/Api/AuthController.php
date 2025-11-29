<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], Response::HTTP_BAD_REQUEST);
        }

        
        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'error' => 'Unauthorized. Check your credentials.'
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = User::where('email', $request->email)->firstOrFail();
        
        // Revoke existing tokens
        $user->tokens()->delete();
        
        // Create access token (1 hour)
        $accessToken = $user->createToken('access_token', ['*'], now()->addHour())->plainTextToken;
        
        // Create refresh token (7 days)
        $refreshToken = $user->createToken('refresh_token', ['refresh'], now()->addDays(7))->plainTextToken;

        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];

         $response = response()->json([
        'message' => 'User successfully logged in',
        'user' => $userData,
    ]);

    // FIXED: Cross-origin cookie configuration
    $cookieConfig = [
        'path' => '/',
        'domain' => 'localhost', // Explicitly set to localhost
        'secure' => false, // false for HTTP in development
        'httpOnly' => false, // false to allow JS access (for debugging)
        'raw' => false,
        'sameSite' => 'lax' // or 'none' if issues persist
    ];


    // Set access token cookie
    $accessCookie = cookie(
        'access_token',
        $accessToken,
        60,
        $cookieConfig['path'],
        $cookieConfig['domain'],
        $cookieConfig['secure'],
        $cookieConfig['httpOnly'],
        $cookieConfig['raw'],
        $cookieConfig['sameSite']
    );

    // Set refresh token cookie  
    $refreshCookie = cookie(
        'refresh_token',
        $refreshToken,
        10080,
        $cookieConfig['path'],
        $cookieConfig['domain'],
        $cookieConfig['secure'],
        $cookieConfig['httpOnly'],
        $cookieConfig['raw'],
        $cookieConfig['sameSite']
    );

    return $response->withCookie($accessCookie)->withCookie($refreshCookie);
}

    public function logout(Request $request): JsonResponse
    {
        try {
            
            if ($request->user()) {
                $request->user()->tokens()->delete();
            }

            $response = response()->json([
                'message' => 'User successfully logged out'
            ]);

            // Clear cookies properly
            return $response
                ->withoutCookie('access_token')
                ->withoutCookie('refresh_token');

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Logout failed',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function user(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'error' => 'User not authenticated'
                ], Response::HTTP_UNAUTHORIZED);
            }


            return response()->json([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch user data',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function checkAuth(Request $request): JsonResponse
    {
        try {
            
            $user = $request->user();
            
            // If not authenticated via middleware, try to authenticate via cookies
            if (!$user) {
                $accessToken = $request->cookie('access_token');
                
                if ($accessToken) {
                    $token = PersonalAccessToken::findToken($accessToken);
                    
                    if ($token) {
                        
                        // Check if token is valid and not expired
                        if ($token->expires_at && $token->expires_at->isPast()) {
                        } else {
                            $user = $token->tokenable;
                            Auth::setUser($user);
                        }
                    }
                } 
            }

            if (!$user) {
                return response()->json([
                    'authenticated' => false
                ]);
            }

            return response()->json([
                'authenticated' => true,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'authenticated' => false
            ]);
        }
    }

    /**
     * Get CSRF token for frontend
     */
    public function getCsrfToken(Request $request): JsonResponse
    {
        return response()->json([
            'csrf_token' => csrf_token(),
            'message' => 'CSRF token generated successfully'
        ]);
    }
}