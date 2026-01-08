<?php

class BundleRepository
{
    private string $rootPath;
    private string $indexPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = rtrim($rootPath, DIRECTORY_SEPARATOR);
        $this->indexPath = $this->rootPath . DIRECTORY_SEPARATOR . 'index.json';
    }

    public function getRootPath(): string
    {
        return $this->rootPath;
    }

    public function getIndexPath(): string
    {
        return $this->indexPath;
    }

    public function getBundlePath(string $bundleId): string
    {
        return $this->rootPath . DIRECTORY_SEPARATOR . $bundleId;
    }

    public function ensureStorageReady(): bool
    {
        if (!is_dir($this->rootPath)) {
            if (!@mkdir($this->rootPath, 0775, true) && !is_dir($this->rootPath)) {
                return false;
            }
        }

        if (!is_file($this->indexPath)) {
            $payload = json_encode(['bundles' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                $payload = '{"bundles": []}';
            }
            if (@file_put_contents($this->indexPath, $payload, LOCK_EX) === false) {
                return false;
            }
        }

        return true;
    }

    public function generateBundleId(): string
    {
        $existing = [];
        foreach ($this->listBundles(false) as $bundle) {
            if (isset($bundle['bundle_id'])) {
                $existing[$bundle['bundle_id']] = true;
            }
        }

        $timestamp = time();
        while (true) {
            $bundleId = 'BDL-' . gmdate('Ymd-His', $timestamp);
            if (!isset($existing[$bundleId]) && !is_dir($this->getBundlePath($bundleId))) {
                return $bundleId;
            }
            $timestamp++;
        }
    }

    public function listBundles(bool $sorted = false): array
    {
        $data = $this->readIndex();
        $bundles = $data['bundles'];
        if ($sorted) {
            $bundles = $this->sortBundles($bundles);
        }
        return $bundles;
    }

    public function getBundle(string $bundleId): ?array
    {
        foreach ($this->listBundles(false) as $bundle) {
            if (($bundle['bundle_id'] ?? '') === $bundleId) {
                return $bundle;
            }
        }

        return null;
    }

    public function getLatestActiveBundle(): ?array
    {
        foreach ($this->listBundles(true) as $bundle) {
            if (($bundle['status'] ?? '') === 'active') {
                return $bundle;
            }
        }

        return null;
    }

    public function appendBundle(array $bundle): bool
    {
        $updated = $this->updateIndex(function (array $data) use ($bundle) {
            $data['bundles'][] = $bundle;
            return $data;
        });

        return $updated !== null;
    }

    public function deleteBundle(string $bundleId): ?array
    {
        $removedBundle = null;

        $updated = $this->updateIndex(function (array $data) use ($bundleId, &$removedBundle) {
            $remaining = [];
            foreach ($data['bundles'] as $bundle) {
                if (($bundle['bundle_id'] ?? '') === $bundleId) {
                    $removedBundle = $bundle;
                    continue;
                }
                $remaining[] = $bundle;
            }
            $data['bundles'] = $remaining;
            return $data;
        });

        if ($updated === null || $removedBundle === null) {
            return null;
        }

        $bundleDir = $this->getBundlePath($bundleId);
        if (is_dir($bundleDir)) {
            if (!$this->deleteDirectory($bundleDir)) {
                $this->updateIndex(function (array $data) use ($removedBundle) {
                    $data['bundles'][] = $removedBundle;
                    return $data;
                });
                return null;
            }
        }

        return $removedBundle;
    }

    public function updateBundleStatus(string $bundleId, string $status): ?array
    {
        $status = $status === 'active' ? 'active' : 'deleted';
        $updatedBundle = null;
        $changedIds = [];

        $updated = $this->updateIndex(function (array $data) use ($bundleId, $status, &$updatedBundle, &$changedIds) {
            $found = false;
            foreach ($data['bundles'] as $bundle) {
                if (($bundle['bundle_id'] ?? '') === $bundleId) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                return $data;
            }

            foreach ($data['bundles'] as &$bundle) {
                $id = $bundle['bundle_id'] ?? '';
                if ($id === '') {
                    continue;
                }

                $newStatus = $bundle['status'] ?? 'active';
                if ($status === 'active') {
                    $newStatus = $id === $bundleId ? 'active' : 'deleted';
                } elseif ($id === $bundleId) {
                    $newStatus = 'deleted';
                }

                if (($bundle['status'] ?? '') !== $newStatus) {
                    $bundle['status'] = $newStatus;
                    $changedIds[] = $id;
                }

                if ($id === $bundleId) {
                    $updatedBundle = $bundle;
                }
            }
            unset($bundle);
            return $data;
        });

        if ($updated === null || $updatedBundle === null) {
            return null;
        }

        if (!empty($changedIds)) {
            $bundleMap = [];
            foreach (($updated['bundles'] ?? []) as $bundle) {
                if (!empty($bundle['bundle_id'])) {
                    $bundleMap[$bundle['bundle_id']] = $bundle;
                }
            }

            foreach (array_unique($changedIds) as $changedId) {
                if (isset($bundleMap[$changedId])) {
                    $this->writeBundleMeta($changedId, $bundleMap[$changedId]);
                }
            }
        } else {
            $this->writeBundleMeta($bundleId, $updatedBundle);
        }
        return $updatedBundle;
    }

    public function readBundleMeta(string $bundleId): ?array
    {
        $path = $this->getBundlePath($bundleId) . DIRECTORY_SEPARATOR . 'meta.json';
        if (!is_file($path)) {
            return null;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return null;
        }

        $decoded = json_decode($content, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function writeBundleMeta(string $bundleId, array $bundle): bool
    {
        $existing = $this->readBundleMeta($bundleId) ?: [];

        $meta = [
            'bundle_id' => $bundle['bundle_id'] ?? $existing['bundle_id'] ?? $bundleId,
            'created_at' => $bundle['created_at'] ?? $existing['created_at'] ?? null,
            'status' => $bundle['status'] ?? $existing['status'] ?? 'active',
            'files' => $bundle['files'] ?? $existing['files'] ?? [],
        ];

        $payload = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return false;
        }

        $path = $this->getBundlePath($bundleId) . DIRECTORY_SEPARATOR . 'meta.json';
        return file_put_contents($path, $payload, LOCK_EX) !== false;
    }

    private function readIndex(): array
    {
        if (!is_file($this->indexPath)) {
            return ['bundles' => []];
        }

        $handle = fopen($this->indexPath, 'r');
        if ($handle === false) {
            return ['bundles' => []];
        }

        flock($handle, LOCK_SH);
        $content = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $this->decodeIndex($content);
    }

    private function updateIndex(callable $mutator): ?array
    {
        if (!$this->ensureStorageReady()) {
            return null;
        }

        $handle = fopen($this->indexPath, 'c+');
        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_EX);
        $content = stream_get_contents($handle);
        $data = $this->decodeIndex($content);
        $data = $mutator($data);

        $payload = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return null;
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $payload);
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $data;
    }

    private function decodeIndex(?string $content): array
    {
        if ($content === null || trim($content) === '') {
            return ['bundles' => []];
        }

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            return ['bundles' => []];
        }

        if (isset($decoded['bundles']) && is_array($decoded['bundles'])) {
            return ['bundles' => array_values($decoded['bundles'])];
        }

        if ($this->isList($decoded)) {
            return ['bundles' => array_values($decoded)];
        }

        return ['bundles' => []];
    }

    private function isList(array $data): bool
    {
        $index = 0;
        foreach ($data as $key => $value) {
            if ($key !== $index) {
                return false;
            }
            $index++;
        }

        return true;
    }

    private function sortBundles(array $bundles): array
    {
        usort($bundles, function (array $a, array $b) {
            $aTime = $this->bundleTimestamp($a);
            $bTime = $this->bundleTimestamp($b);
            if ($aTime === $bTime) {
                return strcmp((string) ($b['bundle_id'] ?? ''), (string) ($a['bundle_id'] ?? ''));
            }
            return $bTime <=> $aTime;
        });

        return $bundles;
    }

    private function bundleTimestamp(array $bundle): int
    {
        $createdAt = trim((string) ($bundle['created_at'] ?? ''));
        if ($createdAt !== '') {
            $parsed = strtotime($createdAt);
            if ($parsed !== false) {
                return $parsed;
            }
        }

        $bundleId = (string) ($bundle['bundle_id'] ?? '');
        if (preg_match('/BDL-(\d{8})-(\d{6})/', $bundleId, $matches)) {
            $stamp = $matches[1] . $matches[2];
            $date = DateTime::createFromFormat('YmdHis', $stamp, new DateTimeZone('UTC'));
            if ($date instanceof DateTime) {
                return $date->getTimestamp();
            }
        }

        return 0;
    }

    private function deleteDirectory(string $path): bool
    {
        $root = realpath($this->rootPath);
        $real = realpath($path);
        if ($root === false || $real === false) {
            return false;
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strpos($real, $root) !== 0) {
            return false;
        }

        $items = scandir($real);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $itemPath = $real . DIRECTORY_SEPARATOR . $item;
            if (is_link($itemPath)) {
                if (!@unlink($itemPath)) {
                    return false;
                }
                continue;
            }
            if (is_dir($itemPath)) {
                if (!$this->deleteDirectory($itemPath)) {
                    return false;
                }
                continue;
            }
            if (!@unlink($itemPath)) {
                return false;
            }
        }

        return @rmdir($real);
    }
}
