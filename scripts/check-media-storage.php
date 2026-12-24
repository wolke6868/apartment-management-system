<?php
/**
 * Command line only, read-only: compares the media storage with the database.
 *   php scripts/check-media-storage.php
 * Nothing is deleted, created or changed, and no file content is printed.
 * Exit code: 0 consistent, 1 findings, 2 the check could not run.
 */
if (PHP_SAPI !== 'cli') exit(2);
$app = __DIR__ . '/../app/vanvo';
require $app . '/config/config.php';
require $app . '/config/Database.php';
require $app . '/helpers/MediaStorage.php';

try {
    $db = new Database();
    $findings = 0;
    $legacy = [];
    foreach (['avatars' => ['users', 'avatar'], 'buildings' => ['buildings', 'image']] as $kind => [$table, $column]) {
        $db->query("SELECT id, $column AS name FROM $table WHERE $column IS NOT NULL AND $column NOT IN ('', 'default_user.png') ORDER BY id");
        $referenced = [];
        foreach ($db->resultSet() as $row) {
            if (!MediaStorage::isManaged($row->name)) { $legacy[] = "$table id={$row->id}"; continue; }
            $referenced[$row->name] = true;
            if (MediaStorage::path($kind, $row->name) === null) {
                echo "MISSING FILE      $table id={$row->id} -> $kind/{$row->name}\n";
                $findings++;
            }
        }

        $directory = MediaStorage::directory($kind, false);
        if ($directory === null) continue;
        $unexpected = 0;
        foreach (array_diff(scandir($directory), ['.', '..']) as $entry) {
            // Links, folders and foreign names are only counted: they are never followed or opened.
            if (MediaStorage::path($kind, $entry) === null) { $unexpected++; continue; }
            if (!isset($referenced[$entry])) {
                echo "UNREFERENCED FILE $kind/$entry\n";
                $findings++;
            }
        }
        if ($unexpected) {
            echo "UNEXPECTED        $unexpected entries in $kind/ that this application did not create\n";
            $findings++;
        }
    }
    // Values written by the old upload code: shown as the placeholder, not an error of the storage.
    if ($legacy) echo 'OLD REFERENCES    ' . count($legacy) . ': ' . implode(', ', $legacy) . "\n";
    echo "findings: $findings\n";
    exit($findings ? 1 : 0);
} catch (Exception $e) {
    fwrite(STDERR, 'Check not completed: ' . get_class($e) . ' ' . $e->getCode() . "\n");
    exit(2);
}
