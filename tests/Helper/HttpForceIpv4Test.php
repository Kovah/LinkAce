<?php

namespace Tests\Helper;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HttpForceIpv4Test extends TestCase
{
    private function globalOptions(): array
    {
        $options = new \ReflectionProperty(Factory::class, 'globalOptions');

        return $options->getValue(app(Factory::class));
    }

    private function bootProvider(): void
    {
        Http::globalOptions([]);

        (new \App\Providers\AppServiceProvider($this->app))->boot();
    }

    public function test_ipv4_is_forced_when_enabled(): void
    {
        config(['linkace.http_force_ipv4' => true]);

        $this->bootProvider();

        $this->assertSame(CURL_IPRESOLVE_V4, $this->globalOptions()['curl'][CURLOPT_IPRESOLVE]);
    }

    public function test_ipv4_is_not_forced_by_default(): void
    {
        $this->assertFalse(config('linkace.http_force_ipv4'));

        $this->bootProvider();

        $this->assertArrayNotHasKey('curl', $this->globalOptions());
    }
}
