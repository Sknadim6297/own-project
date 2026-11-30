<?php

namespace Tests\Unit;

use App\Support\Auth\IntendedUrl;
use Tests\TestCase;

class IntendedUrlHostAliasTest extends TestCase
{
    public function test_lan_app_url_accepts_loopback_intended_path_in_testing(): void
    {
        config(['app.url' => 'http://192.168.29.236:8001']);
        $this->app['request']->headers->set('HOST', '192.168.29.236:8001');

        $safe = IntendedUrl::sanitize(
            'http://127.0.0.1:8000/tools/psychology/mood',
            'user'
        );

        $this->assertSame(url('/tools/psychology/mood'), $safe);
    }

    public function test_production_public_app_url_rejects_loopback_intended_host(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://yuktione.in', 'app.debug' => false]);
        $this->app['request']->headers->set('HOST', 'yuktione.in');

        $this->assertNull(IntendedUrl::sanitize(
            'http://127.0.0.1/tools/psychology/mood',
            'user'
        ));
        $this->assertNull(IntendedUrl::sanitize(
            'http://localhost/user/dashboard',
            'user'
        ));
    }

    public function test_protocol_relative_and_external_hosts_are_rejected(): void
    {
        config(['app.url' => 'http://192.168.29.236:8001']);

        $this->assertNull(IntendedUrl::sanitize('//evil.example/phish', 'user'));
        $this->assertNull(IntendedUrl::sanitize('https://evil.example/phish', 'user'));
        $this->assertNull(IntendedUrl::sanitize('javascript:alert(1)', 'user'));
    }

    public function test_same_app_path_only_urls_remain_accepted(): void
    {
        config(['app.url' => 'http://192.168.29.236:8001']);

        $this->assertSame(
            url('/tools'),
            IntendedUrl::sanitize('/tools', 'user')
        );
    }
}
