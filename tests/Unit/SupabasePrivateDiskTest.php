<?php

namespace Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Identity documents, registration uploads, imports and exports were saved to
 * the server's own disk, which Vercel wipes, so admins got an error opening
 * them later. They now go to the "private" disk: a private Supabase bucket.
 */
class SupabasePrivateDiskTest extends TestCase
{
    private function disk()
    {
        return Storage::build([
            'driver' => 'supabase',
            'url' => 'https://example.supabase.co',
            'key' => 'sb_secret_test',
            'bucket' => 'tica-private-files',
            'throw' => true,
        ]);
    }

    public function test_files_are_written_read_described_and_deleted_through_the_private_bucket(): void
    {
        $base = 'https://example.supabase.co/storage/v1/';
        Http::fake([
            $base . 'bucket/tica-private-files' => Http::response(['id' => 'tica-private-files', 'public' => false]),
            $base . 'object/tica-private-files/kyc/3/id.jpg' => Http::response(['Key' => 'tica-private-files/kyc/3/id.jpg']),
            $base . 'object/authenticated/tica-private-files/kyc/3/id.jpg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
            $base . 'object/info/tica-private-files/kyc/3/id.jpg' => Http::response([
                'size' => 8, 'content_type' => 'image/jpeg', 'last_modified' => '2026-12-09T10:00:00Z',
            ]),
            $base . 'object/info/tica-private-files/kyc/3/missing.jpg' => Http::response(['error' => 'not_found'], 404),
            $base . 'object/tica-private-files' => Http::response([]),
            // Laravel's exists() also asks whether a missing path is a folder.
            $base . 'object/list/tica-private-files' => Http::response([]),
            '*' => Http::response(['error' => 'unexpected request'], 500),
        ]);

        $disk = $this->disk();
        $this->assertTrue($disk->put('kyc/3/id.jpg', 'JPEGDATA'));
        $this->assertSame('JPEGDATA', $disk->get('kyc/3/id.jpg'));
        $this->assertTrue($disk->exists('kyc/3/id.jpg'));
        $this->assertFalse($disk->exists('kyc/3/missing.jpg'));
        $this->assertSame(8, $disk->size('kyc/3/id.jpg'));
        $this->assertSame('image/jpeg', $disk->mimeType('kyc/3/id.jpg'));
        $this->assertTrue($disk->delete('kyc/3/id.jpg'));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === $base . 'object/tica-private-files/kyc/3/id.jpg'
            && $request->hasHeader('apikey', 'sb_secret_test')
            && !$request->hasHeader('Authorization')
            && $request->body() === 'JPEGDATA');
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === $base . 'object/tica-private-files'
            && $request['prefixes'] === ['kyc/3/id.jpg']);
    }

    public function test_private_files_default_to_the_private_disk(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("Storage::disk('private')->put(\$path", file_get_contents($root . '/app/Services/OrganizerKycService.php'));
        foreach (['config/exports.php', 'config/registration.php', 'config/tickets.php'] as $file) {
            $this->assertStringNotContainsString("_DISK', 'local')", file_get_contents($root . '/' . $file), $file);
        }
        $this->assertStringContainsString("'driver' => 'supabase'", file_get_contents($root . '/config/filesystems.php'));
    }

    public function test_a_lost_document_explains_what_to_do(): void
    {
        $root = dirname(__DIR__, 2);
        $review = file_get_contents($root . '/app/Http/Controllers/BackEnd/Organizer/OrganizerKycReviewController.php');
        $this->assertStringContainsString("view('errors.document-missing'", $review);
        $this->assertFileExists($root . '/resources/views/errors/document-missing.blade.php');
    }
}
