<?php

namespace App\Http\Controllers;

use App\Auth\EmailRegistrar;
use App\Auth\GoogleAccountLinker;
use App\Auth\GoogleIdTokenVerifier;
use App\Auth\PasswordChanger;
use App\Auth\VerificationLink;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Requests\GoogleLoginRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResendVerificationRequest;
use App\Http\Requests\VerifyEmailRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(
        private readonly EmailRegistrar $registrar,
        private readonly VerificationLink $verificationLink,
        private readonly PasswordChanger $passwordChanger,
    ) {}

    public function google(GoogleLoginRequest $request, GoogleIdTokenVerifier $verifier, GoogleAccountLinker $linker): JsonResponse
    {
        $this->requireSession($request);

        Auth::guard('web')->login($linker->resolve($verifier->verify($request->validated('id_token'))));

        return $this->loggedIn($request);
    }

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

    public function register(RegisterRequest $request): JsonResponse
    {
        $this->requireSession($request);

        $user = $this->registrar->register($request->validated());

        if (! config('orbie.email_verification', true)) {
            Auth::guard('web')->login($user);

            return $this->loggedIn($request, 201);
        }

        $this->registrar->sendRegistrationMail($user);

        return response()->json([
            'message' => 'Jika email terdaftar, kami sudah mengirim email ke alamat tersebut. Cek kotak masuk kamu.',
        ], 202);
    }

    public function resendVerification(ResendVerificationRequest $request): JsonResponse
    {
        $this->requireSession($request);

        $this->registrar->resendVerification($request->validated('email'));

        return response()->json([
            'message' => 'Jika email terdaftar, kami sudah mengirim email ke alamat tersebut. Cek kotak masuk kamu.',
        ], 202);
    }

    public function verifyEmail(VerifyEmailRequest $request, string $id, string $hash): JsonResponse
    {
        $this->requireSession($request);

        $user = $this->verificationLink->resolve($request, $id, $hash);

        if (! Hash::check($request->validated('password'), (string) $user->password)) {
            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
            $user->save();
        }

        Auth::guard('web')->login($user);

        return $this->loggedIn($request);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $this->requireSession($request);

        $data = $request->validated();
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! is_string($user->password) || ! Hash::check($data['password'], $user->password)) {
            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        if ($user->email_verified_at === null && config('orbie.email_verification', true)) {
            throw new ApiException(ErrorCode::EmailNotVerified);
        }

        Auth::guard('web')->login($user);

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

    private function loggedIn(Request $request, int $status = 200): JsonResponse
    {
        $request->session()->regenerate();

        return response()->json(['user' => new UserResource(Auth::guard('web')->user())], $status);
    }

    private function requireSession(Request $request): void
    {
        if (! $request->hasSession()) {
            throw new ApiException(ErrorCode::StatefulOriginRequired);
        }
    }
}
