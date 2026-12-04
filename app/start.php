<?php
// Everything that isn't a published page: the installer, Studio, checkout, payments, the API.

declare(strict_types=1);

require __DIR__ . '/boot.php';

use Venturi\Router;

$path = path();

if (!INSTALLED) {
    if (!str_starts_with($path, '/install') && !str_starts_with($path, '/assets/')) {
        redirect('install');
    }
    $c = new Venturi\Controllers\Install();
    method() === 'POST' ? $c->save() : $c->show();
    exit;
}

require __DIR__ . '/routes.php';
Venturi\Core::boot();
Venturi\Packages::bootModules();
if (str_starts_with($path, '/studio') || str_starts_with($path, '/_v/')) {
    Venturi\Jobs::afterResponse();
}
Router::dispatch(method(), $path);
