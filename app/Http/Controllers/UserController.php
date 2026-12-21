<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * ✅ Create a new user account
     */
    public function createUser(Request $request)
    {
        try {
            $validated = $request->validate([
                'full_name' => 'required|string|max:255',
                'email' => 'required|email|unique:users,email',
                'role' => 'required|string|max:100',
                'password' => 'required|string|min:8|confirmed',
            ]);

            // Hash the password before saving
            $validated['password'] = Hash::make($validated['password']);

            $user = User::create($validated);
            ActivityLog::recordUser('create_user', $user);

            return response()->json([
                'isSuccess' => true,
                'message' => 'User created successfully.',
                'data' => $user,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error creating user: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to create user.',
            ], 500);
        }
    }


    /**
     * ✅ Retrieve all active users
     */
    public function getUsers()
    {
        $users = User::where('is_archived', false)->get();

        return response()->json($users);
    }

    /**
     * ✅ Retrieve a specific user by ID
     */
    public function getUserById($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'User not found.',
            ], 404);
        }

        return response()->json($user);
    }

    /**
     * ✅ Update a user account
     */
    public function updateUser(Request $request, $id)
    {
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $validated = $request->validate([
                'full_name' => 'nullable|string|max:255',
                'email' => 'nullable|email|unique:users,email,' . $id,
                'role' => 'nullable|string|max:100',
                'password' => 'nullable|string|min:8|confirmed',
            ]);

            $isSelf = (int) $user->id === (int) auth()->id();
            if ($isSelf && !empty($validated['role']) && strcasecmp($validated['role'], $user->role) !== 0) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'You cannot change your own role.',
                ], 422);
            }

            $passwordSet = !empty($validated['password']);
            if ($passwordSet) {
                $validated['password'] = Hash::make($validated['password']);
                // A password the Principal typed for someone else is temporary too
                $validated['must_change_password'] = !$isSelf;
            } else {
                unset($validated['password']);
            }

            $validated = array_filter($validated, function ($v) {
                return $v !== null;
            });
            $user->update($validated);

            if ($passwordSet && !$isSelf) {
                $user->tokens()->delete();
            }
            ActivityLog::recordUser('update_user', $user, ['fields' => array_values(array_diff(array_keys($validated), ['must_change_password']))]);

            return response()->json([
                'isSuccess' => true,
                'message' => 'User updated successfully.',
                'data' => $user,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error updating user: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to update user.',
            ], 500);
        }
    }

    /**
     * ✅ Soft delete (archive) a user
     */
    public function archiveUser($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'User not found.',
            ], 404);
        }

        if ((int) $user->id === (int) auth()->id()) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'You cannot archive your own account.',
            ], 422);
        }

        $user->is_archived = true;
        $user->save();
        $user->tokens()->delete();
        ActivityLog::recordUser('archive_user', $user);

        return response()->json([
            'isSuccess' => true,
            'message' => 'User archived successfully.',
        ]);
    }

    /**
     * 🔑 Principal resets a user's password in the dashboard (no email).
     * Returns a new temporary password ONCE: show it to the Principal to pass on.
     * The user is signed out everywhere and must pick their own password at next login.
     */
    public function resetPassword($id)
    {
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            if ((int) $user->id === (int) auth()->id()) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Use Change password on your own profile instead.',
                ], 422);
            }

            $temporary = self::generatePassword();

            $user->forceFill([
                'password' => Hash::make($temporary),
                'must_change_password' => true,
            ])->save();
            $user->tokens()->delete();

            ActivityLog::recordUser('reset_password', $user);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Password reset. Give the temporary password to the user; it is shown only once.',
                'data' => [
                    'user_id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'temporary_password' => $temporary,
                    'must_change_password' => true,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error resetting password: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to reset password.',
            ], 500);
        }
    }

    /**
     * 10 characters, easy to read out (no 0/O, 1/l/I), always letters and digits.
     */
    private static function generatePassword(int $length = 10)
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $all = $letters . $digits;

        $chars = [
            $letters[random_int(0, strlen($letters) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
