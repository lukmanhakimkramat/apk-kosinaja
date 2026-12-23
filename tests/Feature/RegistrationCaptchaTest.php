<?php

namespace Tests\Feature;

use Anhskohbo\NoCaptcha\Facades\NoCaptcha;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationCaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'penghuni'];

    public static function missingKeys(): array
    {
        return [['', ''], ['local-site', ''], ['', 'local-secret']];
    }

    #[DataProvider('missingKeys')]
    public function test_form_tidak_menampilkan_widget_kosong(string $site, string $secret): void
    {
        config(['captcha.sitekey' => $site, 'captcha.secret' => $secret]);
        foreach (self::ROLES as $role) {
            $this->get(route("register.$role"))->assertOk()
                ->assertDontSee('data-sitekey', false)
                ->assertSee('Pendaftaran sementara tidak tersedia')
                ->assertSee('type="submit" disabled', false);
        }
    }

    public function test_hanya_site_key_yang_tampil(): void
    {
        config(['captcha.sitekey' => 'local-site', 'captcha.secret' => 'local-secret']);
        foreach (self::ROLES as $role) {
            $this->get(route("register.$role"))->assertOk()
                ->assertSee('data-sitekey="local-site"', false)
                ->assertDontSee('local-secret')
                ->assertDontSee('type="submit" disabled', false);
        }
    }

    public static function failedVerification(): array
    {
        return [
            'kosong' => ['', 'Silakan centang CAPTCHA terlebih dahulu.'],
            'ditolak' => ['invalid', 'Verifikasi CAPTCHA gagal. Silakan coba lagi.'],
            'offline' => ['offline', 'Layanan CAPTCHA tidak tersedia. Silakan coba lagi nanti.'],
            'tanpa konfigurasi' => ['unconfigured', 'Pendaftaran sementara tidak tersedia. Hubungi pengelola aplikasi.'],
        ];
    }

    #[DataProvider('failedVerification')]
    public function test_tidak_ada_akun_jika_verifikasi_gagal(string $token, string $message): void
    {
        config(['captcha.sitekey' => 'local-site', 'captcha.secret' => $token === 'unconfigured' ? '' : 'local-secret']);
        $mock = NoCaptcha::shouldReceive('verifyResponse');
        match ($token) {
            'offline' => $mock->twice()->andThrow(new ConnectException('offline', new Request('POST', '/'))),
            'invalid' => $mock->twice()->andReturn(false),
            default => $mock->never(),
        };

        foreach (self::ROLES as $role) {
            $this->post(route("register.$role.store"), [
                'nama' => 'Data Uji',
                'nik' => '3201234567890123',
                'username' => 'ujicaptcha',
                'no_hp' => '081234567890',
                'password' => 'Contoh123',
                'password_confirmation' => 'Contoh123',
                'nama_kost' => 'Kos Uji',
                'alamat' => 'Jalan Uji Banyuwangi',
                'g-recaptcha-response' => $token,
            ])->assertSessionHasErrors(['g-recaptcha-response' => $message]);
            $this->assertDatabaseCount('users', 0);
        }
    }
}
