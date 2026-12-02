<?php // A page with no <h1> of its own (HeaderTitleTest): the header then names it. ?>
<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<p>A page that does not name itself.</p>
<?= $this->endSection() ?>
