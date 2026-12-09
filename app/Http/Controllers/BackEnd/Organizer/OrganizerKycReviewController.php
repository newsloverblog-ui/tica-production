<?php

namespace App\Http\Controllers\BackEnd\Organizer;

use App\Http\Controllers\Controller;
use App\Models\OrganizerKycDocument;
use App\Models\OrganizerKycSubmission;
use App\Services\OrganizerKycService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class OrganizerKycReviewController extends Controller
{
    public const RESUBMIT_NOTE = 'We couldn\'t open the documents you sent. Please upload your ID and proof of address again so we can finish checking your account.';

    public function index(Request $request)
    {
        $submissions = OrganizerKycSubmission::with('organizer')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->latest('submitted_at')->paginate(25)->withQueryString();
        return view('backend.end-user.organizer.kyc.index', compact('submissions'));
    }

    public function show(OrganizerKycSubmission $submission)
    {
        $submission->load(['organizer', 'documents']);
        // Files sent before durable storage existed were wiped with the server;
        // the page shows those as lost instead of offering a broken link.
        $available = $submission->documents->mapWithKeys(function (OrganizerKycDocument $document) {
            try {
                return [$document->id => Storage::disk($document->disk)->exists($document->path)];
            } catch (\Throwable) {
                return [$document->id => false];
            }
        });

        return view('backend.end-user.organizer.kyc.show', compact('submission', 'available'));
    }

    public function review(Request $request, OrganizerKycSubmission $submission)
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'rejected', 'resubmit'])],
            'rejection_reason' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
        ], [
            'decision.required' => __('Choose an outcome.'),
            'rejection_reason.required_if' => __('Tell the organizer why, so they know what to fix.'),
        ]);
        // "Ask for new documents" closes this check so the organizer can upload again.
        if ($validated['decision'] === 'resubmit') {
            $validated['decision'] = 'rejected';
            $validated['rejection_reason'] = trim((string) ($validated['rejection_reason'] ?? '')) ?: self::RESUBMIT_NOTE;
        }

        try {
            (new OrganizerKycService())->review(
                $submission->id,
                $validated['decision'],
                $validated['rejection_reason'] ?? null,
                (int) Auth::guard('admin')->id()
            );
        } catch (RuntimeException $exception) {
            return redirect()->back()->with('warning', $exception->getMessage());
        }

        \App\Support\AdminQueues::forget();
        $verified = $validated['decision'] === 'verified';
        \App\Support\OrganizerInbox::send((int) $submission->organizer_id, 'kyc.' . $validated['decision'],
            $verified ? __('You are verified') : __('Your identity check needs changes'),
            $verified ? __('You can now be paid. Add or confirm your bank account.') : (string) ($validated['rejection_reason'] ?? ''),
            url('/organizer/kyc'));

        return redirect()->route('admin.organizer_kyc.show', $submission)->with('success', 'KYC review saved.');
    }

    public function download(Request $request, OrganizerKycDocument $document)
    {
        $disk = Storage::disk($document->disk);
        if (!$disk->exists($document->path)) {
            // Files saved before durable storage was in place were wiped with the server.
            return response()->view('errors.document-missing', [
                'backUrl' => route('admin.organizer_kyc.show', $document->submission_id),
                'backLabel' => __('Back to the verification'),
                'title' => __('This file was lost'),
                'message' => __('The :document sent on :date was wiped from the server before secure storage was set up. On the verification page, choose "Ask for new documents" and the organizer can upload it again.', [
                    'document' => mb_strtolower(\Illuminate\Support\Str::headline($document->document_type)) . ' document',
                    'date' => $document->created_at?->translatedFormat('j M Y') ?? __('an earlier date'),
                ]),
                'file' => $document->original_name,
            ], 404);
        }

        $mime = match ($document->mime_type) {
            'application/pdf', 'application/x-pdf' => 'application/pdf',
            'image/jpeg', 'image/png' => $document->mime_type,
            default => 'application/octet-stream',
        };
        $disposition = $request->boolean('preview') && $mime !== 'application/octet-stream'
            ? 'inline'
            : 'attachment';

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
        ], $disposition);
    }
}
