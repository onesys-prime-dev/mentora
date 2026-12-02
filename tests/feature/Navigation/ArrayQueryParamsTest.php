<?php

declare(strict_types=1);

use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * `?tab[]=x` (an array where a word is expected) is read as no value: the combined pages answer 200 or their
 * normal redirect, never a 500 ("Array to string conversion").
 *
 * @internal
 */
final class ArrayQueryParamsTest extends RouteTestCase
{
    /** @var array<string, \CodeIgniter\Shield\Entities\User> */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();

        $home        = DeanFactory::college('AQ');
        $institution = $home['institution'];
        $department  = DeanFactory::department($home['college'], 'AQ');
        $program     = DeanFactory::program($department, 'AQ');
        $term        = DeanFactory::term($institution);
        $offering    = DeanFactory::offering($program, $term, 'AQ101');

        $student = PeopleFactory::person('student', 'Ann', 'Lee', null, $institution);
        $parent  = PeopleFactory::person('parent', 'Pam', 'Lee', null, $institution);
        CourseFactory::enroll($offering, $student);
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $institution, 'parent_user_id' => $parent->id, 'student_user_id' => $student->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        $this->people = [
            'dean'        => DeanFactory::dean($institution, $home['college']),
            'chairperson' => DeanFactory::chair($department, 'Maria'),
            'student'     => $student,
            'parent'      => $parent,
            'instructor'  => CourseFactory::user('instructor'),
        ];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function pages(): array
    {
        $cases = [];

        foreach (['dean', 'chairperson', 'student', 'instructor', 'parent'] as $role) {
            foreach (['courses?tab[]=x', 'grades?tab[]=x', 'grades?sub[]=x&sort[]=x&q[]=x', 'approvals?tab[]=x&view[]=all', 'signoff?tab[]=x', 'calendar?child[]=1', 'schedule?tab[]=x',
                'monitor?tab[]=x&program[]=1&term[]=1', 'announcements?level[]=x&q[]=x&status[]=x', 'follow-ups?tab[]=x&status[]=x', 'teaching-load?tab[]=x', 'teaching-load?tab[]=x&department[]=1'] as $uri) {
                $cases["{$role}: {$uri}"] = [$role, $uri];
            }
        }

        return $cases;
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function legacyPages(): array
    {
        $cases = [];

        foreach ([
            'student'     => ['grades', 'courses', 'calendar', 'schedule', 'announcements'],
            'instructor'  => ['grades', 'courses', 'calendar', 'schedule', 'announcements', 'follow-ups'],
            'chairperson' => ['grades', 'courses', 'calendar', 'schedule', 'announcements', 'follow-ups', 'override-requests', 'monitor-program'],
            'dean'        => ['grades', 'courses', 'announcements', 'follow-ups', 'approvals', 'signoff', 'teaching-load', 'monitor-college'],
            'parent'      => ['calendar', 'children/{child}/calendar'],
        ] as $role => $pages) {
            foreach ($pages as $page) {
                $uri = "{$role}/{$page}?" . ($page === 'children/{child}/calendar' ? 'child[]=1' : 'tab[]=x&status[]=x&level[]=x');

                $cases[$uri] = [$role, $uri];
            }
        }

        return $cases;
    }

    /** @dataProvider legacyPages */
    public function testAnOldAddressWithAnArrayQueryIsNeverA500(string $role, string $uri): void
    {
        $this->loggedInAs($this->people[$role]);
        $uri = str_replace('{child}', (string) $this->people['student']->id, $uri);

        $this->assertLessThan(500, $this->call('GET', $uri)->response()->getStatusCode(), $uri);
    }

    /** @dataProvider pages */
    public function testAnArrayWhereAWordIsExpectedIsNeverA500(string $role, string $uri): void
    {
        $this->loggedInAs($this->people[$role]);

        $status = $this->call('GET', $uri)->response()->getStatusCode();

        $this->assertLessThan(500, $status, "{$role} {$uri}");
    }
}
