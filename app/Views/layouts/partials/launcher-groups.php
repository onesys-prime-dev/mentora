<?php
/**
 * The Apps launcher's tiles (D23), in the header panel and in the phone block. Two groups get their headings
 * ("Everyday", "Your tools"); one group is a plain grid named "Apps".
 *
 * @var array<string, list<array<string, mixed>>> $groups heading => tiles (launcher_groups(), Messages left out)
 * @var string|null                               $page   the page you are on (matches a tile's key)
 */
$named = count($groups) > 1;
?>
<?php foreach ($groups as $heading => $apps): ?>
    <div class="flex flex-col gap-2">
        <?php if ($named): ?>
            <span class="text-xs font-semibold text-neutral" aria-hidden="true"><?= esc($heading) ?></span>
        <?php endif; ?>

        <nav class="grid grid-cols-3 gap-x-3 gap-y-4" aria-label="<?= esc($named ? $heading : 'Apps', 'attr') ?>" data-launcher-group="<?= esc($named ? $heading : 'Apps', 'attr') ?>">
            <?php foreach ($apps as $app): ?>
                <?= view('components/app-tile', ['app' => $app, 'variant' => 'menu', 'active' => $app['key'] === $page], ['saveData' => false]) ?>
            <?php endforeach; ?>
        </nav>
    </div>
<?php endforeach; ?>
