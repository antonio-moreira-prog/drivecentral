<?php

namespace App\Http\Controllers\Drive;

use App\Enums\OAuthStatus;
use App\Http\Controllers\Controller;
use App\Models\GoogleAccount;
use App\Models\OAuthSession;
use App\Models\Setting;
use App\Services\Accounts\AccountConnector;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\PlacementService;
use App\Services\Storage\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class AccountController extends Controller
{
    public function index(AccountConnector $connector): Response
    {
        $connector->expireStaleSessions();

        $active = OAuthSession::query()->whereIn('status', OAuthStatus::activeValues())->latest()->first();

        return Inertia::render('accounts/Index', [
            'accounts' => GoogleAccount::query()->orderBy('id')->get()->map(fn ($a) => self::present($a))->all(),
            'activeSession' => $active?->toPublicArray(),
            'customClient' => [
                'configured' => $connector->customClient() !== null,
                'client_id' => Setting::get(AccountConnector::CLIENT_ID_KEY),
            ],
            'maxAccounts' => (int) config('drivecentral.rclone.max_accounts'),
        ]);
    }

    public function refresh(GoogleAccount $account, QuotaService $quotas): RedirectResponse
    {
        $ok = $quotas->refresh($account);

        Inertia::flash('toast', $ok
            ? ['type' => 'success', 'message' => 'Espaço atualizado.']
            : ['type' => 'error', 'message' => (string) $account->fresh()?->last_error]);

        return back();
    }

    public function update(Request $request, GoogleAccount $account): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:120']]);

        $account->update(['label' => trim($data['label'])]);

        return back();
    }

    /**
     * Desconecta (remove o remote do rclone.conf). Só é permitido se nenhum
     * arquivo do Drive Central estiver nesta conta, para não perder o acesso.
     */
    public function destroy(GoogleAccount $account, RcloneRunner $rclone): RedirectResponse
    {
        if ($account->files()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Esta conta ainda guarda arquivos do Drive Central. Exclua-os definitivamente (inclusive da lixeira) antes de desconectar.',
            ]);

            return back();
        }

        $rclone->deleteRemote($account->remote_name);
        $account->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta desconectada deste computador.']);

        return back();
    }

    public function connect(Request $request, AccountConnector $connector): JsonResponse
    {
        $data = $request->validate(['label' => ['nullable', 'string', 'max:120']]);

        try {
            $session = $connector->begin($data['label'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json($session->toPublicArray(), 201);
    }

    /**
     * Reautoriza uma conta existente (token revogado/expirado), mantendo o
     * mesmo remote e todos os arquivos já enviados.
     */
    public function reconnect(GoogleAccount $account, AccountConnector $connector): JsonResponse
    {
        try {
            $session = $connector->begin(null, $account);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json($session->toPublicArray(), 201);
    }

    public function connectStatus(OAuthSession $session): JsonResponse
    {
        return response()->json($session->toPublicArray());
    }

    public function connectCancel(OAuthSession $session, AccountConnector $connector): JsonResponse
    {
        $connector->cancel($session);

        return response()->json($session->fresh()?->toPublicArray());
    }

    public function saveClient(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'max:200', 'regex:/^[0-9A-Za-z\-]+\.apps\.googleusercontent\.com$/'],
            'client_secret' => ['nullable', 'required_with:client_id', 'string', 'max:200', 'regex:/^[0-9A-Za-z_\-]+$/'],
        ], [
            'client_id.regex' => 'O Client ID deve terminar em .apps.googleusercontent.com.',
            'client_secret.regex' => 'Client secret inválido.',
        ]);

        Setting::put(AccountConnector::CLIENT_ID_KEY, $data['client_id'] ?? null);
        Setting::put(AccountConnector::CLIENT_SECRET_KEY, $data['client_id'] ? ($data['client_secret'] ?? null) : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['client_id']
            ? 'Client OAuth salvo. Ele será usado nas próximas conexões.'
            : 'Client OAuth removido. O client padrão do Rclone será usado.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(GoogleAccount $account): array
    {
        $placement = app(PlacementService::class);

        return [
            'id' => $account->id,
            'label' => $account->label,
            'email' => $account->email,
            'remote_name' => $account->remote_name,
            'status' => $account->status->value,
            'client_kind' => $account->client_kind,
            'quota_total' => $account->quota_total,
            'quota_used' => $account->quota_used,
            'quota_free' => $account->quota_free,
            'quota_trashed' => $account->quota_trashed,
            'reserved' => $account->reservedBytes(),
            'stored' => $account->storedBytes(),
            'available' => $account->quota_free === null ? null : $placement->availableBytes($account),
            'files_count' => $account->files()->count(),
            'quota_checked_at' => $account->quota_checked_at?->toIso8601String(),
            'last_error' => $account->last_error,
        ];
    }
}
