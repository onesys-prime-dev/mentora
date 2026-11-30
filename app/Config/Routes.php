<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// The one home for every mix of roles (D22); the system administrator's is admin/dashboard.
$routes->get('/', 'Dashboard\DashboardController::index');
$routes->get('needs-you', 'Dashboard\DashboardController::needsYou', ['filter' => ['session', 'readonly']]);
$routes->post('dashboard/layout', 'Dashboard\DashboardController::saveLayout', ['filter' => 'session']);
$routes->post('role/switch', 'Auth\RedirectController::switchRole');

// Shield's routes, except its GET logout: signing out is a button (POST), so a link or an image can't sign anyone out.
service('auth')->routes($routes, ['except' => ['logout']]);
$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout']);

// Public liveness check for the deploy pipeline; see HealthController.
$routes->get('health', 'HealthController::index');

// An invited person sets their password here, from the emailed link. Public on
// purpose: they have no account yet; the secret in the link is the proof.
$routes->get('invitation/(:segment)', 'InvitationController::show/$1');
$routes->post('invitation/(:segment)', 'InvitationController::accept/$1');

// A person who was sent a password reset link chooses a new password here. Public
// on purpose (they are locked out); the secret in the link is the proof.
$routes->get('reset-password/(:segment)', 'PasswordResetController::show/$1');
$routes->post('reset-password/(:segment)', 'PasswordResetController::complete/$1');

// The link sent to a new email address (D17): the page asks, the POST confirms, so a mail scanner
// opening the link changes nothing. Public like reset-password (works signed in too); the token is the proof.
$routes->get('email-change/(:segment)', 'Profiles\EmailChangeController::show/$1');
$routes->post('email-change/(:segment)', 'Profiles\EmailChangeController::confirm/$1');

// Leaving a "view as" session. Outside the role areas on purpose: while viewing, the session
// is the other person's and must not need the admin group to get out (the filter allows it).
$routes->post('impersonation/stop', 'Admin\ImpersonationController::stop');

// The hourly scheduler check, called from GitHub's uptime workflow: no session, a shared secret only
// (SchedulerCheckFilter, audit U2).
$routes->post('internal/scheduler-check', 'Internal\SchedulerCheckController::run', ['filter' => 'schedulercheck']);

// The question-builder worker's side of the job queue: no session, loopback and
// a shared secret only (AiWorkerFilter).
$routes->group('internal/ai', ['filter' => 'aiworker'], function ($routes) {
    $routes->post('claim', 'Internal\AiJobsController::claim');
    $routes->post('heartbeat', 'Internal\AiJobsController::heartbeat');
    $routes->post('progress', 'Internal\AiJobsController::progress');
    $routes->post('complete', 'Internal\AiJobsController::complete');
    $routes->post('fail', 'Internal\AiJobsController::fail');
});

// A signed-in person's own notifications, for every role.
$routes->get('notifications', 'NotificationController::index', ['filter' => 'session']);
$routes->get('notifications/feed', 'NotificationController::feed', ['filter' => 'session']);
$routes->get('notifications/latest', 'NotificationController::latest', ['filter' => 'session']);
$routes->post('notifications/delete', 'NotificationController::delete', ['filter' => 'session']);
$routes->post('notifications/read', 'NotificationController::read', ['filter' => 'session']);

// Everyone's own profile, for every role. The old student/profile and parent/profile GETs (kept in their groups) redirect here.
$routes->get('profile', 'Profiles\ProfileController::index', ['filter' => 'session']);
$routes->post('profile/checklist/dismiss', 'Profiles\ProfileController::dismissChecklist', ['filter' => ['session', 'readonly']]);
$routes->post('profile/(identity|about|staff)', 'Profiles\ProfileController::update/$1', ['filter' => ['session', 'readonly']]);
// Asking the school to correct an official detail (FR7); a system administrator edits their own directly (FR7.6).
$routes->post('profile/corrections', 'Profiles\ProfileController::requestCorrection', ['filter' => ['session', 'readonly']]);
$routes->post('profile/identity-official', 'Profiles\ProfileController::updateOfficial', ['filter' => ['session', 'readonly']]);
// Other people's profiles (D20): the page, the popover card and the modal panel. Anyone the viewer
// may not see answers 404. Message starts (or reopens) a direct conversation as the Messages API does.
$routes->get('people/(:num)', 'Profiles\PersonProfileController::show/$1', ['filter' => 'session']);
$routes->get('people/(:num)/card', 'Profiles\PersonProfileController::card/$1', ['filter' => 'session']);
$routes->get('people/(:num)/panel', 'Profiles\PersonProfileController::panel/$1', ['filter' => 'session']);
$routes->get('people/(:num)/photo/(64|256)', 'Profiles\ProfilePhotoController::show/$1/$2', ['filter' => 'session']);
$routes->post('profile/photo', 'Profiles\ProfilePhotoController::upload', ['filter' => ['session', 'readonly']]);
$routes->post('profile/photo/remove', 'Profiles\ProfilePhotoController::remove', ['filter' => ['session', 'readonly']]);
// Account settings, for every role (D21). No `readonly`: your own security stays yours in a read-only institution (D29-C3).
$routes->get('settings', 'Profiles\AccountSettingsController::index', ['filter' => 'session']);
$routes->post('settings/password', 'Profiles\AccountSettingsController::changePassword', ['filter' => 'session']);
$routes->post('settings/password-link', 'Profiles\AccountSettingsController::sendPasswordLink', ['filter' => 'session']);
$routes->post('settings/two-factor', 'Profiles\AccountSettingsController::twoFactor', ['filter' => 'session']);
$routes->post('settings/sign-out-others', 'Profiles\AccountSettingsController::signOutOthers', ['filter' => 'session']);
$routes->post('settings/notifications', 'Profiles\AccountSettingsController::saveNotifications', ['filter' => 'session']);
$routes->post('people/(:num)/message', 'Profiles\PersonProfileController::message/$1', ['filter' => ['session', 'messages', 'readonly', 'permission:messages.use']]);

// Every uploaded file (videos, PDFs, submitted work, AI sources) is served
// here; access is decided per file by FileAccessService.
$routes->get('files/(:num)', 'FileController::show/$1', ['filter' => 'session']);

// One Courses page for every role (D25): a tab per role block; each block checks its own role's permission.
$routes->get('courses', 'Courses\CombinedCoursesController::index', ['filter' => ['session', 'readonly']]);

// One Grades page for every role (D26): a tab per role block (a child each for a parent); each block checks its own role's permission.
$routes->get('grades', 'Grades\GradesController::index', ['filter' => ['session', 'readonly']]);

// One Approvals page and one Sign-off page (D27): a tab per deciding role; each tab checks its own role's permission.
// Only the pages merge: each tab's forms post to its role's own action routes below (R26).
$routes->get('approvals', 'Approvals\CombinedApprovalsController::approvals', ['filter' => ['session', 'readonly']]);
$routes->get('signoff', 'Approvals\CombinedApprovalsController::signoff', ['filter' => ['session', 'readonly']]);

// One Monitor page (D29): a tab per overseeing role (College = dean, Program = chairperson); each tab checks its own
// role's permission. The data endpoints stay on each role's own API below.
$routes->get('monitor', 'Monitor\MonitorController::index', ['filter' => ['session', 'readonly']]);

// One Announcements page (D31): what reaches the person through every role held, the dean's college posts beside it,
// and "New announcement" for each level they may post at. Posting stays on each level's own route below (R26).
$routes->get('announcements', 'Announcements\AnnouncementsController::index', ['filter' => ['session', 'readonly']]);

// One Follow-ups page (D31, D25): a tab per sending role held; each tab's forms post to that role's own routes below.
$routes->get('follow-ups', 'FollowUps\FollowUpsController::index', ['filter' => ['session', 'readonly']]);

// One Teaching load page (D31): the dean's college, a chairperson's department(s); each tab checks its own role.
$routes->get('teaching-load', 'TeachingLoad\TeachingLoadController::index', ['filter' => ['session', 'readonly']]);
$routes->get('teaching-load/(:num)', 'TeachingLoad\TeachingLoadController::show/$1', ['filter' => ['session', 'readonly']]);

// One Calendar and one Schedule (D28): the events and classes of every role held, a chip per role (a child each for a
// parent). Each source is read as its role; adding and editing still go through that role's own API below.
$routes->get('calendar', 'Calendar\CalendarController::index', ['filter' => ['session', 'readonly']]);
$routes->get('calendar/events', 'Calendar\CalendarController::all', ['filter' => ['session', 'readonly']]);
$routes->get('schedule', 'Schedule\ScheduleController::index', ['filter' => ['session', 'readonly']]);

$routes->group('student', ['filter' => ['role:student', 'readonly']], function ($routes) {
    // Moved to the one Announcements page (D31); this keeps old links and bookmarks working.
    $routes->get('announcements', 'Announcements\AnnouncementsController::legacy');
    // The old dashboard is the one home (D22); the group's filter still refuses first.
    $routes->get('/', 'Dashboard\DashboardController::legacy');
    $routes->get('dashboard', 'Dashboard\DashboardController::legacy');

    // The student's profile moved to /profile.
    $routes->get('profile', 'Profiles\ProfileController::legacy');

    // The list moved to /courses (D25); this keeps old links and bookmarks working.
    $routes->get('courses', 'Courses\CombinedCoursesController::legacy/enrolled', ['filter' => 'permission:courses.view']);
    $routes->get('courses/(:num)/(:segment)', 'Courses\CourseController::redirect/$1/$2', ['filter' => ['permission:courses.view', 'coursemember:student']]);
    $routes->get('courses/(:num)/(:segment)/modules/items/(:num)', 'Courses\CourseController::view/$1/$2/modules/$3', ['filter' => ['permission:courses.view', 'coursemember:student']]);
    $routes->get('courses/(:num)/(:segment)/(:segment)', 'Courses\CourseController::view/$1/$2/$3', ['filter' => ['permission:courses.view', 'coursemember:student']]);

    $routes->get('calendar', 'Calendar\CalendarController::legacy/calendar'); // moved to the one Calendar (D28)

    $routes->group('api/calendar', ['filter' => 'closedoffering'], function ($routes) {
        $routes->get('events', 'Calendar\CalendarController::events');

        $routes->post('reminders', 'Calendar\ReminderController::store');
        $routes->patch('reminders/(:num)/done', 'Calendar\ReminderController::markDone/$1');
        $routes->delete('reminders/(:num)', 'Calendar\ReminderController::destroy/$1');
    });
    $routes->get('schedule', 'Calendar\CalendarController::legacy/schedule'); // moved to the one Schedule (D28)

    // Their grades moved to /grades (D26); this keeps old links and bookmarks working.
    $routes->get('grades', 'Grades\GradesController::legacy/student', ['filter' => 'permission:courses.view']);

    // A course's small grade breakdown, loaded when its row on the Grades page is expanded.
    $routes->get('api/grades/courses/(:num)', 'Grades\StudentCourseGradesController::show/$1', ['filter' => ['permission:courses.view', 'coursemember:student']]);

    $routes->group('api/courses', ['filter' => ['permission:courses.view', 'coursemember:student', 'assessmentscope', 'closedoffering']], function ($routes) {
        $routes->get('(:num)/overview', 'Courses\OverviewController::show/$1');
        $routes->get('(:num)/announcements', 'Courses\AnnouncementController::show/$1');
        $routes->get('(:num)/announcements/more', 'Courses\AnnouncementController::loadMore/$1');
        $routes->post('(:num)/announcements/(:num)/reply', 'Courses\AnnouncementController::reply/$1/$2');
        $routes->delete('(:num)/announcements/replies/(:num)', 'Courses\AnnouncementController::deleteReply/$1/$2');
        $routes->post('(:num)/announcements/(:num)/react', 'Courses\AnnouncementController::react/$1/$2');

        $routes->get('(:num)/modules', 'Courses\ModuleController::show/$1');
        $routes->get('(:num)/modules/(:num)', 'Courses\ModuleController::showModule/$1/$2');
        $routes->get('(:num)/modules/items/(:num)', 'Courses\ModuleController::viewLearningItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/complete', 'Courses\ModuleController::completeLearningItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/progress', 'Courses\ModuleController::saveLearningItemProgress/$1/$2');

        $routes->get('(:num)/resources', 'Courses\ResourceController::show/$1');
        $routes->get('(:num)/discussions', 'Courses\DiscussionController::show/$1');
        $routes->get('(:num)/discussions/more', 'Courses\DiscussionController::loadMore/$1');
        $routes->get('(:num)/discussions/(:num)', 'Courses\DiscussionController::thread/$1/$2');
        $routes->post('(:num)/discussions/attachments', 'Courses\DiscussionController::uploadAttachment/$1');
        $routes->post('(:num)/discussions', 'Courses\DiscussionController::store/$1');
        $routes->patch('(:num)/discussions/(:num)', 'Courses\DiscussionController::update/$1/$2');
        $routes->delete('(:num)/discussions/(:num)', 'Courses\DiscussionController::destroy/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/pin', 'Courses\DiscussionController::pin/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/lock', 'Courses\DiscussionController::lock/$1/$2');
        $routes->post('(:num)/discussions/(:num)/reply', 'Courses\DiscussionController::reply/$1/$2');
        $routes->delete('(:num)/discussions/replies/(:num)', 'Courses\DiscussionController::deleteReply/$1/$2');
        $routes->post('(:num)/discussions/(:num)/react', 'Courses\DiscussionController::react/$1/$2');
        $routes->post('(:num)/discussions/(:num)/answer', 'Courses\DiscussionController::markAnswer/$1/$2');

        $routes->get('(:num)/assessments', 'Courses\Assessments\AssessmentController::show/$1');
        $routes->get('(:num)/assessments/(:num)/view', 'Courses\Assessments\AssessmentController::viewAssessment/$1/$2');

        $routes->get('(:num)/assessments/(:num)/take', 'Courses\Assessments\QuizAttemptController::start/$1/$2');
        // The same page with the password given: starts the attempt of a quiz that has one, only if it is right.
        $routes->post('(:num)/assessments/(:num)/take', 'Courses\Assessments\QuizAttemptController::unlock/$1/$2');
        $routes->post('(:num)/submissions/(:num)/questions/(:num)/answer', 'Courses\Assessments\QuizAttemptController::saveAnswer/$2/$3');
        $routes->post('(:num)/submissions/(:num)/submit', 'Courses\Assessments\QuizAttemptController::submit/$2');
        // What the quiz page saw during the attempt: the student left the page, left fullscreen, tried to copy...
        $routes->post('(:num)/submissions/(:num)/security-events', 'Courses\Assessments\QuizAttemptController::securityEvent/$2');

        $routes->post('(:num)/assessments/(:num)/assignment-submissions', 'Courses\Assessments\AssignmentSubmissionController::submit/$1/$2');

        // The student's own group of a group activity: state, join, leave, switch (screens 3A, 3C).
        $routes->get('(:num)/assessments/(:num)/my-group', 'Courses\Groups\StudentGroupController::show/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/join', 'Courses\Groups\StudentGroupController::join/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/leave', 'Courses\Groups\StudentGroupController::leave/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/switch', 'Courses\Groups\StudentGroupController::switch/$1/$2');
        // Leader vote, rename, proposals and invitations (screens 3A, 3B, 3E).
        $routes->post('(:num)/assessments/(:num)/my-group/vote', 'Courses\Groups\StudentGroupController::vote/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/rename', 'Courses\Groups\StudentGroupController::rename/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/propose', 'Courses\Groups\StudentGroupController::propose/$1/$2');
        $routes->post('(:num)/assessments/(:num)/my-group/invitations/(:num)/accept', 'Courses\Groups\StudentGroupController::accept/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/my-group/invitations/(:num)/decline', 'Courses\Groups\StudentGroupController::decline/$1/$2/$3');
        // The student's own group on an ungraded learning item (screen 3D): roster, completion status, join, leave, switch.
        $routes->get('(:num)/learning-items/(:num)/my-group', 'Courses\Groups\StudentLearningItemGroupController::show/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/my-group/join', 'Courses\Groups\StudentLearningItemGroupController::join/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/my-group/leave', 'Courses\Groups\StudentLearningItemGroupController::leave/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/my-group/switch', 'Courses\Groups\StudentLearningItemGroupController::switch/$1/$2');

        $routes->post('(:num)/submissions/(:num)/feedback', 'Courses\Assessments\AssessmentFeedbackController::store/$2');

        $routes->get('(:num)/grades', 'Courses\GradeController::show/$1');
        $routes->get('(:num)/grades/report/mine', 'Courses\Grades\GradeReportController::mine/$1');
    });
});

