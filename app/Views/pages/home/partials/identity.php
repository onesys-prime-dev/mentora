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
<?php // Phase 10: it opens the account menu, as the header's profile button does (profile-menu.js takes every trigger); same hover. ?>
<button
    type="button"
    class="w-full text-left flex items-center gap-4 bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl p-4 cursor-pointer transition duration-150 hover:-translate-y-0.5 hover:border-brand/50 hover:bg-white hover:shadow-md active:translate-y-0 active:scale-[0.99] motion-reduce:transition-none motion-reduce:hover:translate-y-0 motion-reduce:active:scale-100 aria-expanded:border-brand aria-expanded:bg-brand/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 focus-visible:ring-offset-2"
    data-home-profile
    data-profile-menu-trigger
    aria-haspopup="menu"
    aria-expanded="false"
    aria-controls="profile-menu-panel"
    aria-label="<?= esc('Account menu: ' . $fullName, 'attr') ?>">

    <?= view('components/avatar', ['person' => $avatarPerson, 'size' => 'lg'], ['saveData' => false]) ?>

    <span class="flex flex-col gap-1 min-w-0">
        <span class="text-lg font-bold leading-tight wrap-break-word"><?= esc($fullName) ?></span>

        <?php if ($detail !== ''): ?>
            <span class="text-xs text-gray-700 leading-snug"><?= esc($detail) ?></span>
        <?php endif; ?>

        <span class="flex flex-wrap gap-1" data-home-roles>
            <?php foreach ($roles as $role): ?>
                <?php [$look, $glyph] = $chipLooks[$role] ?? ['bg-brand-tint text-brand', 'user']; ?>
                <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $look ?>" data-home-role="<?= esc($role, 'attr') ?>"><?= icon($glyph, 'h-3 w-3 shrink-0 text-current') ?><?= esc(UserFilters::ROLE_LABELS[$role]) ?></span>
            <?php endforeach; ?>
        </span>
    </span>

</button>
