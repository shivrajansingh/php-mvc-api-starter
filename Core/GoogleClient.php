<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Minimal Google OAuth 2.0 client (authorization code flow with PKCE).
 * Only the openid, email and profile scopes are requested.
 */
final class GoogleClient
{
    private const AUTHORIZE_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';

    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;

    public function __construct(?string $clientId = null, ?string $clientSecret = null, ?string $redirectUri = null)
    {
        $this->clientId = $clientId ?? (string) config('auth.google.client_id', '');
        $this->clientSecret = $clientSecret ?? (string) config('auth.google.client_secret', '');
        $this->redirectUri = $redirectUri ?? (string) config('auth.google.redirect_uri', '');
    }

    public function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    public function authorizeUrl(string $state, string $codeVerifier): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
        return self::AUTHORIZE_ENDPOINT . '?' . $query;
    }

    /**
     * Exchange the authorization code and return a verified Google profile.
     *
     * @return array{sub: string, email: string, name: string, email_verified: bool}
     */
    public function fetchProfile(string $code, string $codeVerifier): array
    {
        $token = $this->request('POST', self::TOKEN_ENDPOINT, [
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ]);
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Google token response did not include an access token.');
        }

        $userinfo = $this->request('GET', self::USERINFO_ENDPOINT, null, $accessToken);
        $sub = $userinfo['sub'] ?? null;
        $email = isset($userinfo['email']) ? strtolower(trim((string) $userinfo['email'])) : '';
        $verified = filter_var($userinfo['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $name = trim((string) ($userinfo['name'] ?? ''));
        if (!is_string($sub) || $sub === '' || $email === '' || !valid_email($email)) {
            throw new RuntimeException('Google profile is missing required fields.');
        }
        if (!$verified) {
            throw new RuntimeException('Google account email address is not verified.');
        }
        if ($name === '') {
            $name = (string) strstr($email, '@', true);
        }
        return ['sub' => $sub, 'email' => $email, 'name' => $name, 'email_verified' => true];
    }

    private function request(string $method, string $url, ?array $form, ?string $bearer = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP curl extension is required for Google sign-in.');
        }
        $headers = ['Accept: application/json'];
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        $handle = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'PHP-MVC-API-Starter/1.0',
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($form ?? [], '', '&');
        }
        curl_setopt_array($handle, $options);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if (!is_string($body)) {
            throw new RuntimeException('HTTP request to Google failed: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Google returned HTTP ' . $status . '.');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Google returned an invalid JSON response.');
        }
        return $data;
    }
}
