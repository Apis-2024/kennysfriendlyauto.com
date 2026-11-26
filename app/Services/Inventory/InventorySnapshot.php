<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Private, checksummed recovery artifacts. Called while catalogue writes are locked. */
class InventorySnapshot
{
    public function create(string $fingerprint, array $catalogue): string
    {
        $parent = storage_path('app/private/inventory-backups');
        File::ensureDirectoryExists($parent, 0700);
        chmod($parent, 0700);
        $path = $parent.'/'.(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Ymd-His-u').'-'.bin2hex(random_bytes(8));
        File::makeDirectory($path, 0700);
        try {
            $manifest = ['version' => 1, 'created_at' => gmdate(DATE_ATOM), 'plan_fingerprint' => $fingerprint,
                'database' => DB::connection()->getDriverName(), 'files' => [], 'catalogue' => $catalogue];
            if (DB::connection()->getDriverName() === 'pgsql') {
                $snapshot = DB::selectOne('SELECT pg_export_snapshot() AS snapshot')->snapshot;
                $c = DB::connection()->getConfig();
                $process = new Process(['pg_dump', '--format=custom', '--no-owner', '--no-acl', '--snapshot='.$snapshot,
                    '--host='.$c['host'], '--port='.(string) ($c['port'] ?? 5432), '--username='.$c['username'],
                    '--dbname='.$c['database'], '--file='.$path.'/database.dump'], null,
                    ['PGPASSWORD' => (string) ($c['password'] ?? ''), 'PGSSLMODE' => (string) ($c['sslmode'] ?? 'prefer')], timeout: 300);
                if ($process->run() !== 0) {
                    throw new RuntimeException('PostgreSQL backup failed. Check pg_dump availability/version and database privileges.');
                }
                // List archive entries using pg_restore; do not expose stderr or connection secrets.
                $verify = new Process(['pg_restore', '--list', $path.'/database.dump'], timeout: 60);
                $verify->run();
                if (! $process->isSuccessful() || ! $verify->isSuccessful() || filesize($path.'/database.dump') === 0) {
                    throw new RuntimeException('PostgreSQL backup archive verification failed.');
                }
                chmod($path.'/database.dump', 0600);
                $manifest['database_sha256'] = hash_file('sha256', $path.'/database.dump');
            }
            $references = array_unique(array_merge(array_column($catalogue['vehicles'], 'main_image'), array_column($catalogue['vehicle_images'], 'path')));
            foreach ($references as $reference) {
                if (! $reference) {
                    continue;
                }
                if (str_starts_with($reference, 'http://') || str_starts_with($reference, 'https://')) {
                    throw new RuntimeException('Cannot snapshot remote vehicle media; localize it before replacement.');
                }
                $candidates = [$reference];
                if (str_contains($reference, '/large/')) {
                    $candidates[] = str_replace('/large/', '/medium/', $reference);
                    $candidates[] = str_replace('/large/', '/thumb/', $reference);
                }
                foreach ($candidates as $relative) {
                    if (isset($manifest['files'][$relative])) {
                        continue;
                    }
                    $source = $this->mediaPath($relative);
                    $destination = $path.'/media/'.(str_starts_with($relative, 'images/') ? 'public/' : 'storage/').$relative;
                    File::ensureDirectoryExists(dirname($destination), 0700);
                    if (! copy($source, $destination) || hash_file('sha256', $source) !== hash_file('sha256', $destination)) {
                        throw new RuntimeException('Media backup copy/checksum failed.');
                    }
                    chmod($destination, 0600);
                    $manifest['files'][$relative] = ['backup' => substr($destination, strlen($path) + 1), 'sha256' => hash_file('sha256', $destination)];
                }
            }
            $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
            if (file_put_contents($path.'/restore.json', $json, LOCK_EX) !== strlen($json)) {
                throw new RuntimeException('Cannot persist recovery manifest.');
            }
            chmod($path.'/restore.json', 0600);
            if (json_decode(file_get_contents($path.'/restore.json'), true, 512, JSON_THROW_ON_ERROR) !== $manifest) {
                throw new RuntimeException('Recovery manifest verification failed.');
            }

            $this->prune();

            return $path;
        } catch (\Throwable $exception) {
            File::deleteDirectory($path);
            throw $exception;
        }
    }

    public function mediaPath(string $relative): string
    {
        if (preg_match('~(^/|\\\\|(?:^|/)\.\.?(/|$)|[%?#:\x00-\x1f])~', $relative)) {
            throw new RuntimeException('Unsafe existing media path.');
        }
        $root = str_starts_with($relative, 'images/') ? public_path() : Storage::disk('public')->path('');
        $path = $root.'/'.$relative;
        if (! is_file($path) || ! is_readable($path) || ! str_starts_with((string) realpath($path), rtrim((string) realpath($root), '/').'/')) {
            throw new RuntimeException('Cannot back up missing/unreadable existing media: '.$relative);
        }

        return $path;
    }

    public function prune(): void
    {
        $paths = File::directories(storage_path('app/private/inventory-backups'));
        rsort($paths);
        // Include interrupted but complete snapshots; incomplete attempts are removed on error.
        foreach (array_slice($paths, 3) as $path) {
            if (is_file($path.'/restore.json') && ! is_link($path)) {
                File::deleteDirectory($path);
            }
        }
    }
}
