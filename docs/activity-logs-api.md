# SFRS – Activity Logs API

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
ACTIVITY LOGS  (ActivityLogController)
GET /activity-logs                                  getActivityLogs
GET /files/{fileId}/activity                        getFileActivity
GET /folders/{folderId}/activity                    getFolderActivity
```

Query filters (all optional, work on all three):
```
?action=upload              one action, or several: ?action=upload,download
?user_id=4                  only things this user did            (activity-logs only)
?scope=all                  everyone's activity — Principal only (activity-logs only)
?from=2026-12-01            on or after this date
?to=2026-12-31              on or before this date
?per_page=20                1–100, default 20
?page=2
```

## Who sees what

| Endpoint | Shows |
|---|---|
| `/activity-logs` | What **I** did + anything anyone did to **my** files and folders |
| `/activity-logs?scope=all` | Everything, everyone (**Principal only**; ignored for others) |
| `/files/{id}/activity` | History of one file — anyone who can open it |
| `/folders/{id}/activity` | History of one folder: the folder itself + files added, moved or changed in it |

Share changes (`share`, `update_share`, `remove_share`, `leave_share`) only appear in a file/folder history for the **owner** and the **Principal**.

## Actions

```
upload            cancel_upload     create_folder
rename_file       rename_folder
move_file         move_folder
archive_file      archive_folder    restore_file      restore_folder
delete_file       delete_folder     purge (deleted after 30 days in the archive, by the system)
download
share             update_share      remove_share      leave_share
```

Previews and favorites are not logged.

## Response

`GET /activity-logs?per_page=2`
```json
{
  "isSuccess": true,
  "message": "Activity loaded successfully.",
  "data": {
    "logs": [
      {
        "id": 12,
        "action": "rename_file",
        "description": "johnas renamed sad.jpg to sad-final.jpg",
        "actor": { "id": 4, "full_name": "johnas", "email": "..." },
        "owner_id": 4,
        "file_id": 35,
        "folder_id": 27,
        "item_name": "sad-final.jpg",
        "details": { "from": "sad.jpg" },
        "created_at": "2026-12-19T06:30:00+00:00"
      },
      {
        "id": 11,
        "action": "download",
        "description": "john downloaded Kiosk_Page_User_Guide.docx",
        "actor": { "id": 8, "full_name": "john", "email": "john@john.com" },
        "owner_id": 4,
        "file_id": 43,
        "folder_id": 30,
        "item_name": "Kiosk_Page_User_Guide.docx",
        "details": null,
        "created_at": "2026-12-19T06:25:00+00:00"
      }
    ],
    "current_page": 1,
    "last_page": 6,
    "per_page": 2,
    "total": 12
  }
}
```

- `description` is ready to show as-is.
- `actor` is `null` for system actions (`purge`) and for a download where the user is unknown.
- `file_id` / `folder_id` become `null` after the item is deleted for good; `item_name` keeps the name.
- `created_at` is UTC (ISO 8601). Format it in the browser's local time.
- `details` by action:
  ```
  upload                  { "to": "Folder name" }              (when uploaded into a folder)
  rename_file/folder      { "from": "old name" }
  move_file/folder        { "from": "Folder or top level", "to": "Folder or top level" }
  share / update_share    { "email": "...", "permission": "viewer|editor" }
  remove_share/leave      { "email": "..." }
  purge                   { "days": 30 }
  ```

### Errors
```
404  "File not found or you do not have permission."
404  "Folder not found or you do not have permission."
```

## Axios

```js
export const getActivityLogs   = (params = {})           => api.get(`/activity-logs`, { params });
export const getFileActivity   = (fileId, params = {})   => api.get(`/files/${fileId}/activity`, { params });
export const getFolderActivity = (folderId, params = {}) => api.get(`/folders/${folderId}/activity`, { params });

// examples
getActivityLogs({ page: 1, per_page: 20 });
getActivityLogs({ action: "upload,download", from: "2026-12-01" });
getActivityLogs({ scope: "all" });              // Principal dashboard
```

`api` is the same axios instance as in share-api.md (base URL + Bearer token).
