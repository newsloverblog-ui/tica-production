<?php

namespace App\Models;

use App\Casts\PrefixedEncryptedString;
use App\Models\Event\Booking;
use App\Services\FunnelAnalyticsService;
use App\Services\MailTemplateService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Throwable;

class PaymentIntent extends Model
{
    protected $fillable = [
        'gateway', 'reference', 'event_id', 'customer_id', 'booking_id',
        'status', 'amount', 'currency', 'email', 'payload', 'authorization_url', 'last_error',
        'gateway_transaction_id', 'verification_attempts', 'last_verified_at', 'expires_at', 'processed_at',
    ];

    protected $casts = [
        'payload' => 'encrypted:array',
        'authorization_url' => 'encrypted',
        'email' => PrefixedEncryptedString::class,
        'last_error' => PrefixedEncryptedString::class,
        'amount' => 'decimal:2',
        'verification_attempts' => 'integer',
        'last_verified_at' => 'datetime',
        'expires_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (self $intent): void {
            if (in_array((string) $intent->status, ['initialized', 'completed', 'failed'], true)) {
                self::recordStatusAnalytics($intent);
            }
            if ((string) $intent->status === 'failed') {
                $intent->queueFailureNotice();
            }
        });

        static::updated(function (self $intent): void {
            if (!$intent->wasChanged('status')) {
                return;
            }

            self::recordStatusAnalytics($intent);

            if ((string) $intent->status === 'failed') {
                $intent->queueFailureNotice();
            }
        });
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    private function queueFailureNotice(): void
    {
        DB::afterCommit(function (): void {
            // A provider callback can complete the intent before the transaction commits.
            $intent = $this->fresh();
            if (!$intent || $intent->status !== 'failed' || !Schema::hasTable('application_mail_deliveries')) {
                return;
            }
            $payload = (array) ($intent->payload ?: []);
            $title = Schema::hasTable('event_contents')
                ? \App\Models\Event\EventContent::query()->where('event_id', $intent->event_id)->value('title')
                : null;
            app(MailTemplateService::class)->queueSafely('payment_failed', $intent->email, [
                'customer_name' => trim(($payload['fname'] ?? '').' '.($payload['lname'] ?? '')) ?: 'there',
                'event_title' => $title ?: 'your event',
                'amount' => strtoupper((string) $intent->currency).' '.number_format((float) $intent->amount, 2),
                'reference' => $intent->reference,
                'reason' => 'The payment provider did not complete the transaction.',
                'checkout_link' => $intent->recoveryUrl(),
            ], $intent, 'failed:'.$intent->reference);
        });
    }

    public function recoveryUrl(): string
    {
        if (!in_array($this->gateway, ['paystack', 'monnify', 'stripe', 'flutterwave'], true)) {
            return url('/discover');
        }

        return URL::temporarySignedRoute(
            'event_booking.'.$this->gateway.'.recovery',
            now()->addHours(24),
            ['reference' => $this->reference]
        );
    }

    private static function recordStatusAnalytics(self $intent): void
    {
        $eventName = match ((string) $intent->status) {
                'initialized' => 'payment_attempt',
                'completed' => 'payment_success',
                'failed' => 'payment_failed',
                default => null,
            };
        if (!$eventName) {
            return;
        }

        $booking = null;
        try {
            $booking = $intent->booking_id && Schema::hasTable('bookings')
                ? Booking::find($intent->booking_id)
                : null;
        } catch (Throwable $exception) {
            // Analytics enrichment must never interrupt a payment state transition.
        }
        app(FunnelAnalyticsService::class)->recordServerSafely($eventName, [
            'event_id' => $intent->event_id,
            'booking_id' => $intent->booking_id,
            'payment_intent_id' => $intent->id,
            'organizer_id' => optional($booking)->organizer_id,
            'customer_id' => $intent->customer_id,
            'gateway' => $intent->gateway,
            'amount' => (float) $intent->amount,
            'currency' => $intent->currency,
            'status' => $intent->status,
        ], 'payment:' . $eventName . ':' . $intent->id);
    }
}

