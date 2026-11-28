<?php

declare(strict_types=1);

use App\Services\Courses\Grades\GradeOverrideRequestService;
use App\Services\Courses\Grades\OverrideRequestChain as Chain;
use App\Services\Courses\Grades\SelfSkippedRequestMover;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\Filters\CITestStreamFilter;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\PeopleFactory;

/**
 * D33: the one-time move of open requests that skipped their requester's own step. Never run against a real database.
 *
 * @internal
 */
final class MoveSelfSkippedRequestsTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $institution;
    private int $college;
    private int $department;
    private int $bareDepartment;
    private int $offering;
    private int $bareOffering;
    private User $teacher;
    private User $chairInstructor;
    private User $deanInstructor;
    private User $dean;
    private int $student = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auditLogger');
        session()->destroy();

        $home              = DeanFactory::college('M');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $term              = DeanFactory::term($this->institution);
        $this->department  = DeanFactory::department($this->college, 'M');
        $this->offering    = DeanFactory::offering(DeanFactory::program($this->department, 'M'), $term, 'IT301', 'A', 'active', 'Databases');
        // A department with no chairperson, where the dean also teaches.
        $this->bareDepartment = DeanFactory::department($this->college, 'N');
        $this->bareOffering   = DeanFactory::offering(DeanFactory::program($this->bareDepartment, 'N'), $term, 'IT302', 'A', 'active', 'Networks');

        $this->dean            = DeanFactory::dean($this->institution, $this->college);
        $this->chairInstructor = DeanFactory::chair($this->department, 'Maria');
        $this->teacher         = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->deanInstructor  = $this->dean;

        CourseFactory::assignInstructor($this->offering, $this->teacher);
        CourseFactory::assignInstructor($this->offering, $this->chairInstructor);
        CourseFactory::assignInstructor($this->bareOffering, $this->deanInstructor);
    }

    /** A request as the old routing left it. */
    private function request(int $offering, User $by, string $status, string $role = 'instructor', ?User $endorsedBy = null): int
    {
        $this->student = (int) PeopleFactory::person('student', 'S' . ++$this->student, 'Lee', null, $this->institution)->id;

        db_connect()->table('grade_override_requests')->insert([
            'offering_id' => $offering, 'student_id' => $this->student, 'requested_percentage' => 90, 'calculated_percentage' => 80,
            'previous_percentage' => 80, 'reason' => 'Because', 'requested_by' => $by->id, 'requester_role' => $role,
            'status' => $status, 'endorsed_by' => $endorsedBy?->id, 'open_marker' => Chain::isOpen($status) ? 1 : null, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) db_connect()->insertID();
    }

    private function statusOf(int $id): string
    {
        return (string) db_connect()->table('grade_override_requests')->where('id', $id)->get()->getRow('status');
    }

    private function moves(): array
    {
        return db_connect()->table('override_request_moves')->orderBy('id')->get()->getResultArray();
    }

    private function told(User $user): array
    {
        return array_column(db_connect()->table('notifications')->where('user_id', $user->id)->get()->getResultArray(), 'body');
    }

    private function spark(string $args): string
    {
        CITestStreamFilter::registration();
        CITestStreamFilter::addOutputFilter();
        CITestStreamFilter::$buffer = '';
        command('grades:move-self-skipped ' . $args);
        $out = CITestStreamFilter::$buffer;
        CITestStreamFilter::removeOutputFilter();

        return $out;
    }

    /** @return array<string, string> */
    public static function noWrite(): array
    {
        return ['no flag' => [''], 'typo flag' => ['--dryrun'], 'dry-run flag' => ['--dry-run']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('noWrite')]
    public function testWithoutApplyChangesNothing(string $args): void
    {
        $id = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);

        $out = $this->spark($args);

        $this->assertStringContainsString("request #{$id}  offering #{$this->offering} (IT301 A)  requester #{$this->chairInstructor->id} Maria Chair, chair of Department M  awaiting_dean -> awaiting_chair", $out);
        $this->assertStringContainsString('Dry run: 1 request(s) would move. Nothing was changed. Add --apply to move them.', $out);
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($id));
        $this->assertSame([], $this->moves());
        $this->assertSame(0, db_connect()->table('notifications')->countAllResults());
    }

    public function testApplyMovesAndRevertNeedsApplyToo(): void
    {
        $id = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);

        $this->assertStringContainsString('Moved 1 request(s).', $this->spark('--apply'));
        $this->assertSame(Chain::AWAITING_CHAIR, $this->statusOf($id));

        $out = $this->spark('--revert');
        $this->assertStringContainsString('Dry run: 1 request(s) would be restored. Nothing was changed.', $out);
        $this->assertSame(Chain::AWAITING_CHAIR, $this->statusOf($id));
        $this->assertNull($this->moves()[0]['reverted_at']);

        $this->assertStringContainsString('Restored 1 request(s).', $this->spark('--revert --apply'));
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($id));
    }

    public function testDeanWhoTeachesHereAndWasEndorsedByTheChairMovesToTheDean(): void
    {
        CourseFactory::assignInstructor($this->offering, $this->deanInstructor);
        $id = $this->request($this->offering, $this->deanInstructor, Chain::AWAITING_INSTITUTION, 'instructor', $this->chairInstructor);

        $this->assertSame(1, (new SelfSkippedRequestMover())->move());
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($id));
    }

    public function testRequesterWhoBecameChairAfterTheEndorsementStaysAtTheDean(): void
    {
        $newChair = $this->teacher;
        $id       = $this->request($this->offering, $newChair, Chain::AWAITING_DEAN, 'instructor', $this->chairInstructor);
        db_connect()->table('chairperson_assignments')->where('chairperson_user_id', $this->chairInstructor->id)->update(['status' => 'ended', 'active_marker' => null]);
        db_connect()->table('chairperson_assignments')->insert([
            'department_id' => $this->department, 'chairperson_user_id' => $newChair->id, 'status' => 'active', 'assigned_at' => date('Y-m-d H:i:s'), 'active_marker' => 1,
        ]);

        $this->assertSame(0, (new SelfSkippedRequestMover())->move());
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($id));
    }
    public function testMovesOnlySkippedOpenRequests(): void
    {
        $skippedChair = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        $skippedDean  = $this->request($this->bareOffering, $this->deanInstructor, Chain::AWAITING_INSTITUTION);
        $ordinary     = $this->request($this->offering, $this->teacher, Chain::AWAITING_DEAN);
        $chairsOwn    = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN, 'chairperson');
        $atChair      = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_CHAIR);
        $returned     = $this->request($this->offering, $this->chairInstructor, Chain::RETURNED);

        $this->assertSame(2, (new SelfSkippedRequestMover())->move());

        $this->assertSame(Chain::AWAITING_CHAIR, $this->statusOf($skippedChair));
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($skippedDean));
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($ordinary), 'a request whose requester holds no skipped step stays');
        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($chairsOwn), 'a chairperson acting as chairperson goes to the dean already');
        $this->assertSame(Chain::AWAITING_CHAIR, $this->statusOf($atChair));
        $this->assertSame(Chain::RETURNED, $this->statusOf($returned), 'sent back follows the new rule when resubmitted');
    }

    public function testRecordsPreviousStatus(): void
    {
        $id = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        (new SelfSkippedRequestMover())->move();

        $moves = $this->moves();
        $this->assertCount(1, $moves);
        $this->assertSame($id, (int) $moves[0]['request_id']);
        $this->assertSame(Chain::AWAITING_DEAN, $moves[0]['previous_status']);
        $this->assertSame(Chain::AWAITING_CHAIR, $moves[0]['new_status']);
        $this->assertNotNull($moves[0]['moved_at']);
        $this->assertNull($moves[0]['reverted_at']);

        $audit = db_connect()->table('audit_logs')->where('action', 'grade.override_moved_to_requester')->get()->getRowArray();
        $this->assertSame('system', $audit['acting_role'] ?? null);
    }

    public function testIsIdempotent(): void
    {
        $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);

        $this->assertSame(1, (new SelfSkippedRequestMover())->move());
        $this->assertSame(0, (new SelfSkippedRequestMover())->move());
        $this->assertCount(1, $this->moves());
    }

    public function testTellsRequesterAndPreviousQueue(): void
    {
        $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        (new SelfSkippedRequestMover())->move();

        $this->assertStringContainsString('A request you raised now waits for your decision', implode(' ', $this->told($this->chairInstructor)));
        $this->assertStringContainsString('This request moved back to its requester', implode(' ', $this->told($this->dean)));
    }

    /** The requester's notice opens the page where the request now waits for them, not the gradebook. */
    public function testTheRequestersNoticeLinksToWhereItNowWaits(): void
    {
        $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        $this->request($this->bareOffering, $this->deanInstructor, Chain::AWAITING_INSTITUTION);
        (new SelfSkippedRequestMover())->move();

        $link = static fn (User $user): string => (string) db_connect()->table('notifications')->where(['user_id' => $user->id])->like('dedupe_key', ':moved-to-requester', 'before')->get()->getRow('link');

        $this->assertSame(site_url('chairperson/override-requests'), $link($this->chairInstructor));
        $this->assertSame(site_url('dean/approvals'), $link($this->deanInstructor));
    }

    public function testRevertRestores(): void
    {
        $id = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        (new SelfSkippedRequestMover())->move();

        $this->assertSame(1, (new SelfSkippedRequestMover())->revert());

        $this->assertSame(Chain::AWAITING_DEAN, $this->statusOf($id));
        $moves = $this->moves();
        $this->assertCount(1, $moves, 'the row is kept');
        $this->assertNotNull($moves[0]['reverted_at']);
    }

    public function testRevertSkipsRequestsDecidedSince(): void
    {
        $id = $this->request($this->offering, $this->chairInstructor, Chain::AWAITING_DEAN);
        (new SelfSkippedRequestMover())->move();
        db_connect()->table('grade_override_requests')->where('id', $id)->update(['status' => Chain::WITHDRAWN, 'open_marker' => null]);

        $this->assertSame(0, (new SelfSkippedRequestMover())->revert());
        $this->assertSame(Chain::WITHDRAWN, $this->statusOf($id));
        $this->assertNull($this->moves()[0]['reverted_at']);
    }

    public function testDecidedRequestsUntouched(): void
    {
        $ids = [];

        foreach ([Chain::APPROVED, Chain::REJECTED, Chain::WITHDRAWN] as $status) {
            $ids[$status] = $this->request($this->offering, $this->chairInstructor, $status);
        }

        $this->assertSame(0, (new SelfSkippedRequestMover())->move());

        foreach ($ids as $status => $id) {
            $this->assertSame($status, $this->statusOf($id));
        }

        $this->assertSame([], $this->moves());
    }

    /** R16: the record's flag follows the requester's stored flag, not the approver. */
    public function testApprovedRecordFlagFollowsTheRequesterNotTheApprover(): void
    {
        $scheme = GradeFactory::scheme($this->offering);
        $pairs  = [[1, 0, 1, 'requester is the instructor-parent, a non-parent dean approves'], [0, 1, 0, 'a parent dean approves a non-parent request']];

        foreach ($pairs as [$requesterIsParent, $deanIsParent, $expected, $why]) {
            $id = $this->request($this->offering, $this->teacher, Chain::AWAITING_DEAN);
            $db = db_connect();
            $db->table('grade_override_requests')->where('id', $id)->update(['requester_is_parent' => $requesterIsParent]);
            $row = $db->table('grade_override_requests')->where('id', $id)->get()->getRowArray();
            $db->table('gradebook_records')->insert(['course_offering_id' => $this->offering, 'student_id' => $row['student_id'], 'grading_scheme_id' => $scheme, 'calculated_percentage' => 80.0]);

            if ($deanIsParent) {
                $db->table('parent_student_links')->insert([
                    'institution_id' => $this->institution, 'parent_user_id' => $this->dean->id, 'student_user_id' => $row['student_id'],
                    'created_by_user_id' => $this->dean->id, 'created_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $result = (new GradeOverrideRequestService())->approve($this->dean, $id, '', 'dean');
            $this->assertTrue($result['success'], $result['message']);

            $flag = (int) $db->table('gradebook_records')->where(['course_offering_id' => $this->offering, 'student_id' => $row['student_id']])->get()->getRow('graded_by_parent');
            $this->assertSame($expected, $flag, $why);
        }
    }
}
