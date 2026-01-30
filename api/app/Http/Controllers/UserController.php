<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class UserController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:admin-only'),
        ];
    }
    public function index(Request $request)
    {
        $query = User::withTrashed();

        // Search Filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('nickname', 'like', "%{$search}%");
            });
        }

        // Role & Status Filters
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            switch ($request->status) {
                case 'active': $query->whereNull('deleted_at')->where('blocked', false); break;
                case 'blocked': $query->whereNull('deleted_at')->where('blocked', true); break;
                case 'trashed': $query->onlyTrashed(); break;
            }
        }

        // Sorting Logic: Separate Field and Direction
        $sortBy = $request->get('sort_by', 'name');
        $order = $request->get('order', 'asc');

        // Map frontend values to DB columns
        $columnMap = [
            'alphabetical' => 'name',
            'coins' => 'coins_balance',
            'created' => 'created_at'
        ];

        $column = $columnMap[$sortBy] ?? 'name';
        $query->orderBy($column, $order);

        return $query->paginate(10)->through(function ($user) {
            $user->has_activity = $this->hasActivity($user);
            return $user;
        });
    }

    // Visualizar detalhes de um utilizador específico
    public function show(User $user)
    {
        return $user;
    }

    // Bloquear ou desbloquear um jogador
    public function toggleBlock(User $user)
    {
        if ($user->type === 'A') {
            return response()->json(['message' => 'Cannot block an administrator.'], 403);
        }

        $user->blocked = !$user->blocked;

        if ($user->blocked) {
            $user->tokens()->delete();
        }
        $user->save();

        return response()->json([
            'message' => $user->blocked ? 'User blocked.' : 'User unblocked.',
            'user' => $user
        ]);
    }

    // Criar uma nova conta de administrador
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'nickname' => 'required|string|max:20|unique:users',
            'photo_url' => 'nullable|file|image|max:2048',
        ]);

        $photoUrl = null;
        if ($request->hasFile('photo_url')) {
            $photoPath = $request->file('photo_url')->hashName();
            $request->file('photo_url')->storeAs('photos_avatars', $photoPath, 'public');
            $photoUrl = $photoPath;
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'nickname' => $request->nickname,
            'password' => $request->password,
            'type' => 'A',
            'coins_balance' => 0,
            'photo_avatar_filename' => $photoUrl,
        ]);

        return response()->json($user, 201);
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return response()->json(['message' => 'You cannot delete your own account.'], 403);
        }

        if ($user->trashed()) {
            if ($this->hasActivity($user)) {
                return response()->json([
                    'message' => 'Cannot permanently delete: User has prior activity history.'
                ], 422);
            }

            DB::transaction(function () use ($user) {
                if ($user->photo_avatar_filename) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete('photos_avatars/' . $user->photo_avatar_filename);
                }

                DB::table('coin_transactions')->where('user_id', $user->id)->delete();

                $user->forceDelete();
            });

            return response()->json(['message' => 'User and associated files permanently erased.']);
        }

        $user->delete();
        return response()->json(['message' => 'User moved to trash.']);
    }

    private function hasActivity(User $user): bool
    {
        if ($user->type === 'A') {
            return false;
        }

        $transactionsCount = DB::table('coin_transactions')
            ->where('user_id', $user->id)
            ->count();
        if ($transactionsCount > 1) return true;

        $hasGames = DB::table('games')
            ->where('player1_user_id', $user->id)
            ->orWhere('player2_user_id', $user->id)
            ->exists();
        if ($hasGames) return true;

        $hasMatches = DB::table('matches')
            ->where('player1_user_id', $user->id)
            ->orWhere('player2_user_id', $user->id)
            ->exists();
        if ($hasMatches) return true;

        return false;
    }
}
