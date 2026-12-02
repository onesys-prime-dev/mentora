<?php

declare(strict_types=1);

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Controllers\Approvals\CombinedApprovalsController;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The dean's decisions on grade-override requests of their college that the
 * chairperson endorsed (or that skipped the chairperson): approve or reject. The
 * page is the College tab of /approvals (CombinedApprovalsController). Approving changes the grade through the grading
 * engine; rejecting changes nothing. The decisions answer JSON for the dialog
 * that sends them, and redirect with a message without JavaScript. Who may
 * decide which request is the service's check.
 */
class ApprovalsController extends BaseController
{
    public function approve(int $requestId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeOverrideRequestService())->approve(auth()->user(), $requestId, (string) $this->request->getPost('comment'), 'dean'));
    }

    public function reject(int $requestId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeOverrideRequestService())->reject(auth()->user(), $requestId, (string) $this->request->getPost('reason'), 'dean'), 'reason');
    }

    /**
     * @param array{success: bool, message: string} $result
     */
    private function answer(array $result, string $field = 'comment'): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        $back      = CombinedApprovalsController::back('approvals', 'college');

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
