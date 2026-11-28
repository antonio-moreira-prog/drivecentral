<?php

namespace App\Http\Controllers\Drive;

use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use Inertia\Inertia;
use Inertia\Response;

class TrashController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('files/Trash', [
            'files' => StoredFile::query()
                ->with('account')
                ->whereNotNull('trashed_at')
                ->latest('trashed_at')
                ->get()
                ->map(fn (StoredFile $f) => $f->toPublicArray())
                ->all(),
        ]);
    }
}
