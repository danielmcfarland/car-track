<?php

namespace Tests\Feature;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OidcTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://idp.test/realm';

    private \OpenSSLAsymmetricKey $key;

    /** @var array<string, mixed> Claims to override in the ID token. */
    private array $claims = [];

    private string $nonce = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = $this->newKey();
        config([
            'app.url' => 'https://cars.test',
            'services.oidc.issuer' => self::ISSUER,
            'services.oidc.client_id' => 'client',
            'services.oidc.client_secret' => 'secret',
            'services.oidc.allowed_emails' => [],
        ]);
    }

    private function newKey(): \OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    private function fakeProvider(?\OpenSSLAsymmetricKey $signingKey = null): void
    {
        $rsa = openssl_pkey_get_details($this->key)['rsa'];

        Http::preventStrayRequests();
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/auth',
                'token_endpoint' => self::ISSUER.'/token',
                'jwks_uri' => self::ISSUER.'/jwks',
            ]),
            self::ISSUER.'/jwks' => Http::response(['keys' => [[
                'kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig',
                'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
            ]]]),
            self::ISSUER.'/token' => fn () => Http::response([
                'access_token' => 'at',
                'id_token' => JWT::encode([
                    'iss' => self::ISSUER, 'aud' => 'client', 'sub' => 'user-1', 'nonce' => $this->nonce,
                    'exp' => time() + 300, 'name' => 'Ada', 'email' => 'ada@example.com',
                    ...$this->claims,
                ], $signingKey ?? $this->key, 'RS256', 'k1'),
            ]),
        ]);
    }

    private function signIn(): TestResponse
    {
        $location = $this->get('/auth/redirect')->headers->get('Location');
        $this->assertStringStartsWith(self::ISSUER.'/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('https://cars.test/auth/callback', $query['redirect_uri']);
        $this->nonce = $query['nonce'];

        $response = $this->get('/auth/callback?'.http_build_query(['code' => 'abc', 'state' => $query['state']]));

        Http::assertSent(fn (Request $request) => $request->url() !== self::ISSUER.'/token' || (
            $request->hasHeader('Authorization', 'Basic '.base64_encode('client:secret'))
            && JWT::urlsafeB64Encode(hash('sha256', $request['code_verifier'], true)) === $query['code_challenge']
        ));

        return $response;
    }

    public function test_a_user_can_sign_in_and_is_matched_by_subject(): void
    {
        $this->fakeProvider();
        $this->signIn()->assertRedirect('/vehicles');
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        $this->claims = ['email' => 'new@example.com'];
        $this->signIn();
        $this->assertSame('new@example.com', User::sole()->email);
    }

    #[DataProvider('badClaims')]
    public function test_invalid_id_tokens_are_rejected(array $claims): void
    {
        $this->claims = $claims;
        $this->fakeProvider();
        $this->signIn()->assertRedirect('/login')->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public static function badClaims(): array
    {
        return [
            'issuer' => [['iss' => 'https://evil.test']],
            'audience' => [['aud' => 'someone-else']],
            'nonce' => [['nonce' => 'replayed']],
            'expired' => [['exp' => time() - 3600]],
        ];
    }

    public function test_a_token_signed_by_another_key_is_rejected(): void
    {
        $this->fakeProvider($this->newKey());
        $this->signIn()->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_mismatched_state_is_rejected(): void
    {
        $this->fakeProvider();
        $this->get('/auth/redirect');
        $this->get('/auth/callback?code=abc&state=wrong')->assertRedirect('/login');
        $this->get('/auth/callback?code=abc')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_email_allow_list_is_enforced(): void
    {
        $this->fakeProvider();
        config(['services.oidc.allowed_emails' => ['someone@example.com']]);
        $this->signIn();
        $this->assertGuest();

        config(['services.oidc.allowed_emails' => ['ada@example.com']]);
        $this->claims = ['email_verified' => false];
        $this->signIn();
        $this->assertGuest();

        $this->claims = ['email_verified' => true];
        $this->signIn();
        $this->assertAuthenticated();
    }
}
