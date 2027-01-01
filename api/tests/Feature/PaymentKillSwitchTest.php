<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\RazorpayService;
use Database\Seeders\DefaultSettingsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The business takes no online payments. With the server switch
 * (PAYMENTS_ENABLED) off, no path may reach Razorpay or Google Play, even
 * when the database toggle still says "true" (as production did).
 */
class PaymentKillSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
        $this->seed(DefaultSettingsSeeder::class);

        config(['payments.enabled' => false]);
        // The stale production state: toggle on in the database.
        Setting::updateOrCreate(['key' => 'payment_gateway_enabled'], ['value' => 'true']);

        // Any call to Razorpay is a failure of this test.
        $this->mock(RazorpayService::class, function ($mock) {
            $mock->shouldNotReceive('createOrder');
        });
    }

    private function student(): User
    {
        $user = User::factory()->create();
        $user->assignRole('student');

        return $user;
    }

    public function test_product_checkout_is_refused_without_calling_razorpay(): void
    {
        $product = Product::create([
            'title' => 'Paid series', 'slug' => 'paid-series-' . uniqid(),
            'type' => Product::TYPE_TEST_SERIES, 'exam_category' => 'SSC', 'price_paise' => 49900, 'is_published' => true,
        ]);

        $this->actingAs($this->student())
            ->postJson('/api/student/checkout/product/create-order', ['product_id' => $product->id])
            ->assertStatus(403);
    }

    public function test_batch_checkout_is_refused(): void
    {
        $this->actingAs($this->student())
            ->postJson('/api/student/checkout/create-order', ['batch_id' => 1])
            ->assertStatus(403);
    }

    public function test_google_play_purchase_is_not_verified(): void
    {
        $this->actingAs($this->student())
            ->postJson('/api/student/checkout/google-play/verify', [
                'product_id' => 'any', 'purchase_token' => 'tok',
            ])
            ->assertStatus(503);
    }

    public function test_razorpay_webhook_is_refused(): void
    {
        $this->postJson('/api/webhooks/razorpay', ['event' => 'payment.captured'])
            ->assertStatus(503);
    }

    public function test_apps_are_told_payments_are_off(): void
    {
        $this->getJson('/api/settings/public')
            ->assertOk()
            ->assertJsonPath('settings.payment_gateway_enabled', false);
    }

    public function test_super_admin_cannot_switch_payments_on(): void
    {
        Setting::where('key', 'payment_gateway_enabled')->update(['value' => 'false']);
        $admin = User::where('email', 'thevinstitution@gmail.com')->first();
        $admin->update(['google2fa_enabled' => true, 'google2fa_secret' => '5SOPMH6I26QGPM4U']);

        $this->actingAs($admin)->withSession(['2fa_verified' => true])
            ->putJson('/api/super-admin/settings', ['settings' => ['payment_gateway_enabled' => 'true']])
            ->assertStatus(422);

        $this->assertSame('false', Setting::where('key', 'payment_gateway_enabled')->value('value'));
    }

    public function test_webhook_with_empty_secret_is_never_trusted(): void
    {
        config(['payments.enabled' => true, 'razorpay.webhook_secret' => '']);
        $this->app->forgetInstance(RazorpayService::class); // the real check, not the mock
        $body = json_encode(['event' => 'payment.captured']);
        $forged = hash_hmac('sha256', $body, '');

        $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $forged,
        ], $body)->assertStatus(400);
    }

    public function test_array_phone_on_otp_send_is_not_a_server_error(): void
    {
        $response = $this->actingAs($this->student())
            ->postJson('/api/otp/send', ['phone' => ['9999999999']]);

        $this->assertLessThan(500, $response->status());
    }
}
