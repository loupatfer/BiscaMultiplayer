<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (! Auth::attempt($request->only('email', 'password'))) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $user = Auth::user();

        if ($user->blocked) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => ['Your account is blocked. Please contact the administrator.'],
            ]);
        }
        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function register(Request $request)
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

        $user = \App\Models\User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
            'nickname' => $request->nickname,
            'coins_balance' => 10,
            'photo_avatar_filename' => $photoUrl,
        ]);

        // Registar a transação de bónus (id 1 = Bonus)
        \App\Models\CoinTransaction::create([
            'transaction_datetime' => now(),
            'user_id' => $user->id,
            'coin_transaction_type_id' => 1, // Bonus
            'coins' => 10,
        ]);

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ], 201);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,' . $user->id,
            'nickname' => 'sometimes|string|max:20|unique:users,nickname,' . $user->id,
            'photo_avatar' => 'nullable|file|image|max:2048',
        ]);

        if ($request->has('name')) {
            $user->name = $request->name;
        }

        if ($request->has('email')) {
            $user->email = $request->email;
        }

        if ($request->has('nickname')) {
            $user->nickname = $request->nickname;
        }

        if ($request->hasFile('photo_avatar')) {
            // Delete old photo if exists
            if ($user->photo_avatar_filename) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete('photos_avatars/' . $user->photo_avatar_filename);
            }

            $photoPath = $request->file('photo_avatar')->hashName();
            $request->file('photo_avatar')->storeAs('photos_avatars', $photoPath, 'public');
            $user->photo_avatar_filename = $photoPath;
        }

        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully',
            'user' => $user,
        ]);
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if (!\Illuminate\Support\Facades\Hash::check($request->current_password, $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->password = $request->password;
        $user->save();

        return response()->json([
            'message' => 'Password updated successfully',
        ]);
    }

    public function deleteAccount(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'confirmation' => 'required|string',
        ]);

        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'Administrators cannot delete their own accounts.'
            ], 403);
        }

        // Check if confirmation matches nickname
        if ($request->confirmation !== $user->nickname) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'confirmation' => ['The confirmation text does not match your nickname.'],
            ]);
        }

        // Delete user's photo if exists
        if ($user->photo_avatar_filename) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('photos_avatars/' . $user->photo_avatar_filename);
        }

        // Delete all tokens
        $user->tokens()->delete();

        // Delete user
        $user->delete();

        return response()->json([
            'message' => 'Account deleted successfully',
        ]);
    }
}
