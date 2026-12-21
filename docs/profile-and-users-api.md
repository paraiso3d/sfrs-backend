# SFRS – Profile, Password Reset & User Management API

Base URL:
```
https://api-sfrs.slarenasitsolutions.com/public/api
```

Headers on every request:
```
Accept: application/json
Authorization: Bearer {token}
```

> **Breaking change:** every user-management route now needs the Bearer token.
> Before, they worked without logging in, so anyone could create a Principal or change any password.
> Calls without a token now get `401`; a Teacher calling a Principal-only route gets `403`.

## Endpoints

```
MY PROFILE  (ProfileController)              — any logged-in user
GET  /profile                                       getProfile
POST /update/profile                                updateProfile
POST /profile/password                              changePassword

USER MANAGEMENT  (UserController)
GET  /users                                         getUsers               any logged-in user
GET  /users/{id}                                    getUserById            any logged-in user
POST /create/users                                  createUser             Principal only
POST /updat/users/{id}                              updateUser             Principal only
POST /users/{id}/archive                            archiveUser            Principal only
POST /users/{id}/reset-password                     resetPassword          Principal only  (NEW)
GET  /archived-users                                getArchivedUsers       Principal only  (NEW)

PRINCIPAL  (PrincipalController)                    — Principal only (was open to any login)
GET  /all-repositories    GET /pending-users    POST /approve-user/{id}
POST /reject-user/{id}    GET /history
```

Fields:
```
POST /update/profile        full_name (optional), email (optional)        role cannot be changed here
POST /profile/password      current_password, password, password_confirmation   (min 8, must differ)
POST /users/{id}/reset-password   (none)          returns temporary_password ONCE
POST /updat/users/{id}      full_name, email, role, password + password_confirmation  (all optional)
GET  /archived-users        ?search=  (optional, name or email)
```

## Login change

`POST /login` now also returns `must_change_password`:
```json
"user": { "id": 9, "full_name": "Uma", "email": "...", "role": "Teacher", "must_change_password": true }
```
When it is `true`, send the user straight to a **Set your new password** screen
(`POST /profile/password` with the temporary password as `current_password`).
After that it is `false`.

## Reset password (no email)

1. Principal clicks **Reset password** on a user.
2. `POST /users/{id}/reset-password`
3. Show `temporary_password` in a dialog with a copy button. **It is shown only once**; it is not stored anywhere readable.
4. The Principal gives it to the user (in person, chat…).
5. The user is signed out on every device, logs in with it, and must choose their own password.

```json
{
  "isSuccess": true,
  "message": "Password reset. Give the temporary password to the user; it is shown only once.",
  "data": {
    "user_id": 9,
    "full_name": "Uma Teacher",
    "email": "uma@example.com",
    "temporary_password": "7kQm4xPa2R",
    "must_change_password": true
  }
}
```
The password is 10 characters, letters and digits, without look-alikes (0/O, 1/l/I).

If the Principal types a password for someone in `POST /updat/users/{id}` instead, it counts as temporary too: the user is signed out and must change it at next login.

## Archived users

`GET /archived-users` (Principal only) — `GET /users` only returns active users; this is the other half.
```json
{
  "isSuccess": true,
  "message": "Archived users loaded successfully.",
  "data": [
    {
      "id": 9, "full_name": "Uma Teacher", "email": "uma@example.com", "role": "Teacher",
      "is_active": true, "is_approved": true,
      "archived_at": "2026-12-22T02:10:00+00:00",
      "archived_by": { "id": 1, "full_name": "Pat Principal" },
      "created_at": "2026-11-02T08:00:00+00:00"
    }
  ],
  "total": 1
}
```
- Sorted by name. `?search=uma` matches name or email.
- `archived_at` / `archived_by` are `null` for users archived before activity logs existed (19 Dec 2026).
- Archived users cannot log in ("Account has been archived. Please contact admin.").

## My profile

`GET /profile`
```json
{
  "isSuccess": true,
  "message": "Profile loaded successfully.",
  "data": {
    "id": 4, "full_name": "johnas", "email": "...", "role": "Teacher",
    "must_change_password": false,
    "storage": { "used_bytes": 1048576, "limit_bytes": 5368709120, "used_percent": 0.02, "...": "..." }
  }
}
```

`POST /update/profile` → same `data`, message `Profile updated successfully.` (or `Nothing to change.`)

`POST /profile/password` → message `Password changed successfully.` The current login stays signed in; other devices are signed out.

## Errors

```
401  "Unauthenticated."                                  no / expired token
403  "Only the Principal can do this."                   Teacher on a Principal-only route
404  "User not found."
422  errors.email                                        email already used
422  errors.current_password  "Current password is incorrect."
422  errors.password                                     too short / confirmation mismatch / same as current
422  "You cannot change your own role."                  Principal demoting themself
422  "You cannot archive your own account."
422  "Use Change password on your own profile instead."   Principal resetting their own password
```

## Activity log

These show in `GET /activity-logs` (for the person who did it and the account it was done to):
```
update_profile   change_password   reset_password   create_user   update_user   archive_user
```
Passwords are never written to the log.

## Axios

```js
export const getProfile     = ()     => api.get(`/profile`);
export const updateProfile  = (data) => api.post(`/update/profile`, data);          // { full_name, email }
export const changePassword = (data) => api.post(`/profile/password`, data);        // { current_password, password, password_confirmation }
export const resetPassword  = (userId) => api.post(`/users/${userId}/reset-password`);
export const getArchivedUsers = (search) => api.get(`/archived-users`, { params: { search } });

// after login
if (res.data.user.must_change_password) navigate("/set-new-password");
```

`api` is the same axios instance as in share-api.md (base URL + Bearer token). Make sure the
user-management calls (`/users`, `/create/users`, `/updat/users/{id}`, `/users/{id}/archive`,
`/pending-users`, …) use it too, so they send the token.
