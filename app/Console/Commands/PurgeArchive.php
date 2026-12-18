<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PurgeArchive extends Command
{
    protected $signature = 'archive:purge {--dry-run : List what would be deleted without deleting it}';

    protected $description = 'Permanently delete archived files and folders whose restore period has ended';

    public function handle()
    {
        $days = File::retentionDays();
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');

        $folders = Folder::archived()->where('archived_at', '<=', $cutoff)->get();
        $files = File::archived()->where('archived_at', '<=', $cutoff)->get();

        $this->info(($dryRun ? '[dry run] ' : '') . "Archived over {$days} days: "
            . $folders->count() . ' folder(s), ' . $files->count() . ' file(s).');

        if ($dryRun) {
            foreach ($folders as $folder) {
                $this->line("  folder #{$folder->id} {$folder->folder_name} (archived {$folder->archived_at})");
            }
            foreach ($files as $file) {
                $this->line("  file #{$file->id} {$file->file_name} (archived {$file->archived_at})");
            }
            return 0;
        }

        $failed = 0;

        // Folders first: deleting a folder also deletes the files inside it.
        foreach ($folders as $folder) {
            try {
                if (Folder::whereKey($folder->id)->exists()) {
                    ActivityLog::record('purge', $folder, ['days' => $days], null);
                    $folder->deleteTreePermanently();
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error("archive:purge failed for folder #{$folder->id}: " . $e->getMessage());
            }
        }

        foreach ($files as $file) {
            try {
                if (File::whereKey($file->id)->exists()) {
                    ActivityLog::record('purge', $file, ['days' => $days], null);
                    $file->deletePermanently();
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error("archive:purge failed for file #{$file->id}: " . $e->getMessage());
            }
        }

        $this->info('Purge finished' . ($failed ? " with {$failed} failure(s); see the log." : '.'));

        return $failed ? 1 : 0;
    }
}
