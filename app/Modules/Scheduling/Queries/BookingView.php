<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;

/**
 * One booked job as its page and the technician's list show it (DES-0010 B5):
 * a technician reads the customer, the address and the details of the deal
 * here, without access to the deal itself.
 */
class BookingView
{
    public function __construct(
        private readonly Settings $settings,
        private readonly BookingTimes $times,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function page(Booking $booking, User $user): array
    {
        $booking->loadMissing(['deal', 'contact', 'technician:id,name', 'owner:id,name', 'creator:id,name', 'completer:id,name', 'canceller:id,name']);

        return [
            ...$this->row($booking, $user),
            'technician' => ['id' => $booking->technician->id, 'name' => $booking->technician->name],
            'owner' => $booking->owner?->name,
            'deal' => [
                'id' => $booking->deal->id,
                'title' => $booking->deal->title,
                'canView' => ! $booking->deal->trashed() && $user->can('view', $booking->deal),
            ],
            'contact' => [
                'id' => $booking->contact->id,
                'displayName' => $booking->contact->display_name,
                'phone' => $booking->contact->phone,
                'canView' => ! $booking->contact->trashed() && $user->can('view', $booking->contact),
            ],
            'details' => [
                'address_line1' => $booking->address_line1,
                'address_line2' => $booking->address_line2,
                'locality' => $booking->locality,
                'postcode' => $booking->postcode,
                'notes' => $booking->notes,
            ],
            'moves' => $booking->reschedule_count,
            'createdAt' => $booking->created_at?->toIso8601String(),
            'createdBy' => $booking->creator?->name,
            'completedAt' => $booking->completed_at?->toIso8601String(),
            'completedBy' => $booking->completer?->name,
            'completionNote' => $booking->completion_note,
            'cancelledAt' => $booking->cancelled_at?->toIso8601String(),
            'cancelledBy' => $booking->canceller?->name,
            'cancelReason' => $booking->cancelReasonText(),
            'customFields' => $booking->deal->customFields(),
        ];
    }

    /**
     * @return array{id: int, title: string, status: string, day: string, date: string, window: string, address: string|null, customer: string, phone: string|null, notes: string|null, canComplete: bool}
     */
    public function row(Booking $booking, User $user): array
    {
        return [
            'id' => $booking->id,
            'title' => $booking->deal->title,
            'status' => $booking->status->value,
            'day' => $this->times->day($booking->local_date),
            'date' => $booking->local_date,
            'window' => $this->times->window($booking->starts_at, $booking->ends_at),
            'address' => $booking->address(),
            'customer' => $booking->contact->display_name,
            'phone' => $booking->contact->phone,
            'notes' => $booking->notes,
            'canComplete' => $this->hasBegun($booking) && $user->can('complete', $booking),
        ];
    }

    /**
     * Whether the job is still to be done and its day has come.
     */
    private function hasBegun(Booking $booking): bool
    {
        $clock = Clock::fromSettings($this->settings);

        return $booking->status === BookingStatus::Scheduled && $clock->localDate($clock->now()) >= $booking->local_date;
    }
}
