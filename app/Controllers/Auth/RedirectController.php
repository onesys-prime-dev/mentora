<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\Auth\ActiveRoleService;

class RedirectController extends BaseController
{
    public function switchRole()
    {
        if (! auth()->loggedIn()) {
            return $this->response
                ->setStatusCode(401)
                ->setJSON(['error' => 'Authentication required.']);
        }

        $role = $this->request->getPost('role');

        if (! is_string($role) || ! (new ActiveRoleService())->switchTo(auth()->user(), $role)) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['error' => 'You cannot switch to that role.']);
        }

        // Every role's home is the one home (D22).
        return $this->response->setJSON(['redirect' => site_url('/')]);
    }
}
