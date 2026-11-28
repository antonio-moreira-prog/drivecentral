<?php

namespace App\Http\Controllers\Drive;

use App\Http\Controllers\Controller;
use App\Jobs\IndexAccountFiles;
use App\Models\GoogleAccount;
use App\Services\Search\FileSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SearchController extends Controller
{
    public function index(Request $request, FileSearch $search): Response
    {
        $query = trim(mb_substr((string) $request->query('q', ''), 0, 200));
        $searching = mb_strlen($query) >= FileSearch::MIN_LENGTH;

        return Inertia::render('search/Index', [
            'query' => $query,
            'minLength' => FileSearch::MIN_LENGTH,
            'driveResults' => $searching ? $search->drive($query) : [],
            'systemResults' => $searching ? $search->system($query) : [],
            'maxResults' => (int) config('drivecentral.search.max_results'),
            'accounts' => $search->accounts(),
        ]);
    }

    /**
     * Pede uma nova varredura de todas as contas que permitem indexação.
     */
    public function reindex(): RedirectResponse
    {
        $accounts = GoogleAccount::query()->get()->filter(fn (GoogleAccount $a) => $a->canIndex());

        foreach ($accounts as $account) {
            IndexAccountFiles::queueFor($account);
        }

        Inertia::flash('toast', $accounts->isEmpty()
            ? ['type' => 'error', 'message' => 'Nenhuma conta tem permissão para listar os arquivos do Drive. Use "Reconectar" em Contas Google.']
            : ['type' => 'success', 'message' => 'Atualização do índice iniciada. Pode levar alguns minutos.']);

        return back();
    }
}
