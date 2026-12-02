<?php

declare(strict_types=1);

namespace App\Controllers\Institution;

use App\Controllers\Approvals\CombinedApprovalsController;
use App\Controllers\BaseController;
use App\Services\Courses\Grades\GradeSignoffService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The institution administrator's Sign-off (audit decisions 2.1, 2.4): the
 * finalized grades of colleges with no dean who may sign them off, per
 * section or for a program's ready sections, with the password asked first
 * (see the routes), and reopening with a reason. The page is the Institution tab
 * of /signoff; a section the administrator teaches is signed off as self-reviewed
 * (D6). Who may sign off what is the service's check.
 */
class SignoffController extends BaseController
{
    public function signOff(int $offeringId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->signOff(auth()->user(), $offeringId, 'institutional_admin'));
    }

    public function signOffProgram(int $programId, int $termId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->signOffProgram(auth()->user(), $programId, $termId, 'institutional_admin'), 'term', $termId);
    }

    public function reopen(int $offeringId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->reopen(auth()->user(), $offeringId, (string) $this->request->getPost('reason'), 'institutional_admin'), 'reason');
    }

    /**
     * @param array{success: bool, message: string} $result
     */
    private function answer(array $result, string $field = 'sign-off', ?int $termId = null): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        $back      = CombinedApprovalsController::back('signoff', 'institution', $termId !== null ? ['term' => $termId] : []);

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
