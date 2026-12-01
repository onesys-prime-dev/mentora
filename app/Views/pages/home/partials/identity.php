<?php
/**
 * The profile card at the top of the rail: who you are and every role you hold, highest first (RoleRank), as the
 * same brand-tint chips "Needs you" uses. A student keeps their number and programme under the name;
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
                <li class="whitespace-nowrap rounded-full bg-brand-tint px-2 py-0.5 text-[10px] font-semibold text-brand" data-home-role="<?= esc($role, 'attr') ?>"><?= esc(UserFilters::ROLE_LABELS[$role]) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

</div>
