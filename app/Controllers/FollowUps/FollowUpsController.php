<?php

declare(strict_types=1);

namespace App\Controllers\FollowUps;

use App\Controllers\BaseController;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\FollowUpRules;
use App\Services\Courses\FollowUpService;
use App\Services\Navigation\PageBlocks;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Follow-up requests for the three roles that have them: the dean (the requests they sent), the
 * chairperson (the ones they received from the dean and the ones they sent to instructors) and the
 * instructor (the ones they received). One page (/follow-ups) with a tab per role held; each role's
 * actions sit in that role's own route group, and the area of an action is its first address segment. A new request
 * starts from a course (the "New follow-up" button asks which), or from an attention item that links
 * here with the course, student and reason filled in. The actions answer JSON for the dialog that
 * sends them, and redirect with a message without JavaScript. Who may do what is the service's check.
 */
class FollowUpsController extends BaseController
{
    /** The boxes each area has, the first being the one it opens on. */
    private const BOXES = [
        'dean'        => ['sent'],
        'chairperson' => ['received', 'sent'],
        'instructor'  => ['received'],
    ];

    /**
     * The one Follow-ups page (D31, D25): a tab per sending role held, only with two. Each tab lists that role's own
     * requests (sent or received as it) and its forms post to that role's own routes (R26).
     */
    public function index(): string
    {
        $user    = auth()->user();
        $blocks  = PageBlocks::for($user, 'followups');
        $tab     = query_str('tab');
        $active  = current(array_filter($blocks, static fn (array $block): bool => $block['key'] === $tab)) ?: ($blocks[0] ?? null);
        $area    = $active['role'] ?? null;
        $service = new FollowUpService();

        // With tabs, each shows what is open as its role, so nothing waits unseen on a tab you are not on.
        if (count($blocks) > 1) {
            $open   = $service->openByRole($user);
            $blocks = array_map(static fn (array $b): array => $b + ['count' => ($open[$b['role']] ?? 0) ?: null, 'countLabel' => 'open'], $blocks);
        }

        $base = [
            'title'        => 'Follow-ups',
            'page'         => 'follow-ups',
            'user'         => $user,
            'blocks'       => $blocks,
            'area'         => $area,
            'flashToasts'  => true,
            'previousPage' => 'dashboard',
        ];

        if ($area === null) {
            return view('pages/follow-ups/index', ['blocked' => 'no-role'] + $base);
        }

        if ($area === 'dean' && (new DeanAccessService())->collegeFor($user) === null) {
            return view('pages/follow-ups/index', ['blocked' => 'no-college'] + $base);
        }

        $boxes  = self::BOXES[$area];
        $box    = in_array(query_str('box'), $boxes, true) ? query_str('box') : $boxes[0];
        $status = in_array(query_str('status'), FollowUpService::TABS, true) ? query_str('status') : 'open';

        $loadError  = false;
        $list       = ['rows' => [], 'counts' => ['open' => 0, 'overdue' => 0, 'done' => 0]];
        $offerings  = [];
        $recipients = [];
        $prefill    = null;
        $passTo     = [];
        $received   = 0;

        try {
            $list     = $service->listFor($user, $box, $status, null, $area);
            $received = count($boxes) > 1 ? $service->listFor($user, 'received', 'open', null, $area)['counts']['open'] : 0;

            if ($area !== 'instructor') {
                $offerings  = $service->offeringsFor($user, $area);
                $prefill    = $this->prefill($service, $offerings);
                $recipients = $prefill === null ? [] : $service->recipientsFor($user, $prefill['offering'], $area);
            }

            // A chairperson passes a dean's request down to one of the course's instructors.
            if ($area === 'chairperson' && $box === 'received') {
                foreach ($list['rows'] as $row) {
                    if ($row['status'] === 'open' && $row['sender_role'] === FollowUpRules::DEAN && $row['passed_to'] === null) {
                        $passTo[(int) $row['id']] = array_values(array_filter(
                            $service->recipientsFor($user, (int) $row['offering_id'], $area),
                            static fn (array $person): bool => $person['role'] === FollowUpRules::INSTRUCTOR
                        ));
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Follow-ups failed to load: ' . $e->getMessage());
            $loadError = true;
        }

        // One lookup for the page: the student each request is about, as this person may see them (FR2).
        $students = (new \App\Services\Profiles\AvatarData())->forViewer($user, array_values(array_unique(array_filter(array_map('intval', array_column($list['rows'], 'student_id'))))));
        $list['rows'] = array_map(static fn (array $r): array => ['student_name' => $students[(int) $r['student_id']]['person']['name'] ?? $r['student_name'], 'student_avatar' => $students[(int) $r['student_id']] ?? null] + $r, $list['rows']);

        return view('pages/follow-ups/index', [
            'title'        => 'Follow-ups', // D31 names the page Follow-ups for everyone, as its tile does.
            'blocked'      => null,
            'boxes'        => $boxes,
            'box'          => $box,
            'status'       => $status,
            'list'         => $list,
            'received'     => $received,
            'offerings'    => $offerings,
            'recipients'   => $recipients,
            'prefill'      => $prefill,
            'passTo'       => $passTo,
            // Sending and passing down are the dean's and chairperson's unless their institution took it away (7.6); asked of the tab's role.
            'canSend'      => $area !== 'instructor' && (new \App\Services\Auth\RolePermissions())->allows($user, 'followups.manage', $area),
            'loadError'    => $loadError,
        ] + $base);
    }

    /** A role's old page ({role}/follow-ups) opens its tab, keeping the query; the old status filter `tab` is `status` now. */
    public function legacy(string $role): RedirectResponse
    {
        $query = (array) $this->request->getGet();

        if (isset($query['tab'])) {
            $query = ['status' => $query['tab']] + $query;
            unset($query['tab']);
        }

        return redirect()->to(site_url('follow-ups') . '?' . http_build_query(['tab' => $role] + $query))->setStatusCode(301);
    }

    public function store(): ResponseInterface|RedirectResponse
    {
        $result = (new FollowUpService())->send(auth()->user(), (array) $this->request->getPost(), $this->area());

        return $this->answer($result, 'message', $this->area() === 'chairperson' ? 'sent' : null);
    }

    public function reply(int $id): ResponseInterface|RedirectResponse
    {
        return $this->answer((new FollowUpService())->reply(auth()->user(), $id, (string) $this->request->getPost('body')), 'body');
    }

    public function done(int $id): ResponseInterface|RedirectResponse
    {
        return $this->answer((new FollowUpService())->markDone(auth()->user(), $id), 'done');
    }

    public function passDown(int $id): ResponseInterface|RedirectResponse
    {
        return $this->answer((new FollowUpService())->passDown(auth()->user(), $id, (int) $this->request->getPost('instructor_id'), (string) $this->request->getPost('note'), $this->area()), 'instructor_id');
    }

    /** The area this request is in: its first address segment, one of the three that have follow-ups. */
    private function area(): string
    {
        $area = $this->request->getUri()->getSegment(1);

        return isset(self::BOXES[$area]) ? $area : 'instructor';
    }

    /**
     * What the "new follow-up" form starts with, from the address: the course, and for an attention item the
     * student and the reason. Nothing when no course is chosen or it is not one the sender can ask about.
     *
     * @param list<array{id: int, label: string}> $offerings
     *
     * @return array{offering: int, label: string, student: int, student_name: string, reason: string, title: string}|null
     */
    private function prefill(FollowUpService $service, array $offerings): ?array
    {
        $offering = (int) $this->request->getGet('offering');
        $label    = null;

        foreach ($offerings as $candidate) {
            if ($candidate['id'] === $offering) {
                $label = $candidate['label'];
            }
        }

        if ($label === null) {
            return null;
        }

        $reason  = query_str('reason');
        $reason  = array_key_exists($reason, FollowUpRules::REASONS) ? $reason : 'other';
        $student = (int) $this->request->getGet('student');
        $name    = '';

        if ($student > 0) {
            $row = db_connect()->table('enrollments e')
                ->select("TRIM(CONCAT_WS(' ', up.first_name, up.last_name)) AS name", false)
                ->join('user_profiles up', 'up.user_id = e.student_user_id', 'left')
                ->where(['e.offering_id' => $offering, 'e.student_user_id' => $student])
                ->get()->getRowArray();

            // A student who is not in the course is simply not part of the request.
            $student = $row === null ? 0 : $student;
            $name    = (string) ($row['name'] ?? '');
        }

        $short = trim(explode('·', $label)[0]);

        return [
            'offering'     => $offering,
            'label'        => $label,
            'student'      => $student,
            'student_name' => $name,
            'reason'       => $reason,
            'title'        => $reason === 'other' ? '' : FollowUpRules::REASONS[$reason] . ': ' . ($name !== '' ? $name . ', ' : '') . $short,
        ];
    }

    /**
     * @param array{success: bool, message: string} $result
     */
    private function answer(array $result, string $field, ?string $box = null): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        // Back to the role's tab of the one Follow-ups page.
        $back      = site_url('follow-ups') . '?' . http_build_query(array_filter(['tab' => $this->area(), 'box' => $box]));

        if (! $result['success']) {
            return $wantsJson
                ? $this->response->setStatusCode(422)->setJSON(['errors' => [$field => $result['message']], 'message' => $result['message']])
                : redirect()->to($back)->with('error', $result['message']);
        }

        return $wantsJson
            ? $this->response->setJSON(['message' => $result['message'], 'redirect' => $back])
            : redirect()->to($back)->with('message', $result['message']);
    }
}
