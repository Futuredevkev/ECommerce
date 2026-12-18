<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

dataset('acl governed routes', fn () => aclGovernedRoutes());

/**
 * List the governing permission and all additional requirements for each route.
 */
function aclGovernedRoutes(): array
{
    $routes = [];

    foreach (require dirname(__DIR__, 3).'/src/Config/acl.php' as $entry) {
        foreach (Arr::wrap($entry['route'] ?? []) as $routeName) {
            $routes[$routeName] = [$routeName, $entry['key'], $entry['requires'][$routeName] ?? []];
        }
    }

    return $routes;
}

/**
 * The permission together with every ancestor key, the way the roles form grants a leaf.
 */
function permissionWithAncestors(string $permission): array
{
    $segments = explode('.', $permission);

    return array_map(fn ($depth) => implode('.', array_slice($segments, 0, $depth)), range(1, count($segments)));
}

/**
 * Call the named route with its own verb, every parameter set to an id no row can have.
 */
function requestAclRoute(string $routeName): TestResponse
{
    $route = Route::getRoutes()->getByName($routeName);

    return test()->json($route->methods()[0], route($routeName, array_fill_keys($route->parameterNames(), PHP_INT_MAX)));
}

/**
 * Assert the bouncer let the request through, whatever the controller then decided.
 */
function assertNotDeniedByAcl(TestResponse $response): void
{
    expect($response->status())->not->toBeIn([401, 403]);

    expect((string) $response->getContent())->not->toContain('This action is unauthorized');
}

// ============================================================================
// Access Denied
// ============================================================================

it('should deny an admin missing any required permission', function (string $routeName, string $permission) {
    $this->loginAsAdminWithPermissions(
        collect(config('acl'))->pluck('key')->reject(fn ($key) => $key === $permission)->values()->all()
    );

    requestAclRoute($routeName)->assertUnauthorized();
})->with(function () {
    foreach (aclGovernedRoutes() as [$routeName, $primary, $required]) {
        foreach ([$primary, ...$required] as $permission) {
            yield $routeName.' without '.$permission => [$routeName, $permission];
        }
    }
});

// ============================================================================
// Access Granted
// ============================================================================

it('should not deny an admin holding every required permission and its ancestors', function (string $routeName, string $permission, array $required) {
    Http::fake();

    $permissions = collect([$permission, ...$required])->flatMap(fn ($key) => permissionWithAncestors($key))->unique()->values()->all();
    $this->loginAsAdminWithPermissions($permissions);

    assertNotDeniedByAcl(requestAclRoute($routeName));
})->with('acl governed routes');
