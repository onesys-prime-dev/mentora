<?php
/**
 * Under an oversight block's toolbar: the at-risk toggle is on but no weekly Monitor snapshot is kept yet
 * for the block's programs, so the list is not narrowed (R25). Otherwise nothing.
 */
if (! empty($atRiskNote)) {
    echo view('components/alert', [
        'tone' => 'info',
        'text' => 'At-risk data appears after the first weekly snapshot. Until then the list shows every course.',
    ], ['saveData' => false]);
}
