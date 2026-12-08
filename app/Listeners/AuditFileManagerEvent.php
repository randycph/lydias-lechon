<?php

namespace App\Listeners;

use App\Services\AuditTrail;

class AuditFileManagerEvent
{
    public function handle($event): void
    {
        $eventName = class_basename($event);
        $actions = [
            'FileWasUploaded' => 'uploaded file',
            'FileWasDeleted' => 'deleted file',
            'FileWasRenamed' => 'renamed file',
            'FileWasMoving' => 'moved file',
            'FolderWasCreated' => 'created folder',
            'FolderWasDeleted' => 'deleted folder',
            'FolderWasRenamed' => 'renamed folder',
            'FolderWasMoving' => 'moved folder',
            'ImageWasCropped' => 'cropped image',
            'ImageWasResized' => 'resized image',
        ];

        if (!isset($actions[$eventName])) {
            return;
        }

        $oldPath = method_exists($event, 'oldPath') ? $event->oldPath() : null;
        $newPath = method_exists($event, 'newPath') ? $event->newPath() : null;
        $path = method_exists($event, 'path') ? $event->path() : null;
        if ($path && in_array($eventName, ['FileWasDeleted', 'FolderWasDeleted'], true)) {
            $oldPath = $path;
        } elseif ($path && in_array($eventName, ['FileWasUploaded', 'FolderWasCreated'], true)) {
            $newPath = $path;
        }

        $displayPath = $newPath ?: $path ?: $oldPath;

        app(AuditTrail::class)->record('file_manager',
            'file manager reported ' . $actions[$eventName] . ' ' . $displayPath,
            [
                'subject_type' => 'file_manager',
                'old_values' => $oldPath ? json_encode(['path' => $oldPath]) : null,
                'new_values' => $newPath ? json_encode(['path' => $newPath]) : null,
            ]
        );
    }
}
