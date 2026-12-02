<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Test\TestResponse;

/**
 * The area Grades pages moved to the one /grades page (D26). A test that opens an old address follows it the way
 * a browser would: the old address must answer 301 to a tab of /grades, and the page is what that tab shows.
 */
trait MovedGradesPage
{
    protected function getMovedGrades(string $uri): TestResponse
    {
        $moved = $this->get($uri);

        // 302 only where the target depends on who asks (a chairperson with no tab, the parent's menu entry), else 301.
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $per  = $path === 'parent/grades' || ($path === 'chairperson/grades' && ! isset($query['tab']));

        $this->assertSame($per ? 302 : 301, $moved->response()->getStatusCode(), "{$uri} moved to /grades");

        $location = $moved->response()->getHeaderLine('Location');

        $this->assertStringStartsWith(site_url('grades') . '?tab=', $location);

        return $this->get('grades' . substr($location, strlen(site_url('grades'))));
    }
}
