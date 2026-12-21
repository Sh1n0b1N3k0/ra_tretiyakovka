<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

final class PublicPageUrl
{
    public static function buildLoginUrl(string $loginPageUrl, string $redirectParam, string $requestUri): string
    {
        $loginPageUrl = self::localUrl($loginPageUrl) ?? '/auth/';
        $redirectParam = preg_match('/^[A-Za-z0-9_.-]+$/', $redirectParam) === 1 ? $redirectParam : 'redirect';
        $requestUri = self::localUrl($requestUri);

        if ($requestUri === null) {
            return $loginPageUrl;
        }

        $fragment = '';
        $fragmentPosition = strpos($loginPageUrl, '#');
        if ($fragmentPosition !== false) {
            $fragment = substr($loginPageUrl, $fragmentPosition);
            $loginPageUrl = substr($loginPageUrl, 0, $fragmentPosition);
        }

        if (self::hasQueryParameter($loginPageUrl, $redirectParam)) {
            return $loginPageUrl . $fragment;
        }

        $separator = match (true) {
            !str_contains($loginPageUrl, '?') => '?',
            str_ends_with($loginPageUrl, '?'), str_ends_with($loginPageUrl, '&') => '',
            default => '&',
        };

        return $loginPageUrl . $separator . $redirectParam . '=' . rawurlencode($requestUri) . $fragment;
    }

    private static function localUrl(string $url): ?string
    {
        if (
            $url === ''
            || !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1
        ) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        return $url;
    }

    private static function hasQueryParameter(string $loginPageUrl, string $redirectParam): bool
    {
        $query = parse_url($loginPageUrl, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return false;
        }

        foreach (explode('&', $query) as $pair) {
            $name = explode('=', $pair, 2)[0];
            if (urldecode($name) === $redirectParam) {
                return true;
            }
        }

        return false;
    }
}
