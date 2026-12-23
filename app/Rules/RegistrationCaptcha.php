<?php

namespace App\Rules;

use Anhskohbo\NoCaptcha\Facades\NoCaptcha;
use Closure;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Validation\ValidationRule;

class RegistrationCaptcha implements ValidationRule
{
    public const UNAVAILABLE = 'Pendaftaran sementara tidak tersedia. Hubungi pengelola aplikasi.';

    public static function configured(): bool
    {
        return filled(config('captcha.sitekey')) && filled(config('captcha.secret'));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::configured()) {
            $fail(self::UNAVAILABLE);

            return;
        }

        try {
            if (! NoCaptcha::verifyResponse($value, request()->ip())) {
                $fail('Verifikasi CAPTCHA gagal. Silakan coba lagi.');
            }
        } catch (GuzzleException) {
            $fail('Layanan CAPTCHA tidak tersedia. Silakan coba lagi nanti.');
        }
    }
}
