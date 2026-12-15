<?php

namespace App\Http\Controllers;

use App\Services\CrmConflict;
use App\Services\CrmPermissions;
use App\Services\CrmStore;
use App\Services\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class PortalController extends Controller
{
    public function __construct(private readonly CrmStore $store)
    {
    }

    /** The campus administration portal (single page, rendered by public/js/app.js). */
    public function index(Request $request, UserDirectory $directory): View
    {
        // Read the revision first: anything saved after it reaches the page through /api/changes.
        $revision = $this->store->currentRevision();
        $state = $this->store->stateJson();
        $user = $request->user();

        return view('portal', [
            // "<" only appears inside JSON strings, so < keeps the JSON valid and the <script> safe.
            'stateJson' => $state === null ? 'null' : str_replace('<', '\\u003c', $state),
            'revisionsJson' => str_replace('<', '\\u003c', $this->store->revisionsJson($revision)),
            'collections' => collect($this->store->collections())->map(fn ($c) => $c['type']),
            'user' => [
                'id' => $user->cpi_user_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'isSuper' => $user->isSuper(),
            ],
            'passwordSet' => $user->isSuper() ? $directory->idsWithPassword() : [],
        ]);
    }

    /** Save the changes sent by public/js/cpi-sync.js. */
    public function sync(Request $request): JsonResponse
    {
        $request->validate([
            'ops' => ['required', 'array', 'max:500'],
            'ops.*.key' => ['required', 'string', 'max:191'],
            'ops.*.kind' => ['required', 'string', 'in:value,remove,list,map'],
        ]);

        try {
            // Full ops (validate() would drop the upsert/delete/order payloads).
            $result = $this->store->apply($request->input('ops'), new CrmPermissions($request->user()));
        } catch (CrmConflict $e) {
            return response()->json(['ok' => false, 'conflict' => $e->reason, 'keys' => $e->keys], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true] + $result);
    }

    /** What other users changed since ?since=REVISION (0 = everything). */
    public function changes(Request $request): JsonResponse
    {
        $since = max(0, (int) $request->query('since', 0));

        return JsonResponse::fromJsonString($this->store->changesJson($since));
    }

    /** Current saved state as JSON (backup). Super Admin only. */
    public function state(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSuper(), 403);

        return JsonResponse::fromJsonString($this->store->stateJson() ?? 'null');
    }
}
