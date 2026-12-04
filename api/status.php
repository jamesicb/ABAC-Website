<?php
// GET: is the preview available, how many previews this visitor has left today,
// and the public Turnstile site key for the page.
declare(strict_types=1);
require __DIR__ . '/_lib/bootstrap.php';
Vis::boot();
Vis::ok(Vis::status() + ['turnstileSiteKey' => Vis::keysSet() ? (string) Vis::$cfg['turnstile_site_key'] : '']);
