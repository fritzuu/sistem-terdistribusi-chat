<?php

declare(strict_types=1);

namespace Controllers;

use Auth;
use Response;

final class AuthController
{
    public function register(): void
    {
        $body = Response::body();
        $result = Auth::register(
            (string) ($body['username'] ?? ''),
            (string) ($body['email'] ?? ''),
            (string) ($body['nama'] ?? ''),
            (string) ($body['password'] ?? '')
        );
        Response::json($result, 201);
    }

    public function login(): void
    {
        $body = Response::body();
        $result = Auth::login(
            (string) ($body['identifier'] ?? ''),
            (string) ($body['password'] ?? '')
        );
        Response::json($result, 200);
    }

    public function me(): void
    {
        Response::json(['user' => Auth::publicUser(Auth::requireUser())]);
    }

    public function logout(): void
    {
        $token = $this->bearerTokenOrFail();
        Auth::logout($token);
        Response::json(['message' => 'Logout berhasil.']);
    }

    private function bearerTokenOrFail(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strtolower((string) $k) === 'authorization') {
                    $header = (string) $v;
                    break;
                }
            }
        }
        if (preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }
        Response::error('Autentikasi diperlukan.', 401);
    }
}