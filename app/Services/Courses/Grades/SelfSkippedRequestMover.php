<?php

declare(strict_types=1);

namespace App\Services\Courses\Grades;

use App\Services\Notifications\NotificationService;

/**
 * Single identity D33, one time: an open override request raised under the old routing skipped the step its
 * requester holds. This puts it back at that step (what OverrideRequestChain gives a new request today), records
 * each move in override_request_moves so it can be undone, and tells the requester and the queue it left.
 * Nothing is ever deleted. Run by `grades:move-self-skipped`.
 */
final class SelfSkippedRequestMover
{
    public function __construct(private readonly NotificationService $notifications = new NotificationService())
    {
    }

    /**
     * The open requests that skipped their requester's own step and are not moved already.
     *
     * Selected: status awaiting_dean or awaiting_institution, no un-reverted move row, and the chain gives the
     * request a different status today with the requester holding that step: awaiting_chair when they are the
     * department's active chairperson, awaiting_dean (from awaiting_institution) when they are the college's dean.
     *
     * @return list<array<string, mixed>> the request row plus new_status, department_id, college_id, institution_id, course_code, course_title, section_code
     */
    public function plan(): array
    {
        $db   = db_connect();
        $rows = $db->table('grade_override_requests r')
            ->select(['r.id', 'r.offering_id', 'r.requested_by', 'r.requester_role', 'r.status', 'r.endorsed_by', 'sd.id AS department_id', 'sd.name AS department_name', 'd.name AS college_name', "CONCAT(rp.first_name, ' ', rp.last_name) AS requester_name", 'd.id AS college_id', 'd.institution_id', 'c.course_code', 'c.course_title', 'co.section_code'], null, false)
            ->join('course_offerings co', 'co.id = r.offering_id')
            ->join('courses c', 'c.id = co.course_id')
            ->join('programs p', 'p.id = c.program_id')
            ->join('departments sd', 'sd.id = p.department_id')
            ->join('colleges d', 'd.id = sd.college_id')
            ->join('user_profiles rp', 'rp.user_id = r.requested_by', 'left')
            ->whereIn('r.status', [OverrideRequestChain::AWAITING_DEAN, OverrideRequestChain::AWAITING_INSTITUTION])
            ->where('NOT EXISTS (SELECT 1 FROM override_request_moves m WHERE m.request_id = r.id AND m.reverted_at IS NULL)', null, false)
            ->orderBy('r.id')
            ->get()->getResultArray();

        $plan = [];

        foreach ($rows as $row) {
            $chairs = array_map('intval', array_column(
                $db->table('chairperson_assignments')->select('chairperson_user_id')->where(['department_id' => $row['department_id'], 'status' => 'active'])->get()->getResultArray(),
                'chairperson_user_id'
            ));
            $dean = GradeAuthority::deanFor((int) $row['college_id'], 'grades.approve');
            // Past the chair already (endorsed): the chair step is done, the next is the dean's.
            $new  = $row['endorsed_by'] !== null ? OverrideRequestChain::afterChair($dean) : OverrideRequestChain::first((string) $row['requester_role'], $chairs, $dean);
            $by   = (int) $row['requested_by'];

            $holds = ($new === OverrideRequestChain::AWAITING_CHAIR && in_array($by, $chairs, true))
                || ($new === OverrideRequestChain::AWAITING_DEAN && $row['status'] === OverrideRequestChain::AWAITING_INSTITUTION && $dean === $by);

            if ($new !== $row['status'] && $holds) {
                $plan[] = $row + ['new_status' => $new, 'reason' => $new === OverrideRequestChain::AWAITING_CHAIR ? 'chair of ' . $row['department_name'] : 'dean of ' . $row['college_name']];
            }
        }

        return $plan;
    }

    /** One line per request, as the dry run prints it. */
    public static function line(array $row): string
    {
        return sprintf(
            'request #%d  offering #%d (%s)  requester #%d %s, %s  %s -> %s',
            $row['id'], $row['offering_id'], trim($row['course_code'] . ' ' . $row['section_code']), $row['requested_by'], trim((string) $row['requester_name']), $row['reason'], $row['status'], $row['new_status']
        );
    }

