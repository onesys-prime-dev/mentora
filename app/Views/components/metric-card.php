<?php

/*
|--------------------------------------------------------------------------
| Metric card — the one KPI/summary card for the Course Workspace
|--------------------------------------------------------------------------
| White card, thin border. Neutral metrics carry no colour beyond the brand
| blue value; warning / danger / success add a thin left bar and take the
| tone colour for the value and icon — no background flood. Status never
| relies on colour alone: the icon and the detail line carry it too, and a
| screen-reader-only status word is added for non-neutral tones.
|
| Params:
|   label        string
|   value        string            plain text (escaped here), or…
|   value_html   string            …pre-escaped markup (e.g. a grade pill)
|   detail       string            supporting line
|   detail_attrs string            extra attributes for the detail line (JS hooks)
|   extra_html   string            pre-escaped markup under the detail line (Monitor's trend)
|   icon         string            registry name from icon_helper
|   tone         neutral|warning|danger|success
|   size         default|prominent (Grades uses prominent)
|   feature      string            course tab to open on click (data-course-feature)
|   filter       string            Assessments list filter to apply on click
|                                  (data-assessments-filter-set)
| With neither feature nor filter the card is a plain, non-interactive div.
|--------------------------------------------------------------------------
*/

$tone = $tone ?? 'neutral';
$size = $size ?? 'default';
$feature = $feature ?? null;
$filter = $filter ?? null;
$detail = $detail ?? '';
$detail_attrs = $detail_attrs ?? '';

$colors = match ($tone) {
    'danger'  => ['accent' => 'bg-danger', 'ink' => 'text-danger', 'bubble' => 'bg-danger-tint', 'sr' => 'Needs attention'],
    'warning' => ['accent' => 'bg-warn', 'ink' => 'text-warn', 'bubble' => 'bg-warn-tint', 'sr' => 'Warning'],
    'success' => ['accent' => 'bg-success', 'ink' => 'text-success', 'bubble' => 'bg-success-tint', 'sr' => 'On track'],
    default   => ['accent' => null,           'ink' => 'text-brand', 'bubble' => 'bg-brand/10', 'sr' => null],
};

$prominent = $size === 'prominent';

$interactive = $feature !== null || $filter !== null;

$tag = $interactive ? 'button' : 'div';

$attrs = $interactive ? 'type="button"' : '';

if ($feature !== null) {
    $attrs .= ' data-course-feature="' . esc($feature, 'attr') . '"';
}

if ($filter !== null) {
    $attrs .= ' data-assessments-filter-set="' . esc($filter, 'attr') . '"';
}

$surface = 'relative flex h-full w-full min-w-0 flex-col overflow-hidden rounded-2xl border border-[#A9A9A9]/50 bg-white text-left '
    . ($prominent ? 'gap-2 px-6 py-6' : 'gap-2 px-5 py-5')
    . ($interactive
        ? ' cursor-pointer transition pointer-coarse:active:scale-[0.98] hover:border-brand/50 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50'
        : '');
?>

<?php // The wrapper is the query container, so the icon's query measures the card's outer width, not its padded content box. ?>
<div class="@container w-full min-w-0">
<<?= $tag ?> class="<?= $surface ?>" <?= $attrs ?>>

    <?php if ($colors['accent'] !== null): ?>
        <span class="absolute inset-y-0 left-0 w-1 <?= $colors['accent'] ?>" aria-hidden="true"></span>
    <?php endif; ?>

    <div class="flex items-start justify-between gap-3">

        <div class="flex min-w-0 flex-col gap-1">

            <span class="text-xs font-bold uppercase tracking-wide text-neutral">
                <?= esc($label) ?>
            </span>

            <span class="<?= $prominent ? 'text-fluid-metric' : 'text-2xl' ?> font-black wrap-break-word <?= $colors['ink'] ?>">
                <?php if ($colors['sr'] !== null): ?><span class="sr-only"><?= esc($colors['sr']) ?>: </span><?php endif; ?>
                <?php // "5 submissions": the number stays big and the word drops a size, so a narrow card never cuts or splits it. ?>
                <?php if (! isset($value_html) && preg_match('/^([\d.,]+%?)\s+(\p{L}.*)$/u', (string) ($value ?? ''), $parts)): ?>
                    <?= esc($parts[1]) ?> <span class="text-base leading-tight font-bold @max-[10rem]:text-sm"><?= esc($parts[2]) ?></span>
                <?php else: ?>
                    <?= isset($value_html) ? $value_html : esc($value ?? '') ?>
                <?php endif; ?>
            </span>

        </div>

        <?php if ($prominent): ?>
            <span class="flex h-11 w-11 shrink-0 items-center @max-[12rem]:hidden justify-center rounded-full <?= $colors['bubble'] ?>">
                <?= icon($icon, 'h-5 w-5 ' . $colors['ink']) ?>
            </span>
        <?php else: ?>
            <?= icon($icon, 'h-6 w-6 shrink-0 @max-[12rem]:hidden ' . $colors['ink'] . ' opacity-70') ?>
        <?php endif; ?>

    </div>

    <?php if ($detail !== ''): ?>
        <p class="text-xs leading-snug text-neutral wrap-break-word" <?= $detail_attrs ?>>
            <?= esc($detail) ?>
        </p>
    <?php endif; ?>

    <?= $extra_html ?? '' ?>

</<?= $tag ?>>
</div>
