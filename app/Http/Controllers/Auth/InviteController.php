<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptInviteRequest;
use App\Models\User;
use App\Services\SignInLinks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InviteController extends Controller
{
    public function __construct(private readonly SignInLinks $links) {}

    public function show(Request $request, User $user): View
    {
        $this->ensureUsable($request, $user);

        return view('auth.accept-invite', ['invitee' => $user]);
    }

    public function store(AcceptInviteRequest $request, User $user): RedirectResponse
    {
        // Checked again under a lock, so two presses (or two people with the link) cannot both set a password.
        $user = DB::transaction(function () use ($request, $user) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->ensureUsable($request, $locked);
            $locked->forceFill(['password' => $request->validated('password'), 'last_login_at' => now()])->save();

            return $locked;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    private function ensureUsable(Request $request, User $user): void
    {
        [$status, $message] = match (true) {
            $user->password !== null => [410, 'This invite has already been used. Sign in with the password you set.'],
            ! $user->is_active => [403, 'This account is deactivated.'],
            ! $this->links->isNewest($user, $request->query('key')) => [410, 'This link was replaced by a newer one. Use the newest link you were sent.'],
            default => [200, ''],
        };

        if ($status !== 200) {
            throw new HttpResponseException(response()->view('auth.link-problem', ['message' => $message], $status));
        }
    }
}
