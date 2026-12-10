<?php

namespace App\Http\Controllers\BackEnd;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Organizer;
use App\Models\SubscriberCampaign;
use App\Services\SubscriberCampaignService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Lets an admin send one announcement to every active customer, every active
 * organiser, or both. Deliveries go through the same queued campaign pipeline
 * as the newsletter, so a large audience is sent safely in the background.
 */
class BroadcastController extends Controller
{
  public const AUDIENCES = ['everyone', 'customers', 'organizers'];

  public function index(Request $request)
  {
    $audience = in_array($request->query('audience'), self::AUDIENCES, true) ? $request->query('audience') : 'everyone';

    return view('backend.end-user.broadcast.index', [
      'audience' => $audience,
      'counts' => [
        'customers' => $this->customers(false)->count(),
        'organizers' => $this->organizers(false)->count(),
        'customers_verified' => $this->customers(true)->count(),
        'organizers_verified' => $this->organizers(true)->count(),
      ],
      'campaigns' => SubscriberCampaign::query()->latest('id')->limit(8)->get(),
    ]);
  }

  public function store(Request $request, SubscriberCampaignService $campaigns)
  {
    $validated = $request->validate([
      'audience' => ['required', Rule::in(self::AUDIENCES)],
      'verified_only' => ['nullable', 'boolean'],
      'subject' => ['required', 'string', 'max:160'],
      'message' => ['required', 'string', 'max:10000'],
      'notify_dashboard' => ['nullable', 'boolean'],
    ]);

    $audience = $validated['audience'];
    $verifiedOnly = (bool) ($validated['verified_only'] ?? false);
    $subject = preg_replace('/[\r\n]+/', ' ', trim($validated['subject']));
    $message = trim($validated['message']);
    $siteName = trim((string) config('app.name')) ?: 'TICA';

    $body = '<div style="font-family:Arial,sans-serif;max-width:620px;color:#152238;line-height:1.65">'
      . '<p>Hello,</p>'
      . '<div>' . nl2br(e($message)) . '</div>'
      . '<p style="margin-top:28px">Regards,<br>' . e($siteName) . '</p>'
      . '</div>';

    $recipients = LazyCollection::make(function () use ($audience, $verifiedOnly) {
      if ($audience !== 'organizers') {
        foreach ($this->customers($verifiedOnly)->select('email')->orderBy('id')->cursor() as $row) {
          yield ['email' => $row->email];
        }
      }
      if ($audience !== 'customers') {
        foreach ($this->organizers($verifiedOnly)->select('email')->orderBy('id')->cursor() as $row) {
          yield ['email' => $row->email];
        }
      }
    });

    try {
      $campaign = $campaigns->createForRecipients($subject, $body, Auth::guard('admin')->id(), $recipients);
    } catch (DomainException $exception) {
      return back()->withInput()->with('warning', $exception->getMessage());
    } catch (Throwable $exception) {
      report($exception);

      return back()->withInput()->with('warning', 'The message could not be queued. Please try again.');
    }

    if ($audience !== 'customers' && $request->boolean('notify_dashboard')) {
      $this->notifyOrganizerDashboards($subject, $message, $verifiedOnly);
    }

    $count = (int) $campaign->total_count;

    return redirect()->route('admin.broadcast.index', ['audience' => $audience])
      ->with('success', 'Message queued for ' . number_format($count) . ' ' . ($count === 1 ? 'person' : 'people') . '.');
  }

  private function customers(bool $verifiedOnly)
  {
    return Customer::query()
      ->where('status', 1)
      ->whereNotNull('email')
      ->where('email', '!=', '')
      ->when($verifiedOnly, fn ($query) => $query->whereNotNull('email_verified_at'));
  }

  private function organizers(bool $verifiedOnly)
  {
    return Organizer::query()
      ->where('status', 1)
      ->whereNotNull('email')
      ->where('email', '!=', '')
      ->when($verifiedOnly, fn ($query) => $query->whereNotNull('email_verified_at'));
  }

  /** Also drop the announcement into each organiser's dashboard notifications. */
  private function notifyOrganizerDashboards(string $subject, string $message, bool $verifiedOnly): void
  {
    if (!Schema::hasTable('organizer_notifications')) {
      return;
    }

    try {
      $this->organizers($verifiedOnly)->select('id')->orderBy('id')->chunkById(500, function ($organizers) use ($subject, $message) {
        $now = now();
        DB::table('organizer_notifications')->insert($organizers->map(fn ($organizer) => [
          'organizer_id' => $organizer->id,
          'kind' => 'announcement',
          'title' => mb_substr($subject, 0, 191),
          'body' => mb_substr($message, 0, 500),
          'url' => null,
          'created_at' => $now,
          'updated_at' => $now,
        ])->all());
      });
    } catch (Throwable $exception) {
      report($exception);
    }
  }
}
