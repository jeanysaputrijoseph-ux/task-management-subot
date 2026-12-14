<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class TabSessionIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_tabs_keep_independent_accounts_through_refresh_and_logout(): void
    {
        config([
            'session.driver' => 'array',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        $accountA = User::factory()->create([
            'name' => 'Account A',
            'email' => 'account-a@example.test',
            'password' => 'correct-password',
        ]);
        $accountB = User::factory()->create([
            'name' => 'Account B',
            'email' => 'account-b@example.test',
            'password' => 'correct-password',
        ]);
        $tabA = 'a'.str_repeat('1', 31);
        $tabB = 'b'.str_repeat('2', 31);
        $cookieJar = [];

        $loginPageA = $this->get(route('login', ['tab_id' => $tabA]))->assertOk();
        $csrfTokenA = $this->csrfToken($loginPageA);
        $this->rememberCookies($cookieJar, $loginPageA);

        Auth::forgetGuards();
        $loginA = $this->withUnencryptedCookies($cookieJar)->post(route('login.store', ['tab_id' => $tabA]), [
            'email' => $accountA->email,
            'password' => 'correct-password',
        ]);
        $loginA->assertRedirect(route('dashboard', ['tab_id' => $tabA]));
        $this->rememberCookies($cookieJar, $loginA);

        Auth::forgetGuards();
        $loginPageB = $this->withUnencryptedCookies($cookieJar)
            ->get(route('login', ['tab_id' => $tabB]))
            ->assertOk();
        $csrfTokenB = $this->csrfToken($loginPageB);
        $this->rememberCookies($cookieJar, $loginPageB);
        $this->assertNotSame($csrfTokenA, $csrfTokenB);

        Auth::forgetGuards();
        $loginB = $this->withUnencryptedCookies($cookieJar)->post(route('login.store', ['tab_id' => $tabB]), [
            'email' => $accountB->email,
            'password' => 'correct-password',
        ]);
        $loginB->assertRedirect(route('dashboard', ['tab_id' => $tabB]));
        $this->rememberCookies($cookieJar, $loginB);

        Auth::forgetGuards();
        $this->withUnencryptedCookies($cookieJar)
            ->get(route('dashboard', ['tab_id' => $tabA]))
            ->assertOk()
            ->assertSee('<strong>Account A</strong>', false)
            ->assertDontSee('<strong>Account B</strong>', false);

        Auth::forgetGuards();
        $this->withUnencryptedCookies($cookieJar)
            ->get(route('dashboard', ['tab_id' => $tabB]))
            ->assertOk()
            ->assertSee('<strong>Account B</strong>', false)
            ->assertDontSee('<strong>Account A</strong>', false);

        Auth::forgetGuards();
        $logoutA = $this->withUnencryptedCookies($cookieJar)
            ->post(route('logout', ['tab_id' => $tabA]));
        $logoutA->assertRedirect(route('login', ['tab_id' => $tabA]));
        $this->rememberCookies($cookieJar, $logoutA);

        Auth::forgetGuards();
        $this->withUnencryptedCookies($cookieJar)
            ->get(route('dashboard', ['tab_id' => $tabA]))
            ->assertRedirect(route('login', ['tab_id' => $tabA]));

        Auth::forgetGuards();
        $this->withUnencryptedCookies($cookieJar)
            ->get(route('dashboard', ['tab_id' => $tabB]))
            ->assertOk()
            ->assertSee('<strong>Account B</strong>', false);
    }

    public function test_tab_identifier_alone_does_not_authenticate_a_user(): void
    {
        config(['session.driver' => 'array']);

        $account = User::factory()->create([
            'email' => 'identifier-only@example.test',
            'password' => 'correct-password',
        ]);
        $tabId = 'c'.str_repeat('3', 31);

        $this->get(route('login', ['tab_id' => $tabId]))->assertOk();
        Auth::forgetGuards();
        $this->post(route('login.store', ['tab_id' => $tabId]), [
            'email' => $account->email,
            'password' => 'correct-password',
        ])->assertRedirect(route('dashboard', ['tab_id' => $tabId]));

        Auth::forgetGuards();
        $this->get(route('dashboard', ['tab_id' => $tabId]))
            ->assertRedirect(route('login', ['tab_id' => $tabId]));
    }

    public function test_new_tabs_receive_a_fresh_random_identifier_and_secure_session_cookie(): void
    {
        config([
            'session.driver' => 'array',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        $firstTab = $this->get(route('login'))->assertOk();
        $firstTabId = $this->tabId($firstTab);
        $firstCookieName = $this->sessionCookieName($firstTabId);
        $firstCookie = $firstTab->getCookie($firstCookieName);

        $this->assertInstanceOf(Cookie::class, $firstCookie);
        $this->assertTrue($firstCookie->isHttpOnly());
        $this->assertTrue($firstCookie->isSecure());
        $this->assertSame('lax', $firstCookie->getSameSite());
        $firstTab->assertHeader('Referrer-Policy', 'same-origin');

        $secondTab = $this->withUnencryptedCookie($firstCookieName, $firstCookie->getValue())
            ->get(route('login'))
            ->assertOk();
        $secondTabId = $this->tabId($secondTab);

        $this->assertNotSame($firstTabId, $secondTabId);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $firstTabId);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $secondTabId);
        $this->assertNotSame(
            $firstCookieName,
            $this->sessionCookieName($secondTabId),
        );
    }

    public function test_malformed_tab_identifier_is_rejected(): void
    {
        $this->get(route('login', ['tab_id' => 'not-a-random-tab-id']))
            ->assertStatus(400)
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    private function csrfToken(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/<meta name="csrf-token" content="([^"]+)"/', $response->getContent(), $matches));

        return $matches[1];
    }

    private function tabId(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/<meta name="tab-session-id" content="([a-f0-9]{32})"/', $response->getContent(), $matches));

        return $matches[1];
    }

    private function sessionCookieName(string $tabId): string
    {
        return config('session.cookie').'-tab-'.hash('sha256', $tabId);
    }

    /**
     * @param  array<string, string>  $cookieJar
     */
    private function rememberCookies(array &$cookieJar, TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $cookieJar[$cookie->getName()] = $cookie->getValue();
        }
    }
}
