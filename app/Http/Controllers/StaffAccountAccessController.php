<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\StaffAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffAccountAccessController extends Controller
{
    public function show(string $action, ?User $user = null): View
    {
        $this->checkTarget($action, $user);

        return view('users.confirm-password', compact('action', 'user'));
    }

    public function store(Request $request, string $action, StaffAccountAccess $access, ?User $user = null): RedirectResponse
    {
        $this->checkTarget($action, $user);
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);
        $token = $access->issue($request, $action, $user, $data['current_password']);

        return $action === 'create'
            ? redirect()->route('users.create', ['access' => $token])
            : redirect()->route('users.edit', ['user' => $user, 'access' => $token]);
    }

    private function checkTarget(string $action, ?User $user): void
    {
        abort_unless(in_array($action, ['create', 'edit'], true), 404);
        abort_if(($action === 'create' && $user !== null) || ($action === 'edit' && $user === null), 404);
        if ($user !== null) {
            abort_if($user->resident_id !== null || $user->accessRequest()->exists(), 404);
        }
    }
}
