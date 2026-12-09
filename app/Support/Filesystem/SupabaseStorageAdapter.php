<?php

namespace App\Support\Filesystem;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\Visibility;

/**
 * A private Supabase Storage bucket as a Laravel disk ("private").
 *
 * The server's own disk is wiped on Vercel, so uploads, exports and documents
 * saved there disappear. This adapter keeps them in a private bucket, read and
 * written with the server key; nothing in it is publicly reachable.
 */
class SupabaseStorageAdapter implements FilesystemAdapter
{
    private bool $bucketReady = false;

    public function __construct(
        private string $url,
        private string $key,
        private string $bucket,
        private int $timeout = 15,
    ) {
    }

    public function fileExists(string $path): bool
    {
        try {
            $response = $this->info($path);
        } catch (ConnectionException $exception) {
            throw UnableToCheckFileExistence::forLocation($path, $exception);
        }
        if ($response->successful()) {
            return true;
        }
        if (in_array($response->status(), [400, 404], true)) {
            return false;
        }
        throw UnableToCheckFileExistence::forLocation($path);
    }

    public function directoryExists(string $path): bool
    {
        return iterator_count($this->list($path, 1)) > 0;
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->ensureBucket();
        try {
            $response = $this->request()
                ->withHeaders(['cache-control' => 'private, no-store', 'x-upsert' => 'true'])
                ->withBody($contents, $config->get('mimetype') ?: $this->guessMime($path, $contents))
                ->post($this->endpoint('object/' . $this->encoded($path)));
        } catch (ConnectionException $exception) {
            throw UnableToWriteFile::atLocation($path, 'connection failed', $exception);
        }
        if (!$response->successful()) {
            throw UnableToWriteFile::atLocation($path, 'storage answered ' . $response->status());
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        try {
            $response = $this->request()->get($this->endpoint('object/authenticated/' . $this->encoded($path)));
        } catch (ConnectionException $exception) {
            throw UnableToReadFile::fromLocation($path, 'connection failed', $exception);
        }
        if (!$response->successful()) {
            throw UnableToReadFile::fromLocation($path, 'storage answered ' . $response->status());
        }

        return $response->body();
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        try {
            $response = $this->request()->delete($this->endpoint('object/' . rawurlencode($this->bucket)), ['prefixes' => [$this->clean($path)]]);
        } catch (ConnectionException $exception) {
            throw UnableToDeleteFile::atLocation($path, 'connection failed', $exception);
        }
        if (!$response->successful() && !in_array($response->status(), [400, 404], true)) {
            throw UnableToDeleteFile::atLocation($path, 'storage answered ' . $response->status());
        }
    }

    public function deleteDirectory(string $path): void
    {
        $files = [];
        foreach ($this->listContents($path, true) as $item) {
            if ($item instanceof FileAttributes) {
                $files[] = $item->path();
            }
        }
        foreach (array_chunk($files, 100) as $chunk) {
            $this->request()->delete($this->endpoint('object/' . rawurlencode($this->bucket)), ['prefixes' => $chunk]);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Object storage has no directories; they exist through their files.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        if ($visibility !== Visibility::PRIVATE) {
            throw UnableToSetVisibility::atLocation($path, 'files in the private bucket stay private');
        }
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, Visibility::PRIVATE);
    }

    public function mimeType(string $path): FileAttributes
    {
        $info = $this->metadata($path);
        $type = strtok((string) ($info['content_type'] ?? $info['mimetype'] ?? data_get($info, 'metadata.mimetype', '')), ';');
        if (!$type) {
            throw UnableToRetrieveMetadata::mimeType($path);
        }

        return new FileAttributes($path, null, null, null, $type);
    }

    public function lastModified(string $path): FileAttributes
    {
        $info = $this->metadata($path);
        $time = strtotime((string) ($info['last_modified'] ?? $info['updated_at'] ?? $info['created_at'] ?? ''));
        if (!$time) {
            throw UnableToRetrieveMetadata::lastModified($path);
        }

        return new FileAttributes($path, null, null, $time);
    }

    public function fileSize(string $path): FileAttributes
    {
        $info = $this->metadata($path);
        $size = $info['size'] ?? data_get($info, 'metadata.size');
        if ($size === '' || $size === null) {
            throw UnableToRetrieveMetadata::fileSize($path);
        }

        return new FileAttributes($path, (int) $size);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        foreach ($this->list($path) as $item) {
            $full = trim($path . '/' . $item['name'], '/');
            if (($item['id'] ?? null) === null) {
                yield new DirectoryAttributes($full);
                if ($deep) {
                    yield from $this->listContents($full, true);
                }
                continue;
            }
            yield new FileAttributes(
                $full,
                isset($item['metadata']['size']) ? (int) $item['metadata']['size'] : null,
                Visibility::PRIVATE,
                isset($item['updated_at']) ? (strtotime($item['updated_at']) ?: null) : null,
                $item['metadata']['mimetype'] ?? null,
            );
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $response = $this->request()->post($this->endpoint('object/move'), [
            'bucketId' => $this->bucket, 'sourceKey' => $this->clean($source), 'destinationKey' => $this->clean($destination),
        ]);
        if (!$response->successful()) {
            throw UnableToMoveFile::fromLocationTo($source, $destination);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $response = $this->request()->post($this->endpoint('object/copy'), [
            'bucketId' => $this->bucket, 'sourceKey' => $this->clean($source), 'destinationKey' => $this->clean($destination),
        ]);
        if (!$response->successful()) {
            throw UnableToCopyFile::fromLocationTo($source, $destination);
        }
    }

    private function list(string $prefix, int $limit = 1000): \Generator
    {
        $offset = 0;
        do {
            $response = $this->request()->post($this->endpoint('object/list/' . rawurlencode($this->bucket)), [
                'prefix' => $this->clean($prefix), 'limit' => $limit, 'offset' => $offset,
                'sortBy' => ['column' => 'name', 'order' => 'asc'],
            ]);
            $items = $response->successful() ? (array) $response->json() : [];
            foreach ($items as $item) {
                yield $item;
            }
            $offset += count($items);
        } while (count($items) === $limit && $limit > 1);
    }

    private function metadata(string $path): array
    {
        try {
            $response = $this->info($path);
        } catch (ConnectionException $exception) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', 'connection failed', $exception);
        }
        if (!$response->successful()) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', 'storage answered ' . $response->status());
        }

        return (array) $response->json();
    }

    private function info(string $path): Response
    {
        return $this->request()->get($this->endpoint('object/info/' . $this->encoded($path)));
    }

    private function ensureBucket(): void
    {
        if ($this->bucketReady) {
            return;
        }
        $lookup = $this->request()->get($this->endpoint('bucket/' . rawurlencode($this->bucket)));
        if ($lookup->successful()) {
            if ((bool) data_get($lookup->json(), 'public', false)) {
                throw UnableToWriteFile::atLocation($this->bucket, 'the private bucket must not be public');
            }
            $this->bucketReady = true;
            return;
        }
        $create = $this->request()->post($this->endpoint('bucket'), [
            'id' => $this->bucket, 'name' => $this->bucket, 'public' => false,
        ]);
        $message = mb_strtolower($create->body());
        if (!$create->successful() && !str_contains($message, 'already exists') && !str_contains($message, 'duplicate')) {
            throw UnableToWriteFile::atLocation($this->bucket, 'the private bucket could not be created');
        }
        $this->bucketReady = true;
    }

    private function request(): PendingRequest
    {
        $headers = ['apikey' => $this->key];
        if (!str_starts_with($this->key, 'sb_secret_')) {
            $headers['Authorization'] = 'Bearer ' . $this->key;
        }

        return Http::acceptJson()->withHeaders($headers)->timeout($this->timeout);
    }

    private function endpoint(string $path): string
    {
        return rtrim($this->url, '/') . '/storage/v1/' . $path;
    }

    private function clean(string $path): string
    {
        return trim(str_replace('\\', '/', $path), '/');
    }

    private function encoded(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $this->bucket . '/' . $this->clean($path))));
    }

    private function guessMime(string $path, string $contents): string
    {
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';
        if ($type === 'text/plain' && str_ends_with(strtolower($path), '.csv')) {
            return 'text/csv';
        }

        return $type;
    }
}
