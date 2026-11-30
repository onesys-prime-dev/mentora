<?php

declare(strict_types=1);

namespace App\Controllers\Parents;

use App\Controllers\BaseController;
use App\Models\Academic\AcademicTermModel;
use App\Models\Users\UserProfileModel;
use App\Services\Parents\ParentAccessService;
use App\Services\Parents\ParentDashboardService;
use App\Services\Parents\ParentPortal;
use App\Services\Subscriptions\PlanLimits;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * One child's glass dashboard (D30; the home's parent section links each child here). It shows one of three
 * things: the portal is off (and no child data is read at all), the parent is linked to nobody (both blocked
 * states), or the chosen child's dashboard. A child the parent is not linked to, while they have one, is the
 * route filter's 404 before this runs.
 */
class ParentDashboardController extends BaseController
{
    public function child(int $studentId): string
    {
        $user = auth()->user();
        $data = ['title' => 'Parent', 'page' => 'dashboard', 'user' => $user];

        if (! (new ParentPortal())->enabled((new PlanLimits())->institutionOf((int) $user->id))) {
            return view('pages/parent/portal-off', $data);
        }

        $access   = new ParentAccessService();
        $children = $access->children($user);

        if ($children === []) {
            return view('pages/parent/not-linked', $data);
        }

        $dashboard = (new ParentDashboardService())->forChild($user, $studentId);
        $child     = $access->childUser($user, $studentId);

        if ($dashboard === null || $child === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        // Only the programme name of the child's profile reaches the page.
        $program = (string) ((new UserProfileModel())->retrieveUserProfile($child)['program_name'] ?? '');

        return view('pages/parent/dashboard', ['title' => $dashboard['child']['name']] + $data + [
            'fullHeight' => true,
            'dashboard' => $dashboard,
            'program'   => $program,
            'term'      => (new AcademicTermModel())->retrieveActiveAcademicTerm((int) $children[0]['institution_id']),
        ]);
    }
}
