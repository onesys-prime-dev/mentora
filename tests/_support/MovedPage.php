<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Test\TestResponse;

/**
 * A page that moved to a combined page (/approvals, /signoff: D27). A test that opens the old address follows it the
 * way a browser would: the old address must answer 301 to a tab of the new page, and the page is what that tab shows.
 */
trait MovedPage
{
    protected function getMoved(string $uri, string $page): TestResponse
    {
        $moved = $this->call('GET', $uri);

        $this->assertSame(301, $moved->response()->getStatusCode(), "{$uri} moved to /{$page}");

        $location = $moved->response()->getHeaderLine('Location');

        $this->assertStringStartsWith(site_url($page) . '?tab=', $location);

        return $this->call('GET', $page . substr($location, strlen(site_url($page))));
    }
}
