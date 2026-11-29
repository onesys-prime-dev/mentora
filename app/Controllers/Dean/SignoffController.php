<?php

declare(strict_types=1);

namespace App\Controllers\Dean;

use App\Controllers\Approvals\CombinedApprovalsController;
use App\Controllers\BaseController;
use App\Services\Courses\Grades\GradeSignoffService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The dean's term-end sign-off actions; the page is the College tab of /signoff
 * (CombinedApprovalsController). Signing off, alone or for
 * a program's ready sections, asks for the password again (the reauth filter on
 * the routes); reopening a sign-off needs a reason. The actions answer JSON for
 * the dialog that sends them, and redirect with a message without JavaScript.
 * Who may sign off what is the service's check.
 */
class SignoffController extends BaseController
{
    public function signOff(int $offeringId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->signOff(auth()->user(), $offeringId, 'dean'));
    }

    public function signOffProgram(int $programId, int $termId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->signOffProgram(auth()->user(), $programId, $termId, 'dean'), 'term', $termId);
    }

    public function reopen(int $offeringId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeSignoffService())->reopen(auth()->user(), $offeringId, (string) $this->request->getPost('reason'), 'dean'), 'reason');
    }

    /**
     * @param array{success: bool, message: string} $result
     */
    private function answer(array $result, string $field = 'sign-off', ?int $termId = null): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        $back      = CombinedApprovalsController::back('signoff', 'college', $termId !== null ? ['term' => $termId] : []);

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
