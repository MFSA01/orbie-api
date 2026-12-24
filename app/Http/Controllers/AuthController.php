<?php

namespace App\Http\Controllers;

use App\Auth\GoogleAccountLinker;
use App\Auth\GoogleIdTokenVerifier;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Requests\GoogleLoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function google(GoogleLoginRequest $request, GoogleIdTokenVerifier $verifier, GoogleAccountLinker $linker): JsonResponse
    {
        $this->requireSession($request);

        Auth::guard('web')->login($linker->resolve($verifier->verify($request->validated('id_token'))));

        return $this->loggedIn($request);
    }

    /**
     * Email login for local work without Google credentials.
     */
    public function devLogin(Request $request): JsonResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $this->requireSession($request);
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['email'] = mb_strtolower($credentials['email']);

        if (! Auth::guard('web')->attempt($credentials)) {
            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        return $this->loggedIn($request);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()),
            'cloudDesignCount' => $request->user()->savedDesigns()->count(),
        ]);
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function loggedIn(Request $request): JsonResponse
    {
        $request->session()->regenerate();

        return response()->json(['user' => new UserResource(Auth::guard('web')->user())]);
    }

    /**
     * Sanctum only starts a session for requests from the configured frontend origins.
     */
    private function requireSession(Request $request): void
    {
        if (! $request->hasSession()) {
            throw new ApiException(ErrorCode::StatefulOriginRequired);
        }
    }
}