$routes->group('instructor', ['filter' => ['role:instructor', 'readonly']], function ($routes) {
    // Moved to the one Announcements page (D31); this keeps old links and bookmarks working.
    $routes->get('announcements', 'Announcements\AnnouncementsController::legacy');

    // Follow-up requests: a new request, the reply thread and closing (the list is the one Follow-ups page).
    $routes->get('follow-ups', 'FollowUps\FollowUpsController::legacy/instructor'); // moved to the one Follow-ups page (D31)
    $routes->post('follow-ups/(:num)/reply', 'FollowUps\FollowUpsController::reply/$1');
    $routes->post('follow-ups/(:num)/done', 'FollowUps\FollowUpsController::done/$1');
    // The old dashboard is the one home (D22); the group's filter still refuses first.
    $routes->get('/', 'Dashboard\DashboardController::legacy');
    $routes->get('dashboard', 'Dashboard\DashboardController::legacy');

    // The list moved to /courses (D25); this keeps old links and bookmarks working.
    $routes->get('courses', 'Courses\CombinedCoursesController::legacy/teaching', ['filter' => 'permission:courses.view']);

    // Grades across every section they teach moved to /grades (D26); this keeps old links and bookmarks working.
    $routes->get('grades', 'Grades\GradesController::legacy/instructor', ['filter' => 'permission:courses.view']);
    // Across every section of a term: finalize the ready ones, download every class gradebook in one file.
    $routes->post('grades/finalize-ready', 'Grades\GradesBulkController::finalizeReady', ['filter' => 'permission:courses.view']);
    $routes->get('grades/download', 'Grades\GradesBulkController::download', ['filter' => 'permission:courses.view']);

    $routes->get('courses/(:num)/(:segment)', 'Courses\CourseController::redirect/$1/$2', ['filter' => ['permission:courses.view', 'coursemember:instructor']]);
    $routes->get('courses/(:num)/(:segment)/modules/items/(:num)', 'Courses\CourseController::view/$1/$2/modules/$3', ['filter' => ['permission:courses.view', 'coursemember:instructor']]);
    $routes->get('courses/(:num)/(:segment)/(:segment)', 'Courses\CourseController::view/$1/$2/$3', ['filter' => ['permission:courses.view', 'coursemember:instructor']]);

    $routes->get('calendar', 'Calendar\CalendarController::legacy/calendar'); // moved to the one Calendar (D28)

    $routes->group('api/calendar', ['filter' => 'closedoffering'], function ($routes) {
        $routes->get('events', 'Calendar\CalendarController::events');

        $routes->post('reminders', 'Calendar\ReminderController::store');
        $routes->patch('reminders/(:num)/done', 'Calendar\ReminderController::markDone/$1');
        $routes->delete('reminders/(:num)', 'Calendar\ReminderController::destroy/$1');

        $routes->post('announcements', 'Courses\AnnouncementController::storeFromCalendar', ['filter' => 'coursepermission:announcements.manage']);
    });

    $routes->get('schedule', 'Calendar\CalendarController::legacy/schedule'); // moved to the one Schedule (D28)

    $routes->group('api/courses', ['filter' => ['permission:courses.view', 'coursemember:instructor', 'assessmentscope', 'closedoffering', 'coursepermission']], function ($routes) {
        // Group sets: reusable groupings of a course's students (instructor and chairperson change them, the dean only reads).
        $routes->get('(:num)/groups', 'Courses\Groups\GroupsTabController::show/$1');
        $routes->get('(:num)/group-sets', 'Courses\Groups\GroupSetsController::index/$1');
        $routes->get('(:num)/group-sets/(:num)', 'Courses\Groups\GroupSetsController::show/$1/$2');
        $routes->post('(:num)/group-sets', 'Courses\Groups\GroupSetsController::create/$1');
        $routes->put('(:num)/group-sets/(:num)', 'Courses\Groups\GroupSetsController::update/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/archive', 'Courses\Groups\GroupSetsController::archive/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/groups', 'Courses\Groups\GroupSetsController::addGroup/$1/$2');
        $routes->put('(:num)/group-sets/(:num)/groups/(:num)', 'Courses\Groups\GroupSetsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/group-sets/(:num)/groups/(:num)', 'Courses\Groups\GroupSetsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/groups/(:num)/members', 'Courses\Groups\GroupSetsController::addMember/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/members/move', 'Courses\Groups\GroupSetsController::moveMember/$1/$2');
        $routes->delete('(:num)/group-sets/(:num)/members/(:num)', 'Courses\Groups\GroupSetsController::removeMember/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/generate/preview', 'Courses\Groups\GroupSetsController::generatePreview/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/generate', 'Courses\Groups\GroupSetsController::generateSave/$1/$2');
        // Activity groups: an assignment's own copy of groups (group activities, screen 2A).
        $routes->get('(:num)/assessments/(:num)/groups', 'Courses\Groups\ActivityGroupsController::show/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/attach', 'Courses\Groups\ActivityGroupsController::attach/$1/$2');
        $routes->put('(:num)/assessments/(:num)/groups/settings', 'Courses\Groups\ActivityGroupsController::settings/$1/$2');
        $routes->delete('(:num)/assessments/(:num)/groups', 'Courses\Groups\ActivityGroupsController::detach/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/recopy', 'Courses\Groups\ActivityGroupsController::recopy/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/copy-from', 'Courses\Groups\ActivityGroupsController::copyFrom/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/groups', 'Courses\Groups\ActivityGroupsController::addGroup/$1/$2');
        $routes->put('(:num)/assessments/(:num)/groups/groups/(:num)', 'Courses\Groups\ActivityGroupsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/assessments/(:num)/groups/groups/(:num)', 'Courses\Groups\ActivityGroupsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/members', 'Courses\Groups\ActivityGroupsController::addMember/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/members/move', 'Courses\Groups\ActivityGroupsController::moveMember/$1/$2');
        $routes->delete('(:num)/assessments/(:num)/groups/members/(:num)', 'Courses\Groups\ActivityGroupsController::removeMember/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/unlock', 'Courses\Groups\ActivityGroupsController::unlock/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/late-members', 'Courses\Groups\ActivityGroupsController::addLateMember/$1/$2/$3');
        $routes->get('(:num)/assessments/(:num)/groups/proposals', 'Courses\Groups\ActivityGroupsController::proposals/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/approve', 'Courses\Groups\ActivityGroupsController::approve/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/decline', 'Courses\Groups\ActivityGroupsController::decline/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/leader', 'Courses\Groups\ActivityGroupsController::setLeader/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/extension', 'Courses\Groups\ActivityGroupsController::extend/$1/$2/$3');
        // Groups on an ungraded learning item (D12, D13): grouping and completion only, no leader, grading or freeze.
        $routes->get('(:num)/learning-items/(:num)/groups', 'Courses\Groups\LearningItemGroupsController::show/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/attach', 'Courses\Groups\LearningItemGroupsController::attach/$1/$2');
        $routes->put('(:num)/learning-items/(:num)/groups/settings', 'Courses\Groups\LearningItemGroupsController::settings/$1/$2');
        $routes->delete('(:num)/learning-items/(:num)/groups', 'Courses\Groups\LearningItemGroupsController::detach/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/recopy', 'Courses\Groups\LearningItemGroupsController::recopy/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/copy-from', 'Courses\Groups\LearningItemGroupsController::copyFrom/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/groups', 'Courses\Groups\LearningItemGroupsController::addGroup/$1/$2');
        $routes->put('(:num)/learning-items/(:num)/groups/groups/(:num)', 'Courses\Groups\LearningItemGroupsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/learning-items/(:num)/groups/groups/(:num)', 'Courses\Groups\LearningItemGroupsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/learning-items/(:num)/groups/groups/(:num)/members', 'Courses\Groups\LearningItemGroupsController::addMember/$1/$2/$3');
        $routes->post('(:num)/learning-items/(:num)/groups/members/move', 'Courses\Groups\LearningItemGroupsController::moveMember/$1/$2');
        $routes->delete('(:num)/learning-items/(:num)/groups/members/(:num)', 'Courses\Groups\LearningItemGroupsController::removeMember/$1/$2/$3');
        // Grade Work's group view (screen 2B): the activity's groups, one group, the atomic save, reopen and the post-grading decisions (4D).
        $routes->get('(:num)/assessments/(:num)/group-grading', 'Courses\Groups\GroupGradeController::index/$1/$2');
        $routes->get('(:num)/assessments/(:num)/group-grading/(:num)', 'Courses\Groups\GroupGradeController::show/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)', 'Courses\Groups\GroupGradeController::grade/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/reopen', 'Courses\Groups\GroupGradeController::reopen/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/members/(:num)/late-decision', 'Courses\Groups\GroupGradeController::lateDecision/$1/$2/$3/$4');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/members/(:num)/drop-decision', 'Courses\Groups\GroupGradeController::dropDecision/$1/$2/$3/$4');
        $routes->get('(:num)/overview', 'Courses\OverviewController::show/$1');
        $routes->get('(:num)/announcements', 'Courses\AnnouncementController::show/$1');
        $routes->get('(:num)/announcements/more', 'Courses\AnnouncementController::loadMore/$1');
        $routes->post('(:num)/announcements', 'Courses\AnnouncementController::store/$1');
        $routes->patch('(:num)/announcements/(:num)', 'Courses\AnnouncementController::update/$1/$2');
        $routes->delete('(:num)/announcements/(:num)', 'Courses\AnnouncementController::destroy/$1/$2');
        $routes->patch('(:num)/announcements/(:num)/pin', 'Courses\AnnouncementController::togglePin/$1/$2');
        $routes->post('(:num)/announcements/attachments', 'Courses\AnnouncementController::uploadAttachment/$1');
        $routes->post('(:num)/announcements/(:num)/reply', 'Courses\AnnouncementController::reply/$1/$2');
        $routes->delete('(:num)/announcements/replies/(:num)', 'Courses\AnnouncementController::deleteReply/$1/$2');
        $routes->post('(:num)/announcements/(:num)/react', 'Courses\AnnouncementController::react/$1/$2');

        $routes->get('(:num)/modules', 'Courses\ModuleController::show/$1');
        $routes->get('(:num)/modules/(:num)', 'Courses\ModuleController::showModule/$1/$2');

        $routes->post('(:num)/modules', 'Courses\ModuleController::storeModule/$1');
        $routes->post('(:num)/modules/(:num)', 'Courses\ModuleController::updateModule/$1/$2');
        $routes->patch('(:num)/modules/(:num)/status','Courses\ModuleController::updateModuleStatus/$1/$2');
        $routes->delete('(:num)/modules/(:num)', 'Courses\ModuleController::deleteModule/$1/$2');
        $routes->patch('(:num)/modules/reorder', 'Courses\ModuleController::reorderModules/$1');
        // Copy and move a module, unit or item to another course (the choosing steps, then the action).
        $routes->get('(:num)/content-transfer/offerings', 'Courses\ContentTransferController::offerings/$1');
        $routes->get('(:num)/content-transfer/offerings/(:num)/modules', 'Courses\ContentTransferController::modules/$1/$2');
        $routes->get('(:num)/content-transfer/modules/(:num)/units', 'Courses\ContentTransferController::units/$1/$2');
        $routes->get('(:num)/content-transfer/(:segment)/(:num)/tree', 'Courses\ContentTransferController::tree/$1/$2/$3');
        $routes->post('(:num)/content-transfer/copy', 'Courses\ContentTransferController::copy/$1');
        $routes->post('(:num)/content-transfer/move', 'Courses\ContentTransferController::move/$1');

        $routes->post('(:num)/modules/(:num)/learning-units', 'Courses\ModuleController::storeLearningUnit/$1/$2');
        $routes->post('(:num)/modules/(:num)/learning-units/(:num)', 'Courses\ModuleController::updateLearningUnit/$1/$2/$3');
        $routes->patch('(:num)/learning-units/(:num)/status', 'Courses\ModuleController::updateLearningUnitStatus/$1/$2');
        $routes->delete('(:num)/modules/(:num)/learning-units/(:num)', 'Courses\ModuleController::deleteLearningUnit/$1/$2/$3');
        $routes->patch('(:num)/learning-units/reorder', 'Courses\ModuleController::reorderLearningUnits/$1');

        $routes->post('(:num)/modules/(:num)/learning-units/(:num)/learning-items', 'Courses\ModuleController::storeLearningItem/$1/$2/$3');

        $routes->get('(:num)/modules/items/(:num)', 'Courses\ModuleController::viewLearningItem/$1/$2');
        $routes->get('(:num)/modules/items/edit/(:num)', 'Courses\ModuleController::viewLearningItemEditor/$1/$2');
        $routes->patch('(:num)/modules/items/(:num)', 'Courses\ModuleController::updateLearningItem/$1/$2');
        $routes->delete('(:num)/modules/items/(:num)', 'Courses\ModuleController::deleteLearningItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/video', 'Courses\ModuleController::updateVideoItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/pdf', 'Courses\ModuleController::updatePdfItem/$1/$2');
        $routes->get('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::learningItemDependencies/$1/$2');
        $routes->get('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::moduleDependencies/$1/$2');
        $routes->get('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::learningUnitDependencies/$1/$2');
        $routes->patch('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::saveLearningItemDependencies/$1/$2');
        $routes->patch('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::saveModuleDependencies/$1/$2');
        $routes->patch('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::saveLearningUnitDependencies/$1/$2');
        $routes->patch('(:num)/modules/items/reorder', 'Courses\ModuleController::reorderLearningItems/$1');

        $routes->get('(:num)/resources', 'Courses\ResourceController::show/$1');
        $routes->get('(:num)/discussions', 'Courses\DiscussionController::show/$1');
        $routes->get('(:num)/discussions/more', 'Courses\DiscussionController::loadMore/$1');
        $routes->get('(:num)/discussions/(:num)', 'Courses\DiscussionController::thread/$1/$2');
        $routes->post('(:num)/discussions/attachments', 'Courses\DiscussionController::uploadAttachment/$1');
        $routes->post('(:num)/discussions', 'Courses\DiscussionController::store/$1');
        $routes->patch('(:num)/discussions/(:num)', 'Courses\DiscussionController::update/$1/$2');
        $routes->delete('(:num)/discussions/(:num)', 'Courses\DiscussionController::destroy/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/pin', 'Courses\DiscussionController::pin/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/lock', 'Courses\DiscussionController::lock/$1/$2');
        $routes->post('(:num)/discussions/(:num)/reply', 'Courses\DiscussionController::reply/$1/$2');
        $routes->delete('(:num)/discussions/replies/(:num)', 'Courses\DiscussionController::deleteReply/$1/$2');
        $routes->post('(:num)/discussions/(:num)/react', 'Courses\DiscussionController::react/$1/$2');
        $routes->post('(:num)/discussions/(:num)/answer', 'Courses\DiscussionController::markAnswer/$1/$2');
        $routes->get('(:num)/assessments', 'Courses\Assessments\AssessmentController::show/$1');
        $routes->post('(:num)/modules/(:num)/learning-units/(:num)/assessments', 'Courses\Assessments\AssessmentController::create/$1/$2/$3');
        $routes->get('(:num)/assessments/(:num)/view', 'Courses\Assessments\AssessmentController::viewAssessment/$1/$2');
        $routes->get('(:num)/assessments/(:num)/editor', 'Courses\Assessments\AssessmentController::editAssessment/$2');
        $routes->get('(:num)/assessments/(:num)/quiz-builder', 'Courses\Assessments\AssessmentController::quizBuilder/$2');
        $routes->patch('(:num)/assessments/(:num)', 'Courses\Assessments\AssessmentController::update/$2');
        // A quiz's password: sent only when it is being set; it is never given back.
        $routes->patch('(:num)/assessments/(:num)/password', 'Courses\Assessments\AssessmentController::setPassword/$2');
        // Specific students: the section's students with who is chosen, and saving the choice.
        $routes->get('(:num)/assessments/(:num)/assignees', 'Courses\Assessments\AssessmentController::assignees/$2');
        $routes->put('(:num)/assessments/(:num)/assignees', 'Courses\Assessments\AssessmentController::setAssignees/$2');
        $routes->delete('(:num)/assessments/(:num)', 'Courses\Assessments\AssessmentController::destroy/$2');
        $routes->patch('(:num)/assessments/(:num)/instructions', 'Courses\Assessments\AssessmentController::updateInstructions/$2');
        $routes->patch('(:num)/assessments/(:num)/submission-settings', 'Courses\Assessments\AssessmentController::updateSubmissionSettings/$2');

        $routes->get('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::index/$2');
        $routes->post('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::store/$2');
        $routes->post('(:num)/assessments/(:num)/rubrics/(:num)/select', 'Courses\Assessments\RubricController::select/$2/$3');
        $routes->get('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::show/$2');
        $routes->patch('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::update/$2');
        $routes->delete('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::destroy/$2');
        $routes->post('(:num)/rubrics/(:num)/criteria', 'Courses\Assessments\RubricController::storeCriterion/$2');
        $routes->patch('(:num)/rubric-criteria/(:num)', 'Courses\Assessments\RubricController::updateCriterion/$2');
        $routes->delete('(:num)/rubric-criteria/(:num)', 'Courses\Assessments\RubricController::destroyCriterion/$2');

        $routes->get('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::index/$2');
        $routes->post('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::store/$2');
        $routes->patch('(:num)/assessments/(:num)/questions/reorder', 'Courses\Assessments\QuestionController::reorder/$2');
        $routes->delete('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::clearAll/$2');
        $routes->get('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::show/$2');
        $routes->patch('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::update/$2');
        $routes->delete('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::destroy/$2');
        $routes->post('(:num)/questions/(:num)/duplicate', 'Courses\Assessments\QuestionController::duplicate/$2');

        $routes->get('(:num)/assessments/(:num)/grade-work', 'Courses\Assessments\GradeWorkController::show/$1/$2');
        $routes->get('(:num)/assessments/(:num)/grade-work/(:num)', 'Courses\Assessments\GradeWorkController::show/$1/$2/$3');
        $routes->patch('(:num)/submissions/(:num)/start-grading', 'Courses\Assessments\GradeWorkController::startGrading/$2');
        $routes->patch('(:num)/submissions/(:num)/reopen-grading', 'Courses\Assessments\GradeWorkController::reopenGrading/$2');
        $routes->patch('(:num)/submissions/(:num)/grade', 'Courses\Assessments\GradeWorkController::submitGrade/$2');
        $routes->patch('(:num)/submissions/(:num)/questions/(:num)/grade', 'Courses\Assessments\GradeWorkController::gradeQuestion/$2/$3');
        $routes->post('(:num)/submissions/(:num)/feedback', 'Courses\Assessments\AssessmentFeedbackController::store/$2');

        $routes->post('(:num)/generate-questions', 'Courses\Assessments\QuestionGenerationController::start/$1');
        $routes->post('(:num)/generation-batches/(:num)/next-chunk', 'Courses\Assessments\QuestionGenerationController::nextChunk/$1/$2');
        $routes->get('(:num)/generation-batches/(:num)', 'Courses\Assessments\QuestionGenerationController::show/$1/$2');
        $routes->patch('(:num)/generated-questions/(:num)', 'Courses\Assessments\QuestionGenerationController::updateQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/accept', 'Courses\Assessments\QuestionGenerationController::acceptQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/discard', 'Courses\Assessments\QuestionGenerationController::discardQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/replace', 'Courses\Assessments\QuestionGenerationController::replaceQuestion/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/accept-all', 'Courses\Assessments\QuestionGenerationController::acceptAll/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/cancel', 'Courses\Assessments\QuestionGenerationController::cancel/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/discard-all', 'Courses\Assessments\QuestionGenerationController::discardAll/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/top-up', 'Courses\Assessments\QuestionGenerationController::topUp/$1/$2');
        $routes->get('(:num)/assessments/(:num)/pending-generation', 'Courses\Assessments\QuestionGenerationController::pending/$1/$2');

        $routes->get('(:num)/assessments/(:num)/export', 'Courses\Assessments\QuestionImportExportController::export/$2');
        $routes->post('(:num)/assessments/(:num)/import/preview', 'Courses\Assessments\QuestionImportExportController::preview/$2');
        $routes->post('(:num)/assessments/(:num)/import/apply', 'Courses\Assessments\QuestionImportExportController::apply/$2');
        $routes->post('(:num)/assessments/(:num)/import/undo', 'Courses\Assessments\QuestionImportExportController::undo/$2');
        $routes->get('(:num)/assessments/(:num)/import/sample', 'Courses\Assessments\QuestionImportExportController::sample/$2');
        $routes->get('(:num)/assessments/(:num)/question-sources', 'Courses\Assessments\QuestionPickerController::sources/$2');
        $routes->get('(:num)/assessments/(:num)/question-sources/(:num)', 'Courses\Assessments\QuestionPickerController::questions/$2/$3');
        $routes->post('(:num)/assessments/(:num)/question-sources/copy', 'Courses\Assessments\QuestionPickerController::copy/$2');

        $routes->get('(:num)/grades', 'Courses\GradeController::show/$1');

        // Grading scheme (categories, weights, grade items) + recalculation
        $routes->get('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::show/$1');
        $routes->patch('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::update/$1');
        $routes->post('(:num)/grades/scheme/categories', 'Courses\Grades\GradingSchemeController::storeCategory/$1');
        $routes->patch('(:num)/grades/scheme/categories/(:num)', 'Courses\Grades\GradingSchemeController::updateCategory/$1/$2');
        $routes->delete('(:num)/grades/scheme/categories/(:num)', 'Courses\Grades\GradingSchemeController::deleteCategory/$1/$2');
        $routes->post('(:num)/grades/scheme/categories/(:num)/items', 'Courses\Grades\GradingSchemeController::storeItem/$1/$2');
        $routes->patch('(:num)/grades/scheme/items/(:num)', 'Courses\Grades\GradingSchemeController::updateItem/$1/$2');
        $routes->delete('(:num)/grades/scheme/items/(:num)', 'Courses\Grades\GradingSchemeController::deleteItem/$1/$2');
        $routes->post('(:num)/grades/scheme/items/(:num)/resync', 'Courses\Grades\GradingSchemeController::resyncItem/$1/$2');
        $routes->post('(:num)/grades/recalculate', 'Courses\Grades\GradingSchemeController::recalculate/$1');

        // Grading periods (Prelim / Midterm / Finals, ...)
        $routes->post('(:num)/grades/scheme/categories/(:num)/restore', 'Courses\Grades\GradingSchemeController::restoreCategory/$1/$2');
        $routes->post('(:num)/grades/scheme/items/(:num)/restore', 'Courses\Grades\GradingSchemeController::restoreItem/$1/$2');
        $routes->patch('(:num)/grades/scheme/categories/order', 'Courses\Grades\GradingSchemeController::reorderCategories/$1');
        $routes->patch('(:num)/grades/scheme/categories/(:num)/items/order', 'Courses\Grades\GradingSchemeController::reorderItems/$1/$2');
        $routes->post('(:num)/grades/scheme/periods', 'Courses\Grades\GradingSchemeController::storePeriod/$1');
        $routes->patch('(:num)/grades/scheme/periods/(:num)', 'Courses\Grades\GradingSchemeController::updatePeriod/$1/$2');
        $routes->delete('(:num)/grades/scheme/periods/(:num)', 'Courses\Grades\GradingSchemeController::deletePeriod/$1/$2');

        // Gradebook grid: manual item scores + final-grade override
        $routes->get('(:num)/grades/roster', 'Courses\Grades\GradingSchemeController::roster/$1');
        $routes->patch('(:num)/grades/roster/items/(:num)/students/(:num)', 'Courses\Grades\GradingSchemeController::updateManualScore/$1/$2/$3');
        $routes->patch('(:num)/grades/roster/students/(:num)/override', 'Courses\Grades\GradingSchemeController::overrideGrade/$1/$2');
        $routes->patch('(:num)/grades/roster/students/(:num)/incomplete', 'Courses\Grades\GradingSchemeController::setIncomplete/$1/$2');

        // Finalize the section's grades, or reopen them with a reason.
        // Grading on a curve: what is in force, a preview, applying, and taking one off.
        $routes->get('(:num)/grades/curve', 'Courses\Grades\GradeAdjustmentController::show/$1');
        $routes->post('(:num)/grades/curve/preview', 'Courses\Grades\GradeAdjustmentController::preview/$1');
        $routes->post('(:num)/grades/curve', 'Courses\Grades\GradeAdjustmentController::apply/$1');
        $routes->delete('(:num)/grades/curve/(:num)', 'Courses\Grades\GradeAdjustmentController::undo/$1/$2');
        $routes->get('(:num)/grades/finalization', 'Courses\Grades\GradeFinalizationController::show/$1');
        $routes->post('(:num)/grades/finalization', 'Courses\Grades\GradeFinalizationController::finalize/$1');
        $routes->post('(:num)/grades/finalization/reopen', 'Courses\Grades\GradeFinalizationController::reopen/$1');

        // A request to override a final grade (where the institution has deans): edit one that was
        // sent back, or take one back. Only the requester can; the service checks it.
        $routes->patch('(:num)/grades/override-requests/(:num)', 'Courses\Grades\OverrideRequestController::update/$1/$2');
        $routes->delete('(:num)/grades/override-requests/(:num)', 'Courses\Grades\OverrideRequestController::withdraw/$1/$2');

        // Offline grade sheet (XLSX / CSV)
        $routes->get('(:num)/grades/export', 'Courses\Grades\GradeSheetController::export/$1');
        $routes->get('(:num)/grades/report/class', 'Courses\Grades\GradeReportController::classSheet/$1');
        $routes->get('(:num)/grades/report/summary', 'Courses\Grades\GradeReportController::summary/$1');
        $routes->get('(:num)/grades/report/student/(:num)', 'Courses\Grades\GradeReportController::student/$1/$2');
        $routes->post('(:num)/grades/import/preview', 'Courses\Grades\GradeSheetController::preview/$1');
        $routes->post('(:num)/grades/import/apply', 'Courses\Grades\GradeSheetController::apply/$1');
    });
});

