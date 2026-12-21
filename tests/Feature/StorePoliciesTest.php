<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Settings > Ecommerce > Policies: saved in the admin, listed in
 * /appearance for the footer and served by /policies/{slug}.
 */
class StorePoliciesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
    }

    public function test_no_policies_by_default(): void
    {
        $this->getJson('/api/v1/customer/appearance')
            ->assertOk()
            ->assertJsonPath('data.policies', []);

        $this->getJson('/api/v1/customer/policies/return-policy')->assertNotFound();
    }

    public function test_admin_saves_policies_and_storefront_reads_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.settings.ecommerce.policies.update'), [
                'policies' => [
                    'return-policy' => ['title' => '', 'content' => "## Returns\r\n\r\n- 7 days"],
                    'privacy-policy' => ['title' => 'Privacy', 'content' => 'We keep your data safe.'],
                    'shipping-policy' => ['title' => 'Unused title', 'content' => '   '],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->getJson('/api/v1/customer/appearance')
            ->assertOk()
            ->assertJsonPath('data.policies', [
                ['slug' => 'return-policy', 'title' => 'Return & Refund Policy'],
                ['slug' => 'privacy-policy', 'title' => 'Privacy'],
            ]);

        $this->getJson('/api/v1/customer/policies/return-policy')
            ->assertOk()
            ->assertJsonPath('data.content', "## Returns\n\n- 7 days")
            ->assertJsonPath('data.updated_at', now()->toDateString());

        // Blank text = hidden, and unknown slugs are not served.
        $this->getJson('/api/v1/customer/policies/shipping-policy')->assertNotFound();
        $this->getJson('/api/v1/customer/policies/about-us')->assertNotFound();
    }

    public function test_unchanged_text_keeps_its_date(): void
    {
        Setting::set('policy_terms_content', 'Same text');
        Setting::set('policy_terms_updated_at', '2026-01-01');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.policies.update'), [
            'policies' => ['terms' => ['title' => '', 'content' => 'Same text']],
        ]);

        $this->getJson('/api/v1/customer/policies/terms')->assertJsonPath('data.updated_at', '2026-01-01');
    }

    public function test_admin_page_renders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.settings.ecommerce.policies'))
            ->assertOk()
            ->assertSee('Return &amp; Refund Policy', false)
            ->assertSee('/privacy-policy');
    }
}
