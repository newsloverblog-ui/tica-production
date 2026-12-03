<?php

namespace App\Support;

final class EmailDesign
{
    public const PRIMARY = '#2F5BD8';

    // Status, headline lines, tone, highlight label and field, details heading.
    private const FRAMES = [
        'event_booking' => ['Booking received', 'A good night|is in the works.', 'pending', 'Booking received', 'ticket_quantity', 'Booking request'],
        'event_booking_approved' => ['Booking approved', 'You’re in.|Let the night begin.', 'success', 'Booking approved', 'ticket_quantity', 'Booking summary'],
        'event_booking_rejected' => ['Booking not approved', 'Not this time.|Another night awaits.', 'critical', 'Booking not approved', 'ticket_quantity', 'Request details'],
        'new_ticket_sale' => ['New ticket sale', 'Tickets sold.|More energy incoming.', 'success', 'Tickets sold', 'ticket_quantity', 'Sale summary'],
        'event_updated' => ['Event updated', 'Same great event.|New details.', 'pending', 'Event details changed', 'ticket_quantity', 'What changed'],
        'event_cancelled' => ['Event cancelled', 'The event is off.|We’re sorry.', 'critical', 'Event cancelled', 'ticket_quantity', 'Refund summary'],
        'event_reminder' => ['Your event is tomorrow', 'One more sleep.|See you there.', 'success', 'Have your tickets ready', 'ticket_quantity', 'Before you go'],
        'event_sold_out' => ['Event sold out', 'Full house.|Big night ahead.', 'success', 'Tickets sold', 'ticket_quantity', 'Sales at a glance'],
        'payment_failed' => ['Payment failed', 'Let’s try that|payment again.', 'critical', 'Payment unsuccessful', 'amount', 'Payment details'],
        'payment_pending_reminder' => ['Payment reminder', 'Your night is|still on hold.', 'pending', 'Awaiting payment', 'amount', 'Reservation details'],
        'refund_initiated' => ['Refund initiated', 'Your refund|is on its way.', 'pending', 'Refund in progress', 'amount', 'Refund details'],
        'refund_completed' => ['Refund completed', 'Refund sent.|You’re all set.', 'success', 'Refund issued', 'amount', 'Refund receipt'],
        'withdraw_request_received' => ['Withdrawal request received', 'Request received.|We’ll take it from here.', 'pending', 'Awaiting review', 'amount', 'Withdrawal details'],
        'withdraw_approve' => ['Withdrawal approved', 'Approved.|Next stop: your bank.', 'success', 'Withdrawal approved', 'withdraw_amount', 'Withdrawal details'],
        'withdraw_rejected' => ['Withdrawal not approved', 'A quick fix|before you withdraw.', 'critical', 'Request not approved', 'withdraw_amount', 'Request details'],
        'payout_successful' => ['Payout sent', 'Your hard work.|Paid out.', 'success', 'Payout successful', 'amount', 'Payout receipt'],
        'payout_failed' => ['Payout failed', 'Your payout|needs attention.', 'critical', 'Transfer unsuccessful', 'amount', 'Failed payout details'],
        'bank_account_changed' => ['Security notice', 'Your payout details|have changed.', 'pending', 'Bank account updated', 'masked_account_number', 'Change details'],
        'balance_add' => ['Balance credited', 'A little more|in your balance.', 'success', 'Credit added', 'amount', 'Balance update'],
        'balance_subtract' => ['Balance debited', 'Your balance|has been updated.', 'pending', 'Debit applied', 'amount', 'Balance update'],
        'support_ticket_created' => ['Support request received', 'You asked.|We’re on it.', 'pending', 'Support ticket opened', 'ticket_subject', 'Ticket details'],
        'support_ticket_reply' => ['New support reply', 'A little help|has arrived.', 'success', 'Reply from TICA support', 'ticket_subject', 'Conversation details'],
        'support_ticket_closed' => ['Support ticket closed', 'All wrapped up.|Still here for you.', 'success', 'Support ticket resolved', 'ticket_subject', 'Resolution details'],
        'admin_new_organizer' => ['Admin · New organizer', 'A new organizer|is ready for review.', 'pending', 'Organizer registration', 'organizer_name', 'Registration details'],
        'admin_organizer_upgrade_request' => ['Admin · Upgrade request', 'An organizer is|ready for more.', 'pending', 'Organizer upgrade request', 'organisation', 'Request details'],
        'admin_new_withdrawal_request' => ['Admin · Withdrawal request', 'A withdrawal|needs your review.', 'pending', 'Withdrawal under review', 'amount', 'Withdrawal details'],
        'admin_payment_webhook_failure' => ['Admin · Payment alert', 'A payment update|wasn’t delivered.', 'critical', 'Delivery failed', 'provider', 'Failure details'],
        'admin_contact_form' => ['Admin · Contact form', 'A new message|just came in.', 'pending', 'Contact request', 'message_subject', 'Submission details'],
        'verify_email' => ['Verify your email', 'One little step.|A world of events.', 'success', 'Your email address', 'recipient_email', null],
        'reset_password' => ['Password reset request', 'A fresh start|for your password.', 'info', 'Reset request for', 'recipient_email', null],
        'welcome_customer' => ['Welcome to TICA', 'Your next great|night starts here.', 'success', 'Your TICA account', null, null],
        'welcome_organizer' => ['Welcome, organizer', 'Big ideas.|Unforgettable nights.', 'success', 'Your organizer workspace', 'organisation', null],
        'organizer_account_approved' => ['Organizer account approved', 'You’re approved.|Take the stage.', 'success', 'Approved organizer', 'organizer_name', null],
        'organizer_account_rejected' => ['Organizer account not approved', 'A few details|need another look.', 'critical', 'What needs to change', 'reason', 'Review details'],
        'organizer_upgrade_received' => ['Upgrade request received', 'Your next chapter|is in the works.', 'pending', 'Upgrade request under review', 'organisation', null],
        'organizer_upgrade_approved' => ['Upgrade approved', 'More possibilities.|Same big vision.', 'success', 'Your organizer account is active', 'organisation', null],
        'organizer_upgrade_rejected' => ['Upgrade not approved', 'Not quite there.|Let’s work on it.', 'critical', 'Review feedback', 'reason', 'Request details'],
        'password_changed' => ['Password updated', 'New password.|Same great nights.', 'info', 'Account security update', null, 'Account details'],
        'account_suspended' => ['Account suspended', 'Your account|is on pause.', 'critical', 'Account review', 'reason', 'Account details'],
        'product_order' => ['Shop order', 'Your order has an update.', 'info', 'Order reference', 'order_id', 'Order details'],
        'product_shipping' => ['Shipping update', 'An update on your delivery.', 'info', 'Shipping status', 'status', 'Order details'],
    ];

