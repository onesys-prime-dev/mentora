<?php
/**
 * The profile card at the top of the rail: who you are and every role you hold, highest first (RoleRank), each
 * role as its own chip: its role colour (the Calendar's, D28; the dean's and administrator's added, H14) and an icon,
 * always with its name, so the colour is never the only cue. A student keeps their number and programme under the name;
 * an instructor the department of the first course they teach (none when they teach nothing yet).
 *
 * @var \CodeIgniter\Shield\Entities\User $user
 * @var array<string, mixed>              $profile
 * @var list<string>                      $roles
 */
use App\Services\Users\UserFilters;

$fullName = trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''));
$fullName = $fullName !== '' ? $fullName : (string) ($user->email ?? $user->username ?? '');

$detail = in_array('student', $roles, true)
    ? implode(' · ', array_filter([$profile['student_number'] ?? null, isset($profile['program_name']) ? str_replace('Bachelor of Science in', 'BS in', (string) $profile['program_name']) : null]))
    : (in_array('instructor', $roles, true) ? (string) ($profile['teaching_department_name'] ?? '') : '');

// Literal class names, so Tailwind finds them.
$chipLooks = [
    'dean'                => ['role-chip-dean bg-role-dean-tint text-role-dean', 'modules'],
    'chairperson'         => ['role-chip-chairperson bg-role-chairperson-tint text-role-chairperson', 'users'],
    'institutional_admin' => ['role-chip-institutional_admin bg-role-admin-tint text-role-admin', 'settings'],
    'instructor'          => ['role-chip-instructor bg-role-instructor-tint text-role-instructor', 'reading'],
    'student'             => ['role-chip-student bg-role-student-tint text-role-student', 'hat'],
    'parent'              => ['role-chip-parent bg-role-parent-tint text-role-parent', 'user'],
];

$avatarPerson = (new \App\Services\Profiles\AvatarData())->forMany([(int) $user->id])[(int) $user->id]
    ?? ['id' => (int) $user->id, 'name' => $fullName];
?>

<!-- profile card -->
<div class="flex items-center gap-4 bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl p-4" data-home-profile>

    <?= view('components/avatar', ['person' => $avatarPerson, 'size' => 'lg'], ['saveData' => false]) ?>

    <div class="flex flex-col gap-1 min-w-0">
        <span class="text-lg font-bold leading-tight wrap-break-word"><?= esc($fullName) ?></span>

        <?php if ($detail !== ''): ?>
            <span class="text-xs text-gray-700 leading-snug"><?= esc($detail) ?></span>
        <?php endif; ?>

        <ul class="flex flex-wrap gap-1" aria-label="Your roles" data-home-roles>
            <?php foreach ($roles as $role): ?>
                <?php [$look, $glyph] = $chipLooks[$role] ?? ['bg-brand-tint text-brand', 'user']; ?>
                <li class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $look ?>" data-home-role="<?= esc($role, 'attr') ?>"><?= icon($glyph, 'h-3 w-3 shrink-0 text-current') ?><?= esc(UserFilters::ROLE_LABELS[$role]) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

</div>
