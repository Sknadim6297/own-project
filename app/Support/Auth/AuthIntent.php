<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;

/**
 * Persist and resolve Customer vs Professional account intent across
 * login ↔ register navigation without trusting it as authorization.
 */
class AuthIntent
{
    public const SESSION_KEY = 'auth.account_role';

    public const CUSTOMER = 'customer';

    public const PROFESSIONAL = 'professional';

    public static function normalize(?string $role): ?string
    {
        $role = strtolower(trim((string) $role));

        return in_array($role, [self::CUSTOMER, self::PROFESSIONAL], true) ? $role : null;
    }

    public static function remember(string $role): void
    {
        $normalized = self::normalize($role);
        if ($normalized !== null) {
            session([self::SESSION_KEY => $normalized]);
        }
    }

    public static function current(): ?string
    {
        return self::normalize(session(self::SESSION_KEY));
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * Resolve role from query/route/session. Query and route defaults win and are remembered.
     */
    public static function resolve(Request $request, ?string $routeDefault = null): string
    {
        $fromQuery = self::normalize($request->query('role'))
            ?? self::normalize($request->query('as'));

        if ($fromQuery !== null) {
            self::remember($fromQuery);

            return $fromQuery;
        }

        if ($routeDefault !== null) {
            $normalized = self::normalize($routeDefault);
            if ($normalized !== null) {
                self::remember($normalized);

                return $normalized;
            }
        }

        if ($request->routeIs('professional.login') || $request->is('professional/login')) {
            self::remember(self::PROFESSIONAL);

            return self::PROFESSIONAL;
        }

        return self::current() ?? self::CUSTOMER;
    }

    public static function loginUrl(string $role): string
    {
        $role = self::normalize($role) ?? self::CUSTOMER;

        if ($role === self::PROFESSIONAL) {
            return route('professional.login');
        }

        return route('login', ['role' => self::CUSTOMER]);
    }

    public static function registerUrl(string $role): string
    {
        $role = self::normalize($role) ?? self::CUSTOMER;

        if ($role === self::PROFESSIONAL) {
            return route('professional.register');
        }

        return route('register', ['as' => self::CUSTOMER]);
    }

    public static function genericRegisterUrl(): string
    {
        return route('register');
    }
}
