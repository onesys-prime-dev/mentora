<?php

declare(strict_types=1);

namespace App\Controllers\Institution;

use App\Controllers\Approvals\CombinedApprovalsController;
use App\Controllers\BaseController;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The institution administrator's decisions (audit decision 1.1) on the
 * grade-override requests of colleges with no dean who may approve them:
 * approve or reject (no send-back, 1.3). The page is the Institution tab of
 * /approvals (CombinedApprovalsController); who may decide which
 * request is the service's check (one's own as self-reviewed, D6; the first decision
 * wins, 1.4).
 */
class ApprovalsController extends BaseController
{
    public function approve(int $requestId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeOverrideRequestService())->approve(auth()->user(), $requestId, (string) $this->request->getPost('comment'), 'institutional_admin'));
    }

    public function reject(int $requestId): ResponseInterface|RedirectResponse
    {
        return $this->answer((new GradeOverrideRequestService())->reject(auth()->user(), $requestId, (string) $this->request->getPost('reason'), 'institutional_admin'), 'reason');
    }

    /**
     * @param array{success: bool, message: string} $result
     */
    private function answer(array $result, string $field = 'comment'): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        $back      = CombinedApprovalsController::back('approvals', 'institution');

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