    /** @return int how many requests moved */
    public function move(): int
    {
        $db    = db_connect();
        $moved = 0;

        foreach ($this->plan() as $row) {
            $now = date('Y-m-d H:i:s');

            $db->transStart();
            // Only from the status it was read in: a decision made meanwhile stands.
            $db->table('grade_override_requests')->where(['id' => $row['id'], 'status' => $row['status']])->update(['status' => $row['new_status'], 'updated_at' => $now]);
            $won = $db->affectedRows() === 1;

            if ($won) {
                $db->table('override_request_moves')->insert(['request_id' => $row['id'], 'previous_status' => $row['status'], 'new_status' => $row['new_status'], 'moved_at' => $now]);
            }

            $db->transComplete();

            if (! $won || ! $db->transStatus()) {
                continue;
            }

            $moved++;
            $this->audit($row, 'grade.override_moved_to_requester', $row['status'], $row['new_status']);
            $this->tell($row);
        }

        return $moved;
    }

    /**
     * The moves a revert would undo: not reverted yet, and the request still at the status the move gave it.
     *
     * @return list<array<string, mixed>>
     */
    public function revertible(): array
    {
        return db_connect()->table('override_request_moves m')
            ->select(['m.id', 'm.request_id', 'm.previous_status', 'm.new_status'])
            ->join('grade_override_requests r', 'r.id = m.request_id AND r.status = m.new_status')
            ->where('m.reverted_at', null)->orderBy('m.id')->get()->getResultArray();
    }
    /**
     * Puts back the status of each move whose request has not changed since (still at the move's new status).
     *
     * @return int how many requests were restored
     */
    public function revert(): int
    {
        $db       = db_connect();
        $restored = 0;
        $moves    = $db->table('override_request_moves')->where('reverted_at', null)->orderBy('id')->get()->getResultArray();

        foreach ($moves as $move) {
            $now = date('Y-m-d H:i:s');

            $db->transStart();
            $db->table('grade_override_requests')->where(['id' => $move['request_id'], 'status' => $move['new_status']])->update(['status' => $move['previous_status'], 'updated_at' => $now]);
            $won = $db->affectedRows() === 1;

            if ($won) {
                $db->table('override_request_moves')->where('id', $move['id'])->update(['reverted_at' => $now]);
            }

            $db->transComplete();

            if ($won && $db->transStatus()) {
                $restored++;
                $this->audit(['id' => $move['request_id']], 'grade.override_move_reverted', $move['new_status'], $move['previous_status']);
            }
        }

        return $restored;
    }

    /** @param array<string, mixed> $row */
    private function audit(array $row, string $action, string $from, string $to): void
    {
        service('auditLogger')->log($action, null, [
            'actor_label' => 'system', 'acting_role' => 'system', 'target_type' => 'grade_override_request', 'target_id' => (int) $row['id'],
            'institution_id' => isset($row['institution_id']) ? (int) $row['institution_id'] : null,
            'old' => ['status' => $from], 'new' => ['status' => $to],
        ]);
    }

    /** @param array<string, mixed> $row */
    private function tell(array $row): void
    {
        $id          = (int) $row['id'];
        $institution = (int) $row['institution_id'];
        $label       = trim($row['course_code'] . ' ' . $row['section_code']);
        // Where it now waits for them: the step's decide page, as the chain's own notices link.
        $waitsAt     = $row['new_status'] === OverrideRequestChain::AWAITING_CHAIR ? 'chairperson/override-requests' : 'dean/approvals';

        $this->notifications->send((int) $row['requested_by'], 'grade_override', 'Grade override request', $label . ': A request you raised now waits for your decision.', false,
            "grade-override:{$id}:moved-to-requester", $institution, site_url($waitsAt));

        if ($row['status'] === OverrideRequestChain::AWAITING_INSTITUTION) {
            $people = GradeAuthority::institutionAdmins($institution, 'grades.approve');
            $link   = site_url('institution/approvals');
        } else {
            $dean   = GradeAuthority::deanFor((int) $row['college_id'], 'grades.approve');
            $people = $dean === null ? [] : [$dean];
            $link   = site_url('dean/approvals');
        }

        foreach ($people as $userId) {
            $this->notifications->send((int) $userId, 'grade_override', 'Grade override request', $label . ': This request moved back to its requester.', false, "grade-override:{$id}:moved-back", $institution, $link);
        }
    }
}
