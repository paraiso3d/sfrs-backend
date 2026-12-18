# SFRS – Favorites API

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
FAVORITES  (FavoriteController)
GET    /favorites                                   getFavorites
POST   /files/{fileId}/favorite                     addFileFavorite
DELETE /files/{fileId}/favorite                     removeFileFavorite
POST   /folders/{folderId}/favorite                 addFolderFavorite
DELETE /folders/{folderId}/favorite                 removeFolderFavorite
```

Fields:
```
GET    /favorites                       (none)      folders[], files[]
POST   /files/{fileId}/favorite         (none)      star; starring twice is fine
DELETE /files/{fileId}/favorite         (none)      unstar; unstarring twice is fine
POST   /folders/{folderId}/favorite     (none)
DELETE /folders/{folderId}/favorite     (none)
```

## Rules

- Each user's stars are their own. Nobody else sees them.
- You can star anything you can open: your own files and folders, items shared with you, and (for the Principal) any file.
- Archived items, and items no longer shared with you, are left out of `GET /favorites`, but keep their star. They show again after a restore or if access comes back.
- Deleting a file or folder for good removes its stars.

## is_favorite everywhere

Every file and folder the API returns now has `is_favorite` (true / false) for the logged-in user:
my-repository, upload, archive, shared-with-me, shared folders, favorites, move, rename.

Use it to draw the star:
```js
<StarIcon filled={file.is_favorite} onClick={() => toggleFileFavorite(file)} />
```

## Examples

### Star a file
`POST /files/46/favorite`
```json
{
  "isSuccess": true,
  "message": "File added to favorites.",
  "data": { "file_id": 46, "is_favorite": true }
}
```

### Unstar a folder
`DELETE /folders/33/favorite`
```json
{
  "isSuccess": true,
  "message": "Folder removed from favorites.",
  "data": { "folder_id": 33, "is_favorite": false }
}
```

### My favorites
`GET /favorites`
```json
{
  "isSuccess": true,
  "message": "Favorites loaded successfully.",
  "data": {
    "folders": [
      {
        "favorite_id": 3,
        "favorited_at": "2026-12-19T06:00:00+00:00",
        "permission": "owner",
        "owner": { "id": 8, "full_name": "john", "email": "john@john.com" },
        "folder": { "id": 33, "folder_name": "Images", "parent_id": null, "is_favorite": true }
      }
    ],
    "files": [
      {
        "favorite_id": 4,
        "favorited_at": "2026-12-19T06:01:00+00:00",
        "permission": "viewer",
        "owner": { "id": 4, "full_name": "johnas", "email": "..." },
        "file": {
          "id": 43, "file_name": "Kiosk_Page_User_Guide.docx", "is_favorite": true,
          "preview_url": "...", "download_url": "..."
        }
      }
    ]
  }
}
```
`permission` is `owner`, `editor` or `viewer`: use it to decide which buttons to show.

### Errors
```
404  "File not found or you do not have permission."     (starring something you can't open)
404  "Folder not found or you do not have permission."
```

## Axios

```js
export const getFavorites         = ()         => api.get(`/favorites`);
export const addFileFavorite      = (fileId)   => api.post(`/files/${fileId}/favorite`);
export const removeFileFavorite   = (fileId)   => api.delete(`/files/${fileId}/favorite`);
export const addFolderFavorite    = (folderId) => api.post(`/folders/${folderId}/favorite`);
export const removeFolderFavorite = (folderId) => api.delete(`/folders/${folderId}/favorite`);

export const toggleFileFavorite = (file) =>
  file.is_favorite ? removeFileFavorite(file.id) : addFileFavorite(file.id);
export const toggleFolderFavorite = (folder) =>
  folder.is_favorite ? removeFolderFavorite(folder.id) : addFolderFavorite(folder.id);
```

`api` is the same axios instance as in share-api.md (base URL + Bearer token).
