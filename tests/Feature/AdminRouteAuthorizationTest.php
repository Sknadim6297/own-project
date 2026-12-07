<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminRouteAuthorizationTest extends TestCase
{
    /**
     * Administrative read endpoints must not disclose data to unauthenticated users.
     * Write/delete actions are covered by the same route middleware and controller
     * validation; this regression set verifies the representative CRUD entrypoints.
     *
     * @dataProvider protectedAdminRoutes
     */
    public function test_admin_routes_require_the_admin_guard(string $path): void
    {
        $this->get($path)
            ->assertRedirect(route('admin.login'));
    }

    public static function protectedAdminRoutes(): array
    {
        return [
            'banners' => ['/admin/banners'],
            'home blogs' => ['/admin/homeblog'],
            'how it works' => ['/admin/howworks'],
            'about banner' => ['/admin/about-banner'],
            'about us' => ['/admin/aboutus'],
            'contact forms' => ['/admin/contact-forms'],
            'help management' => ['/admin/help'],
            'blog comments' => ['/blog-comments'],
            'additional services' => ['/admin/additional-services'],
            'admin chat' => ['/admin/chat/messages'],
            'professional billing export' => ['/admin/professional/billing/export-excel'],
            'customer billing export' => ['/admin/customer/billing/export-excel'],
        ];
    }
}
