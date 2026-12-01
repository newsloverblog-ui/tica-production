<?php

namespace App\Http\Controllers\BackEnd\Organizer;

use App\Http\Controllers\Controller;
use App\Services\EventCancellationService;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class EventCancellationController extends Controller
{
    public function store(int $event, EventCancellationService $service)
    {
        try {
            $service->cancelByOrganizer($event, (int) Auth::guard('organizer')->id());
        } catch (RuntimeException $exception) {
            return back()->with('warning', $exception->getMessage());
        }

        return back()->with('success', 'Event cancelled. Attendee notices and eligible refunds have been queued.');
    }
}