// The dean oversees one college. Every route in this group is read-only
// oversight; role:dean also checks the dean's active assignment (the rule lives in RolesHeld).
$routes->group('dean', ['filter' => ['role:dean', 'readonly']], function ($routes) {
    // The old dashboard is the one home (D22); the group's filter still refuses first.
    $routes->get('/', 'Dashboard\DashboardController::legacy');
    $routes->get('dashboard', 'Dashboard\DashboardController::legacy');
    // The list moved to /courses (D25); this keeps old links and bookmarks working.
    $routes->get('courses', 'Courses\CombinedCoursesController::legacy/college', ['filter' => 'permission:courses.view@dean']);

    // Grades: every section of the college, read-only, and its gradebooks in one workbook (college.monitor).
    $routes->get('grades', 'Grades\GradesController::legacy/dean', ['filter' => 'permission:college.monitor@dean']);
    $routes->get('grades/download-college', 'Grades\GradesBulkController::downloadCollege', ['filter' => 'permission:college.monitor@dean']);

    // Grade-override requests of the college that wait for the dean: approve (the grade is
    // changed) or reject (with a reason). The only writes in this group besides the dean's own pages.
    $routes->get('approvals', 'Approvals\CombinedApprovalsController::legacy/approvals/college', ['filter' => 'permission:grades.approve@dean']);
    $routes->post('approvals/(:num)/approve', 'Dean\ApprovalsController::approve/$1', ['filter' => 'permission:grades.approve@dean']);
    $routes->post('approvals/(:num)/reject', 'Dean\ApprovalsController::reject/$1', ['filter' => 'permission:grades.approve@dean']);

    // Term-end sign-off of finalized grades, per section or for a program's ready sections. Signing off
    // asks for the password again (reauth); the dean also reopens a sign-off, with a reason.
    $routes->get('signoff', 'Approvals\CombinedApprovalsController::legacy/signoff/college', ['filter' => 'permission:grades.signoff@dean']);
    $routes->post('signoff/program/(:num)/(:num)', 'Dean\SignoffController::signOffProgram/$1/$2', ['filter' => ['permission:grades.signoff@dean', 'reauth']]);
    $routes->post('signoff/(:num)', 'Dean\SignoffController::signOff/$1', ['filter' => ['permission:grades.signoff@dean', 'reauth']]);
    $routes->post('signoff/(:num)/reopen', 'Dean\SignoffController::reopen/$1', ['filter' => 'permission:grades.signoff@dean']);


    // Follow-up requests: a new request, the reply thread and closing (the list is the one Follow-ups page).
    $routes->get('follow-ups', 'FollowUps\FollowUpsController::legacy/dean'); // moved to the one Follow-ups page (D31)
    $routes->post('follow-ups/(:num)/reply', 'FollowUps\FollowUpsController::reply/$1');
    $routes->post('follow-ups/(:num)/done', 'FollowUps\FollowUpsController::done/$1');
    $routes->post('follow-ups', 'FollowUps\FollowUpsController::store', ['filter' => 'permission:followups.manage']);

    // The dean's announcements to the college, a department or a program (college.announce).
    $routes->get('announcements', 'Announcements\AnnouncementsController::legacyDean', ['filter' => 'permission:college.announce']); // moved to the one Announcements page (D31)
    $routes->post('announcements', 'Dean\CollegeAnnouncementsController::store', ['filter' => 'permission:college.announce']);
    $routes->post('announcements/(:num)', 'Dean\CollegeAnnouncementsController::update/$1', ['filter' => 'permission:college.announce']);
    $routes->post('announcements/(:num)/end', 'Dean\CollegeAnnouncementsController::end/$1', ['filter' => 'permission:college.announce']);

    // The college report taken out of the app: a CSV of each part and one print-friendly page (college.monitor).
    $routes->get('reports/export/(:segment)', 'Dean\CollegeReportController::export/$1', ['filter' => 'permission:college.monitor']);
    $routes->get('reports/print', 'Dean\CollegeReportController::print', ['filter' => 'permission:college.monitor']);

    // Moved to the one Teaching load page (D31); these keep old links and bookmarks working.
    $routes->get('teaching-load', 'TeachingLoad\TeachingLoadController::legacy');
    $routes->get('teaching-load/(:num)', 'TeachingLoad\TeachingLoadController::legacyShow/$1');

    // What chairpersons changed in the college's courses, for the dean to look over and mark as reviewed.
    $routes->get('chairperson-review', 'Dean\ChairpersonReviewController::index');
    $routes->post('chairperson-review/reviewed', 'Dean\ChairpersonReviewController::reviewed');

    // Moved to the one Monitor page (D29); these keep old links and bookmarks working.
    $routes->get('monitor-college', 'Monitor\MonitorController::legacy/college', ['filter' => 'permission:college.monitor']);
    $routes->get('monitor-college/programs/(:num)', 'Monitor\MonitorController::legacyProgram/$1', ['filter' => 'permission:college.monitor']);
    $routes->get('api/monitor-college/(:segment)', 'Dean\MonitorCollegeController::data/$1', ['filter' => 'permission:college.monitor']);

    // A read-only view of every course of the college (courses.view), exactly what its
    // instructor sees: the same controllers as the instructor's, but only the reading routes.
    // There is no route to post, patch or delete anything in a course here, so nothing can be
    // changed from this view; the editors, the grading screens and the question-generation
    // tools are left out, as in the institution's view. The offering must be in the dean's
    // college, else 404 (deancourse).
    $routes->get('courses/(:num)/(:segment)', 'Courses\CourseController::redirect/$1/$2', ['filter' => ['permission:courses.view@dean', 'deancourse']]);
    $routes->get('courses/(:num)/(:segment)/modules/items/(:num)', 'Courses\CourseController::view/$1/$2/modules/$3', ['filter' => ['permission:courses.view@dean', 'deancourse']]);
    $routes->get('courses/(:num)/(:segment)/(:segment)', 'Courses\CourseController::view/$1/$2/$3', ['filter' => ['permission:courses.view@dean', 'deancourse']]);

    $routes->group('api/courses', ['filter' => ['permission:courses.view@dean', 'deancourse', 'assessmentscope']], function ($routes) {
        // Group sets: reusable groupings of a course's students (instructor and chairperson change them, the dean only reads).
        $routes->get('(:num)/groups', 'Courses\Groups\GroupsTabController::show/$1');
        $routes->get('(:num)/group-sets', 'Courses\Groups\GroupSetsController::index/$1');
        $routes->get('(:num)/group-sets/(:num)', 'Courses\Groups\GroupSetsController::show/$1/$2');
        $routes->get('(:num)/assessments/(:num)/groups', 'Courses\Groups\ActivityGroupsController::show/$1/$2');
        $routes->get('(:num)/learning-items/(:num)/groups', 'Courses\Groups\LearningItemGroupsController::show/$1/$2');
        $routes->get('(:num)/assessments/(:num)/groups/proposals', 'Courses\Groups\ActivityGroupsController::proposals/$1/$2');
        $routes->get('(:num)/assessments/(:num)/group-grading', 'Courses\Groups\GroupGradeController::index/$1/$2');
        $routes->get('(:num)/assessments/(:num)/group-grading/(:num)', 'Courses\Groups\GroupGradeController::show/$1/$2/$3');
        $routes->get('(:num)/overview', 'Courses\OverviewController::show/$1');
        $routes->get('(:num)/announcements', 'Courses\AnnouncementController::show/$1');
        $routes->get('(:num)/announcements/more', 'Courses\AnnouncementController::loadMore/$1');
        $routes->get('(:num)/modules', 'Courses\ModuleController::show/$1');
        $routes->get('(:num)/modules/(:num)', 'Courses\ModuleController::showModule/$1/$2');
        $routes->get('(:num)/modules/items/(:num)', 'Courses\ModuleController::viewLearningItem/$1/$2');
        $routes->get('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::learningItemDependencies/$1/$2');
        $routes->get('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::moduleDependencies/$1/$2');
        $routes->get('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::learningUnitDependencies/$1/$2');
        $routes->get('(:num)/resources', 'Courses\ResourceController::show/$1');
        $routes->get('(:num)/discussions', 'Courses\DiscussionController::show/$1');
        $routes->get('(:num)/discussions/more', 'Courses\DiscussionController::loadMore/$1');
        $routes->get('(:num)/discussions/(:num)', 'Courses\DiscussionController::thread/$1/$2');
        $routes->get('(:num)/assessments', 'Courses\Assessments\AssessmentController::show/$1');
        $routes->get('(:num)/assessments/(:num)/view', 'Courses\Assessments\AssessmentController::viewAssessment/$1/$2');
        $routes->get('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::index/$2');
        $routes->get('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::show/$2');
        $routes->get('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::index/$2');
        $routes->get('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::show/$2');
        $routes->get('(:num)/grades', 'Courses\GradeController::show/$1');
        $routes->get('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::show/$1');
        $routes->get('(:num)/grades/roster', 'Courses\Grades\GradingSchemeController::roster/$1');
        $routes->get('(:num)/grades/export', 'Courses\Grades\GradeSheetController::export/$1');
        $routes->get('(:num)/grades/report/class', 'Courses\Grades\GradeReportController::classSheet/$1');
        $routes->get('(:num)/grades/report/summary', 'Courses\Grades\GradeReportController::summary/$1');
        $routes->get('(:num)/grades/report/student/(:num)', 'Courses\Grades\GradeReportController::student/$1/$2');
    });
});

