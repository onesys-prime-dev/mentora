<?php

declare(strict_types=1);

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Services\Courses\CollegeAnnouncementService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The dean's announcements to their college: posting a new one (to the college, a department or a program,
 * for everyone, staff or students), editing and ending one. The list is "Posted" on the one Announcements
 * page (D31), where these forms are. The actions answer JSON for the dialog that sends them (an error beside
 * its field), and redirect back there with a message without JavaScript. Who may do what is the service's check.
 */
class CollegeAnnouncementsController extends BaseController
{
    public function store(): ResponseInterface|RedirectResponse
    {
        return $this->answer((new CollegeAnnouncementService())->post(auth()->user(), (array) $this->request->getPost()));
    }

    public function update(int $id): ResponseInterface|RedirectResponse
    {
        return $this->answer((new CollegeAnnouncementService())->edit(auth()->user(), $id, (array) $this->request->getPost()));
    }

    public function end(int $id): ResponseInterface|RedirectResponse
    {
        return $this->answer((new CollegeAnnouncementService())->end(auth()->user(), $id));
    }

    /**
     * @param array{success: bool, message: string, errors?: array<string, string>} $result
     */
    private function answer(array $result): ResponseInterface|RedirectResponse
    {
        $wantsJson = $this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
        $back      = site_url('announcements') . '?level=posted';

        if (! $result['success']) {
            $errors = ($result['errors'] ?? []) !== [] ? $result['errors'] : ['message' => $result['message']];

            return $wantsJson
                ? $this->response->setStatusCode(422)->setJSON(['errors' => $errors, 'message' => $result['message']])
                : redirect()->to($back)->with('error', $result['message']);
        }

        return $wantsJson
            ? $this->response->setJSON(['message' => $result['message'], 'redirect' => $back])
            : redirect()->to($back)->with('message', $result['message']);
    }
}
