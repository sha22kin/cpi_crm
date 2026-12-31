<?php

namespace App\Http\Controllers;

use App\Services\CrmAccess;
use App\Services\FileCheck;
use App\Services\ActivityLog;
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
        $user = $request->user();
        // Only what this user may see leaves the server.
        $access = new CrmAccess(new CrmPermissions($user));
        $state = $this->store->stateJson($access);

        return view('portal', [
            // "<" only appears inside JSON strings, so < keeps the JSON valid and the <script> safe.
            'stateJson' => $state === null ? 'null' : str_replace('<', '\\u003c', $state),
            'revisionsJson' => str_replace('<', '\\u003c', $this->store->revisionsJson($revision, $access)),
            'collections' => collect($this->store->collections())->map(fn ($c) => $c['type']),
            'scope' => $access->scope(),
            'user' => [
                'staff' => $directory->ownStaff($user),
                'id' => $user->cpi_user_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'isSuper' => $user->isSuper(),
                'status' => $user->effectiveStatus(),
                'lastLoginAt' => $user->last_login_at?->toIso8601String(),
                'createdAt' => $user->created_at?->toIso8601String(),
            ],
            'passwordSet' => $user->isSuper() ? $directory->idsWithPassword() : [],
            // Super Admin: sign-in details of every account, for the user profiles.
            'accounts' => $user->isSuper() ? $directory->accountDetails() : (object) [],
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

        if ($this->hasBadFile($request->input('ops'))) {
            ActivityLog::event('file_refused', $request->user());

            return response()->json(['ok' => false, 'conflict' => 'bad_file', 'keys' => ['students']], 409);
        }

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

    /** Newly attached student documents are checked before anything is saved. */
    private function hasBadFile(array $ops): bool
    {
        foreach ($ops as $op) {
            foreach ($op['key'] === 'students' ? (array) ($op['upsert'] ?? []) : [] as $item) {
                $json = is_array($item) ? ($item[2] ?? null) : null;
                $doc = is_string($json) && str_contains($json, 'documentFile') ? (json_decode($json, true)['uploads']['documentFile'] ?? null) : null;
                $data = is_array($doc) ? ($doc['data'] ?? null) : null;
                if (! is_string($data) || ! str_starts_with($data, 'data:') || ! str_contains($data, ',')) {
                    continue;
                }
                $bytes = (string) base64_decode(substr($data, strpos($data, ',') + 1));
                // Restoring a whole backup can hold hundreds of files: only the quick checks there.
                if (app(FileCheck::class)->problem((string) ($doc['name'] ?? ''), $bytes, empty($op['replace'])) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    /** What other users changed since ?since=REVISION (0 = everything). */
    public function changes(Request $request): JsonResponse
    {
        $access = new CrmAccess(new CrmPermissions($request->user()));
        // Permissions changed since the page loaded: send everything the user may see now.
        $since = $request->query('scope') === $access->scope() ? max(0, (int) $request->query('since', 0)) : 0;

        return JsonResponse::fromJsonString($this->store->changesJson($since, $access));
    }

    /** Current saved state as JSON (backup). Super Admin only. */
    public function state(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSuper(), 403);

        return JsonResponse::fromJsonString($this->store->stateJson() ?? 'null');
    }
}