// A parent follows the students linked to them, read-only: this group has GET
// routes only, so there is nothing a parent can change. Their children and the
// portal's on/off state are decided in ParentDashboardController.
$routes->group('parent', ['filter' => ['role:parent', 'readonly', 'permission:children.view']], function ($routes) {
    // The old dashboard is the one home (D22); the group's filter still refuses first.
    $routes->get('/', 'Dashboard\DashboardController::legacy');
    $routes->get('dashboard', 'Dashboard\DashboardController::legacy');
    // One child's dashboard; `parentchild` answers 404 for anyone the parent is not linked to.
    // parentchild:dashboard: the controller shows a parent linked to nobody its "not linked" state before reading a child.
    $routes->get('children/(:num)', 'Parents\ParentDashboardController::child/$1', ['filter' => 'parentchild:dashboard']);
    // The parent's old own page moved for good to /profile, and its two forms to Settings (D23): a post
    // from a page still open is sent to the card in Settings without acting.
    $routes->get('profile', 'Profiles\ProfileController::legacy');
    $routes->post('profile/notifications', 'Profiles\AccountSettingsController::moved/notifications');
    $routes->post('profile/password-link', 'Profiles\AccountSettingsController::moved/password');

    // The child's calendar is a chip of the one Calendar (D28), read-only (deadlines and announcements; never their
    // reminders). The old pages move there once the filters have let them through; the JSON stays.
    $routes->get('calendar', 'Calendar\CalendarController::legacy/calendar');
    $routes->get('children/(:num)/calendar', 'Calendar\CalendarController::legacyChild/$1', ['filter' => 'parentchild']);
    $routes->get('children/(:num)/api/calendar/events', 'Parents\ParentCalendarController::events/$1', ['filter' => 'parentchild']);

    // The child's grades moved to a tab per child on /grades (D26): the menu entry opens the first child's (or
    // explains why there is none); a child's old page opens their tab once the filters have let it through.
    $routes->get('grades', 'Grades\GradesController::parentIndex');
    $routes->get('children/(:num)/grades', 'Grades\GradesController::parentChild/$1', ['filter' => ['parentportal', 'parentchild']]);

    // The child's course: four read-only tabs (overview, announcements, assessments, grades) and
    // nothing else. A tab outside those four has no route, so it is a 404.
    $routes->get('children/(:num)/api/courses/(:num)/overview', 'Parents\ParentCourseController::overview/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    $routes->get('children/(:num)/api/courses/(:num)/announcements', 'Parents\ParentCourseController::announcements/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    $routes->get('children/(:num)/api/courses/(:num)/assessments', 'Parents\ParentCourseController::assessments/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    $routes->get('children/(:num)/api/courses/(:num)/grades', 'Parents\ParentCourseController::grades/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    // A course's small breakdown on the parent's Grades page, loaded when its row is expanded.
    $routes->get('children/(:num)/api/grades/courses/(:num)', 'Grades\ParentCourseGradesController::show/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    // Read-only, and only while Messages is on: the instructors' posts in the child's course chat.
    $routes->get('children/(:num)/api/courses/(:num)/instructor', 'Parents\ParentCourseController::instructor/$1/$2', ['filter' => ['parentportal', 'parentchild', 'messages']]);
    // The grade report (PDF), once the grades are final; each download is audited.
    $routes->get('children/(:num)/api/courses/(:num)/grades/report/mine', 'Parents\ParentCourseController::report/$1/$2', ['filter' => ['parentportal', 'parentchild']]);
    $routes->get('children/(:num)/courses/(:num)/(:segment)', 'Parents\ParentCourseController::redirect/$1/$2/$3', ['filter' => ['parentportal', 'parentchild']]);
    $routes->get('children/(:num)/courses/(:num)/(:segment)/(:segment)', 'Parents\ParentCourseController::page/$1/$2/$3/$4', ['filter' => ['parentportal', 'parentchild']]);
});

// Messages (docs/superpowers/specs/2026-11-02-messages-design.md): JSON for every role but the system
// administrator. `messages` answers 404 while the flag is off, to the administrator and to an
// impersonation session; the controllers answer 404 for any conversation or message that is not the
// person's, so a foreign id looks like one that does not exist.
$routes->group('messages/api', ['filter' => ['messages', 'readonly', 'permission:messages.use']], function ($routes) {
    $routes->get('conversations', 'Messaging\ConversationController::index');
    $routes->post('conversations', 'Messaging\ConversationController::start');
    $routes->post('conversations/first', 'Messaging\ConversationController::sendFirst');
    $routes->post('conversations/(:num)/lock', 'Messaging\ConversationController::lock/$1');
    $routes->post('conversations/(:num)/unlock', 'Messaging\ConversationController::unlock/$1');
    $routes->post('conversations/(:num)/controls', 'Messaging\ChatControlsController::update/$1');
    $routes->get('chat-controls', 'Messaging\ChatControlsController::index');
    $routes->post('conversations/(:num)/pin', 'Messaging\ChatStateController::pin/$1');
    $routes->post('conversations/(:num)/unpin', 'Messaging\ChatStateController::unpin/$1');
    $routes->post('conversations/(:num)/mute', 'Messaging\ChatStateController::mute/$1');
    $routes->post('conversations/(:num)/unmute', 'Messaging\ChatStateController::unmute/$1');
    $routes->post('conversations/(:num)/archive', 'Messaging\ChatStateController::archive/$1');
    $routes->post('conversations/(:num)/unarchive', 'Messaging\ChatStateController::unarchive/$1');
    $routes->post('conversations/(:num)/unread', 'Messaging\ChatStateController::unread/$1');
    $routes->post('conversations/(:num)/read', 'Messaging\ChatStateController::read/$1');
    $routes->post('conversations/(:num)/delete', 'Messaging\ChatStateController::delete/$1');
    $routes->get('unread-count', 'Messaging\ConversationController::unread');
    $routes->get('recipients', 'Messaging\RecipientController::index');
    $routes->get('group-candidates', 'Messaging\GroupController::candidates');
    // The email switch and quiet hours moved to Settings (D15).
    $routes->get('preferences', 'Profiles\AccountSettingsController::moved/notifications');
    $routes->get('blocks', 'Messaging\BlockController::index');
    $routes->post('blocks', 'Messaging\BlockController::create');
    $routes->post('blocks/(:num)/remove', 'Messaging\BlockController::remove/$1');
    $routes->post('groups', 'Messaging\GroupController::create');
    $routes->get('groups/(:num)/members', 'Messaging\GroupController::members/$1');
    $routes->post('groups/(:num)/members', 'Messaging\GroupController::add/$1');
    $routes->post('groups/(:num)/members/(:num)/remove', 'Messaging\GroupController::removeMember/$1/$2');
    $routes->post('groups/(:num)/leave', 'Messaging\GroupController::leave/$1');
    $routes->post('groups/(:num)/rename', 'Messaging\GroupController::rename/$1');
    $routes->post('groups/(:num)/close', 'Messaging\GroupController::close/$1');
    $routes->get('conversations/(:num)/messages', 'Messaging\MessageController::page/$1');
    $routes->get('conversations/(:num)/changes', 'Messaging\MessageController::changes/$1');
    $routes->post('conversations/(:num)/messages', 'Messaging\MessageController::send/$1');
    $routes->post('conversations/(:num)/read', 'Messaging\MessageController::read/$1');
    $routes->post('conversations/(:num)/messages/(:num)/hide', 'Messaging\MessageController::hide/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/remove', 'Messaging\MessageController::remove/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/react', 'Messaging\MessageActionController::react/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/delete-everyone', 'Messaging\MessageActionController::deleteEveryone/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/bump', 'Messaging\MessageActionController::bump/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/forward', 'Messaging\MessageActionController::forward/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/pin', 'Messaging\MessageActionController::pin/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/unpin', 'Messaging\MessageActionController::unpin/$1/$2');
    $routes->get('conversations/(:num)/messages/(:num)/reactors', 'Messaging\MessageActionController::reactors/$1/$2');
    $routes->post('conversations/(:num)/messages/(:num)/report', 'Messaging\ReportController::create/$1/$2');
    // The institutional administrator's reports; anyone else gets the shared 404.
    $routes->get('reports', 'Messaging\ReportController::index');
    $routes->get('reports/(:num)', 'Messaging\ReportController::show/$1');
    $routes->post('reports/(:num)/review', 'Messaging\ReportController::review/$1');
});

// The Messages page itself: the same turn-aways as the JSON routes, and no `readonly` filter because
// reading a conversation is allowed in a read-only institution.
// The institutional administrator's reports page (anyone else: 404). The decision is a form post, so it also
// passes the read-only filter.
$routes->get('messages/reports', 'Messaging\ReportsPageController::index', ['filter' => ['messages', 'permission:messages.use']]);
$routes->get('messages/reports/(:num)', 'Messaging\ReportsPageController::show/$1', ['filter' => ['messages', 'permission:messages.use']]);
$routes->post('messages/reports/(:num)/review', 'Messaging\ReportsPageController::review/$1', ['filter' => ['messages', 'readonly', 'permission:messages.use']]);
$routes->post('messages/reports/person/(:num)/review', 'Messaging\ReportsPageController::reviewPerson/$1', ['filter' => ['messages', 'readonly', 'permission:messages.use']]);
$routes->post('messages/reports/person/(:num)/restrict', 'Messaging\ReportsPageController::restrict/$1', ['filter' => ['messages', 'readonly', 'permission:messages.use']]);
$routes->post('messages/reports/person/(:num)/lift', 'Messaging\ReportsPageController::lift/$1', ['filter' => ['messages', 'readonly', 'permission:messages.use']]);
$routes->get('messages', 'Messaging\MessagesPageController::index', ['filter' => ['messages', 'permission:messages.use']]);
$routes->get('messages/(:num)', 'Messaging\MessagesPageController::index/$1', ['filter' => ['messages', 'permission:messages.use']]);

// A chairperson has full instructor rights on every course in their
// program (R7 of the chairperson plan) — this block mirrors instructor's
// course routes exactly, same controllers, scoped by ChairpersonAccessService
// instead of InstructorAssignmentModel. Calendar and schedule are the
// chairperson's own too, over the program's courses (getCourseOfferings).
$routes->group('chairperson', ['filter' => ['role:chairperson', 'readonly']], function ($routes) {
    // Moved to the one Announcements page (D31); this keeps old links and bookmarks working.
    $routes->get('announcements', 'Announcements\AnnouncementsController::legacy');
    // The old dashboard is the one home (D22); the group's filter still refuses first.
    $routes->get('/', 'Dashboard\DashboardController::legacy');

    // Grade-override requests of the departments they chair: endorse, or send back with a comment.

    // Follow-up requests: a new request, the reply thread and closing (the list is the one Follow-ups page).
    $routes->get('follow-ups', 'FollowUps\FollowUpsController::legacy/chairperson'); // moved to the one Follow-ups page (D31)
    $routes->post('follow-ups/(:num)/reply', 'FollowUps\FollowUpsController::reply/$1');
    $routes->post('follow-ups/(:num)/done', 'FollowUps\FollowUpsController::done/$1');
    $routes->post('follow-ups', 'FollowUps\FollowUpsController::store', ['filter' => 'permission:followups.manage']);
    $routes->post('follow-ups/(:num)/pass-down', 'FollowUps\FollowUpsController::passDown/$1', ['filter' => 'permission:followups.manage']);

    // Endorsing has no permission of its own: it asks what the chairperson's grade pages ask (courses.view), of the chairperson role.
    $routes->get('override-requests', 'Approvals\CombinedApprovalsController::legacy/approvals/department', ['filter' => 'permission:courses.view@chairperson']);
    $routes->post('override-requests/(:num)/endorse', 'Chairperson\OverrideRequestsController::endorse/$1', ['filter' => 'permission:courses.view@chairperson']);
    $routes->post('override-requests/(:num)/send-back', 'Chairperson\OverrideRequestsController::sendBack/$1', ['filter' => 'permission:courses.view@chairperson']);
    $routes->get('dashboard', 'Dashboard\DashboardController::legacy');

    $routes->get('calendar', 'Calendar\CalendarController::legacy/calendar'); // moved to the one Calendar (D28)

    $routes->group('api/calendar', ['filter' => 'closedoffering'], function ($routes) {
        $routes->get('events', 'Calendar\CalendarController::events');

        $routes->post('reminders', 'Calendar\ReminderController::store');
        $routes->patch('reminders/(:num)/done', 'Calendar\ReminderController::markDone/$1');
        $routes->delete('reminders/(:num)', 'Calendar\ReminderController::destroy/$1');

        $routes->post('announcements', 'Courses\AnnouncementController::storeFromCalendar', ['filter' => 'coursepermission:announcements.manage']);
    });

    $routes->get('schedule', 'Calendar\CalendarController::legacy/schedule'); // moved to the one Schedule (D28)

    // The list moved to /courses (D25); this keeps old links and bookmarks working.
    $routes->get('courses', 'Courses\CombinedCoursesController::legacy/department', ['filter' => 'permission:courses.view']);

    // Grades: the sections they teach (the instructor's workbench, without finalizing) and their program's.
    $routes->get('grades', 'Grades\GradesController::legacy/chairperson', ['filter' => 'permission:courses.view']);
    $routes->get('grades/download-program', 'Grades\GradesBulkController::downloadProgram', ['filter' => 'permission:program.monitor']);

    $routes->get('monitor-program', 'Monitor\MonitorController::legacy/program', ['filter' => 'permission:program.monitor']); // moved to the one Monitor page (D29)

    // Monitor Program's data layer (R5) — a separate URL space from
    // api/courses below, since these aren't scoped to one offering and
    // have no numeric id segment for assessmentscope/chairpersoncourseaudit
    // to key off; role:chairperson plus MonitorProgramService's own
    // program-scoped join is this group's only access check.
    $routes->group('api/monitor-program', ['filter' => 'permission:program.monitor'], function ($routes) {
        $routes->get('snapshot', 'Courses\MonitorProgramController::snapshot');
        $routes->get('enrollment', 'Courses\MonitorProgramController::enrollment');
        $routes->get('grades', 'Courses\MonitorProgramController::grades');
        $routes->get('instructor-activity', 'Courses\MonitorProgramController::instructorActivity');
        $routes->get('at-risk', 'Courses\MonitorProgramController::atRisk');
        $routes->get('course-comparison', 'Courses\MonitorProgramController::courseComparison');
        $routes->get('terms', 'Courses\MonitorProgramController::terms');
    });
    $routes->get('courses/(:num)/(:segment)', 'Courses\CourseController::redirect/$1/$2', ['filter' => ['permission:courses.view', 'coursemember:chairperson']]);
    $routes->get('courses/(:num)/(:segment)/modules/items/(:num)', 'Courses\CourseController::view/$1/$2/modules/$3', ['filter' => ['permission:courses.view', 'coursemember:chairperson']]);
    $routes->get('courses/(:num)/(:segment)/(:segment)', 'Courses\CourseController::view/$1/$2/$3', ['filter' => ['permission:courses.view', 'coursemember:chairperson']]);

    $routes->group('api/courses', ['filter' => ['permission:courses.view', 'coursemember:chairperson', 'assessmentscope', 'closedoffering', 'chairpersoncourseaudit', 'coursepermission']], function ($routes) {
        // Group sets: reusable groupings of a course's students (instructor and chairperson change them, the dean only reads).
        $routes->get('(:num)/groups', 'Courses\Groups\GroupsTabController::show/$1');
        $routes->get('(:num)/group-sets', 'Courses\Groups\GroupSetsController::index/$1');
        $routes->get('(:num)/group-sets/(:num)', 'Courses\Groups\GroupSetsController::show/$1/$2');
        $routes->post('(:num)/group-sets', 'Courses\Groups\GroupSetsController::create/$1');
        $routes->put('(:num)/group-sets/(:num)', 'Courses\Groups\GroupSetsController::update/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/archive', 'Courses\Groups\GroupSetsController::archive/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/groups', 'Courses\Groups\GroupSetsController::addGroup/$1/$2');
        $routes->put('(:num)/group-sets/(:num)/groups/(:num)', 'Courses\Groups\GroupSetsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/group-sets/(:num)/groups/(:num)', 'Courses\Groups\GroupSetsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/groups/(:num)/members', 'Courses\Groups\GroupSetsController::addMember/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/members/move', 'Courses\Groups\GroupSetsController::moveMember/$1/$2');
        $routes->delete('(:num)/group-sets/(:num)/members/(:num)', 'Courses\Groups\GroupSetsController::removeMember/$1/$2/$3');
        $routes->post('(:num)/group-sets/(:num)/generate/preview', 'Courses\Groups\GroupSetsController::generatePreview/$1/$2');
        $routes->post('(:num)/group-sets/(:num)/generate', 'Courses\Groups\GroupSetsController::generateSave/$1/$2');
        // Activity groups: an assignment's own copy of groups (group activities, screen 2A).
        $routes->get('(:num)/assessments/(:num)/groups', 'Courses\Groups\ActivityGroupsController::show/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/attach', 'Courses\Groups\ActivityGroupsController::attach/$1/$2');
        $routes->put('(:num)/assessments/(:num)/groups/settings', 'Courses\Groups\ActivityGroupsController::settings/$1/$2');
        $routes->delete('(:num)/assessments/(:num)/groups', 'Courses\Groups\ActivityGroupsController::detach/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/recopy', 'Courses\Groups\ActivityGroupsController::recopy/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/copy-from', 'Courses\Groups\ActivityGroupsController::copyFrom/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/groups', 'Courses\Groups\ActivityGroupsController::addGroup/$1/$2');
        $routes->put('(:num)/assessments/(:num)/groups/groups/(:num)', 'Courses\Groups\ActivityGroupsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/assessments/(:num)/groups/groups/(:num)', 'Courses\Groups\ActivityGroupsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/members', 'Courses\Groups\ActivityGroupsController::addMember/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/members/move', 'Courses\Groups\ActivityGroupsController::moveMember/$1/$2');
        $routes->delete('(:num)/assessments/(:num)/groups/members/(:num)', 'Courses\Groups\ActivityGroupsController::removeMember/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/unlock', 'Courses\Groups\ActivityGroupsController::unlock/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/late-members', 'Courses\Groups\ActivityGroupsController::addLateMember/$1/$2/$3');
        $routes->get('(:num)/assessments/(:num)/groups/proposals', 'Courses\Groups\ActivityGroupsController::proposals/$1/$2');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/approve', 'Courses\Groups\ActivityGroupsController::approve/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/decline', 'Courses\Groups\ActivityGroupsController::decline/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/leader', 'Courses\Groups\ActivityGroupsController::setLeader/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/groups/groups/(:num)/extension', 'Courses\Groups\ActivityGroupsController::extend/$1/$2/$3');
        // Groups on an ungraded learning item (D12, D13): grouping and completion only, no leader, grading or freeze.
        $routes->get('(:num)/learning-items/(:num)/groups', 'Courses\Groups\LearningItemGroupsController::show/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/attach', 'Courses\Groups\LearningItemGroupsController::attach/$1/$2');
        $routes->put('(:num)/learning-items/(:num)/groups/settings', 'Courses\Groups\LearningItemGroupsController::settings/$1/$2');
        $routes->delete('(:num)/learning-items/(:num)/groups', 'Courses\Groups\LearningItemGroupsController::detach/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/recopy', 'Courses\Groups\LearningItemGroupsController::recopy/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/copy-from', 'Courses\Groups\LearningItemGroupsController::copyFrom/$1/$2');
        $routes->post('(:num)/learning-items/(:num)/groups/groups', 'Courses\Groups\LearningItemGroupsController::addGroup/$1/$2');
        $routes->put('(:num)/learning-items/(:num)/groups/groups/(:num)', 'Courses\Groups\LearningItemGroupsController::renameGroup/$1/$2/$3');
        $routes->delete('(:num)/learning-items/(:num)/groups/groups/(:num)', 'Courses\Groups\LearningItemGroupsController::deleteGroup/$1/$2/$3');
        $routes->post('(:num)/learning-items/(:num)/groups/groups/(:num)/members', 'Courses\Groups\LearningItemGroupsController::addMember/$1/$2/$3');
        $routes->post('(:num)/learning-items/(:num)/groups/members/move', 'Courses\Groups\LearningItemGroupsController::moveMember/$1/$2');
        $routes->delete('(:num)/learning-items/(:num)/groups/members/(:num)', 'Courses\Groups\LearningItemGroupsController::removeMember/$1/$2/$3');
        // Grade Work's group view (screen 2B): the activity's groups, one group, the atomic save, reopen and the post-grading decisions (4D).
        $routes->get('(:num)/assessments/(:num)/group-grading', 'Courses\Groups\GroupGradeController::index/$1/$2');
        $routes->get('(:num)/assessments/(:num)/group-grading/(:num)', 'Courses\Groups\GroupGradeController::show/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)', 'Courses\Groups\GroupGradeController::grade/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/reopen', 'Courses\Groups\GroupGradeController::reopen/$1/$2/$3');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/members/(:num)/late-decision', 'Courses\Groups\GroupGradeController::lateDecision/$1/$2/$3/$4');
        $routes->post('(:num)/assessments/(:num)/group-grading/(:num)/members/(:num)/drop-decision', 'Courses\Groups\GroupGradeController::dropDecision/$1/$2/$3/$4');
        $routes->get('(:num)/overview', 'Courses\OverviewController::show/$1');
        $routes->get('(:num)/announcements', 'Courses\AnnouncementController::show/$1');
        $routes->get('(:num)/announcements/more', 'Courses\AnnouncementController::loadMore/$1');
        $routes->post('(:num)/announcements', 'Courses\AnnouncementController::store/$1');
        $routes->patch('(:num)/announcements/(:num)', 'Courses\AnnouncementController::update/$1/$2');
        $routes->delete('(:num)/announcements/(:num)', 'Courses\AnnouncementController::destroy/$1/$2');
        $routes->patch('(:num)/announcements/(:num)/pin', 'Courses\AnnouncementController::togglePin/$1/$2');
        $routes->post('(:num)/announcements/attachments', 'Courses\AnnouncementController::uploadAttachment/$1');
        $routes->post('(:num)/announcements/(:num)/reply', 'Courses\AnnouncementController::reply/$1/$2');
        $routes->delete('(:num)/announcements/replies/(:num)', 'Courses\AnnouncementController::deleteReply/$1/$2');
        $routes->post('(:num)/announcements/(:num)/react', 'Courses\AnnouncementController::react/$1/$2');

        $routes->get('(:num)/modules', 'Courses\ModuleController::show/$1');
        $routes->get('(:num)/modules/(:num)', 'Courses\ModuleController::showModule/$1/$2');

        $routes->post('(:num)/modules', 'Courses\ModuleController::storeModule/$1');
        $routes->post('(:num)/modules/(:num)', 'Courses\ModuleController::updateModule/$1/$2');
        $routes->patch('(:num)/modules/(:num)/status','Courses\ModuleController::updateModuleStatus/$1/$2');
        $routes->delete('(:num)/modules/(:num)', 'Courses\ModuleController::deleteModule/$1/$2');
        $routes->patch('(:num)/modules/reorder', 'Courses\ModuleController::reorderModules/$1');
        // Copy and move a module, unit or item to another course (the choosing steps, then the action).
        $routes->get('(:num)/content-transfer/offerings', 'Courses\ContentTransferController::offerings/$1');
        $routes->get('(:num)/content-transfer/offerings/(:num)/modules', 'Courses\ContentTransferController::modules/$1/$2');
        $routes->get('(:num)/content-transfer/modules/(:num)/units', 'Courses\ContentTransferController::units/$1/$2');
        $routes->get('(:num)/content-transfer/(:segment)/(:num)/tree', 'Courses\ContentTransferController::tree/$1/$2/$3');
        $routes->post('(:num)/content-transfer/copy', 'Courses\ContentTransferController::copy/$1');
        $routes->post('(:num)/content-transfer/move', 'Courses\ContentTransferController::move/$1');

        $routes->post('(:num)/modules/(:num)/learning-units', 'Courses\ModuleController::storeLearningUnit/$1/$2');
        $routes->post('(:num)/modules/(:num)/learning-units/(:num)', 'Courses\ModuleController::updateLearningUnit/$1/$2/$3');
        $routes->patch('(:num)/learning-units/(:num)/status', 'Courses\ModuleController::updateLearningUnitStatus/$1/$2');
        $routes->delete('(:num)/modules/(:num)/learning-units/(:num)', 'Courses\ModuleController::deleteLearningUnit/$1/$2/$3');
        $routes->patch('(:num)/learning-units/reorder', 'Courses\ModuleController::reorderLearningUnits/$1');

        $routes->post('(:num)/modules/(:num)/learning-units/(:num)/learning-items', 'Courses\ModuleController::storeLearningItem/$1/$2/$3');

        $routes->get('(:num)/modules/items/(:num)', 'Courses\ModuleController::viewLearningItem/$1/$2');
        $routes->get('(:num)/modules/items/edit/(:num)', 'Courses\ModuleController::viewLearningItemEditor/$1/$2');
        $routes->patch('(:num)/modules/items/(:num)', 'Courses\ModuleController::updateLearningItem/$1/$2');
        $routes->delete('(:num)/modules/items/(:num)', 'Courses\ModuleController::deleteLearningItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/video', 'Courses\ModuleController::updateVideoItem/$1/$2');
        $routes->post('(:num)/modules/items/(:num)/pdf', 'Courses\ModuleController::updatePdfItem/$1/$2');
        $routes->get('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::learningItemDependencies/$1/$2');
        $routes->get('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::moduleDependencies/$1/$2');
        $routes->get('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::learningUnitDependencies/$1/$2');
        $routes->patch('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::saveLearningItemDependencies/$1/$2');
        $routes->patch('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::saveModuleDependencies/$1/$2');
        $routes->patch('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::saveLearningUnitDependencies/$1/$2');
        $routes->patch('(:num)/modules/items/reorder', 'Courses\ModuleController::reorderLearningItems/$1');

        $routes->get('(:num)/resources', 'Courses\ResourceController::show/$1');
        $routes->get('(:num)/discussions', 'Courses\DiscussionController::show/$1');
        $routes->get('(:num)/discussions/more', 'Courses\DiscussionController::loadMore/$1');
        $routes->get('(:num)/discussions/(:num)', 'Courses\DiscussionController::thread/$1/$2');
        $routes->post('(:num)/discussions/attachments', 'Courses\DiscussionController::uploadAttachment/$1');
        $routes->post('(:num)/discussions', 'Courses\DiscussionController::store/$1');
        $routes->patch('(:num)/discussions/(:num)', 'Courses\DiscussionController::update/$1/$2');
        $routes->delete('(:num)/discussions/(:num)', 'Courses\DiscussionController::destroy/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/pin', 'Courses\DiscussionController::pin/$1/$2');
        $routes->patch('(:num)/discussions/(:num)/lock', 'Courses\DiscussionController::lock/$1/$2');
        $routes->post('(:num)/discussions/(:num)/reply', 'Courses\DiscussionController::reply/$1/$2');
        $routes->delete('(:num)/discussions/replies/(:num)', 'Courses\DiscussionController::deleteReply/$1/$2');
        $routes->post('(:num)/discussions/(:num)/react', 'Courses\DiscussionController::react/$1/$2');
        $routes->post('(:num)/discussions/(:num)/answer', 'Courses\DiscussionController::markAnswer/$1/$2');
        $routes->get('(:num)/assessments', 'Courses\Assessments\AssessmentController::show/$1');
        $routes->post('(:num)/modules/(:num)/learning-units/(:num)/assessments', 'Courses\Assessments\AssessmentController::create/$1/$2/$3');
        $routes->get('(:num)/assessments/(:num)/view', 'Courses\Assessments\AssessmentController::viewAssessment/$1/$2');
        $routes->get('(:num)/assessments/(:num)/editor', 'Courses\Assessments\AssessmentController::editAssessment/$2');
        $routes->get('(:num)/assessments/(:num)/quiz-builder', 'Courses\Assessments\AssessmentController::quizBuilder/$2');
        $routes->patch('(:num)/assessments/(:num)', 'Courses\Assessments\AssessmentController::update/$2');
        // A quiz's password: sent only when it is being set; it is never given back.
        $routes->patch('(:num)/assessments/(:num)/password', 'Courses\Assessments\AssessmentController::setPassword/$2');
        // Specific students: the section's students with who is chosen, and saving the choice.
        $routes->get('(:num)/assessments/(:num)/assignees', 'Courses\Assessments\AssessmentController::assignees/$2');
        $routes->put('(:num)/assessments/(:num)/assignees', 'Courses\Assessments\AssessmentController::setAssignees/$2');
        $routes->delete('(:num)/assessments/(:num)', 'Courses\Assessments\AssessmentController::destroy/$2');
        $routes->patch('(:num)/assessments/(:num)/instructions', 'Courses\Assessments\AssessmentController::updateInstructions/$2');
        $routes->patch('(:num)/assessments/(:num)/submission-settings', 'Courses\Assessments\AssessmentController::updateSubmissionSettings/$2');

        $routes->get('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::index/$2');
        $routes->post('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::store/$2');
        $routes->post('(:num)/assessments/(:num)/rubrics/(:num)/select', 'Courses\Assessments\RubricController::select/$2/$3');
        $routes->get('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::show/$2');
        $routes->patch('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::update/$2');
        $routes->delete('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::destroy/$2');
        $routes->post('(:num)/rubrics/(:num)/criteria', 'Courses\Assessments\RubricController::storeCriterion/$2');
        $routes->patch('(:num)/rubric-criteria/(:num)', 'Courses\Assessments\RubricController::updateCriterion/$2');
        $routes->delete('(:num)/rubric-criteria/(:num)', 'Courses\Assessments\RubricController::destroyCriterion/$2');

        $routes->get('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::index/$2');
        $routes->post('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::store/$2');
        $routes->patch('(:num)/assessments/(:num)/questions/reorder', 'Courses\Assessments\QuestionController::reorder/$2');
        $routes->delete('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::clearAll/$2');
        $routes->get('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::show/$2');
        $routes->patch('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::update/$2');
        $routes->delete('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::destroy/$2');
        $routes->post('(:num)/questions/(:num)/duplicate', 'Courses\Assessments\QuestionController::duplicate/$2');

        $routes->get('(:num)/assessments/(:num)/grade-work', 'Courses\Assessments\GradeWorkController::show/$1/$2');
        $routes->get('(:num)/assessments/(:num)/grade-work/(:num)', 'Courses\Assessments\GradeWorkController::show/$1/$2/$3');
        $routes->patch('(:num)/submissions/(:num)/start-grading', 'Courses\Assessments\GradeWorkController::startGrading/$2');
        $routes->patch('(:num)/submissions/(:num)/reopen-grading', 'Courses\Assessments\GradeWorkController::reopenGrading/$2');
        $routes->patch('(:num)/submissions/(:num)/grade', 'Courses\Assessments\GradeWorkController::submitGrade/$2');
        $routes->patch('(:num)/submissions/(:num)/questions/(:num)/grade', 'Courses\Assessments\GradeWorkController::gradeQuestion/$2/$3');
        $routes->post('(:num)/submissions/(:num)/feedback', 'Courses\Assessments\AssessmentFeedbackController::store/$2');

        $routes->post('(:num)/generate-questions', 'Courses\Assessments\QuestionGenerationController::start/$1');
        $routes->post('(:num)/generation-batches/(:num)/next-chunk', 'Courses\Assessments\QuestionGenerationController::nextChunk/$1/$2');
        $routes->get('(:num)/generation-batches/(:num)', 'Courses\Assessments\QuestionGenerationController::show/$1/$2');
        $routes->patch('(:num)/generated-questions/(:num)', 'Courses\Assessments\QuestionGenerationController::updateQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/accept', 'Courses\Assessments\QuestionGenerationController::acceptQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/discard', 'Courses\Assessments\QuestionGenerationController::discardQuestion/$1/$2');
        $routes->post('(:num)/generated-questions/(:num)/replace', 'Courses\Assessments\QuestionGenerationController::replaceQuestion/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/accept-all', 'Courses\Assessments\QuestionGenerationController::acceptAll/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/cancel', 'Courses\Assessments\QuestionGenerationController::cancel/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/discard-all', 'Courses\Assessments\QuestionGenerationController::discardAll/$1/$2');
        $routes->post('(:num)/generation-batches/(:num)/top-up', 'Courses\Assessments\QuestionGenerationController::topUp/$1/$2');
        $routes->get('(:num)/assessments/(:num)/pending-generation', 'Courses\Assessments\QuestionGenerationController::pending/$1/$2');

        $routes->get('(:num)/assessments/(:num)/export', 'Courses\Assessments\QuestionImportExportController::export/$2');
        $routes->post('(:num)/assessments/(:num)/import/preview', 'Courses\Assessments\QuestionImportExportController::preview/$2');
        $routes->post('(:num)/assessments/(:num)/import/apply', 'Courses\Assessments\QuestionImportExportController::apply/$2');
        $routes->post('(:num)/assessments/(:num)/import/undo', 'Courses\Assessments\QuestionImportExportController::undo/$2');
        $routes->get('(:num)/assessments/(:num)/import/sample', 'Courses\Assessments\QuestionImportExportController::sample/$2');
        $routes->get('(:num)/assessments/(:num)/question-sources', 'Courses\Assessments\QuestionPickerController::sources/$2');
        $routes->get('(:num)/assessments/(:num)/question-sources/(:num)', 'Courses\Assessments\QuestionPickerController::questions/$2/$3');
        $routes->post('(:num)/assessments/(:num)/question-sources/copy', 'Courses\Assessments\QuestionPickerController::copy/$2');

        $routes->get('(:num)/grades', 'Courses\GradeController::show/$1');

        // Grading scheme (categories, weights, grade items) + recalculation
        $routes->get('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::show/$1');
        $routes->patch('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::update/$1');
        $routes->post('(:num)/grades/scheme/categories', 'Courses\Grades\GradingSchemeController::storeCategory/$1');
        $routes->patch('(:num)/grades/scheme/categories/(:num)', 'Courses\Grades\GradingSchemeController::updateCategory/$1/$2');
        $routes->delete('(:num)/grades/scheme/categories/(:num)', 'Courses\Grades\GradingSchemeController::deleteCategory/$1/$2');
        $routes->post('(:num)/grades/scheme/categories/(:num)/items', 'Courses\Grades\GradingSchemeController::storeItem/$1/$2');
        $routes->patch('(:num)/grades/scheme/items/(:num)', 'Courses\Grades\GradingSchemeController::updateItem/$1/$2');
        $routes->delete('(:num)/grades/scheme/items/(:num)', 'Courses\Grades\GradingSchemeController::deleteItem/$1/$2');
        $routes->post('(:num)/grades/scheme/items/(:num)/resync', 'Courses\Grades\GradingSchemeController::resyncItem/$1/$2');
        $routes->post('(:num)/grades/recalculate', 'Courses\Grades\GradingSchemeController::recalculate/$1');

        // Grading periods (Prelim / Midterm / Finals, ...)
        $routes->post('(:num)/grades/scheme/categories/(:num)/restore', 'Courses\Grades\GradingSchemeController::restoreCategory/$1/$2');
        $routes->post('(:num)/grades/scheme/items/(:num)/restore', 'Courses\Grades\GradingSchemeController::restoreItem/$1/$2');
        $routes->patch('(:num)/grades/scheme/categories/order', 'Courses\Grades\GradingSchemeController::reorderCategories/$1');
        $routes->patch('(:num)/grades/scheme/categories/(:num)/items/order', 'Courses\Grades\GradingSchemeController::reorderItems/$1/$2');
        $routes->post('(:num)/grades/scheme/periods', 'Courses\Grades\GradingSchemeController::storePeriod/$1');
        $routes->patch('(:num)/grades/scheme/periods/(:num)', 'Courses\Grades\GradingSchemeController::updatePeriod/$1/$2');
        $routes->delete('(:num)/grades/scheme/periods/(:num)', 'Courses\Grades\GradingSchemeController::deletePeriod/$1/$2');

        // Gradebook grid: manual item scores + final-grade override
        $routes->get('(:num)/grades/roster', 'Courses\Grades\GradingSchemeController::roster/$1');
        $routes->patch('(:num)/grades/roster/items/(:num)/students/(:num)', 'Courses\Grades\GradingSchemeController::updateManualScore/$1/$2/$3');
        $routes->patch('(:num)/grades/roster/students/(:num)/override', 'Courses\Grades\GradingSchemeController::overrideGrade/$1/$2');
        $routes->patch('(:num)/grades/roster/students/(:num)/incomplete', 'Courses\Grades\GradingSchemeController::setIncomplete/$1/$2');

        // The chairperson sees where the grades stand and may reopen them with a reason (finalizing is the instructor's).
        // Grading on a curve: what is in force, a preview, applying, and taking one off.
        $routes->get('(:num)/grades/curve', 'Courses\Grades\GradeAdjustmentController::show/$1');
        $routes->post('(:num)/grades/curve/preview', 'Courses\Grades\GradeAdjustmentController::preview/$1');
        $routes->post('(:num)/grades/curve', 'Courses\Grades\GradeAdjustmentController::apply/$1');
        $routes->delete('(:num)/grades/curve/(:num)', 'Courses\Grades\GradeAdjustmentController::undo/$1/$2');
        $routes->get('(:num)/grades/finalization', 'Courses\Grades\GradeFinalizationController::show/$1');
        $routes->post('(:num)/grades/finalization/reopen', 'Courses\Grades\GradeFinalizationController::reopen/$1');

        // A request to override a final grade (where the institution has deans): edit one that was
        // sent back, or take one back. Only the requester can; the service checks it.
        $routes->patch('(:num)/grades/override-requests/(:num)', 'Courses\Grades\OverrideRequestController::update/$1/$2');
        $routes->delete('(:num)/grades/override-requests/(:num)', 'Courses\Grades\OverrideRequestController::withdraw/$1/$2');

        // Offline grade sheet (XLSX / CSV)
        $routes->get('(:num)/grades/export', 'Courses\Grades\GradeSheetController::export/$1');
        $routes->get('(:num)/grades/report/class', 'Courses\Grades\GradeReportController::classSheet/$1');
        $routes->get('(:num)/grades/report/summary', 'Courses\Grades\GradeReportController::summary/$1');
        $routes->get('(:num)/grades/report/student/(:num)', 'Courses\Grades\GradeReportController::student/$1/$2');
        $routes->post('(:num)/grades/import/preview', 'Courses\Grades\GradeSheetController::preview/$1');
        $routes->post('(:num)/grades/import/apply', 'Courses\Grades\GradeSheetController::apply/$1');
    });
});

// "Confirm your password" in front of dangerous actions, for every administrative area
// except the system administrator's own address (admin/reauth, below). The ReauthFilter
// sends people here.
$routes->get('reauth', 'ReauthController::show', ['filter' => 'role:institutional_admin,dean']);
$routes->post('reauth', 'ReauthController::confirm', ['filter' => 'role:institutional_admin,dean']);

// A gallery of the shared interface components (app/Views/components), for the people
// building and reviewing screens. Signed-in people only; not routed in production, except
// when UIKIT_ROUTES=1: only the browser-test server sets it (tests/e2e/support/serve.js runs
// the app as production), so the responsive sweep can check the kit. Never set it in a real .env.
if (ENVIRONMENT !== 'production' || env('UIKIT_ROUTES') === '1') {
    $routes->get('ui-kit', 'UiKitController::index', ['filter' => 'session']);
    $routes->post('ui-kit', 'UiKitController::submit', ['filter' => 'session']);
}

// Institutional administrator area. Everyone in it is the institutional administrator
// of one institution, which the server decides from who is signed in (InstitutionScope).
// The data export is deliberately NOT behind `readonly`: it must keep working once the
// subscription has ended (SA13). Everything that writes goes in the second group.
$routes->group('institution', ['filter' => 'role:institutional_admin'], function ($routes) {
    $routes->get('export', 'Institution\ExportController::index');
    $routes->post('export', 'Institution\ExportController::create');
    $routes->get('export/(:num)', 'Institution\ExportController::download/$1');

    // Viewing as one of the institution's people (view only). Not behind `readonly`: it changes
    // nothing, so it works in a read-only institution too. The password is asked first.
    $routes->post('view-as/(:num)', 'Institution\ViewAsController::start/$1', ['filter' => ['permission:institution.impersonate', 'reauth']]);

    $routes->group('', ['filter' => 'readonly'], function ($routes) {
        // The old dashboard is the one home (D22); the group's filter still refuses first.
        $routes->get('/', 'Dashboard\DashboardController::legacy');
        $routes->get('dashboard', 'Dashboard\DashboardController::legacy');

        // Academic structure: colleges, departments, programs (structure.manage).
        $routes->group('structure', ['filter' => 'permission:structure.manage'], function ($routes) {
            $routes->get('/', 'Institution\StructureController::index');

            $routes->post('colleges', 'Institution\StructureController::createCollege');
            $routes->post('colleges/(:num)', 'Institution\StructureController::updateCollege/$1');
            $routes->post('colleges/(:num)/deactivate', 'Institution\StructureController::deactivateCollege/$1');
            $routes->post('colleges/(:num)/reactivate', 'Institution\StructureController::reactivateCollege/$1');
            $routes->post('colleges/(:num)/departments', 'Institution\StructureController::createDepartment/$1');

            $routes->post('departments/(:num)', 'Institution\StructureController::updateDepartment/$1');
            $routes->post('departments/(:num)/deactivate', 'Institution\StructureController::deactivateDepartment/$1');
            $routes->post('departments/(:num)/reactivate', 'Institution\StructureController::reactivateDepartment/$1');
            $routes->post('departments/(:num)/programs', 'Institution\StructureController::createProgram/$1');

            $routes->post('programs/(:num)', 'Institution\StructureController::updateProgram/$1');
            $routes->post('programs/(:num)/deactivate', 'Institution\StructureController::deactivateProgram/$1');
            $routes->post('programs/(:num)/archive', 'Institution\StructureController::archiveProgram/$1');
            $routes->post('programs/(:num)/reactivate', 'Institution\StructureController::reactivateProgram/$1');

            $routes->post('departments/(:num)/chairpersons', 'Institution\StructureController::assignChairperson/$1');
            $routes->post('chairpersons/(:num)/remove', 'Institution\StructureController::revokeChairperson/$1');
            $routes->post('colleges/(:num)/deans', 'Institution\StructureController::assignDean/$1');
            $routes->post('deans/(:num)/remove', 'Institution\StructureController::revokeDean/$1');
        });

        // Academic terms (terms.manage).
        $routes->group('terms', ['filter' => 'permission:terms.manage'], function ($routes) {
            $routes->get('/', 'Institution\TermsController::index');
            $routes->post('/', 'Institution\TermsController::create');
            $routes->post('(:num)', 'Institution\TermsController::update/$1');
            $routes->post('(:num)/start', 'Institution\TermsController::start/$1');
            $routes->post('(:num)/upcoming', 'Institution\TermsController::unstart/$1');
            $routes->get('copy', 'Institution\OfferingCopyController::index');
            $routes->post('copy', 'Institution\OfferingCopyController::copy');
            $routes->get('(:num)/close', 'Institution\TermCloseController::confirm/$1');
            $routes->post('(:num)/close', 'Institution\TermCloseController::close/$1', ['filter' => 'reauth']);
            $routes->post('(:num)/reopen', 'Institution\TermCloseController::reopen/$1', ['filter' => 'reauth']);
        });

        // Course offerings and their instructors (offerings.manage).
        $routes->group('offerings', ['filter' => 'permission:offerings.manage'], function ($routes) {
            $routes->get('/', 'Institution\OfferingsController::index');
            $routes->post('/', 'Institution\OfferingsController::create');
            $routes->post('(:num)', 'Institution\OfferingsController::update/$1');
            $routes->post('(:num)/archive', 'Institution\OfferingsController::archive/$1');
            $routes->post('(:num)/reactivate', 'Institution\OfferingsController::reactivate/$1');
            $routes->post('(:num)/instructors', 'Institution\OfferingsController::assignInstructor/$1');
            $routes->post('instructors/(:num)/remove', 'Institution\OfferingsController::unassignInstructor/$1');
            // A section's weekly class times (audit 13).
            $routes->get('(:num)/schedule', 'Institution\OfferingScheduleController::show/$1');
            $routes->post('(:num)/schedule', 'Institution\OfferingScheduleController::save/$1');
        });

        // Block sections (BSIT 1-A): a cohort of students that takes a set of courses together. The section
        // and its courses are offerings.manage; putting students in and out is enrolments.manage.
        $routes->group('sections', ['filter' => 'permission:offerings.manage'], function ($routes) {
            $routes->get('/', 'Institution\SectionsController::index');
            $routes->post('/', 'Institution\SectionsController::create');
            $routes->get('(:num)', 'Institution\SectionsController::show/$1');
            $routes->post('(:num)', 'Institution\SectionsController::update/$1');
            $routes->post('(:num)/archive', 'Institution\SectionsController::archive/$1');
            $routes->post('(:num)/reactivate', 'Institution\SectionsController::reactivate/$1');
            $routes->post('(:num)/courses', 'Institution\SectionsController::addCourse/$1');
            $routes->post('(:num)/courses/(:num)/remove', 'Institution\SectionsController::removeCourse/$1/$2');
        });

        $routes->group('sections', ['filter' => 'permission:enrolments.manage'], function ($routes) {
            $routes->post('(:num)/students', 'Institution\SectionsController::addStudents/$1');
            $routes->post('(:num)/students/(:num)/remove', 'Institution\SectionsController::removeStudent/$1/$2');
        });

        // Who is enrolled in an offering (enrolments.manage).
        $routes->group('enrolments', ['filter' => 'permission:enrolments.manage'], function ($routes) {
            // Who to suggest while an email or a student number is typed in an "add students" box (JSON).
            $routes->get('suggest', 'Institution\EnrolmentsController::suggest');
            $routes->get('offering/(:num)', 'Institution\EnrolmentsController::roster/$1');
            $routes->post('offering/(:num)', 'Institution\EnrolmentsController::add/$1');
            $routes->post('(:num)/status', 'Institution\EnrolmentsController::setStatus/$1');
        });

        // A read-only view of every course of the institution (courses.view), exactly what its
        // instructor sees. Only the reading routes of a course exist here: there is no route to
        // post, patch or delete anything in a course, so nothing can be changed from this view.
        // The editors, the grading screens and the question-generation tools are left out too.
        $routes->get('courses/(:num)/(:segment)', 'Courses\CourseController::redirect/$1/$2', ['filter' => ['permission:courses.view', 'institutioncourse']]);
        $routes->get('courses/(:num)/(:segment)/modules/items/(:num)', 'Courses\CourseController::view/$1/$2/modules/$3', ['filter' => ['permission:courses.view', 'institutioncourse']]);
        $routes->get('courses/(:num)/(:segment)/(:segment)', 'Courses\CourseController::view/$1/$2/$3', ['filter' => ['permission:courses.view', 'institutioncourse']]);

        $routes->group('api/courses', ['filter' => ['permission:courses.view', 'institutioncourse', 'assessmentscope']], function ($routes) {
            $routes->get('(:num)/overview', 'Courses\OverviewController::show/$1');
            $routes->get('(:num)/announcements', 'Courses\AnnouncementController::show/$1');
            $routes->get('(:num)/announcements/more', 'Courses\AnnouncementController::loadMore/$1');
            $routes->get('(:num)/modules', 'Courses\ModuleController::show/$1');
            $routes->get('(:num)/modules/(:num)', 'Courses\ModuleController::showModule/$1/$2');
            $routes->get('(:num)/modules/items/(:num)', 'Courses\ModuleController::viewLearningItem/$1/$2');
            $routes->get('(:num)/modules/items/(:num)/dependencies', 'Courses\ModuleController::learningItemDependencies/$1/$2');
            $routes->get('(:num)/modules/(:num)/dependencies', 'Courses\ModuleController::moduleDependencies/$1/$2');
            $routes->get('(:num)/learning-units/(:num)/dependencies', 'Courses\ModuleController::learningUnitDependencies/$1/$2');
            $routes->get('(:num)/resources', 'Courses\ResourceController::show/$1');
            $routes->get('(:num)/discussions', 'Courses\DiscussionController::show/$1');
            $routes->get('(:num)/discussions/more', 'Courses\DiscussionController::loadMore/$1');
            $routes->get('(:num)/discussions/(:num)', 'Courses\DiscussionController::thread/$1/$2');
            $routes->get('(:num)/assessments', 'Courses\Assessments\AssessmentController::show/$1');
            $routes->get('(:num)/assessments/(:num)/view', 'Courses\Assessments\AssessmentController::viewAssessment/$1/$2');
            $routes->get('(:num)/assessments/(:num)/rubrics', 'Courses\Assessments\RubricController::index/$2');
            $routes->get('(:num)/rubrics/(:num)', 'Courses\Assessments\RubricController::show/$2');
            $routes->get('(:num)/assessments/(:num)/questions', 'Courses\Assessments\QuestionController::index/$2');
            $routes->get('(:num)/questions/(:num)', 'Courses\Assessments\QuestionController::show/$2');
            $routes->get('(:num)/grades', 'Courses\GradeController::show/$1');
            $routes->get('(:num)/grades/scheme', 'Courses\Grades\GradingSchemeController::show/$1');
            $routes->get('(:num)/grades/roster', 'Courses\Grades\GradingSchemeController::roster/$1');
            $routes->get('(:num)/grades/export', 'Courses\Grades\GradeSheetController::export/$1');
            $routes->get('(:num)/grades/report/class', 'Courses\Grades\GradeReportController::classSheet/$1');
            $routes->get('(:num)/grades/report/summary', 'Courses\Grades\GradeReportController::summary/$1');
            $routes->get('(:num)/grades/report/student/(:num)', 'Courses\Grades\GradeReportController::student/$1/$2');
        });

        // The subscription, to read (institution.settings), and the SIS connection's runs (sis.run):
        // the connection's own settings and credentials stay with the system administrator.
        $routes->get('subscription', 'Institution\SubscriptionController::index', ['filter' => 'permission:institution.settings']);

        // The institution's own audit log, to read and export (institution.audit); no source addresses.
        $routes->get('audit', 'Institution\AuditController::index', ['filter' => 'permission:institution.audit']);
        $routes->get('audit/export', 'Institution\AuditController::export', ['filter' => 'permission:institution.audit']);
        $routes->group('integrations', ['filter' => 'permission:sis.run'], function ($routes) {
            $routes->get('/', 'Institution\IntegrationsController::index');
            $routes->post('preview', 'Institution\IntegrationsController::preview');
            $routes->post('run', 'Institution\IntegrationsController::run', ['filter' => 'reauth']);
            $routes->post('grades/preview', 'Institution\IntegrationsController::gradesPreview');
            $routes->post('grades/send', 'Institution\IntegrationsController::gradesSend', ['filter' => 'reauth']);
        });

        // Reports across the institution (reports.view): the page, a course, and CSV.
        $routes->group('reports', ['filter' => 'permission:reports.view'], function ($routes) {
            $routes->get('/', 'Institution\ReportsController::index');
            $routes->get('courses', 'Institution\ReportsController::courses');
            $routes->get('at-risk', 'Institution\ReportsController::atRisk');
            $routes->get('role-conflicts', 'Institution\ReportsController::roleConflicts');
            $routes->get('export/(:segment)', 'Institution\ReportsController::export/$1');
            $routes->get('offerings/(:num)', 'Institution\ReportsController::offering/$1');
        });

        // The institution's own settings: profile and branding (institution.settings).
        $routes->group('settings', ['filter' => 'permission:institution.settings'], function ($routes) {
            $routes->get('/', 'Institution\InstitutionSettingsController::profile');
            $routes->post('/', 'Institution\InstitutionSettingsController::saveProfile');
            $routes->get('branding', 'Institution\InstitutionSettingsController::branding');
            $routes->post('branding', 'Institution\InstitutionSettingsController::saveBranding');
            $routes->post('branding/reset', 'Institution\InstitutionSettingsController::resetBranding');
            $routes->post('logo', 'Institution\InstitutionSettingsController::uploadLogo');
            $routes->post('logo/remove', 'Institution\InstitutionSettingsController::removeLogo');
            $routes->get('academic', 'Institution\InstitutionSettingsController::academic');
            $routes->post('academic', 'Institution\InstitutionSettingsController::saveAcademic');
            $routes->post('academic/reset', 'Institution\InstitutionSettingsController::resetAcademic');
            $routes->get('announcement', 'Institution\InstitutionSettingsController::announcement');
            $routes->post('announcement', 'Institution\InstitutionSettingsController::saveAnnouncement');
            $routes->post('announcement/remove', 'Institution\InstitutionSettingsController::removeAnnouncement');
            $routes->get('parents', 'Institution\InstitutionSettingsController::parents');
            $routes->post('parents', 'Institution\InstitutionSettingsController::saveParents');
            $routes->get('messages', 'Institution\InstitutionSettingsController::messages');
            $routes->post('messages', 'Institution\InstitutionSettingsController::saveMessages');
            // Security settings need the password (IA1): a loosened rule is refused, but a tightened one locks people out.
            $routes->get('security', 'Institution\InstitutionSettingsController::security');
            $routes->post('security', 'Institution\InstitutionSettingsController::saveSecurity', ['filter' => 'reauth']);
            $routes->post('security/reset', 'Institution\InstitutionSettingsController::resetSecurity', ['filter' => 'reauth']);
        });

        // Grade-override requests of colleges with no dean who may approve them (grades.approve).
        $routes->get('approvals', 'Approvals\CombinedApprovalsController::legacy/approvals/institution', ['filter' => 'permission:grades.approve@institutional_admin']);
        $routes->post('approvals/(:num)/approve', 'Institution\ApprovalsController::approve/$1', ['filter' => 'permission:grades.approve@institutional_admin']);
        $routes->post('approvals/(:num)/reject', 'Institution\ApprovalsController::reject/$1', ['filter' => 'permission:grades.approve@institutional_admin']);

        // Sign-off of colleges with no dean who may sign off (grades.signoff); signing off asks for the password.
        $routes->get('signoff', 'Approvals\CombinedApprovalsController::legacy/signoff/institution', ['filter' => 'permission:grades.signoff@institutional_admin']);
        $routes->post('signoff/program/(:num)/(:num)', 'Institution\SignoffController::signOffProgram/$1/$2', ['filter' => ['permission:grades.signoff@institutional_admin', 'reauth']]);
        $routes->post('signoff/(:num)', 'Institution\SignoffController::signOff/$1', ['filter' => ['permission:grades.signoff@institutional_admin', 'reauth']]);
        $routes->post('signoff/(:num)/reopen', 'Institution\SignoffController::reopen/$1', ['filter' => 'permission:grades.signoff@institutional_admin']);

        // What the institution's roles may do, on top of the platform's settings (institution.roles;
        // a change also needs the password).
        $routes->get('roles', 'Institution\RolesController::index', ['filter' => 'permission:institution.roles']);
        $routes->post('roles/permissions', 'Institution\RolesController::toggle', ['filter' => ['permission:institution.roles', 'reauth']]);

        // The institution's people (people.view to look, people.manage to change; the
        // dangerous ones also need the password).
        $routes->group('people', function ($routes) {
            $routes->get('/', 'Institution\PeopleController::index', ['filter' => 'permission:people.view']);
            $routes->get('export', 'Institution\PeopleController::export', ['filter' => 'permission:people.view']);
            $routes->post('export', 'Institution\PeopleController::exportSelected', ['filter' => 'permission:people.view']);
            $routes->post('(:num)/photo', 'Profiles\ProfilePhotoController::adminUpload/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/photo/remove', 'Profiles\ProfilePhotoController::adminRemove/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/clear', 'Institution\PeopleController::clear/$1', ['filter' => 'permission:people.manage']);
            $routes->post('/', 'Institution\PeopleController::invite', ['filter' => 'permission:people.manage']);
            $routes->post('bulk/deactivate', 'Institution\PeopleController::bulkDeactivate', ['filter' => ['permission:people.manage', 'reauth']]);
            $routes->post('bulk/reactivate', 'Institution\PeopleController::bulkReactivate', ['filter' => 'permission:people.manage']);
            $routes->post('invitations/(:num)/resend', 'Institution\PeopleController::resend/$1', ['filter' => 'permission:people.manage']);
            $routes->post('invitations/(:num)/revoke', 'Institution\PeopleController::revoke/$1', ['filter' => 'permission:people.manage']);
            $routes->get('upload', 'Institution\CsvUploadController::index', ['filter' => 'permission:people.manage']);
            $routes->post('upload', 'Institution\CsvUploadController::store', ['filter' => 'permission:people.manage']);
            $routes->get('upload/template/(:segment)', 'Institution\CsvUploadController::template/$1', ['filter' => 'permission:people.manage']);
            $routes->get('upload/(:segment)', 'Institution\CsvUploadController::show/$1', ['filter' => 'permission:people.manage']);
            $routes->post('upload/(:segment)/apply', 'Institution\CsvUploadController::apply/$1', ['filter' => ['permission:people.manage', 'reauth']]);
            $routes->post('upload/(:segment)/discard', 'Institution\CsvUploadController::discard/$1', ['filter' => 'permission:people.manage']);
            $routes->get('parents', 'Institution\ParentLinksController::index', ['filter' => 'permission:people.view']);
            // Correction requests from the institution's people (FR7, D22).
            $routes->get('requests', 'Institution\ProfileRequestsController::index', ['filter' => 'permission:people.view']);
            $routes->post('requests/(:num)/approve', 'Institution\ProfileRequestsController::decide/$1/approve', ['filter' => 'permission:people.manage']);
            $routes->post('requests/(:num)/reject', 'Institution\ProfileRequestsController::decide/$1/reject', ['filter' => 'permission:people.manage']);
            $routes->post('parents/(:num)/students', 'Institution\ParentLinksController::link/$1', ['filter' => 'permission:people.manage']);
            $routes->post('parents/links/(:num)/remove', 'Institution\ParentLinksController::unlink/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)', 'Institution\PeopleController::update/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/deactivate', 'Institution\PeopleController::deactivate/$1', ['filter' => ['permission:people.manage', 'reauth']]);
            $routes->post('(:num)/reactivate', 'Institution\PeopleController::reactivate/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/sign-out', 'Institution\PeopleController::signOut/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/minor', 'Institution\PeopleController::minor/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/minor/remove', 'Institution\PeopleController::unmark/$1', ['filter' => 'permission:people.manage']);
            $routes->post('(:num)/reset-password', 'Institution\PeopleController::resetPassword/$1', ['filter' => ['permission:people.manage', 'reauth']]);
            $routes->post('(:num)/roles', 'Institution\PeopleController::roles/$1', ['filter' => ['permission:people.manage', 'reauth']]);
        });

        // The course catalog (structure.manage).
        $routes->group('courses', ['filter' => 'permission:structure.manage'], function ($routes) {
            $routes->get('/', 'Institution\CoursesController::index');
            $routes->post('/', 'Institution\CoursesController::create');
            $routes->post('(:num)', 'Institution\CoursesController::update/$1');
            $routes->post('(:num)/deactivate', 'Institution\CoursesController::deactivate/$1');
            $routes->post('(:num)/archive', 'Institution\CoursesController::archive/$1');
            $routes->post('(:num)/reactivate', 'Institution\CoursesController::reactivate/$1');
        });
    });
});

// System administrator area: platform-wide, above every institution.
// A form posted from a script (the password dialog) gets its redirect as JSON, so the message set for
// the next page is still there when the script goes to it (ajaxredirect).
$routes->group('admin', ['filter' => ['group:admin', 'ajaxredirect']], function ($routes) {
    $routes->get('/', 'Admin\HomeController::index');
    $routes->get('dashboard', 'Admin\HomeController::index');

    // Password confirmation in front of dangerous actions (the `reauth` filter).
    // Everyone else confirms at /reauth (above); the behaviour is shared.
    $routes->get('reauth', 'Admin\ReauthController::show');
    $routes->post('reauth', 'Admin\ReauthController::confirm');

    // Audit log: list, CSV export, and the source-address display setting.
    $routes->get('audit-log', 'Admin\AuditLogController::index', ['filter' => 'permission:audit.view']);
    $routes->get('audit-log/export', 'Admin\AuditLogController::export', ['filter' => 'permission:audit.view']);
    $routes->post('audit-log/settings', 'Admin\AuditLogController::updateSettings', ['filter' => ['permission:audit.manage', 'reauth']]);

    // Roles and permissions: view the matrix, change one cell (permission first, then password).
    $routes->get('roles', 'Admin\RolesController::index', ['filter' => 'permission:roles.view']);
    $routes->post('roles/permissions', 'Admin\RolesController::toggle', ['filter' => ['permission:roles.manage', 'reauth']]);

    // Institutions: look with institutions.view, change with institutions.manage; a restore also needs the password.
    $routes->get('institutions', 'Admin\InstitutionsController::index', ['filter' => 'permission:institutions.view']);
    $routes->get('institutions/new', 'Admin\InstitutionsController::new', ['filter' => 'permission:institutions.manage']);
    $routes->post('institutions', 'Admin\InstitutionsController::create', ['filter' => 'permission:institutions.manage']);
    $routes->get('institutions/(:num)/edit', 'Admin\InstitutionsController::edit/$1', ['filter' => 'permission:institutions.manage']);
    $routes->post('institutions/(:num)', 'Admin\InstitutionsController::update/$1', ['filter' => 'permission:institutions.manage']);
    $routes->post('institutions/(:num)/suspend', 'Admin\InstitutionsController::suspend/$1', ['filter' => ['permission:institutions.manage', 'reauth']]);
    $routes->post('institutions/(:num)/delete', 'Admin\InstitutionsController::delete/$1', ['filter' => ['permission:institutions.manage', 'reauth']]);
    $routes->post('institutions/(:num)/restore', 'Admin\InstitutionsController::restore/$1', ['filter' => ['permission:institutions.manage', 'reauth']]);
    $routes->post('institutions/(:num)/purge', 'Admin\InstitutionsController::purge/$1', ['filter' => ['permission:institutions.manage', 'reauth']]);

    // An institution's profile and its other tabs (subscription and features have their own routes).
    $routes->get('institutions/(:num)', 'Admin\InstitutionsController::show/$1', ['filter' => 'permission:institutions.view']);
    $routes->get('institutions/(:num)/audit', 'Admin\InstitutionsController::audit/$1', ['filter' => 'permission:audit.view']);
    $routes->get('institutions/(:num)/users', 'Admin\InstitutionPeopleController::index/$1', ['filter' => 'permission:users.view']);
    $routes->post('institutions/(:num)/invitations', 'Admin\InstitutionPeopleController::invite/$1', ['filter' => 'permission:users.manage']);
    $routes->post('institutions/(:num)/invitations/(:num)/resend', 'Admin\InstitutionPeopleController::resend/$1/$2', ['filter' => 'permission:users.manage']);
    $routes->post('institutions/(:num)/invitations/(:num)/revoke', 'Admin\InstitutionPeopleController::revoke/$1/$2', ['filter' => 'permission:users.manage']);

    // Onboarding a new institution: its plan and first subscription, then its first administrator. Nothing is saved until the last step.
    $routes->get('institutions/(:num)/onboarding', 'Admin\OnboardingController::index/$1', ['filter' => 'permission:institutions.manage']);
    $routes->get('institutions/(:num)/onboarding/subscription', 'Admin\OnboardingController::subscription/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->post('institutions/(:num)/onboarding/subscription', 'Admin\OnboardingController::saveSubscription/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->get('institutions/(:num)/onboarding/administrator', 'Admin\OnboardingController::administrator/$1', ['filter' => 'permission:institutions.manage']);
    $routes->post('institutions/(:num)/onboarding/administrator', 'Admin\OnboardingController::finish/$1', ['filter' => 'permission:institutions.manage']);

    // An institution's subscription: look with subscriptions.view, change with subscriptions.manage.
    $routes->get('institutions/(:num)/subscription', 'Admin\SubscriptionsController::show/$1', ['filter' => 'permission:subscriptions.view']);
    $routes->post('institutions/(:num)/subscription', 'Admin\SubscriptionsController::start/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->post('institutions/(:num)/subscription/renew', 'Admin\SubscriptionsController::renew/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->post('institutions/(:num)/subscription/renewals/(:num)/correct', 'Admin\SubscriptionsController::correct/$1/$2', ['filter' => 'permission:subscriptions.manage']);

    // Feature flags: look with flags.view, change with flags.manage. A change for everyone (including the kill switch) also needs the password.
    $routes->get('flags', 'Admin\FlagsController::index', ['filter' => 'permission:flags.view']);
    $routes->post('flags/(:segment)/global', 'Admin\FlagsController::setGlobal/$1', ['filter' => ['permission:flags.manage', 'reauth']]);
    $routes->get('institutions/(:num)/flags', 'Admin\FlagsController::institution/$1', ['filter' => 'permission:flags.view']);
    $routes->post('institutions/(:num)/flags/(:segment)', 'Admin\FlagsController::setForInstitution/$1/$2', ['filter' => 'permission:flags.manage']);

    // Student information system connection, per institution: look with integrations.view; saving
    // (which can replace credentials) also needs the password; testing only reads.
    $routes->get('institutions/(:num)/integrations', 'Admin\IntegrationsController::show/$1', ['filter' => 'permission:integrations.view']);
    $routes->post('institutions/(:num)/integrations', 'Admin\IntegrationsController::save/$1', ['filter' => ['permission:integrations.manage', 'reauth']]);
    $routes->post('institutions/(:num)/integrations/test', 'Admin\IntegrationsController::test/$1', ['filter' => ['permission:integrations.manage', 'reauth']]);
    // A preview changes nothing; a real import writes people, courses and enrolments, so it needs the password.
    $routes->post('institutions/(:num)/integrations/preview', 'Admin\IntegrationsController::preview/$1', ['filter' => ['permission:integrations.manage', 'reauth']]);
    $routes->post('institutions/(:num)/integrations/run', 'Admin\IntegrationsController::run/$1', ['filter' => ['permission:integrations.manage', 'reauth']]);
    // Final grades out: a preview sends nothing; sending hands data to another system, so it needs the password.
    $routes->post('institutions/(:num)/integrations/grades/preview', 'Admin\IntegrationsController::gradesPreview/$1', ['filter' => 'permission:integrations.manage']);
    $routes->post('institutions/(:num)/integrations/grades/send', 'Admin\IntegrationsController::gradesSend/$1', ['filter' => ['permission:integrations.manage', 'reauth']]);

    // People across every institution: look and export with users.view, change with users.manage.
    // Changes that decide who can get in or who someone is (name and email, password reset, roles,
    // institutions) also need the password.
    $routes->get('users', 'Admin\UsersController::index', ['filter' => 'permission:users.view']);
    $routes->get('users/export', 'Admin\UsersController::export', ['filter' => 'permission:users.view']);
    $routes->post('users/export', 'Admin\UsersController::exportSelected', ['filter' => 'permission:users.view']);
    $routes->get('users/new', 'Admin\UsersController::new', ['filter' => 'permission:users.manage']);
    $routes->post('users', 'Admin\UsersController::invite', ['filter' => 'permission:users.manage']);
    $routes->post('users/bulk', 'Admin\UsersController::bulk', ['filter' => ['permission:users.manage', 'reauth']]);
    // Correction requests that reach the platform (no institution, or no other institutional admin there).
    // Approving changes a name or email, so it asks for the password as a Users edit does.
    $routes->post('users/requests/(:num)/approve', 'Institution\ProfileRequestsController::decide/$1/approve', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/requests/(:num)/reject', 'Institution\ProfileRequestsController::decide/$1/reject', ['filter' => 'permission:users.manage']);
    $routes->get('users/(:num)', 'Admin\UsersController::show/$1', ['filter' => 'permission:users.view']);
    $routes->post('users/(:num)', 'Admin\UsersController::update/$1', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/(:num)/impersonate', 'Admin\ImpersonationController::start/$1', ['filter' => ['permission:impersonation.start', 'reauth']]);
    $routes->post('users/(:num)/deactivate', 'Admin\UsersController::deactivate/$1', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/(:num)/reactivate', 'Admin\UsersController::reactivate/$1', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/(:num)/sign-out', 'Admin\UsersController::signOut/$1', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/(:num)/reset-password', 'Admin\UsersController::resetPassword/$1', ['filter' => ['permission:users.manage', 'reauth']]);
    $routes->post('users/(:num)/roles', 'Admin\UsersController::roles/$1', ['filter' => ['permission:users.manage', 'reauth']]);

    // General settings: look with settings.view; saving needs settings.manage and the password.
    $routes->get('settings/general', 'Admin\GeneralSettingsController::index', ['filter' => 'permission:settings.view']);
    $routes->post('settings/general', 'Admin\GeneralSettingsController::update', ['filter' => ['permission:settings.manage', 'reauth']]);

    // Security settings: look with settings.view; saving needs settings.manage and the password.
    $routes->get('settings/security', 'Admin\SecuritySettingsController::index', ['filter' => 'permission:settings.view']);
    $routes->post('settings/security', 'Admin\SecuritySettingsController::update', ['filter' => ['permission:settings.manage', 'reauth']]);

    // System status: health, platform counts, subscription watch and usage against plans (read-only).
    $routes->get('monitoring', 'Admin\MonitoringController::index', ['filter' => 'permission:monitoring.view']);
    $routes->get('monitoring/live', 'Admin\MonitoringController::live', ['filter' => 'permission:monitoring.view']);

    // Backups: history and alert with backup.view; asking for one needs backup.manage and the password.
    $routes->get('backups', 'Admin\BackupController::index', ['filter' => 'permission:backup.view']);
    $routes->post('backups', 'Admin\BackupController::request', ['filter' => ['permission:backup.manage', 'reauth']]);

    // Archive: past and deleted institutions, with restore and purge.
    $routes->get('archive', 'Admin\ArchiveController::index', ['filter' => 'permission:institutions.view']);

    // Plans: look with subscriptions.view, change with subscriptions.manage; editing, retiring and reinstating also need the password.
    $routes->get('plans', 'Admin\PlansController::index', ['filter' => 'permission:subscriptions.view']);
    $routes->get('plans/new', 'Admin\PlansController::new', ['filter' => 'permission:subscriptions.manage']);
    $routes->post('plans', 'Admin\PlansController::create', ['filter' => 'permission:subscriptions.manage']);
    $routes->get('plans/(:num)/edit', 'Admin\PlansController::edit/$1', ['filter' => ['permission:subscriptions.manage', 'reauth']]);
    $routes->post('plans/(:num)', 'Admin\PlansController::update/$1', ['filter' => ['permission:subscriptions.manage', 'reauth']]);
    $routes->post('plans/(:num)/retire', 'Admin\PlansController::retire/$1', ['filter' => ['permission:subscriptions.manage', 'reauth']]);
    $routes->post('plans/(:num)/reinstate', 'Admin\PlansController::reinstate/$1', ['filter' => ['permission:subscriptions.manage', 'reauth']]);
});
