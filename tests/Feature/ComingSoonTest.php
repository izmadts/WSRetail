<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\LaunchSignup;
use App\Models\Setting;
use App\Models\User;
use App\Support\ComingSoon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Settings > Ecommerce > Coming Soon: switch, public API block, waiting list. */
class ComingSoonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
        config(['cache.default' => 'array']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_appearance_api_reports_coming_soon_off_by_default_and_hides_the_preview_key(): void
    {
        $res = $this->getJson('/api/v1/customer/appearance')->assertOk();

        $block = $res->json('data.coming_soon');
        $this->assertFalse($block['enabled']);
        $this->assertSame(hash('sha256', ComingSoon::previewKey()), $block['preview_key_sha256']);
        $this->assertStringNotContainsString(ComingSoon::previewKey(), $res->getContent());
    }

    public function test_admin_turns_coming_soon_on_with_content_and_media(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.settings.ecommerce.coming-soon'))
            ->assertOk()->assertSee('Coming Soon Mode');

        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.coming-soon.update'), [
            'coming_soon_enabled' => '1',
            'coming_soon_title' => 'HerbWish is coming',
            'coming_soon_message' => 'Pure herbal care from Multan.',
            'coming_soon_secondary_text' => 'جلد آ رہا ہے',
            'coming_soon_launch_at' => '2027-01-01T10:00',
            'coming_soon_signups_enabled' => '1',
            'coming_soon_image' => UploadedFile::fake()->image('bg.jpg', 1600, 900),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(ComingSoon::enabled());
        $block = $this->getJson('/api/v1/customer/appearance')->json('data.coming_soon');
        $this->assertTrue($block['enabled']);
        $this->assertSame('HerbWish is coming', $block['title']);
        $this->assertSame('جلد آ رہا ہے', $block['secondary_text']);
        $this->assertStringStartsWith('2027-01-01T10:00:00', $block['launch_at']);
        $this->assertStringContainsString('uploads/coming-soon/image-', $block['image_url']);
        $this->assertNull($block['video_desktop_url']);

        // Removing the image deletes the file and clears the setting.
        $path = public_path(Setting::get('coming_soon_image'));
        $this->assertFileExists($path);
        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.coming-soon.update'), [
            'coming_soon_enabled' => '0',
            'coming_soon_title' => 'HerbWish is coming',
            'remove_coming_soon_image' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist($path);
        $this->assertFalse(ComingSoon::enabled());
        $this->assertNull($this->getJson('/api/v1/customer/appearance')->json('data.coming_soon.image_url'));
    }

    public function test_non_video_file_is_refused_for_the_video_fields(): void
    {
        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.coming-soon.update'), [
            'coming_soon_title' => 'x',
            'coming_soon_video_desktop' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('coming_soon_video_desktop');
    }

    public function test_signups_are_accepted_only_while_coming_soon_is_on_and_deduplicated(): void
    {
        $this->postJson('/api/v1/customer/public/launch-signups', ['phone' => '0300 1234567'])->assertStatus(422);

        Setting::set('coming_soon_enabled', '1');
        $this->postJson('/api/v1/customer/public/launch-signups', ['name' => 'Ayesha', 'phone' => '+92 300 1234567', 'city' => 'Multan'])
            ->assertOk()->assertJsonPath('data.phone', '03001234567');
        $this->postJson('/api/v1/customer/public/launch-signups', ['phone' => '3001234567'])->assertOk();
        $this->postJson('/api/v1/customer/public/launch-signups', ['phone' => '12'])->assertStatus(422);
        $this->postJson('/api/v1/customer/public/launch-signups', ['phone' => 'call me'])->assertStatus(422);

        $this->assertSame(1, LaunchSignup::count());
        $this->assertSame('Ayesha', LaunchSignup::first()->name);

        Setting::set('coming_soon_signups_enabled', '0');
        $this->postJson('/api/v1/customer/public/launch-signups', ['phone' => '03111234567'])->assertStatus(422);
    }

    public function test_admin_exports_and_removes_signups_and_rotates_the_preview_key(): void
    {
        $signup = LaunchSignup::create(['name' => 'Ali', 'phone' => '03001234567', 'city' => 'Lahore']);
        $admin = $this->admin();

        $csv = $this->actingAs($admin)->get(route('admin.settings.ecommerce.coming-soon.signups.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ali,03001234567,Lahore', $csv);

        $old = ComingSoon::previewKey();
        $this->actingAs($admin)->post(route('admin.settings.ecommerce.coming-soon.preview-key'))->assertRedirect();
        $this->assertNotSame($old, ComingSoon::previewKey());

        $this->actingAs($admin)->delete(route('admin.settings.ecommerce.coming-soon.signups.destroy', $signup))->assertRedirect();
        $this->assertSame(0, LaunchSignup::count());
    }
}
