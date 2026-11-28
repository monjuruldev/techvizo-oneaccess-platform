<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use App\Services\SigningService;
use App\Services\WordPressConnectorService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReleaseHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_reset_password_with_a_single_use_token(): void
    {
        Notification::fake();
        $user = User::factory()->create(['is_active' => true, 'two_factor_email_enabled' => true]);
        $token = '';

        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'absent@example.test'])->assertSessionHas('success');
        Notification::assertCount(1);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->get('/reset-password/'.$token.'?'.http_build_query(['email' => $user->email]))
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');

        $input = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewShieldPass234!',
            'password_confirmation' => 'NewShieldPass234!',
        ];
        $this->post('/reset-password', $input)->assertRedirect('/login')->assertSessionHas('success');
        $this->assertTrue(Hash::check($input['password'], $user->fresh()->password));
        $this->assertTrue($user->fresh()->two_factor_email_enabled);
        $this->assertGuest();
        $this->post('/reset-password', $input)->assertSessionHasErrors('email');
    }

    public function test_connector_secret_rotation_requires_same_origin_https(): void
    {
        $signer = app(SigningService::class);
        $originalSecret = $signer->generateSiteSecret();
        $site = Website::query()->create([
            'name' => 'Secure rotation',
            'url' => 'http://rotation.example.test',
            'platform_type' => Website::PLATFORM_WORDPRESS,
            'site_key' => $signer->generateSiteKey(),
            'site_secret' => $originalSecret,
            'connection_status' => Website::STATUS_CONNECTED,
            'is_active' => true,
        ]);
        $service = app(WordPressConnectorService::class);
        $redirect = true;
        Http::fake(function () use (&$redirect) {
            return $redirect
                ? Http::response([], 307, ['Location' => 'http://untrusted.example.test/rotate'])
                : Http::response(['status' => 'rotated']);
        });

        $this->assertFalse($service->rotateSiteSecret($site)['ok']);
        Http::assertNothingSent();
        $site->update(['url' => 'https://rotation.example.test']);

        $this->assertFalse($service->rotateSiteSecret($site)['ok']);
        Http::assertSent(fn (Request $request) => parse_url($request->url(), PHP_URL_HOST) === 'rotation.example.test');
        Http::assertNotSent(fn (Request $request) => parse_url($request->url(), PHP_URL_HOST) !== 'rotation.example.test');
        $this->assertSame($originalSecret, $site->fresh()->site_secret);

        $redirect = false;
        $this->assertTrue($service->rotateSiteSecret($site)['ok']);
        $this->assertNotSame($originalSecret, $site->fresh()->site_secret);
    }

    public function test_first_boot_generates_one_key_per_installation(): void
    {
        $initialize = require base_path('bootstrap/installer-environment.php');
        $workingDirectory = sys_get_temp_dir().'/shieldpass-install-'.Str::random(18);

        try {
            foreach (['first', 'second'] as $installation) {
                $path = $workingDirectory.'/'.$installation;
                File::ensureDirectoryExists($path.'/storage/app');
                File::put($path.'/.env.example', "APP_NAME=ShieldPass\nAPP_KEY=\n");
                $initialize($path);
                $contents = File::get($path.'/.env');
                $this->assertMatchesRegularExpression('/^APP_KEY=base64:[A-Za-z0-9+\/]{43}=$/m', $contents);
                $initialize($path);
                $this->assertSame($contents, File::get($path.'/.env'));
            }
            $this->assertNotSame(File::get($workingDirectory.'/first/.env'), File::get($workingDirectory.'/second/.env'));
        } finally {
            File::deleteDirectory($workingDirectory);
        }
    }
}
