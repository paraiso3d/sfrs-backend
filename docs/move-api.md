# SFRS – Move API (files and folders)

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
MOVE  (FileRepositoryController)
POST /files/{fileId}/move                           moveFile        (new)
POST /folders/{folderId}/move                       moveFolder      (new)
POST /update/folders/{folderId}                     updateFolder    (changed)
```

Fields:
```
POST /files/{fileId}/move               folder_id   (null or empty = top level)
POST /folders/{folderId}/move           parent_id   (null or empty = top level)
POST /update/folders/{folderId}         folder_name, parent_id (optional; not sent = folder stays where it is)
```

## Rules

- Only the **owner** can move, and only into **their own** folders or the top level.
- Editors and viewers of a shared folder cannot move anything.
- Moving a folder moves everything inside it.
- Access follows the folder: moving a file **into** a shared folder makes it visible to the people that folder is shared with; moving it **out** removes their access.
- Archived files/folders cannot be moved, and nothing can be moved into an archived folder.
- A folder cannot be moved into itself or one of its own subfolders.
- `preview_url`, `download_url` and file ids keep working after a move.

## Examples

### Move a file into a folder
`POST /files/46/move`
```json
{ "folder_id": 33 }
```
Response `200`:
```json
{
  "isSuccess": true,
  "message": "File moved successfully.",
  "data": { "id": 46, "folder_id": 33, "file_name": "layout.png", "preview_url": "...", "download_url": "..." }
}
```

### Move a file to the top level
`POST /files/46/move`
```json
{ "folder_id": null }
```

### Move a folder under another folder
`POST /folders/31/move`
```json
{ "parent_id": 29 }
```
Response `200`:
```json
{
  "isSuccess": true,
  "message": "Folder moved successfully.",
  "data": { "id": 31, "folder_name": "testing 2", "parent_id": 29 }
}
```

### Errors
```
404  "File not found or you do not have permission."
404  "Folder not found or you do not have permission."
404  "Destination folder not found or you do not have permission."
422  "This file is archived. Restore it before moving it."
422  "This folder is archived. Restore it before moving it."
422  "The destination folder is archived. Restore it first."
422  "You cannot move a folder into itself or one of its subfolders."
422  "Please check your inputs."  + errors{}   (folder_id / parent_id not a number)
```

## Behaviour change in update/folders

Before: renaming a subfolder without sending `parent_id` moved it to the top level by accident.
Now: without `parent_id` the folder stays where it is. Send `parent_id` (or use `/folders/{id}/move`) to move it.

## Axios

```js
export const moveFile   = (fileId, folderId)   => api.post(`/files/${fileId}/move`, { folder_id: folderId ?? null });
export const moveFolder = (folderId, parentId) => api.post(`/folders/${folderId}/move`, { parent_id: parentId ?? null });
```

`api` is the same axios instance as in share-api.md (base URL + Bearer token).
