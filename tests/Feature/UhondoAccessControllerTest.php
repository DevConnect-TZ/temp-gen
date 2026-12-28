<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\Page;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UhondoAccessControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createTransaction(string $status): Transaction
    {
        $page = Page::create([
            'title' => 'Zetu Gallery',
            'slug' => 'zetu-gallery',
            'template' => 'template8',
            'price' => 1000,
            'is_active' => true,
        ]);

        return Transaction::create([
            'page_id' => $page->id,
            'buyer_email' => 'buyer@example.com',
            'buyer_name' => 'Buyer',
            'buyer_phone' => '255695123456',
            'amount' => 1000,
            'currency' => 'TZS',
            'gateway' => 'sonicpesa',
            'payment_status' => $status,
            'order_id' => 'order_'.$status,
        ]);
    }

    public function test_completed_payment_redirects_to_uhondo_site_with_access_token_by_default(): void
    {
        $transaction = $this->createTransaction('completed');

        $response = $this->postJson('/api/uhondo-access/create', [
            'transaction_id' => (string) $transaction->id,
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $this->assertStringStartsWith('https://uhondo.site?access=', $response->json('access_url'));
    }

    public function test_access_token_from_redirect_is_accepted_by_verify(): void
    {
        $transaction = $this->createTransaction('completed');

        $accessUrl = $this->postJson('/api/uhondo-access/create', [
            'transaction_id' => (string) $transaction->id,
        ])->json('access_url');

        parse_str((string) parse_url($accessUrl, PHP_URL_QUERY), $query);

        $this->getJson('/api/uhondo-access/verify?token='.urlencode($query['access']))
            ->assertOk()
            ->assertJsonPath('allowed', true);
    }

    public function test_saved_uhondo_url_setting_overrides_default_redirect(): void
    {
        AdminSetting::set('uhondo_url', 'https://custom.example.com');
        $transaction = $this->createTransaction('completed');

        $response = $this->postJson('/api/uhondo-access/create', [
            'transaction_id' => (string) $transaction->id,
        ]);

        $response->assertOk();
        $this->assertStringStartsWith('https://custom.example.com?access=', $response->json('access_url'));
    }

    public function test_unpaid_transaction_gets_no_access_url(): void
    {
        $transaction = $this->createTransaction('PENDING');

        $response = $this->postJson('/api/uhondo-access/create', [
            'transaction_id' => (string) $transaction->id,
        ]);

        $response->assertForbidden();
        $response->assertJsonMissingPath('access_url');
        $response->assertJsonPath('redirect_url', 'https://uhondo.site/');
    }

    public function test_settings_page_shows_uhondo_site_as_default_url(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get(route('settings.index'));

        $response->assertOk();
        $response->assertSee('value="https://uhondo.site"', false);
    }
}
