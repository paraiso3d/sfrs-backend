# SFRS – Share API (viewer / editor)

Base URL:
```
https://api-sfrs.slarenasitsolutions.com/public/api
```

Headers on every request:
```
Accept: application/json
Authorization: Bearer {token}
```

## Endpoints

```
SHARE  (ShareController)
POST   /files/{fileId}/share                        shareFile
POST   /folders/{folderId}/share                    shareFolder
GET    /files/{fileId}/shares                       getFileShares
GET    /folders/{folderId}/shares                   getFolderShares
POST   /update/shares/{shareId}                     updateShare
DELETE /shares/{shareId}                            removeShare
GET    /shared-with-me                              getSharedWithMe
GET    /shared/folders/{folderId}                   getSharedFolder
```

Fields:
```
POST   /files/{fileId}/share            email, permission (viewer | editor)     owner only
POST   /folders/{folderId}/share        email, permission (viewer | editor)     owner only, covers everything inside
GET    /files/{fileId}/shares           (none)                                  owner only
GET    /folders/{folderId}/shares       (none)                                  owner only
POST   /update/shares/{shareId}         permission (viewer | editor)            owner only
DELETE /shares/{shareId}                (none)                                  owner removes anyone, shared user can leave
GET    /shared-with-me                  (none)
GET    /shared/folders/{folderId}       (none)                                  owner, shared users, Principal
```

## Who can do what

| | Owner | Editor | Viewer | Principal |
|---|---|---|---|---|
| Preview / download | ✓ | ✓ | ✓ | ✓ (all files) |
| Rename file or folder | ✓ | ✓ | – | – |
| Upload into the folder | ✓ | ✓ (counts against owner's 5 GB) | – | – |
| Archive / delete / share | ✓ | – | – | – |
| Move folder | ✓ | – | – | – |

## Examples

### Share a folder
`POST /folders/30/share`
```json
{ "email": "john@john.com", "permission": "editor" }
```
Response `200`:
```json
{
  "isSuccess": true,
  "message": "Folder shared with john as editor.",
  "data": {
    "share_id": 1,
    "file_id": null,
    "folder_id": 30,
    "permission": "editor",
    "user": { "id": 8, "full_name": "john", "email": "john@john.com" },
    "shared_at": "2026-12-19T05:10:00+00:00"
  }
}
```
Sharing again with the same person just updates their permission.

Errors:
```
404  not your file/folder (or not found)
422  "No active user found with that email."
422  "You cannot share with yourself."
422  "This folder is archived. Restore it before sharing."
422  errors{} for missing email / bad permission
```

### Who it's shared with
`GET /folders/30/shares` → `data` is a list of the same objects as above.

### Change viewer ↔ editor
`POST /update/shares/1`
```json
{ "permission": "viewer" }
```

### Remove access / leave
`DELETE /shares/1` → `{ "isSuccess": true, "message": "Access removed successfully." }`

### Shared with me
`GET /shared-with-me`
```json
{
  "isSuccess": true,
  "data": {
    "folders": [
      {
        "share_id": 1,
        "permission": "editor",
        "shared_at": "2026-12-19T05:10:00+00:00",
        "owner": { "id": 4, "full_name": "johnas", "email": "..." },
        "folder": { "id": 30, "folder_name": "testing", "parent_id": null }
      }
    ],
    "files": [
      {
        "share_id": 2,
        "permission": "viewer",
        "owner": { "id": 4, "full_name": "johnas", "email": "..." },
        "file": {
          "id": 43, "file_name": "Kiosk_Page_User_Guide.docx", "file_size": 3272830,
          "preview_url": "https://.../api/preview/files/43?expires=...&signature=...",
          "download_url": "https://.../api/download/43?expires=...&signature=..."
        }
      }
    ]
  }
}
```

### Open a shared folder
`GET /shared/folders/30`
```json
{
  "isSuccess": true,
  "data": {
    "permission": "editor",
    "owner": { "id": 4, "full_name": "johnas", "email": "..." },
    "folder":  { "id": 30, "folder_name": "testing" },
    "folders": [ { "id": 31, "folder_name": "testing 2" } ],
    "files":   [ { "id": 40, "file_name": "PROGRESS.txt", "preview_url": "...", "download_url": "..." } ]
  }
}
```
Use `permission` to show or hide the Rename / Upload buttons. Click a subfolder → call this again with its id.

## Opening files: use preview_url / download_url

Every file in every response now has `preview_url` and `download_url`. They are signed links valid for **60 minutes** and need no token, so they work in `<img src>`, `<a href>`, `window.open`.

- Without a token or a valid link, `/preview/files/{id}` and `/download/{id}` return **401**.
- When a link expires (401), reload the list to get fresh links.

## Upload into a shared folder (editor)

Same as a normal upload: `POST /file/upload` with `file`, `folder_id`, optional `upload_id`.

```
403  "You do not have permission to upload to this folder."   (viewer, or not shared)
422  "Storage limit reached. The folder owner has ..."          (owner's 5 GB is full)
```

## Axios

```js
import axios from "axios";

const api = axios.create({
  baseURL: "https://api-sfrs.slarenasitsolutions.com/public/api",
  headers: { Accept: "application/json" },
});
api.interceptors.request.use((config) => {
  const token = localStorage.getItem("token");
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

export const shareFile      = (fileId, email, permission)   => api.post(`/files/${fileId}/share`, { email, permission });
export const shareFolder    = (folderId, email, permission) => api.post(`/folders/${folderId}/share`, { email, permission });
export const getFileShares  = (fileId)                      => api.get(`/files/${fileId}/shares`);
export const getFolderShares= (folderId)                    => api.get(`/folders/${folderId}/shares`);
export const updateShare    = (shareId, permission)         => api.post(`/update/shares/${shareId}`, { permission });
export const removeShare    = (shareId)                     => api.delete(`/shares/${shareId}`);
export const getSharedWithMe= ()                            => api.get(`/shared-with-me`);
export const getSharedFolder= (folderId)                    => api.get(`/shared/folders/${folderId}`);
```

Adjust the token key (`localStorage.getItem("token")`) to whatever the frontend already uses.
