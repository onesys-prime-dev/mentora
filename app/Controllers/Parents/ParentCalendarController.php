<?php

declare(strict_types=1);

namespace App\Controllers\Parents;

use App\Controllers\BaseController;
use App\Services\Parents\ParentAccessService;
use App\Services\Parents\ParentCalendarEvents;
use App\Services\Parents\ParentPortal;
use App\Services\Subscriptions\PlanLimits;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * A child's calendar JSON, for the parent. The page is a chip of the one
 * Calendar now (D28, Calendar\CalendarController). Read-only, and nothing
 * private to the child (their reminders) is ever in it. The route filter has
 * already answered 404 for a child the parent is not linked to; a
 * switched-off portal gives the JSON nothing.
 */
class ParentCalendarController extends BaseController
{
    public function events(int $studentId): ResponseInterface
    {
        if (! $this->portalOn()) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => 'The parent portal is switched off.']);
        }

        $from = query_str('from');
        $to   = query_str('to');

        if (! strtotime($from) || ! strtotime($to)) {
            return $this->response->setStatusCode(400)->setJSON(['success' => false, 'message' => 'Invalid date range.']);
        }

        $data = (new ParentCalendarEvents())->forRange($this->child($studentId), $from, $to);

        return $this->response->setJSON(['success' => true, 'events' => $data['events']]);
    }

    private function portalOn(): bool
    {
        return (new ParentPortal())->enabled((new PlanLimits())->institutionOf((int) auth()->id()));
    }

    private function child(int $studentId): \CodeIgniter\Shield\Entities\User
    {
        return (new ParentAccessService())->childUser(auth()->user(), $studentId) ?? throw PageNotFoundException::forPageNotFound();
    }
}
