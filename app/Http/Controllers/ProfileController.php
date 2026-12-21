<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * 👤 My profile
     */
    public function getProfile()
    {
        $user = auth()->user();

        return response()->json([
            'isSuccess' => true,
            'message' => 'Profile loaded successfully.',
            'data' => $this->profilePayload($user),
        ]);
    }

    /**
     * ✏️ Update my name and/or email. Role is changed by the Principal only.
     */
    public function updateProfile(Request $request)
    {
        try {
            $user = auth()->user();

            $validated = $request->validate([
                'full_name' => 'sometimes|required|string|max:255',
                'email' => 'sometimes|required|email|max:255|unique:users,email,' . $user->id,
            ]);

            $changed = [];
            foreach ($validated as $field => $value) {
                if ($user->{$field} !== $value) {
                    $changed[$field] = ['from' => $user->{$field}, 'to' => $value];
                }
            }

            if ($changed) {
                $user->update($validated);
                ActivityLog::recordUser('update_profile', $user, ['changed' => $changed]);
            }

            return response()->json([
                'isSuccess' => true,
                'message' => $changed ? 'Profile updated successfully.' : 'Nothing to change.',
                'data' => $this->profilePayload($user),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Error updating profile: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to update profile.',
            ], 500);
        }
    }

    /**
     * 🔑 Change my password. Needs the current password (or the temporary one the
     * Principal gave). Signs out my other devices; this login stays signed in.
     */
    public function changePassword(Request $request)
    {
        try {
            $user = auth()->user();

            $validated = $request->validate([
                'current_password' => 'required|string',
                'password' => 'required|string|min:8|confirmed|different:current_password',
            ]);

            if (!Hash::check($validated['current_password'], $user->password)) {
                return response()->json([
                    'isSuccess' => false,
                    'message' => 'Current password is incorrect.',
                    'errors' => ['current_password' => ['Current password is incorrect.']],
                ], 422);
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'must_change_password' => false,
            ])->save();

            $current = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            $user->tokens()
                ->when($current && isset($current->id), function ($q) use ($current) {
                    $q->where('id', '!=', $current->id);
                })
                ->delete();

            ActivityLog::recordUser('change_password', $user);

            return response()->json([
                'isSuccess' => true,
                'message' => 'Password changed successfully.',
                'data' => $this->profilePayload($user),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Error changing password: ' . $e->getMessage());

            return response()->json([
                'isSuccess' => false,
                'message' => 'Failed to change password.',
            ], 500);
        }
    }

    private function profilePayload($user)
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'role' => $user->role,
            'must_change_password' => (bool) $user->must_change_password,
            'storage' => $user->storageUsage(),
        ];
    }
}