    private const EVENT_FRAMES = [
        'event_booking', 'event_booking_approved', 'event_booking_rejected', 'new_ticket_sale',
        'event_updated', 'event_cancelled', 'event_reminder', 'event_sold_out',
    ];

    public static function frame(?string $type, array $data): ?array
    {
        if (!isset(self::FRAMES[$type])) {
            return null;
        }

        [$status, $headline, $tone, $caption, $field, $detailsTitle] = self::FRAMES[$type];
        $value = $data[$field] ?? match ($type) {
            'welcome_customer' => 'Find it. Book it. Be there.',
            'welcome_organizer' => 'Get ready to publish your first event.',
            'organizer_upgrade_approved' => 'Welcome to your organizer workspace.',
            'password_changed' => 'Password changed successfully',
            default => null,
        };
        $reference = $data['reference'] ?? $data['order_id'] ?? $data['withdraw_id']
            ?? (isset($data['ticket_id']) ? 'Ticket #'.$data['ticket_id'] : null);
        $note = match ($type) {
            'support_ticket_reply' => $data['reply_excerpt'] ?? null,
            'admin_contact_form' => $data['message_body'] ?? null,
            'payment_pending_reminder' => $data['hold_expires_at'] ?? null,
            default => null,
        };
        $event = in_array($type, self::EVENT_FRAMES, true) ? [
            'title' => $data['event_title'] ?? $data['title'] ?? null,
            'image' => $data['event_image'] ?? null,
            'date' => $data['event_date'] ?? null,
            'time' => $data['event_time'] ?? null,
            'venue' => $data['event_venue'] ?? null,
        ] : null;

        $supportHeading = match ($type) {
            'verify_email', 'reset_password', 'password_changed' => 'Keep your account yours.',
            'support_ticket_created', 'support_ticket_reply', 'support_ticket_closed' => 'We’re here when you need us.',
            'event_booking', 'event_booking_approved', 'event_booking_rejected' => 'Questions about your booking?',
            default => null,
        };
        $supportCopy = match ($type) {
            'verify_email', 'reset_password', 'password_changed' => 'TICA support will never ask for your password or a verification link.',
            'support_ticket_created', 'support_ticket_reply', 'support_ticket_closed' => 'Follow your conversation from your support ticket.',
            default => null,
        };

        return compact('status', 'headline', 'tone', 'caption', 'value', 'reference', 'note', 'detailsTitle', 'event', 'supportHeading', 'supportCopy');
    }

    public static function colors(string $tone): array
    {
        return match ($tone) {
            'pending' => ['#FFF0D8', '#774107'],
            'success' => ['#EAF6EC', '#225938'],
            'critical' => ['#FCEBE7', '#8B3026'],
            default => ['#EBF1FE', '#23499B'],
        };
    }
}
