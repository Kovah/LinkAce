<?php

namespace Tests\Helper;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Kovah\HtmlMeta\Facades\HtmlMeta as HtmlMetaFacade;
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

    /**
     * Builds a request like CheckLinksCommand does, sends it through a fake
     * handler and returns the Guzzle options the handler received.
     */
    private function sentOptions(): array
    {
        require_once __DIR__ . '/../Support/DnsInterceptStub.php';
        \Tests\Support\FakeDns::reset();
        \Tests\Support\FakeDns::$gethostbynamelResult = ['93.184.216.34'];
        \Tests\Support\FakeDns::$dnsGetRecordResult = [['type' => 'A', 'ip' => '93.184.216.34']];

        config(['html-meta.block_private_ips' => true]);

        $sent = [];
        Http::fake(function ($request, $options) use (&$sent) {
            $sent = $options;

            return Http::response();
        });
        $this->bootProvider();

        HtmlMetaFacade::applyPrivateIpProtection(setupHttpRequest(timeout: 20))->get('http://example.test/');

        return $sent;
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

    public function test_request_keeps_ipv4_and_ip_pin_when_enabled(): void
    {
        config(['linkace.http_force_ipv4' => true]);

        $curl = $this->sentOptions()['curl'];

        $this->assertSame(CURL_IPRESOLVE_V4, $curl[CURLOPT_IPRESOLVE]);
        $this->assertSame(['example.test:80:93.184.216.34'], $curl[CURLOPT_RESOLVE]);
    }

    public function test_request_has_no_ipresolve_by_default(): void
    {
        $this->assertFalse(config('linkace.http_force_ipv4'));

        $curl = $this->sentOptions()['curl'];

        $this->assertArrayNotHasKey(CURLOPT_IPRESOLVE, $curl);
        $this->assertSame(['example.test:80:93.184.216.34'], $curl[CURLOPT_RESOLVE]);
    }
}
