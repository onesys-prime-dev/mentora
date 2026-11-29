<?php

/*
|--------------------------------------------------------------------------
| Error state — what failed, and a way to try again
|--------------------------------------------------------------------------
| Params: title (required), text, retryUrl (the "Try again" link; omitted when empty).
| Announced at once (role="alert"), like a danger alert; the icon is decoration.
|--------------------------------------------------------------------------
*/

$text     = $text ?? '';
$retryUrl = $retryUrl ?? '';
?>

<div class="flex flex-col items-center justify-center gap-2 rounded-2xl border border-danger/30 bg-white px-8 py-10 text-center sm:py-14" role="alert">
    <?= icon('warning', 'h-10 w-10 text-danger') ?>
    <span class="text-sm font-semibold text-[#1A1C1E]"><?= esc($title) ?></span>

    <?php if ($text !== ''): ?>
        <span class="text-xs text-neutral"><?= esc($text) ?></span>
    <?php endif; ?>

    <?php if ($retryUrl !== ''): ?>
        <div class="mt-2 flex max-sm:w-full max-sm:*:flex-1">
            <?= view('components/button', ['label' => 'Try again', 'variant' => 'outline', 'href' => $retryUrl], ['saveData' => false]) ?>
        </div>
    <?php endif; ?>
</div>
