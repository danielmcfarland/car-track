<?php

namespace App\Services;

use App\Exceptions\OidcException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** OpenID Connect authorization code flow with PKCE. */
class OidcClient
{
    public function authorizationUrl(string $state, string $nonce, string $verifier): string
    {
        $endpoint = $this->metadata()['authorization_endpoint'];

        return $endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.oidc.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => config('services.oidc.scopes'),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * Exchange an authorization code for the verified claims about the user.
     *
     * @return array<string, mixed>
     */
    public function claims(string $code, string $nonce, string $verifier): array
    {
        $metadata = $this->metadata();
        $tokens = $this->exchange($metadata, $code, $verifier);
        $claims = $this->verify($metadata, $tokens['id_token'] ?? '', $nonce);

        // Some providers only release profile claims from the userinfo endpoint.
        if (! isset($claims['email'], $claims['name']) && isset($metadata['userinfo_endpoint'], $tokens['access_token'])) {
            $userinfo = Http::withToken($tokens['access_token'])->acceptJson()->timeout(10)
                ->get($metadata['userinfo_endpoint'])->throw()->json();

            if (($userinfo['sub'] ?? null) !== $claims['sub']) {
                throw new OidcException('The userinfo subject does not match the ID token.');
            }

            $claims += $userinfo;
        }

        return $claims;
    }

    private function redirectUri(): string
    {
        // Built from APP_URL so it always matches what is registered with the provider.
        return rtrim(config('app.url'), '/').route('oidc.callback', absolute: false);
    }

    /** @return array<string, mixed> */
    private function metadata(): array
    {
        $issuer = config('services.oidc.issuer');

        if (! $issuer || ! config('services.oidc.client_id')) {
            throw new OidcException('Set OIDC_ISSUER and OIDC_CLIENT_ID.');
        }

        return Cache::remember("oidc.metadata.$issuer", 3600, function () use ($issuer) {
            $metadata = Http::acceptJson()->timeout(10)
                ->get("$issuer/.well-known/openid-configuration")->throw()->json();

            if (rtrim($metadata['issuer'] ?? '', '/') !== $issuer) {
                throw new OidcException('The discovery document is for a different issuer.');
            }

            return $metadata;
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function exchange(array $metadata, string $code, string $verifier): array
    {
        $id = config('services.oidc.client_id');
        $secret = (string) config('services.oidc.client_secret');
        $methods = $metadata['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'];

        $request = Http::asForm()->acceptJson()->timeout(10);
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'code_verifier' => $verifier,
        ];

        if ($secret !== '' && in_array('client_secret_basic', $methods, true)) {
            $request->withBasicAuth(urlencode($id), urlencode($secret));
        } else {
            $body += array_filter(['client_id' => $id, 'client_secret' => $secret]);
        }

        return $request->post($metadata['token_endpoint'], $body)->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function verify(array $metadata, string $idToken, string $nonce): array
    {
        JWT::$leeway = 60;

        try {
            $claims = JWT::decode($idToken, $this->keys($metadata['jwks_uri']));
        } catch (Throwable) {
            // The provider may have rotated its keys since they were cached.
            $claims = JWT::decode($idToken, $this->keys($metadata['jwks_uri'], fresh: true));
        }

        $claims = json_decode(json_encode($claims), true);
        $audience = (array) ($claims['aud'] ?? []);
        $clientId = config('services.oidc.client_id');

        $valid = ($claims['iss'] ?? null) === $metadata['issuer']
            && in_array($clientId, $audience, true)
            && ($claims['azp'] ?? $clientId) === $clientId
            && isset($claims['exp'])
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== ''
            && hash_equals($nonce, (string) ($claims['nonce'] ?? ''));

        if (! $valid) {
            throw new OidcException('The ID token claims are not valid.');
        }

        return $claims;
    }

    /** @return array<string, Key> */
    private function keys(string $uri, bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget("oidc.jwks.$uri");
        }

        $jwks = Cache::remember("oidc.jwks.$uri", 3600, fn () => Http::acceptJson()->timeout(10)->get($uri)->throw()->json());

        $jwks['keys'] = array_values(array_filter(
            $jwks['keys'] ?? [],
            fn (array $key) => ($key['use'] ?? 'sig') === 'sig' && in_array($key['kty'] ?? '', ['RSA', 'EC', 'OKP'], true),
        ));

        return JWK::parseKeySet($jwks, 'RS256');
    }
}
