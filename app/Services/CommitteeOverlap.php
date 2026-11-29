<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\MembershipStatus;
use App\Models\Event;
use App\Models\EventMembership;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One person serves on one committee at a time. Two events clash when their dates (first to
 * last acara day) overlap and both are still running (Draft or Active); a person counts while
 * active or still invited. Used when someone is given a role and when an event's dates change.
 */
class CommitteeOverlap
{
    /**
     * The person's membership in another running event of the organization that overlaps
     * [startsOn, endsOn], if any.
     */
    public function clashFor(int $userId, Event $event, string $startsOn, string $endsOn): ?EventMembership
    {
        return $this->otherMemberships($event, $startsOn, $endsOn)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * Members of the event who serve in another running event overlapping [startsOn, endsOn],
     * one membership of that other event each.
     *
     * @return Collection<int, EventMembership>
     */
    public function clashesForMembersOf(Event $event, string $startsOn, string $endsOn): Collection
    {
        $memberIds = $event->memberships()->whereIn('status', [MembershipStatus::Active, MembershipStatus::Invited])->pluck('user_id');

        if ($memberIds->isEmpty()) {
            return collect();
        }

        return $this->otherMemberships($event, $startsOn, $endsOn)
            ->whereIn('user_id', $memberIds)
            ->with('user:id,name')
            ->get()
            ->unique('user_id')
            ->values();
    }

    /**
     * "Debora sudah menjadi panitia Paskah 2027 (28 Mar 2027), ..."
     */
    public function message(string $name, EventMembership $clash): string
    {
        return $name.' sudah menjadi panitia '.$clash->event->name.' ('.$clash->event->dateRangeLabel().'), yang tanggalnya bertabrakan dengan event ini. Satu orang hanya boleh menjadi panitia di satu event pada waktu yang sama.';
    }

    /**
     * @return Builder<EventMembership>
     */
    private function otherMemberships(Event $event, string $startsOn, string $endsOn): Builder
    {
        return EventMembership::query()
            ->when($event->exists, fn (Builder $query) => $query->where('event_id', '!=', $event->getKey()))
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Invited])
            ->whereHas('event', fn (Builder $other) => $other
                ->where('organization_id', $event->organization_id)
                ->whereIn('status', [EventStatus::Draft, EventStatus::Active])
                // Overlap of [startsOn, endsOn]; dates compared as Y-m-d with >= and <.
                ->where('starts_on', '<', CarbonImmutable::parse($endsOn)->addDay()->toDateString())
                ->where('ends_on', '>=', $startsOn))
            ->with('event:id,name,starts_on,ends_on');
    }
}
