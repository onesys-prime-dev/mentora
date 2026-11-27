<?php
/**
 * Identity strip. Same shape for every role, different second and third
 * lines: a student is identified by their number and programme, an
 * instructor by the college they sit in and the rank they hold.
 *
 * The instructor's college line is the department that owns the first
 * course they were assigned to teach (UserProfileModel works it out); it is
 * left out for an instructor who teaches nothing yet. user_profiles still has
 * no academic_rank column, so that line is a placeholder.
 */
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));

$fullName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));

if ($userRole === 'instructor') {
    $primaryLine = $data['academic_rank'] ?? 'Associate Professor';
    $secondaryLine = $data['teaching_department_name'] ?? null;
} else {
    $primaryLine = $data['student_number'] ?? '';

    $secondaryLine = isset($data['program_name'])
        ? str_replace('Bachelor of Science in', 'BS in', $data['program_name'])
        : null;
}

$avatarPerson = (new \App\Services\Profiles\AvatarData())->forMany([(int) $user->id])[(int) $user->id]
    ?? ['id' => (int) $user->id, 'name' => $fullName];
?>

<!-- profile card -->
<div class="shrink-0 flex items-center gap-4 bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl p-4">

    <?= view('components/avatar', ['person' => $avatarPerson, 'size' => 'lg'], ['saveData' => false]) ?>

    <div class="flex flex-col gap-0.5 min-w-0">
        <span class="text-lg font-bold leading-tight truncate">
            <?= esc($fullName) ?>
        </span>

        <?php if ($primaryLine !== null && $primaryLine !== ''): ?>
            <span class="text-xs text-gray-700">
                <?= esc($primaryLine) ?>
            </span>
        <?php endif; ?>

        <?php if ($secondaryLine !== null && $secondaryLine !== ''): ?>
            <span class="text-xs text-gray-700 leading-snug">
                <?= esc($secondaryLine) ?>
            </span>
        <?php endif; ?>
    </div>

</div>
