<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Communications\Queries\LastMessageAbout;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;

/**
 * One booked job as its page and the technician's list show it (DES-0010 B5):
 * a technician reads the customer, the address and the details of the deal
 * here, without access to the deal itself.
 */
class BookingView
{
    public const string ON_THE_WAY_TEMPLATE = 'technician_on_the_way';

    public function __construct(
        private readonly JobSheet $jobSheet,
        private readonly BookingTimes $times,
        private readonly ContactReachability $reachability,
        private readonly LastMessageAbout $lastMessageAbout,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function page(Booking $booking, User $user): array
    {
        $booking->loadMissing(['deal', 'contact', 'technician:id,name', 'vehicle', 'owner:id,name', 'creator:id,name', 'completer:id,name', 'canceller:id,name']);

        return [
            ...$this->row($booking, $user),
            'technician' => ['id' => $booking->technician->id, 'name' => $booking->technician->name],
            'vehicle' => ($booking->vehicle ?? ($booking->status === BookingStatus::Scheduled ? Technician::query()->with('vehicle')->firstWhere('user_id', $booking->technician_id)?->vehicle : null))?->name,
            'onTheWayMessage' => $this->onTheWayMessage($booking),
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
            'sheet' => $this->jobSheet->page($booking),
            'customFields' => $booking->deal->customFields(),
        ];
    }

    /**
     * @return array{id: int, title: string, status: string, day: string, date: string, window: string, address: string|null, directionsUrl: string|null, customer: string, phone: string|null, notes: string|null, canComplete: bool, onTheWay: array{since: string, arrival: string|null}|null, isReachable: bool}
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
            'directionsUrl' => $booking->directionsUrl(),
            'customer' => $booking->contact->display_name,
            'phone' => $booking->contact->phone,
            'notes' => $booking->notes,
            'canComplete' => $this->jobSheet->hasBegun($booking) && $user->can('complete', $booking),
            'onTheWay' => $this->times->onTheWay($booking),
            'isReachable' => $this->reachability->isReachable($booking->contact),
        ];
    }

    /**
     * What became of the message that the technician is on the way; null when
     * they are not, or none was made (yet).
     */
    private function onTheWayMessage(Booking $booking): ?string
    {
        if ($this->times->onTheWay($booking) === null) {
            return null;
        }

        $message = $this->lastMessageAbout->find($booking, self::ON_THE_WAY_TEMPLATE);

        // The job can have been moved after an earlier one.
        return $message === null || $message->created_at?->lessThan($booking->on_the_way_at) ? null : $message->status->value;
    }
}
