<?php

namespace Tests\Feature;

use Tests\TestCase;

class CanonicalHostTest extends TestCase
{
    private function production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://ferestrepartner.ro', 'fp.canonical_redirect' => true]);
    }

    public function test_www_and_http_go_to_the_https_bare_host_like_the_old_site(): void
    {
        $this->production();
        $this->get('https://www.ferestrepartner.ro/contact/?x=1')->assertStatus(301)->assertRedirect('https://ferestrepartner.ro/contact/?x=1');
        $this->get('http://ferestrepartner.ro/despre-noi')->assertStatus(301)->assertRedirect('https://ferestrepartner.ro/despre-noi');
        $this->get('http://www.ferestrepartner.ro/')->assertStatus(301)->assertRedirect('https://ferestrepartner.ro/');
    }

    public function test_other_hosts_forms_and_non_production_are_left_alone(): void
    {
        $this->production();
        $this->get('https://nou.ferestrepartner.ro/up')->assertOk();                 // staging subdomain
        $this->post('http://www.ferestrepartner.ro/formular/contact')->assertStatus(419); // a POST is never redirected (CSRF answers)
        config(['fp.canonical_redirect' => false]);
        $this->get('http://www.ferestrepartner.ro/up')->assertOk();
        $this->app->detectEnvironment(fn () => 'local');
        config(['fp.canonical_redirect' => true]);
        $this->get('http://www.ferestrepartner.ro/up')->assertOk();
    }
}
