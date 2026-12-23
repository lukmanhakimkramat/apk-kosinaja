<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Anhskohbo\NoCaptcha\Facades\NoCaptcha;

abstract class TestCase extends BaseTestCase
{
    protected function fakeRecaptcha(): string
    {
        config(['captcha.sitekey' => 'local-site', 'captcha.secret' => 'local-secret']);
        NoCaptcha::shouldReceive('verifyResponse')
            ->once()
            ->andReturn(true);

        return 'test-captcha-token';
    }
}