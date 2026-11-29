<?php

namespace App\Controllers\Schedule;

use App\Controllers\BaseController;
use App\Services\Courses\ScheduleService;
use App\Services\Navigation\PageBlocks;

class ScheduleController extends BaseController
{
    protected ScheduleService $scheduleService;

    public function __construct()
    {
        $this->scheduleService = new ScheduleService();
    }

    /** The one Schedule (D28): the classes of every role the person holds, a chip per role when there are two or more. */
    public function index(): string
    {
        $user    = auth()->user();
        $sources = array_map(static fn (array $b): array => ['key' => $b['key'], 'role' => $b['role'], 'label' => $b['label']], PageBlocks::for($user, 'schedule'));
        $shell   = ['title' => 'Schedule', 'page' => 'schedule', 'previousPage' => 'dashboard', 'fullHeight' => true, 'user' => $user, 'sources' => $sources, 'loadError' => false];

        try {
            $data = $this->scheduleService->forRoles($user, array_column($sources, 'role'));
        } catch (\Throwable $e) {
            log_message('error', 'Schedule failed to load: ' . $e->getMessage());
            $data = ['loadError' => true];
        }

        return view('pages/schedule/index', $data + $shell);
    }
}
