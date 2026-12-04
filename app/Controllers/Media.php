<?php
// The picture library: upload (drag and drop anywhere a picture is asked for) and pick.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Db;

final class Media
{
    public function index(): void
    {
        $rows = Db::all('SELECT id, path, width, height, alt FROM uploads WHERE store_id = ? ORDER BY id DESC LIMIT 200', [store_id()]);
        json_out(['items' => array_map(fn($r) => $r + ['url' => \Venturi\Media::url($r['path'], 480), 'full' => \Venturi\Media::url($r['path'], 1600)], $rows)]);
    }

    public function upload(): void
    {
        try {
            $r = \Venturi\Media::image($_FILES['file'] ?? [], store_id());
        } catch (\RuntimeException $e) {
            json_out(['error' => 'upload', 'message' => $e->getMessage()], 422);
        }
        json_out(['ok' => true, 'item' => $r + ['url' => \Venturi\Media::url($r['path'], 480), 'full' => \Venturi\Media::url($r['path'], 1600)]]);
    }
}
