<?php

namespace App\Support\Tools;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Preserves /tools catalogue URL (page, filters) when opening tools and returning via Back to Tools.
 */
final class ToolsCatalogReturn
{
    public const PARAM = 'from_tools';

    public const CATALOG_FRAGMENT = 'yk-tools-catalog';

    /**
     * Relative request URI for the current tools catalogue listing, or null when not on a catalogue page.
     */
    public static function captureFromRequest(Request $request): ?string
    {
        if (! self::requestIsCatalogue($request)) {
            return null;
        }

        $relative = $request->getRequestUri();
        if (! self::isValidCatalogueRelative($relative)) {
            return null;
        }

        return $relative;
    }

    /**
     * Href for “Back to Tools” — validated catalogue context or default /tools.
     */
    public static function backHref(Request $request): string
    {
        $raw = $request->query(self::PARAM);
        if (! is_string($raw) || $raw === '') {
            return route('tools.index').'#'.self::CATALOG_FRAGMENT;
        }

        $decoded = rawurldecode($raw);
        if (! self::isValidCatalogueRelative($decoded)) {
            return route('tools.index').'#'.self::CATALOG_FRAGMENT;
        }

        $path = strtok($decoded, '#') ?: $decoded;
        if (! str_contains($decoded, '#')) {
            $decoded = $path.'#'.self::CATALOG_FRAGMENT;
        }

        return $decoded;
    }

    /**
     * @return array<string, string>
     */
    public static function queryBag(Request $request): array
    {
        $raw = $request->query(self::PARAM);
        if (! is_string($raw) || $raw === '' || ! self::isValidCatalogueRelative(rawurldecode($raw))) {
            return [];
        }

        return [self::PARAM => $raw];
    }

    public static function appendToUrl(string $url, ?string $catalogRelative): string
    {
        if ($catalogRelative === null || $catalogRelative === '') {
            return $url;
        }

        if (! self::isValidCatalogueRelative($catalogRelative)) {
            return $url;
        }

        return self::mergeQuery($url, [self::PARAM => $catalogRelative]);
    }

    public static function mergeQuery(string $url, array $extraQuery): string
    {
        if ($extraQuery === []) {
            return $url;
        }

        $fragment = '';
        if (str_contains($url, '#')) {
            [$url, $fragment] = explode('#', $url, 2);
            $fragment = '#'.$fragment;
        }

        $parsed = parse_url($url);
        $query = [];
        if (! empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }
        foreach ($extraQuery as $key => $value) {
            $query[$key] = $value;
        }

        $scheme = isset($parsed['scheme']) ? $parsed['scheme'].'://' : '';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $user = $parsed['user'] ?? '';
        $pass = isset($parsed['pass']) ? ':'.$parsed['pass'] : '';
        $pass = ($user || $pass) ? "$pass@" : '';
        $path = $parsed['path'] ?? '';

        $built = $scheme.$user.$pass.$host.$port.$path;
        $qs = http_build_query($query);
        if ($qs !== '') {
            $built .= '?'.$qs;
        }

        return $built.$fragment;
    }

    public static function preserveOnRedirectTarget(string $targetUrl, Request $request): string
    {
        $bag = self::queryBag($request);
        if ($bag === []) {
            return $targetUrl;
        }

        return self::mergeQuery($targetUrl, $bag);
    }

    public static function requestIsCatalogue(Request $request): bool
    {
        if ($request->routeIs('tools.index')) {
            return true;
        }

        return $request->routeIs('professionals')
            && (string) $request->query('view') === 'tools';
    }

    public static function isValidCatalogueRelative(string $relative): bool
    {
        $relative = trim($relative);
        if ($relative === '' || ! str_starts_with($relative, '/') || str_starts_with($relative, '//')) {
            return false;
        }

        $pathQuery = strtok($relative, '#') ?: $relative;
        $path = parse_url($pathQuery, PHP_URL_PATH) ?? '';
        if ($path === '' || $path === false) {
            return false;
        }

        $path = rtrim($path, '/') ?: '/';
        $toolsPath = rtrim(parse_url(route('tools.index'), PHP_URL_PATH) ?: '', '/') ?: '/';
        if ($path === $toolsPath) {
            return true;
        }

        $professionalsPath = rtrim(parse_url(route('professionals'), PHP_URL_PATH) ?: '', '/') ?: '/';
        if ($path !== $professionalsPath) {
            return false;
        }

        $query = parse_url($pathQuery, PHP_URL_QUERY);
        $params = [];
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
        }

        return (string) Arr::get($params, 'view') === 'tools';
    }
}