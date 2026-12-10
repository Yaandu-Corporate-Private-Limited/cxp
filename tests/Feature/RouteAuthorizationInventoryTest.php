<?php

namespace Tests\Feature;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteAuthorizationInventoryTest extends TestCase
{
    public function test_a02_every_registered_route_has_a_reviewed_authorization_entry(): void
    {
        $registry = config('route_authorization');
        $public = $registry['public'];
        $staff = [];
        foreach ($registry['staff'] as $rule) {
            $this->assertNotEmpty($rule['ability']);
            $this->assertContains($rule['scope'], ['none', 'branch', 'department', 'case']);
            foreach ($rule['routes'] as $key) {
                $this->assertArrayNotHasKey($key, $staff, "Duplicate staff route: $key");
                $this->assertArrayNotHasKey($key, $public, "Staff route also exempted: $key");
                $staff[$key] = $rule['ability'];
            }
        }

        foreach (Route::getRoutes() as $route) {
            $key = implode('|', $route->methods()).' '.$route->uri();
            $middleware = Route::gatherRouteMiddleware($route);
            $usesSanctum = in_array(Authenticate::class.':sanctum', $middleware, true);
            if (isset($public[$key])) {
                $this->assertFalse($usesSanctum, "Remove public exemption for $key");
                $this->assertNotEmpty($public[$key]);
                unset($public[$key]);

                continue;
            }

            $this->assertArrayHasKey($key, $staff, "Unreviewed route: $key");
            $this->assertTrue($usesSanctum, "Missing Sanctum middleware: $key");
            if ($staff[$key] === 'manage-organisation') {
                $this->assertContains(Authorize::class.':manage-organisation', $middleware, "Missing organisation gate: $key");
            }
            unset($staff[$key]);
        }

        $this->assertSame([], $staff, 'Remove orphaned staff inventory entries.');
        $this->assertSame([], $public, 'Remove orphaned public inventory entries.');
    }
}
