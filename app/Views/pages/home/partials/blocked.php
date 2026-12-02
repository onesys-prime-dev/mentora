<?php
/**
 * A role that cannot be used yet (D13 blocked state): a dean with no college, a parent linked to nobody or whose
 * portal is off, an administrator with no institution. Says why and who can fix it.
 *
 * @var array{title: string, text: string, icon?: string, attr?: string} $data
 */
?>

<div class="h-full min-h-0 flex flex-col justify-center bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip p-4" data-home-blocked <?= esc($data['attr'] ?? '', 'attr') ?>>
    <?= view('components/empty-state', ['icon' => $data['icon'] ?? 'info', 'title' => $data['title'], 'text' => $data['text']], ['saveData' => false]) ?>
</div>
